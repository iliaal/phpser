--TEST--
phpser: table columns and lists store up to 255 repeated distinct strings once
--EXTENSIONS--
phpser
--FILE--
<?php

// Every call returns its own allocation, as database drivers do for each cell.
function own_324(string $value): string {
    return substr($value . "\0", 0, strlen($value));
}

// Number of dictionary entries, a varint after the version byte.
function entries_324(array $value): int {
    $blob = phpser_serialize($value);
    $size = ord($blob[1]);
    return $size < 0x80 ? $size : ($size & 0x7f) | ord($blob[2]) << 7;
}

// Entries for the strings as a column, a nullable column, a list and a nullable
// list. The nullable ones hold a null more; a table also has an entry for its key.
function shapes_324(array $strings): string {
    $own = array_map('own_324', $strings);
    $column = fn(array $values) => array_map(fn($value) => ['s' => $value], $values);
    $counts = [];
    foreach ([[$column($own), 1], [$column([...$own, null]), 1], [$own, 0], [[...$own, null], 0]] as [$value, $keys]) {
        if (serialize(phpser_unserialize(phpser_serialize($value))) !== serialize($value)) return 'DIFFERENT';
        $counts[] = entries_324($value) - $keys;
    }
    return implode(' ', $counts);
}

// Where the grouping gives up, the generic path still stores a repeated string once
// when both copies come after the first 2048 body bytes, hence the smaller counts.

// $distinct strings in turn: the first $distinct cells are all new.
function turns_324(int $distinct, int $count): array {
    $strings = [];
    for ($i = 0; $i < $count; $i++) {
        $strings[] = 'v' . $i % $distinct;
    }
    return $strings;
}

// A dictionary of the key and nine strings, then one index per cell.
$rows = array_map(fn($value) => ['s' => own_324($value)], [...range('a', 'i'), ...range('a', 'i')]);
echo bin2hex(phpser_serialize($rows)), "\n";

echo "At most half of the cells, or 8:\n";
foreach ([[8, 9], [9, 40], [15, 31], [16, 31], [16, 32]] as [$distinct, $count]) {
    echo "$distinct in $count: ", shapes_324(turns_324($distinct, $count)), "\n";
}

echo "New strings before the first repeat:\n";
foreach ([[16, 60], [17, 60], [46, 1000], [47, 1000], [80, 5000], [81, 5000]] as [$distinct, $count]) {
    echo "$distinct in $count: ", shapes_324(turns_324($distinct, $count)), "\n";
}

echo "At most 255, here in pairs:\n";
foreach ([127, 128, 255, 256] as $distinct) {
    $strings = [];
    for ($i = 0; $i < $distinct; $i++) {
        array_push($strings, "pair$i", "pair$i");
    }
    echo "$distinct: ", shapes_324($strings), "\n";
}

echo "Giving up on a late string:\n";
echo shapes_324([...array_merge(...array_fill(0, 40, turns_324(30, 30))),
    ...array_map(fn($i) => "late$i", range(1, 300))]), "\n";

// The grouping reads up to 40 bytes of a string; every one of them counts.
$failed = [];
for ($length = 1; $length <= 48; $length++) {
    $strings = [];
    for ($at = 0; $at < $length; $at++) {
        foreach (['b', 'c'] as $byte) {
            $value = str_repeat('a', $length);
            $value[$at] = $byte;
            array_push($strings, $value, $value);
        }
    }
    $strings = array_merge($strings, ...array_fill(0, 2, array_fill(0, 40, 'short')));
    $want = 2 * $length + 1;
    $got = shapes_324($strings);
    if ($got === 'DIFFERENT' || $length <= 40 && $got !== "$want $want $want $want") $failed[] = "$length: $got";
}
var_dump($failed);

echo "Alike in all the bytes it reads:\n";
foreach ([8, 9] as $distinct) {
    $strings = array_map(fn($i) => str_pad(str_repeat('a', 20) . $i % $distinct, 60, 'a'), range(0, 99));
    echo "$distinct: ", shapes_324($strings), "\n";
}

// The nesting limit is the one a column of distinct strings has.
$limit = function (array $strings): int {
    $value = array_map(fn($string) => ['s' => own_324($string)], $strings);
    for ($depth = 1; $depth < 600; $depth++) {
        $value = [$value];
        try {
            phpser_serialize($value);
        } catch (Exception $e) {
            if (!str_contains($e->getMessage(), 'maximum nesting depth')) throw $e;
            return $depth;
        }
    }
    return -1;
};
var_dump($limit(turns_324(12, 40)) === $limit(turns_324(40, 40)));
?>
--EXPECT--
020a0173016101620163016401650166016701680169151201000b010203040506070809010203040506070809
At most half of the cells, or 8:
8 in 9: 8 1 0 0
9 in 40: 9 9 9 9
15 in 31: 15 15 0 15
16 in 31: 0 15 0 15
16 in 32: 16 16 16 16
New strings before the first repeat:
16 in 60: 16 16 16 16
17 in 60: 0 0 0 0
46 in 1000: 46 46 46 46
47 in 1000: 37 37 37 37
80 in 5000: 80 80 80 80
81 in 5000: 71 71 71 71
At most 255, here in pairs:
127: 127 127 127 127
128: 128 128 128 128
255: 255 255 255 255
256: 130 130 130 130
Giving up on a late string:
20 20 20 20
array(0) {
}
Alike in all the bytes it reads:
8: 8 8 8 8
9: 0 0 0 0
bool(true)
