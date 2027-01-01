--TEST--
phpser: arrays with many integer keys that share a hash bucket round-trip in any order
--EXTENSIONS--
phpser
--FILE--
<?php
function same_351(array $value): void {
    var_dump(phpser_unserialize(phpser_serialize($value)) === $value);
}
// Ids with zero low bits, as time-ordered 64-bit ids have; 32-bit integers hold 14.
$step = PHP_INT_SIZE === 8 ? 1048576 : 16384;
$ids = [];
for ($i = 0; $i < 3000; $i++) $ids[($i * 37 + 1) * $step] = $i;
same_351($ids);
same_351(array_reverse($ids, true));
$shuffled = [];
for ($i = 0; $i < 3000; $i++) {
    $key = (($i * 1009 % 3000) * 37 + 1) * $step;
    $shuffled[$key] = $ids[$key];
}
same_351($shuffled);
same_351([$ids, 'nested' => [$shuffled, $ids]]);

$mixed = [];
foreach ($ids as $id => $n) {
    $mixed[$id] = $n;
    $mixed["k$n"] = $id;
    $mixed[-$id] = [$n];
}
same_351($mixed);

// Repeated wire keys still keep the first position and the last value.
$body = '';
$expect = [];
for ($i = 0; $i < 600; $i++) {
    $key = ($i * 7 % 400) * 16384;
    $zigzag = $key * 2;
    $body .= "\x00";
    while ($zigzag >= 128) { $body .= chr($zigzag & 127 | 128); $zigzag >>= 7; }
    $body .= chr($zigzag) . "\x07\x01\x03" . chr($i % 64 * 2);
    $expect[$key] = [$i % 64];
}
$decoded = phpser_unserialize("\x01\x00\x06\xd8\x04" . $body);
var_dump(count($decoded) === 400, $decoded === $expect);

// A frame cut inside the long chain is rejected.
$blob = phpser_serialize($ids);
var_dump(phpser_unserialize(substr($blob, 0, -100)) === null);
?>
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
