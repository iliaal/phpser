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
    public static int $calls = 0;
    public function __construct(public array $data) {}
    public function __serialize(): array {
        self::$calls++;
        return $this->data;
    }
}
function check_352(array $value, int $elements): void {
    Data352::$calls = 0;
    try {
        $blob = phpser_serialize($value);
    } catch (Exception $e) {
        echo $e->getMessage(), ', calls: ', Data352::$calls, "\n";
        return;
    }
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

// Shared arrays within the decoder's allowance for the payload length stay shared.
foreach ([24 => 'strings', 30 => 'lists'] as $objects => $kind) {
    $shared = [];
    for ($i = 0; $i < 12000; $i++) {
        $shared["key_$i"] = $kind === 'strings' ? "value number $i" : array_fill(0, 100, null);
        if ($kind === 'lists') $shared["key_$i"][] = $i;
    }
    $list = [];
    for ($i = 0; $i < $objects; $i++) $list[] = new Data352($shared);
    $pair = strlen(phpser_serialize([$list[0], $list[1]]));
    check_352($list, 12000);
    var_dump(strlen(phpser_serialize($list)) < $pair + 200);
}

// A payload that the decoder would reject is not returned, and each hook runs once.
$shared = [];
for ($i = 0; $i < 3000; $i++) $shared["k$i"] = $i;
$list = [];
for ($i = 0; $i < 100; $i++) $list[] = new Data352($shared);
check_352($list, 3000);
check_352([new Data352(range(0, 300000))], 300001);

// Table rows draw on the same allowance.
$rows = [];
for ($i = 0; $i < 45000; $i++) $rows[] = ['a' => $i];
check_352([$rows, ...array_slice($list, 0, 5)], 3000);
check_352(array_slice($list, 0, 10), 3000);
check_352([$rows, ...array_slice($list, 0, 10)], 3000);
?>
--EXPECT--
bool(true)
140000 ok
140000 ok
24 ok
24 ok
bool(true)
30 ok
30 ok
bool(true)
phpser: data returned by __serialize() is too large to decode into properties; define __unserialize() in its class, calls: 100
phpser: data returned by __serialize() is too large to decode into properties; define __unserialize() in its class, calls: 1
6 ok
6 ok
10 ok
10 ok
phpser: data returned by __serialize() is too large to decode into properties; define __unserialize() in its class, calls: 10
