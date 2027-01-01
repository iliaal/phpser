--TEST--
phpser: alternating dictionary-index lists preserve values, references and varint boundaries
--EXTENSIONS--
phpser
--INI--
phpser.key=alternating-dict-test-key-0123456789abcdef
--FILE--
<?php
function vi(int $v): string {
    $out = '';
    while ($v >= 128) { $out .= chr(($v & 127) | 128); $v >>= 7; }
    return $out . chr($v);
}
function dict_header_alt(array $dict): string {
    $out = "\x01" . vi(count($dict));
    foreach ($dict as $s) $out .= vi(strlen($s)) . $s;
    return $out;
}
function packed(int $n, string $bytes): string {
    return "\x0b" . vi($n) . $bytes;
}
function check($ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
$dict = ['', 'x', str_repeat('warehouse north / ', 9), str_repeat('warehouse south / ', 9)];
for ($i = count($dict); $i < 257; $i++) $dict[] = "status-$i";
foreach ([2, 4, 127, 128, 129, 257] as $size) {
    $d = array_slice($dict, 0, $size);
    $h = dict_header_alt($d);
    $pairs = [[0, 1], [1, 0], [min(2, $size - 1), min(3, $size - 1)], [0, $size - 1], [$size - 1, 0]];
    foreach ([7, 8, 9, 15, 16, 17, 63, 64, 65] as $n) {
        foreach ($pairs as [$a, $b]) {
            $seq = [];
            for ($i = 0; $i < $n; $i++) $seq[] = $i % 2 ? $b : $a;
            foreach ([$seq, array_merge(array_fill(0, 8, $a), $seq)] as $indices) {
                $bytes = implode('', array_map('vi', $indices));
                $expected = array_map(fn($x) => $d[$x], $indices);
                $wire = $h . "\x07\x02" . packed(count($indices), $bytes) . "\x02";
                $decoded = phpser_unserialize($wire);
                check($decoded === [$expected, true], "nested size=$size n=$n a=$a b=$b");
                $decoded[0][0] .= '!';
                $expected[0] .= '!';
                check($decoded[0] === $expected, 'independent string writes');
            }
        }
    }
    // Every mismatching byte in the octet must make the general decoder run.
    for ($i = 0; $i < 8; $i++) {
        $indices = array_merge([0, 1, 0, 1, 0, 1, 0, 1], [0, 1, 0, 1, 0, 1, 0, 1]);
        $indices[$i] ^= 1;
        check(phpser_unserialize($h . packed(16, implode('', array_map('vi', $indices))))
            === array_map(fn($x) => $d[$x], $indices), "mismatch $i");
    }
    // A malformed alternating group after eight initialized refs must reject.
    foreach ([[0, $size], [$size, 0]] as [$a, $b]) {
        $good = str_repeat("\x00\x01", 4);
        $bad = str_repeat(vi($a) . vi($b), 4);
        check(@phpser_unserialize($h . packed(16, $good . $bad)) === null, 'invalid alternating index');
        check(@phpser_unserialize($h . packed(16, $good . substr($bad, 0, 3))) === null, 'shorter than declared count');
        check(@phpser_unserialize($h . "\x07\x02" . packed(16, $good . $bad) . "\x02") === null,
            'invalid nested alternating index');
    }
}
// A seven-cell child is followed by a scalar with the eighth byte of
// the alternating pattern. The child may not consume its sibling.
$h = dict_header_alt($dict);
$seven = "\x03\x02\x03\x02\x03\x02\x03";
check(phpser_unserialize($h . "\x07\x02" . packed(7, $seven) . "\x02")
    === [[$dict[3], $dict[2], $dict[3], $dict[2], $dict[3], $dict[2], $dict[3]], true],
    'seven values must not consume the sibling tag');
check(phpser_unserialize(dict_header_alt(["same", "same"]) . packed(16, str_repeat("\x00\x01", 8))) === array_fill(0, 16, 'same'),
    'equal dictionary entries at distinct indices');

// The high bit belongs to a varint, not a dictionary index in a byte batch.
$h = dict_header_alt($dict);
$wire = str_repeat("\x80\x01", 4) . str_repeat("\x01", 4);
check(phpser_unserialize($h . packed(8, $wire)) === array_merge(array_fill(0, 4, $dict[128]), array_fill(0, 4, $dict[1])),
    'first byte is a continuation');
$wire = str_repeat("\x01\x80", 4) . str_repeat("\x01", 4);
check(phpser_unserialize($h . packed(8, $wire)) === array_merge([$dict[1]], array_fill(0, 4, $dict[128]), array_fill(0, 3, $dict[1])),
    'second byte is a continuation');

// Both dictionary entries have eight live result references, including after
// the decoder releases the dictionary. Check both counts and independent COW.
$decoded = phpser_unserialize($h . packed(16, str_repeat("\x02\x03", 8)));
foreach ([0, 1] as $i) {
    ob_start(); debug_zval_dump($decoded[$i]); $dump = ob_get_clean();
    check(preg_match('/refcount\((\d+)\)/', $dump, $m) && (int)$m[1] === 9, 'eight live references');
}
$decoded[0][0] = 'Z';
unset($decoded[1], $decoded[2]);
check($decoded[3] === $dict[3] && $decoded[4] === $dict[2], 'surviving references');
$list = array_merge(...array_fill(0, 64, [$dict[2], $dict[3]]));
$row = ['id' => 32, 'statuses' => $list];
$key = str_repeat('k', 32);
check(phpser_unserialize(phpser_serialize($row)) === $row, 'nested actual round trip');
check(phpser_unserialize_signed(phpser_serialize_signed($row, $key), $key) === $row, 'signed round trip');
check(phpser_unserialize_keyed(phpser_serialize_keyed($row, 'alternate'), 'alternate') === $row, 'keyed round trip');
echo "OK\n";
?>
--EXPECT--
OK
