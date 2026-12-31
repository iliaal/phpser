--TEST--
phpser: small nested tables that repeat a key list keep their own rows, and failures inside them are clean
--EXTENSIONS--
phpser
--FILE--
<?php
function vi_343(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr($n & 127 | 128); $n >>= 7; }
    return $s . chr($n);
}
// Lists of rows with equal keys as TABLE, other lists as PACKED_MIXED and other
// arrays as ASSOC_DICT. Every table column is PACKED_MIXED.
function body_343(mixed $v, array &$dict): string {
    if (is_int($v)) return "\x03" . vi_343($v * 2);
    if (is_string($v)) return "\x0c" . vi_343(strlen($v)) . $v;
    $keys = '';
    $table = array_is_list($v) && is_array($v[0]) && !array_is_list($v[0]);
    if ($table) foreach ($v as $row) $table = $table && array_keys($row) === array_keys($v[0]);
    foreach ($table ? $v[0] : $v as $key => $_) {
        if (is_string($key)) $keys .= vi_343($dict[$key] ??= count($dict));
    }
    if ($table) {
        $s = "\x15" . vi_343(count($v)) . vi_343(count($v[0])) . $keys;
        foreach ($v[0] as $key => $_) {
            $s .= "\x07";
            foreach ($v as $row) $s .= body_343($row[$key], $dict);
        }
        return $s;
    }
    $s = ($keys === '' ? "\x07" : "\x13") . vi_343(count($v)) . $keys;
    foreach ($v as $item) $s .= body_343($item, $dict);
    return $s;
}
function frame_343(array $v): string {
    $dict = [];
    $body = body_343($v, $dict);
    $s = "\x02" . vi_343(count($dict));
    foreach ($dict as $key => $_) $s .= vi_343(strlen($key)) . $key;
    return $s . $body;
}
// $rows rows of $n keys named after $shape; the first cell of each holds $first.
function table_343(int $shape, int $rows, int $n, mixed $first): array {
    $table = [];
    for ($r = 0; $r < $rows; $r++) {
        $row = ["s{$shape}_0" => $first];
        for ($i = 1; $i < $n; $i++) $row["s{$shape}_$i"] = $i % 3 ? $i + $r : "v$i of $r";
        $table[] = $row;
    }
    return $table;
}
function same_343(string $what, array $v): void {
    $back = phpser_unserialize(frame_343($v));
    $found = $back === $v;
    // === walks both arrays in order, so look the keys up as well.
    foreach ($v as $t => $table) {
        foreach ($table as $r => $row) {
            foreach ($row as $key => $value) $found = $found && $back[$t][$r][$key] === $value;
        }
    }
    echo "$what: ", $found ? 'ok' : 'DIFFERS', "\n";
}

// Around 64 rows, the most that decode without a buffer for the first column,
// and around 64 keys, the longest list with a row to copy.
foreach ([1, 2, 63, 64, 65] as $rows) {
    foreach ([1, 2, 32, 33, 64, 65] as $n) {
        same_343("$rows x $n", array_map(fn($i) => table_343(0, $rows, $n, $i), range(0, 6)));
    }
}

// The first column brings in 20 key lists, six times each, which push the
// table's own list out while its rows are being filled.
$tables = array_map(fn($i) => table_343(0, 3, 5, $i), range(0, 5));
for ($i = 0; $i < 4; $i++) {
    $inner = [];
    for ($k = 0; $k < 120; $k++) $inner[] = table_343($i * 20 + 1 + intdiv($k, 6), 2, 3, $k);
    $tables[] = table_343(0, 3, 5, $inner);
}
same_343('replaced while filling', $tables);

// A table of more than 64 rows decodes its whole first column before it has any
// rows. Its first value brings in 20 key lists, more than the 16 remembered, so
// the table's own list is gone by then, whether it came $before times or never.
$inner = array_map(fn($k) => table_343($k, 2, 3, $k), range(1, 20));
foreach ([64, 65, 200] as $rows) {
    $found = [];
    foreach ([0, 1, 3, 4, 5, 8] as $before) {
        $v = array_fill(0, $before, table_343(0, 3, 5, 0));
        $v[] = [['s0_0' => $inner] + table_343(0, 1, 5, 0)[0], ...table_343(0, $rows - 1, 5, 0)];
        $v[] = table_343(0, 3, 5, 0);
        $ok = phpser_unserialize(frame_343($v)) === $v && phpser_unserialize(phpser_serialize($v)) === $v;
        $found[] = "$before " . ($ok ? 'ok' : 'DIFFERS');
    }
    echo "replaced by the first of $rows rows: ", implode(', ', $found), "\n";
}

