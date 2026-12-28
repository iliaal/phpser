--TEST--
phpser: nullable double lists preserve values, mixed tails and truncation checks
--EXTENSIONS--
phpser
--FILE--
<?php
function vi332(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function body332(array $tags): string {
    return "\x07" . vi332(count($tags)) . implode('', $tags);
}
function check332(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected decoded value');
}
$header = "\x01\x01\x04dict";
$numbers = [0.0, -0.0, 1.25, -2.5, INF, -INF, NAN];
foreach ([0, 1, 2, 63, 64, 65, 127, 128, 257] as $n) {
    foreach ([1, 2, 10, 1000] as $period) {
        $tags = $values = [];
        for ($i = 0; $i < $n; $i++) {
            $v = $i % $period === 0 ? null : $numbers[$i % count($numbers)];
            $values[] = $v;
            $tags[] = $v === null ? "\x00" : "\x04" . pack('e', $v);
        }
        $wire = $header . "\x07\x02" . body332($tags) . "\x05\x00";
        $r = phpser_unserialize($wire);
        check332(serialize($r) === serialize([$values, 'dict']));
        foreach ($values as $i => $v) {
            if (is_float($v)) check332(pack('e', $r[0][$i]) === pack('e', $v));
        }
    }
}
echo "boundaries and float bits: OK\n";

$tags = array_fill(0, 73, "\x04" . pack('e', 1.25));
$values = array_fill(0, 73, 1.25);
foreach ([0, 1, 7, 8, 31, 62, 63, 64, 72] as $i) {
    foreach ([["\x01", false], ["\x02", true], ["\x03\x0e", 7],
              ["\x05\x00", 'dict'], ["\x0c\x03xyz", 'xyz'],
              ["\x07\x02\x00\x02", [null, true]]] as [$tag, $value]) {
        $mixed = $tags;
        $mixed[$i] = $tag;
        $expected = $values;
        $expected[$i] = $value;
        check332(phpser_unserialize($header . body332($mixed)) === $expected);
    }
    foreach (["\xff", "\x05\x01"] as $bad) {
        $mixed = $tags;
        $mixed[$i] = $bad;
        check332(phpser_unserialize($header . body332($mixed)) === null);
    }
}
echo "mixed tails and invalid tags: OK\n";

// The prefix must leave reference IDs and the enclosing list's cursor intact.
$ref = 4.5;
$v = array_fill(0, 70, 1.25);
$v[68] = &$ref;
$v[69] = &$ref;
$r = phpser_unserialize(phpser_serialize([$v, 'tail']));
$r[0][68] = 9.5;
check332($r[0][69] === 9.5 && $r[1] === 'tail');
echo "reference tail: OK\n";

foreach ([64, 65, 73, 128] as $n) {
    $tags = array_fill(0, $n, "\x04" . pack('e', 1.25));
    $wire = $header . body332($tags);
    for ($end = 0; $end < strlen($wire); $end++) {
        check332(phpser_unserialize(substr($wire, 0, $end)) === null);
    }
    // Enough bytes satisfy the initial element-count check, but a later
    // nested value must still be cleaned up when its string is incomplete.
    $tags[$n - 1] = "\x07\x02\x0c\x01x\x0c\x04ab";
    check332(phpser_unserialize($header . body332($tags)) === null);
}
echo "truncation and partial cleanup: OK\n";
?>
--EXPECT--
boundaries and float bits: OK
mixed tails and invalid tags: OK
reference tail: OK
truncation and partial cleanup: OK
