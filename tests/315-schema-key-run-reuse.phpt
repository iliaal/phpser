--TEST--
phpser: repeated schema key runs decode as when each run is checked
--EXTENSIONS--
phpser
--FILE--
<?php
function vi($n) {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function frame(array $keys, string $body) {
    $dict = vi(count($keys));
    foreach ($keys as $k) { $dict .= vi(strlen($k)) . $k; }
    return "\x02" . $dict . $body;
}
// ASSOC_DICT with the given key indices and NULL values.
function adict(array $idx) {
    $s = "\x13" . vi(count($idx));
    foreach ($idx as $i) { $s .= vi($i); }
    return $s . str_repeat("\x00", count($idx));
}
// ROWSET (0x14) values are row-major; TABLE (0x15) has one PACKED_MIXED
// column of NULLs per key.
function table(string $tag, int $rows, array $idx) {
    $s = $tag . vi($rows) . vi(count($idx));
    foreach ($idx as $i) { $s .= vi($i); }
    if ($tag === "\x15") {
        return $s . str_repeat("\x07" . str_repeat("\x00", $rows), count($idx));
    }
    return $s . str_repeat("\x00", $rows * count($idx));
}
function list_of(array $items) {
    return "\x07" . vi(count($items)) . implode('', $items);
}

$keys = ['a', 'b', 'c', 'd', 'e', 'f', '7'];

// A remembered run must match in length, not only as a prefix: the duplicate
// run [a, b, a] starts with the bytes of the accepted run [a, b] followed by
// that array's first NULL value byte.
var_dump(phpser_unserialize(frame($keys, list_of([adict([0, 1]), adict([0, 1, 0])]))));

// A duplicate or numeric key after accepted runs still rejects the frame.
var_dump(phpser_unserialize(frame($keys, list_of([adict([0, 1]), adict([2, 3]), adict([2, 2])]))));
var_dump(phpser_unserialize(frame($keys, list_of([adict([0, 1]), adict([0, 6])]))));

// 17 shapes in rotation, one more than are remembered, across ASSOC_DICT,
// TABLE and ROWSET; every array keeps its own keys.
$shapes = [[0, 1], [1, 0], [2, 3, 4], [0, 1, 2, 3, 4, 5], [5, 4]];
for ($i = 0; $i < 6; $i++) {
    $shapes[] = [$i, ($i + 2) % 6];
    $shapes[] = [$i, ($i + 3) % 6];
}
$items = [];
$want = [];
for ($r = 0; $r < 51; $r++) {
    $idx = $shapes[$r % 17];
    $row = array_fill_keys(array_map(fn($i) => $keys[$i], $idx), null);
    switch ($r % 3) {
        case 0:
            $items[] = adict($idx);
            $want[] = $row;
            break;
        case 1:
            $items[] = table("\x15", 2, $idx);
            $want[] = [$row, $row];
            break;
        default:
            $items[] = table("\x14", 2, $idx);
            $want[] = [$row, $row];
    }
}
$got = phpser_unserialize(frame($keys, list_of($items)));
var_dump($got === $want);

// Encoded nested arrays of one shape repeat the same run.
$rows = [];
for ($i = 0; $i < 50; $i++) {
    $rows[] = ['id' => $i, 'name' => "n$i", 'meta' => ['x' => $i, 'y' => -$i]];
}
var_dump(phpser_unserialize(phpser_serialize($rows)) === $rows);
?>
--EXPECT--
NULL
NULL
NULL
bool(true)
bool(true)
