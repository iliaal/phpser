--TEST--
phpser: table columns of nulls and few distinct strings store repeated strings once
--EXTENSIONS--
phpser
--FILE--
<?php

// Every call returns its own allocation, as database drivers do for each cell.
function own_321(string $value): string {
    return substr($value . "\0", 0, strlen($value));
}

function rows_321(array $values): array {
    $rows = [];
    foreach ($values as $i => $value) {
        $rows[] = ['id' => $i, 'tag' => $value === null ? null : own_321($value)];
    }
    return $rows;
}

function same_321($value): bool {
    return serialize(phpser_unserialize(phpser_serialize($value))) === serialize($value);
}

// Two dictionary entries (the key and "ab"); "cd" occurs once and stays inline.
$rows = [];
foreach (['ab', null, 'ab', 'cd'] as $value) {
    $rows[] = ['s' => $value === null ? null : own_321($value)];
}
echo bin2hex(phpser_serialize($rows)), "\n";
var_dump(same_321($rows));

// How often each word is stored: once at up to 8 distinct words, twice at 9.
$words = ['pending', 'running', 'stopped', 'expired', 'refused', 'blocked', 'shipped', 'invalid', 'ordered'];
foreach ([1, 7, 8, 9] as $distinct) {
    $list = array_slice($words, 0, $distinct);
    $rows = rows_321([...$list, null, ...$list]);
    $blob = phpser_serialize($rows);
    $stored = array_map(fn($word) => substr_count($blob, $word), $list);
    echo "$distinct distinct: stored ", implode(',', array_unique($stored)), ', ',
        same_321($rows) ? 'same' : 'DIFFERENT', "\n";
}

// Equal length, first byte and last byte; and "" next to null.
var_dump(same_321(rows_321(['cat', 'cut', null, 'cat', 'cot', 'cut', 'cat', 'cot'])));
var_dump(same_321(rows_321(['', null, 'a', '', null, 'aa', 'a', 'aa'])));

// Row counts around the 1,024-byte stack buffer, with a long single-use string
// at either end, and with all nine words.
$long = str_repeat('L', 5000);
foreach ([1023, 1024, 1025] as $count) {
    $values = [];
    for ($i = 0; $i < $count; $i++) {
        $values[] = $i % 5 === 0 ? null : $words[$i % 7];
    }
    $first = $last = $values;
    $first[0] = $long;
    $last[$count - 1] = $long;
    echo "$count rows: ", same_321(rows_321($values)) && same_321(rows_321($first))
        && same_321(rows_321($last))
        && same_321(rows_321([null, ...$words, ...array_slice($values, 10)])) ? 'same' : 'DIFFERENT', "\n";
}

// One-, two- and three-byte dictionary indices: the payload ends in 45,000 equal
// cells, each a tag and an index.
$column = fn(array $values) => array_map(fn($value) => ['tag' => $value === null ? null : own_321($value)], $values);
foreach ([1, 127, 128, 16383, 16384] as $index) {
    // The table's key and $index - 1 repeated strings come first.
    $names = [];
    for ($i = 0; $i < $index - 1; $i++) {
        $names[] = "name$i";
    }
    $value = [$names, array_reverse($names), $column([null, ...array_fill(0, 45000, 'pending')])];
    $blob = phpser_serialize($value);
    for ($width = 1; $width < 6; $width++) {
        if (str_ends_with($blob, str_repeat(substr($blob, -1 - $width), 45000))) break;
    }
    echo "index $index: $width byte(s), ", same_321($value) ? 'same' : 'DIFFERENT', "\n";
}

// A long single-use string uses up the space reserved for the cells after it.
var_dump(same_321($column([null, str_repeat('L', 190000), ...array_fill(0, 45000, 'pending')])));

// The nesting limit is the one a column with too many distinct strings has.
$limit = function (array $values): int {
    $value = rows_321($values);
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
var_dump($limit(['ab', null, 'ab']) === $limit([null, ...$words]));

$rows = rows_321(['pending', null, 'pending', 'running']);
var_dump(phpser_unserialize_signed(phpser_serialize_signed($rows, 'k'), 'k') === $rows);
?>
--EXPECT--
02020173026162150401000705010005010c026364
bool(true)
1 distinct: stored 1, same
7 distinct: stored 1, same
8 distinct: stored 1, same
9 distinct: stored 2, same
bool(true)
bool(true)
1023 rows: same
1024 rows: same
1025 rows: same
index 1: 1 byte(s), same
index 127: 1 byte(s), same
index 128: 2 byte(s), same
index 16383: 2 byte(s), same
index 16384: 3 byte(s), same
bool(true)
bool(true)
bool(true)
