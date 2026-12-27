--TEST--
phpser: stdClass properties decode into a table of the final size with native names, order and overwrites
--EXTENSIONS--
phpser
--FILE--
<?php
function vi_329(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}

// A TAG_OBJECT stdClass frame. Each property is [name, encoded value]; every
// name gets its own dictionary entry, so a repeated name is an equal copy.
function frame_329(array $props): string {
    $s = "\x01" . vi_329(count($props) + 1) . "\x08stdClass";
    foreach ($props as [$name]) $s .= vi_329(strlen($name)) . $name;
    $s .= "\x0a\x00" . vi_329(count($props));
    foreach ($props as $i => [, $value]) $s .= vi_329($i + 1) . $value;
    return $s;
}

function check_329(string $label, bool $ok): void {
    echo $label, ': ', $ok ? 'OK' : 'WRONG', "\n";
}

$ok = true;
foreach ([1, 2, 7, 8, 9, 16, 17, 300] as $n) {
    $v = new stdClass;
    for ($i = 0; $i < $n; $i++) $v->{"prop$i"} = $i % 3 ? $i : "value $i";
    $r = phpser_unserialize(phpser_serialize($v));
    $ok = $ok && serialize($r) === serialize($v);
    for ($i = 0; $i < $n; $i++) $ok = $ok && $r->{"prop$i"} === $v->{"prop$i"};
    foreach ([$r, $v] as $o) {
        $o->added = 1;
        unset($o->prop0);
        $o->prop0 = 'again';
    }
    $ok = $ok && serialize($r) === serialize($v) && (array) clone $r === (array) $v;
}
check_329('sizes, then edits', $ok);

class Hidden_329 { private $a = 1; protected $b = 2; public $c = 3; }
$ok = true;
foreach ([['0' => 'zero', 12 => 'twelve', '-5' => 'minus', '012' => 'text'],
          ['' => 'empty', ' ' => 'space'], (array) new Hidden_329] as $a) {
    $r = phpser_unserialize(phpser_serialize((object) $a));
    $ok = $ok && serialize($r) === serialize((object) $a) && (array) $r === $a;
    foreach ($a as $k => $x) {
        $k = (string) $k;
        // PHP refuses direct access to names that start with NUL.
        if (!str_starts_with($k, "\0")) $ok = $ok && $r->{$k} === $x;
    }
}
check_329('integer-like, empty and mangled names', $ok);

// Values: \x00 null, \x01 false, \x02 true.
$r = phpser_unserialize(frame_329([['a', "\x00"], ['b', "\x01"], ['a', "\x02"], ['c', "\x00"]]));
check_329('repeated name', (array) $r === ['a' => true, 'b' => false, 'c' => null]
    && count(get_object_vars($r)) === 3);
// \x10\x01 refers to the object that the second "a" has overwritten.
$r = phpser_unserialize(frame_329([['a', "\x0a\x00\x01\x02\x02"], ['b', "\x00"], ['a', "\x00"], ['c', "\x10\x01"]]));
check_329('overwritten object, still referred to', serialize($r)
    === serialize((object) ['a' => null, 'b' => null, 'c' => (object) ['b' => true]]));

$v = new stdClass;
$v->self = $v;
$v->child = (object) ['parent' => $v, 'n' => 1.5];
$x = 7;
$v->r1 = &$x;
$v->r2 = &$x;
$s = phpser_serialize($v);
$r = phpser_unserialize($s);
$r->r1 = 8;
check_329('cycles and references', $r->self === $r && $r->child->parent === $r && $r->r2 === 8);
unset($v->self, $v->child, $r->self, $r->child);

$ok = true;
for ($i = 0; $i < strlen($s); $i++) $ok = $ok && phpser_unserialize(substr($s, 0, $i)) === null;
check_329('every shorter prefix is rejected', $ok);
// A rejected prefix can leave an object that refers to itself.
gc_collect_cycles();
check_329('a name outside the dictionary is rejected',
    phpser_unserialize("\x01\x02\x08stdClass\x01a\x0a\x00\x01\x02\x00") === null);

// Names of one length and one hash: 64 pass and 65 do not, as in arrays.
$names = [];
for ($i = 0; $i < 65; $i++) {
    $name = '';
    for ($bit = 0; $bit < 7; $bit++) $name .= $i >> $bit & 1 ? 'Ez' : 'FY';
    $names[] = [$name, "\x00"];
}
$r = phpser_unserialize(frame_329(array_slice($names, 0, 64)));
check_329('64 names with one hash', $r == (object) array_fill_keys(array_column(array_slice($names, 0, 64), 0), null)
    && count((array) $r) === 64);
check_329('65 names with one hash are rejected', phpser_unserialize(frame_329($names)) === null);

class Child_329 extends stdClass {
    public $declared = 0;
    function __wakeup(): void { $this->declared++; }
}
$v = new Child_329;
$v->a = 1;
$v->{'7'} = 2;
$r = phpser_unserialize(phpser_serialize($v));
check_329('subclass', $r->declared === 1 && serialize($r) === serialize(unserialize(serialize($v))));
$v = (object) ['a' => 1, 'b' => [2]];
check_329('disallowed stdClass', serialize(phpser_unserialize(phpser_serialize($v), ['allowed_classes' => false]))
    === serialize(unserialize(serialize($v), ['allowed_classes' => false])));
?>
--EXPECT--
sizes, then edits: OK
integer-like, empty and mangled names: OK
repeated name: OK
overwritten object, still referred to: OK
cycles and references: OK
every shorter prefix is rejected: OK
a name outside the dictionary is rejected: OK
64 names with one hash: OK
65 names with one hash are rejected: OK
subclass: OK
disallowed stdClass: OK