// Single arrays and tables share a key list, and a table holds itself.
$pair = ['x' => 1, 'y' => 2];
$nested = ['x' => [$pair, $pair], 'y' => 3];
$v = [$pair, [$pair, $pair], $pair, [$pair, $pair], $pair, [$nested, $pair], [$pair, $nested], $nested];
var_dump(phpser_unserialize(frame_343($v)) === $v);

// Writes, appends and removals in one row leave the others alone.
$tables = array_map(fn($i) => table_343(0, 3, 4, $i), range(0, 7));
$back = phpser_unserialize(frame_343($tables));
$back[6][0]['s0_1'] = 'changed';
$back[6][0][] = 'appended';
unset($back[6][1]['s0_0']);
$back[7][] = 'row';
var_dump($back[6][0]['s0_3'], $back[6][0]['s0_1'], array_key_last($back[6][0]), isset($back[6][1]['s0_0']));
var_dump(array_key_last($back[7]), $back[5] === $tables[5], $back[6][2] === $tables[6][2]);

// A table with no rows, before and after its key list has a row to copy.
$none = "\x15\x00\x02\x00\x01\x07\x07";
$two = "\x15\x02\x02\x00\x01" . "\x07\x03\x02\x03\x04" . "\x07\x03\x06\x03\x08";
$back = phpser_unserialize("\x02\x02\x01a\x01b\x07\x08" . $none . str_repeat($two, 6) . $none);
echo json_encode($back), "\n";

// Any cut is rejected, and so is an unknown tag after values that hold memory.
foreach ([[3, 4], [65, 4], [3, 40], [65, 40]] as [$rows, $n]) {
    $bytes = frame_343(array_map(fn($i) => table_343(0, $rows, $n, "text $i"), range(0, 6)));
    $accepted = 0;
    for ($cut = 1; $cut < strlen($bytes); $cut += intdiv($rows * $n, 60) + 1) {
        $accepted += phpser_unserialize(substr($bytes, 0, $cut)) !== null;
    }
    // The first cell of the first table, then in the last table the last cell of the
    // first column, the second column, and the last cell of the fourth.
    $first = strrpos($bytes, 'text 6');
    foreach ([strpos($bytes, 'text 0') - 2, $first - 2, $first + 6, strrpos($bytes, 'v3 of') - 2] as $pos) {
        $bad = $bytes;
        $bad[$pos] = "\xff";
        $accepted += phpser_unserialize($bad) !== null;
    }
    echo "$rows x $n, broken payloads accepted: $accepted\n";
}
?>
--EXPECT--
1 x 1: ok
1 x 2: ok
1 x 32: ok
1 x 33: ok
1 x 64: ok
1 x 65: ok
2 x 1: ok
2 x 2: ok
2 x 32: ok
2 x 33: ok
2 x 64: ok
2 x 65: ok
63 x 1: ok
63 x 2: ok
63 x 32: ok
63 x 33: ok
63 x 64: ok
63 x 65: ok
64 x 1: ok
64 x 2: ok
64 x 32: ok
64 x 33: ok
64 x 64: ok
64 x 65: ok
65 x 1: ok
65 x 2: ok
65 x 32: ok
65 x 33: ok
65 x 64: ok
65 x 65: ok
replaced while filling: ok
replaced by the first of 64 rows: 0 ok, 1 ok, 3 ok, 4 ok, 5 ok, 8 ok
replaced by the first of 65 rows: 0 ok, 1 ok, 3 ok, 4 ok, 5 ok, 8 ok
replaced by the first of 200 rows: 0 ok, 1 ok, 3 ok, 4 ok, 5 ok, 8 ok
bool(true)
string(7) "v3 of 0"
string(7) "changed"
int(0)
bool(false)
int(3)
bool(true)
bool(true)
[[],[{"a":1,"b":3},{"a":2,"b":4}],[{"a":1,"b":3},{"a":2,"b":4}],[{"a":1,"b":3},{"a":2,"b":4}],[{"a":1,"b":3},{"a":2,"b":4}],[{"a":1,"b":3},{"a":2,"b":4}],[{"a":1,"b":3},{"a":2,"b":4}],[]]
3 x 4, broken payloads accepted: 0
65 x 4, broken payloads accepted: 0
3 x 40, broken payloads accepted: 0
65 x 40, broken payloads accepted: 0
