--TEST--
phpser: nullable double lists with matching endpoints preserve wire and fallback types
--EXTENSIONS--
phpser
--INI--
phpser.key=nullable-double-test-root-key-0123456789abcdef
--FILE--
<?php
function vi341(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function check341(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
function expected341(array $values): string {
    $wire = "\x01\x00\x07" . vi341(count($values));
    foreach ($values as $value) {
        $wire .= substr(phpser_serialize($value), 2);
    }
    return $wire;
}
$secret = 'nullable-double-signing-key-0123456789abcdef';
$items = [-0.0, 0.0, INF, -INF, NAN, 1.125, -23.75, PHP_FLOAT_MIN, PHP_FLOAT_MAX];
foreach ([63, 64, 65, 127, 128, 257, 4096, 4097] as $n) {
    $sample = [0, 1, intdiv($n, 2), $n - 2, $n - 1];
    for ($mask = 0; $mask < 32; $mask++) {
        $v = [];
        for ($i = 0; $i < $n; $i++) $v[] = $i % 7 === 0 ? null : $items[$i % count($items)];
        foreach ($sample as $bit => $pos) $v[$pos] = ($mask & (1 << $bit)) ? null : $items[$bit];
        $wire = phpser_serialize($v);
        check341($wire === expected341($v), "wire n=$n mask=$mask");
        foreach ([$v, ['sensor' => $v]] as $input) {
            check341(serialize(phpser_unserialize(phpser_serialize($input))) === serialize($input), 'plain');
            check341(serialize(phpser_unserialize_signed(phpser_serialize_signed($input, $secret), $secret)) === serialize($input), 'signed');
            check341(serialize(phpser_unserialize_keyed(phpser_serialize_keyed($input, 'temperature'), 'temperature')) === serialize($input), 'keyed');
        }
    }
}
// An odd center double crosses a 4 KiB reserve boundary if its eight
// payload bytes are omitted from the length calculation.
$v = array_fill(0, 457, 1.125);
$v[1] = $v[455] = null;
check341(phpser_serialize($v) === expected341($v), 'odd center reserve boundary');
echo "samples and exact mixed wire OK\n";

foreach ([64, 65, 4096, 4097] as $n) {
    $base = array_fill(0, $n, -0.0);
    $base[1] = null;
    $base[$n - 2] = null;
    foreach (array_unique([0, 1, 2, 3, intdiv($n, 2), $n - 17, $n - 3, $n - 2, $n - 1]) as $pos) {
        foreach ([17, true, 'NA', [], (object)['sensor' => 7]] as $other) {
            $v = $base; $v[$pos] = $other;
            check341(serialize(phpser_unserialize(phpser_serialize($v))) === serialize($v), "fallback $n/$pos");
            if (!is_object($other)) check341(phpser_serialize($v) === expected341($v), "fallback wire $n/$pos");
        }
        $r = 13.25;
        $v = $base; $v[$pos] = &$r;
        $other = ($pos === 2 ? 3 : 2);
        $v[$other] = &$r;
        $out = phpser_unserialize(phpser_serialize($v));
        $out[$pos] = 7.75;
        check341($out[$other] === 7.75 && $r === 13.25, 'reference identity');
    }
    $v = $base; unset($v[3]);
    check341(phpser_unserialize(phpser_serialize($v)) === $v, 'sparse keys');
    $v = array_fill(0, $n, 1.125);
    check341(phpser_serialize($v) === "\x01\x00\x09" . vi341($n) . str_repeat(pack('e', 1.125), $n), 'typed double wire');
    $v = array_fill(0, $n, null);
    check341(phpser_serialize($v) === expected341($v), 'all-null wire');
}
echo "fallback, references and homogeneous wire OK\n";
?>
--EXPECT--
samples and exact mixed wire OK
fallback, references and homogeneous wire OK
