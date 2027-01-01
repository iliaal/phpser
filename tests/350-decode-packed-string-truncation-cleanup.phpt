--TEST--
phpser: truncated packed string varints release initialized alternating dictionary references
--EXTENSIONS--
phpser
--FILE--
<?php
function vi(int $v): string {
    $out = '';
    while ($v >= 128) { $out .= chr(($v & 127) | 128); $v >>= 7; }
    return $out . chr($v);
}
function check($ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
$dict = [str_repeat('north', 1024), str_repeat('south', 1024)];
$header = "\x01" . vi(count($dict));
foreach ($dict as $text) $header .= vi(strlen($text)) . $text;

$prefix = str_repeat("\x00\x01", 4);
$packed = "\x0b\x10";
$good = $packed . $prefix . $prefix;
$expected = array_merge(...array_fill(0, 8, $dict));
check(phpser_unserialize($header . $good) === $expected, 'valid alternating control');
check(phpser_unserialize($header . "\x07\x02\x02" . $good) === [true, $expected],
    'valid nested control');

// Each malformed frame contains sixteen bytes for sixteen cells, so the
// initial count check passes. Eight alternating references are initialized
// before an unterminated varint, either immediately or after seven more
// ordinary indices. The packed child is last, so no sibling can finish it.
$cases = [
    $packed . $prefix . str_repeat("\x80", 8),
    $packed . $prefix . str_repeat("\x00", 7) . "\x80",
];
foreach ($cases as $body) {
    check(strlen($body) === strlen($good), 'count gate precondition');
    foreach ([$body, "\x07\x02\x02" . $body] as $wire) {
        $frame = $header . $wire;
        check(@phpser_unserialize($frame) === null, 'warmup rejection');
        $before = memory_get_usage();
        for ($i = 0; $i < 64; $i++) {
            check(@phpser_unserialize($frame) === null, 'truncated varint rejection');
        }
        // An omitted partial-array cleanup count leaks the two dictionary
        // strings (~10 KiB per decode). Allow small allocator/error-state
        // noise, but not accumulating references. ASan also runs the cases
        // with the system allocator, for which PHP usage accounting is zero.
        check(memory_get_usage() - $before < 65536, 'initialized dictionary references leaked');
    }
}
check(phpser_unserialize($header . $good) === $expected, 'subsequent valid decode');
echo "OK\n";
?>
--EXPECT--
OK
