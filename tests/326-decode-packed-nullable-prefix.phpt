--TEST--
phpser: packed mixed null/boolean groups preserve scalar, nested and malformed fallback behavior
--EXTENSIONS--
phpser
--INI--
phpser.key=nullable-prefix-root-key-0123456789abcdef
--FILE--
<?php
function vi326(int $n): string {
    $v = '';
    while ($n >= 128) { $v .= chr(($n & 127) | 128); $n >>= 7; }
    return $v . chr($n);
}
function body326(array $tags): string {
    return "\x07" . vi326(count($tags)) . implode('', $tags);
}
function frame326(string $body, bool $nested = false): string {
    return "\x01\x00" . ($nested ? "\x07\x02\x02" : '') . $body;
}
function check326(mixed $actual, mixed $expected, string $label): void {
    if ($actual !== $expected) throw new RuntimeException($label);
}
$key = 'nullable-prefix-test-key-0123456789abcdef';
$cases = 0;
foreach ([0, 1, 7, 8, 63, 64, 65, 71, 72, 73, 127, 128, 129, 257] as $n) {
    foreach ([0, 1, 2, 3] as $shape) {
        $values = $tags = [];
        for ($i = 0; $i < $n; $i++) {
            $tag = $shape === 3 ? $i % 3 : $shape;
            $tags[] = chr($tag);
            $values[] = [null, false, true][$tag];
        }
        $body = body326($tags);
        foreach ([false, true] as $nested) {
            $expected = $nested ? [true, $values] : $values;
            check326(phpser_unserialize(frame326($body, $nested)), $expected, 'direct boundary');
            check326(phpser_unserialize(phpser_serialize($expected)), $expected, 'plain round trip');
            check326(phpser_unserialize_signed(phpser_serialize_signed($expected, $key), $key), $expected, 'signed round trip');
            check326(phpser_unserialize_keyed(phpser_serialize_keyed($expected, 'nullable-prefix'), 'nullable-prefix'), $expected, 'keyed round trip');
            $cases++;
        }
    }
}
// Every lane in the first and second group and edges of the scalar tail.
// TAG_LONG has bits 0 and 1 set; TAG_DOUBLE and the others have higher bits.
$tags = array_fill(0, 73, "\x00");
$values = array_fill(0, 73, null);
foreach ([...range(0, 15), 63, 64, 65, 71, 72] as $i) {
    foreach ([
        ["\x03\x0e", 7],
        ["\x04" . pack('e', 1.25), 1.25],
        ["\x0c\x01x", 'x'],
        ["\x07\x02\x01\x02", [false, true]],
    ] as [$wire, $value]) {
        $data = $tags;
        $data[$i] = $wire;
        $expected = $values;
        $expected[$i] = $value;
        foreach ([false, true] as $nested) {
            check326(phpser_unserialize(frame326(body326($data), $nested)), $nested ? [true, $expected] : $expected, "fallback $i");
            $cases++;
        }
    }
}
// A short tail of an inner list must not consume even valid one-byte tags
// belonging to the following values in its parent.
foreach (range(65, 71) as $n) {
    $inner = array_fill(0, $n, true);
    $following = [null, true, false, null, true, false, null, true, false];
    $body = body326(array_fill(0, $n, "\x02"));
    $wire = "\x01\x00\x07\x0a" . $body . "\x00\x02\x01\x00\x02\x01\x00\x02\x01";
    check326(phpser_unserialize($wire), [$inner, ...$following], 'inner scalar tail');
    $cases++;
}
// Unknown tags, malformed dictionary index, missing varint and incomplete
// double after a successful prefix must still abort and clean up.
foreach ([...range(0, 15), 63, 64, 65, 71, 72] as $i) {
    foreach (["\xff", "\x05\x00"] as $badTag) {
        $data = $tags;
        $data[$i] = $badTag;
        foreach ([false, true] as $nested) {
            check326(@phpser_unserialize(frame326(body326($data), $nested)), null, "invalid tag $i");
            $cases++;
        }
    }
}
foreach ([64, 65, 71, 72, 73] as $n) {
    foreach (["\x03\x80", "\x04\x00", "\x0c\x04x", "\x07\x02\x00"] as $badEnd) {
        $body = "\x07" . vi326($n) . str_repeat("\x02", $n - 1) . $badEnd;
        foreach ([false, true] as $nested) {
            check326(@phpser_unserialize(frame326($body, $nested)), null, 'truncated fallback');
            $cases++;
        }
    }
}
echo "$cases cases matched\n";
?>
--EXPECT--
411 cases matched
