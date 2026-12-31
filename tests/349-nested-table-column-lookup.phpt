--TEST--
phpser: a nested table with the columns of an earlier one takes their dictionary entries without a lookup
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0') die('skip memory accounting requires Zend allocator');
?>
--FILE--
<?php

// The names are remembered once a string was written past 2048 body bytes and the
// dictionary has four entries.
//
// The first lookup of a name that may be in the dictionary builds a map of its
// entries, which shows in the peak memory. No two of these names start alike, so
// only a second table can need one.
function names_349(int $from, int $count): array {
    $row = [];
    for ($i = 0; $i < $count; $i++) $row[chr($from + $i) . 'xx'] = 1;
    return $row;
}
function rows_349(array $row): array {
    $rows = [];
    for ($i = 0; $i < 2; $i++) {
        foreach ($row as $name => $cell) $rows[$i][substr("$name.", 0, 3)] = $cell;
    }
    return $rows;
}
function peak_349(array ...$rows): int {
    $value = [str_repeat('p', 2100), 'a string past them', rows_349(names_349(200, 4)), ...array_map(rows_349(...), $rows)];
    phpser_serialize($value);
    memory_reset_peak_usage();
    $before = memory_get_usage();
    phpser_serialize($value);
    return memory_get_peak_usage() - $before;
}

$row = names_349(65, 100);
$once = peak_349($row);
echo "same columns build no map: ";
var_dump(peak_349($row, $row) - $once < 1000);
echo "other order builds it: ";
var_dump(peak_349($row, array_reverse($row)) - $once > 2000);

?>
--EXPECT--
same columns build no map: bool(true)
other order builds it: bool(true)
