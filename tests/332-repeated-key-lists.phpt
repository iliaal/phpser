--TEST--
phpser: arrays that repeat a key list keep their own values, and failures inside them are clean
--EXTENSIONS--
phpser
--FILE--
<?php
function vi_332(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr($n & 127 | 128); $n >>= 7; }
    return $s . chr($n);
}

// Lists as PACKED_MIXED and every string-keyed array as ASSOC_DICT, which
// phpser_serialize() writes only once all keys are in the dictionary.
function body_332(mixed $v, array &$dict): string {
    if (is_int($v)) return "\x03" . vi_332($v * 2);
    if (is_string($v)) return "\x0c" . vi_332(strlen($v)) . $v;
    if (array_is_list($v)) {
        $s = "\x07" . vi_332(count($v));
        foreach ($v as $item) $s .= body_332($item, $dict);
        return $s;
    }
    $s = "\x13" . vi_332(count($v));
    foreach ($v as $key => $_) $s .= vi_332($dict[$key] ??= count($dict));
    foreach ($v as $item) $s .= body_332($item, $dict);
    return $s;
}
function frame_332(array $v): string {
    $dict = [];
    $body = body_332($v, $dict);
    $s = "\x02" . vi_332(count($dict));
    foreach ($dict as $key => $_) $s .= vi_332(strlen($key)) . $key;
    return $s . $body;
}
// $n keys named after $shape, the first holding $first.
function record_332(int $shape, int $n, mixed $first): array {
    $row = ["s{$shape}_0" => $first];
    for ($i = 1; $i < $n; $i++) $row["s{$shape}_$i"] = $i % 3 ? $i : "v$i";
    return $row;
}
function same_332(string $what, array $v): void {
    $back = phpser_unserialize(frame_332($v));
    $found = true;
    // === walks both arrays in order, so look every key up as well.
    foreach ($v as $i => $row) {
        foreach ($row as $key => $value) $found = $found && $back[$i][$key] === $value;
    }
    echo "$what: ", $back === $v && $found ? 'ok' : 'DIFFERS', "\n";
}

// Around each table size, and around 64, the longest list copied as a whole.
foreach ([1, 2, 8, 9, 63, 64, 65] as $n) {
    same_332("$n keys", array_map(fn($i) => record_332(0, $n, $i), range(0, 7)));
}

// As many key lists as are remembered, fewer, and more, over seven rounds.
foreach ([15, 16, 17, 40] as $shapes) {
    same_332("$shapes lists", array_map(
        fn($i) => record_332($i % $shapes, 3 + $i % $shapes % 7, $i), range(0, 7 * $shapes - 1)));
}

// The first value brings in 20 lists, six times each, which push the outer one out
// while its copy is being filled.
$rows = array_map(fn($i) => record_332(0, 5, $i), range(0, 5));
for ($i = 0; $i < 4; $i++) {
    $inner = [];
    for ($k = 0; $k < 120; $k++) $inner[] = record_332($i * 20 + 1 + intdiv($k, 6), 3, $k);
    $rows[] = record_332(0, 5, $inner);
}
same_332('replaced while filling', $rows);

// A list that repeats, 16 others that push it out, then the list again.
$rows = array_map(fn($i) => record_332(0, 5, $i), range(0, 5));
for ($k = 1; $k <= 16; $k++) $rows[] = record_332($k, 3, $k);
$rows[] = record_332(0, 5, 'again');
same_332('replaced, then back', $rows);

// Lists with one first key, lists whose key numbers (0, 31 and 1, 0) hash
// alike, and a long list that starts like a repeated short one.
$all = record_332(0, 65, 0);
$pick = fn(int ...$keys) => array_map(fn($k) => $all["s0_$k"], array_combine(
    array_map(fn($k) => "s0_$k", $keys), $keys));
$rows = [$all];
for ($i = 0; $i < 8; $i++) array_push($rows, $pick(5, 6), $pick(5, 7), $pick(0, 31), $pick(1, 0), $pick(0));
$rows[] = $all;
same_332('alike', $rows);

// Another order, a prefix, and the same list inside itself.
$pair = ['x' => 1, 'y' => 2];
same_332('orders', [$pair, $pair, $pair, $pair, $pair, ['x' => 3, 'y' => 4], ['y' => 5, 'x' => 6], ['x' => 7],
    ['x' => ['x' => ['x' => 8, 'y' => 9], 'y' => 10], 'y' => ['x' => 11, 'y' => 12]]]);

// Writes, appends and removals in one array leave the others alone.
$rows = array_map(fn($i) => record_332(0, 4, $i), range(0, 9));
$back = phpser_unserialize(frame_332($rows));
$back[7]['s0_1'] = 'changed';
$back[7][] = 'appended';
unset($back[8]['s0_0']);
var_dump($back[7]['s0_3'], $back[7]['s0_1'], array_key_last($back[7]), isset($back[8]['s0_0']));
var_dump([$back[0], $back[6], $back[9]] === [$rows[0], $rows[6], $rows[9]]);

// Objects and references keep their identity in arrays from the encoder.
$o = new stdClass;
$v = 5;
$rows = [];
for ($i = 0; $i < 9; $i++) $rows["r$i"] = ['o' => $o, 'r' => &$v];
$back = phpser_unserialize(phpser_serialize($rows));
$back['r0']['r'] = 6;
var_dump($back['r0']['o'] === $back['r8']['o'], $back['r8']['r']);

// Any cut is rejected, and so is an unknown tag after values that hold memory.
$bytes = frame_332(array_map(fn($i) => record_332(0, 7, "text $i"), range(0, 7)));
$accepted = 0;
for ($cut = 1; $cut < strlen($bytes); $cut++) {
    $accepted += phpser_unserialize(substr($bytes, 0, $cut)) !== null;
}
$bad = substr_replace($bytes, "\xff", strrpos($bytes, 'v3') + 2, 1);
var_dump($accepted, phpser_unserialize($bad), is_array(phpser_unserialize($bytes)));

// Six bytes per key index, so a last list cut after two of them is shorter than
// the others although it has room for its declared eight keys.
$bytes = "\x02\x08";
for ($i = 0; $i < 8; $i++) $bytes .= "\x04key$i";
$list = "\x13\x08";
for ($i = 0; $i < 8; $i++) $list .= chr(128 | $i) . "\x80\x80\x80\x80\x00";
$bytes .= "\x07\x07" . str_repeat($list . str_repeat("\x00", 8), 7);
var_dump(count(phpser_unserialize($bytes)[6]), phpser_unserialize(substr($bytes, 0, -40)));
?>
--EXPECT--
1 keys: ok
2 keys: ok
8 keys: ok
9 keys: ok
63 keys: ok
64 keys: ok
65 keys: ok
15 lists: ok
16 lists: ok
17 lists: ok
40 lists: ok
replaced while filling: ok
replaced, then back: ok
alike: ok
orders: ok
string(2) "v3"
string(7) "changed"
int(0)
bool(false)
bool(true)
bool(true)
int(6)
int(0)
NULL
bool(true)
int(8)
NULL
