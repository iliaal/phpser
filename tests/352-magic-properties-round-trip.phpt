--TEST--
phpser: large lists of objects with __serialize() and no __unserialize() round-trip
--EXTENSIONS--
phpser
--INI--
memory_limit=1G
--FILE--
<?php
#[AllowDynamicProperties]
class Declared352 {
    public $a = 0, $b = 0, $c = 0, $d = 0, $e = 0, $f = 0, $g = 0, $h = 0;
    public function __serialize(): array { return ['x' => 1]; }
}
class Empty352 {
    public function __serialize(): array { return []; }
}
#[AllowDynamicProperties]
class Data352 {
    public function __construct(public array $data) {}
    public function __serialize(): array { return $this->data; }
}
function check_352(array $value, int $elements): void {
    $blob = phpser_serialize($value);
    foreach ([true, false] as $allow) {
        $decoded = phpser_unserialize($blob, ['allowed_classes' => $allow]);
        $last = $decoded === null ? null : (array) end($decoded);
        unset($last['__PHP_Incomplete_Class_Name'], $last['data']);
        echo $decoded === null ? 'null' : count($decoded), ' ',
            $last === null || count($last) !== $elements ? 'DIFFERENT' : 'ok', "\n";
    }
}
$list = [];
for ($i = 0; $i < 60000; $i++) $list[] = new Declared352;
$decoded = phpser_unserialize(phpser_serialize($list));
var_dump($decoded !== null && count($decoded) === 60000
    && $decoded[59999]->x === 1 && $decoded[59999]->h === 0);

$list = [];
for ($i = 0; $i < 140000; $i++) $list[] = new Empty352;
check_352($list, 0);

// One array that every object returns, and integer runs of a few wire bytes.
$shared = [];
for ($i = 0; $i < 3000; $i++) $shared["k$i"] = $i;
$list = [];
for ($i = 0; $i < 100; $i++) $list[] = new Data352($shared);
check_352($list, 3000);
$list = [];
for ($i = 0; $i < 100; $i++) $list[] = new Data352(range($i, $i + 2999));
check_352($list, 3000);

// Table rows draw on the same allowance.
$rows = [];
for ($i = 0; $i < 45000; $i++) $rows[] = ['a' => $i];
$list = [$rows];
for ($i = 0; $i < 10; $i++) $list[] = new Data352($shared);
check_352($list, 3000);

// Small shared arrays are still stored once.
$list = [];
for ($i = 0; $i < 20; $i++) $list[] = new Data352($shared);
var_dump(strlen(phpser_serialize($list)) < strlen(phpser_serialize([$shared, $shared])) + 200);

// Shared arrays within the decoder's allowance for the payload length stay shared.
foreach ([24 => 'strings', 30 => 'lists'] as $objects => $kind) {
    $shared = [];
    for ($i = 0; $i < 12000; $i++) {
        $shared["key_$i"] = $kind === 'strings' ? "value number $i" : array_fill(0, 100, null);
        if ($kind === 'lists') $shared["key_$i"][] = $i;
    }
    $list = [];
    for ($i = 0; $i < $objects; $i++) $list[] = new Data352($shared);
    $single = strlen(phpser_serialize([$list[0], $list[1]]));
    check_352($list, 12000);
    var_dump(strlen(phpser_serialize($list)) < $single + 200);
}

// Writing one array out for every object stops before the output explodes.
$list = [];
for ($i = 0; $i < 10000; $i++) $list[] = new Data352($shared);
try {
    phpser_serialize($list);
} catch (Exception $e) {
    echo $e->getMessage(), "\n";
}
?>
--EXPECT--
bool(true)
140000 ok
140000 ok
100 ok
100 ok
100 ok
100 ok
11 ok
11 ok
bool(true)
24 ok
24 ok
bool(true)
30 ok
30 ok
bool(true)
Too many objects return the same large array from __serialize() without defining __unserialize()
