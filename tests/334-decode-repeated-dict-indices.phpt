--TEST--
phpser: grouped dictionary-index lists keep values, reference counts and error boundaries
--EXTENSIONS--
phpser
--INI--
phpser.key=grouped-dict-test-key-0123456789abcdef
--FILE--
<?php
function vi(int $v): string {
    $out = '';
    while ($v >= 128) {
        $out .= chr(($v & 127) | 128);
        $v >>= 7;
    }
    return $out . chr($v);
}
function dictHeader(array $dict): string {
    $out = "\x01" . vi(count($dict));
    foreach ($dict as $s) $out .= vi(strlen($s)) . $s;
    return $out;
}
function packedWire(int $n, string $bytes): string {
    return "\x0b" . vi($n) . $bytes;
}
function check($cond, string $why): void {
    if (!$cond) throw new RuntimeException($why);
}
$dict = ['a', '', 'status-ready-' . str_repeat('x', 150), 'status-held', 'status-delivered'];
for ($i = count($dict); $i < 257; $i++) $dict[] = "status-$i";
$valid = 0; $invalid = 0;
foreach ([1, 2, 5, 127, 128, 129, 257] as $size) {
    $d = array_slice($dict, 0, $size);
    $h = dictHeader($d);
    foreach ([0, 1, 7, 8, 9, 15, 16, 17, 63, 64, 65] as $n) {
        foreach (array_unique([0, min(1, $size-1), min(2, $size-1), min(127, $size-1), $size-1]) as $idx) {
            $seq = array_fill(0, $n, $idx);
            if ($n >= 9 && $size > 1) $seq[$n - 1] = ($idx + 1) % $size;
            $body = implode('', array_map('vi', $seq));
            $expected = array_map(fn($x) => $d[$x], $seq);
            $value = phpser_unserialize($h . "\x07\x02" . packedWire($n, $body) . "\x02");
            check($value === [$expected, true], "grouped nested size=$size n=$n idx=$idx");
            if ($n > 1) {
                $value[0][0] .= '!';
                check($value[0][1] === $expected[1], 'string aliases were not independent');
            }
            $valid++;
        }
    }
    // Check every possible mismatching position in a complete octet.
    if ($size > 1) {
        for ($i = 0; $i < 8; $i++) {
            $seq = array_fill(0, 16, 0);
            $seq[$i] = $size - 1;
            $bytes = implode('', array_map('vi', $seq));
            check(phpser_unserialize($h . packedWire(16, $bytes)) === array_map(fn($x) => $d[$x], $seq), 'nonuniform octet');
            $valid++;
        }
    }
    // A malformed group after a fully initialized string group must fail and
    // release its already acquired references. Test both one- and two-byte bad indices.
    $good = str_repeat("\x00", 8);
    $bad = str_repeat(vi($size), 8);
    check(@phpser_unserialize($h . packedWire(16, $good.$bad)) === null, 'out-of-range index');
    $invalid++;
    check(@phpser_unserialize($h . "\x07\x02" . packedWire(16, $good.$bad) . "\x02") === null, 'nested out-of-range index');
    $invalid++;
    check(@phpser_unserialize($h . packedWire(16, $good.substr($bad, 0, 3))) === null, 'truncated group');
    $invalid++;
    check(@phpser_unserialize($h . "\x07\x02" . packedWire(16, $good.substr($bad, 0, 3))) === null, 'nested truncated group');
    $invalid++;
}
check(@phpser_unserialize(dictHeader([]) . packedWire(8, str_repeat("\x00",8))) === null, 'empty dictionary');
$invalid++;
$h = dictHeader($dict);
// Valid noncanonical varint: eight continuation bytes, then terminal zero.
$body = str_repeat("\x80", 8)."\x00".str_repeat("\x01", 7);
check(phpser_unserialize($h . packedWire(8,$body)) === array_merge([$dict[0]],array_fill(0,7,$dict[1])), 'overlong index must use varint');
$valid++;
// Compare actual string refcounts after the dictionary has been released.
$long = $dict[2];
$wire = $h . packedWire(16, str_repeat("\x02", 16));
$decoded = phpser_unserialize($wire);
ob_start();
debug_zval_dump($decoded[0]);
$dump = ob_get_clean();
check(preg_match('/refcount\((\d+)\)/', $dump, $m) && (int)$m[1] === 17, '16 result refs plus dump temporary');
unset($decoded[0], $decoded[1]);
check($decoded[2] === $long, 'surviving refs');
// Ordinary signed/keyed APIs share the packed-list decoder, including lists
// nested in a table cell; direct typed string columns retain their own path.
$list = array_fill(0, 64, $long);
$rows = [];
for ($i = 0; $i < 8; $i++) $rows[] = ['id' => $i, 'tags' => $list, 'status' => $d[2]];
$secret = str_repeat('k', 32);
check(phpser_unserialize(phpser_serialize($rows)) === $rows, 'nested list round trip');
check(phpser_unserialize_signed(phpser_serialize_signed($rows,$secret),$secret) === $rows, 'signed round trip');
check(phpser_unserialize_keyed(phpser_serialize_keyed($rows,'grouped'),'grouped') === $rows, 'keyed round trip');
echo "valid=$valid invalid=$invalid refs=ok roundtrips=ok\n";
?>
--EXPECT--
valid=324 invalid=29 refs=ok roundtrips=ok
