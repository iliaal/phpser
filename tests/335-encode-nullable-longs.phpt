--TEST--
phpser: exact nullable integer list wire, sampled fallback, references and depth
--EXTENSIONS--
phpser
--INI--
phpser.key=nullable-long-test-root-key-0123456789abcdef
--FILE--
<?php
function vi335(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function check335(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
function expected335(array $list): string {
    $wire = "\x01\x00\x07" . vi335(count($list));
    foreach ($list as $v) {
        // The scalar leaf is independent of the packed-list classifier.
        $wire .= substr(phpser_serialize($v), 2);
    }
    return $wire;
}
$secret = 'nullable-long-signing-key-0123456789abcdef';
$items = [0, -1, 1, -64, 63, -65, 64, -8192, 8191, -8193, 8192,
    -1048576, 1048575, -2147483647, 2147483647];
if (PHP_INT_SIZE >= 8) {
    array_push($items, PHP_INT_MIN, PHP_INT_MAX, -4294967296, 4294967296);
}
foreach ([63, 64, 65, 127, 128, 257, 4096] as $n) {
    foreach ([1, 2, 9, 43] as $period) {
        $v = [];
        for ($i = 0; $i < $n; $i++) $v[] = $i % $period === 0 ? null : $items[$i % count($items)];
        $v[$n - 1] = $items[$n % count($items)];
        $same = $v;
        $same[$n - 1] = null;
        $same[1] = -64;
        $hidden = array_fill(0, $n, 1);
        $hidden[3] = null; // No sample sees both types; use the regular mixed writer.
        $small = array_map(static fn($x) => $x === null ? null : ($x % 64), $v);
        $small[1] = -64;
        $small[$n - 1] = 63;
        foreach ([$v, array_reverse($v), $same, $hidden, $small, array_reverse($small)] as $series) {
            $plain = phpser_serialize($series);
            check335($plain === expected335($series), 'exact mixed wire');
            foreach ([$series, ['readings' => [$series]]] as $input) {
                check335(phpser_unserialize(phpser_serialize($input)) === $input, 'plain');
                check335(phpser_unserialize_signed(phpser_serialize_signed($input, $secret), $secret) === $input, 'signed');
                check335(phpser_unserialize_keyed(phpser_serialize_keyed($input, 'nullable-long'), 'nullable-long') === $input, 'keyed');
            }
        }
    }
}
echo "exact wire and signed/keyed round trips OK\n";

$base = array_fill(0, 80, -64);
$base[0] = null;
foreach ([1, 3, 40, 57, 78] as $pos) {
    foreach ([-65, 64, PHP_INT_MIN, PHP_INT_MAX, false, true, 4.5, 'SKU', ['nested' => 4], (object)['id' => 1]] as $other) {
        $v = $base; $v[$pos] = $other;
        foreach ([$v, [$v]] as $input) {
            check335(serialize(phpser_unserialize(phpser_serialize($input))) === serialize($input), 'fallback changed');
        }
    }
}
$scalar = -7;
$refs = $base; $refs[21] = &$scalar; $refs[22] = &$scalar;
$out = phpser_unserialize(phpser_serialize($refs));
$out[21] = 99;
check335($out[22] === 99 && $scalar === -7, 'reference identity');
$sparse = $base; unset($sparse[13]);
check335(phpser_unserialize(phpser_serialize($sparse)) === $sparse, 'sparse keys');
foreach ([array_fill(0, 80, null), array_fill(0, 80, 17)] as $homogeneous) {
    // Ensure the sample does not change the existing typed/null-only tag.
    $wire = phpser_serialize($homogeneous);
    check335(phpser_unserialize($wire) === $homogeneous, 'homogeneous');
    check335(ord($wire[2]) === ($homogeneous[0] === null ? 7 : 23), 'homogeneous wire tag');
}
echo "fallback and references OK\n";

foreach ([510,511] as $levels) {
    $v = $base;
    for ($i = 0; $i < $levels; $i++) $v = ['child' => $v];
    try {
        $out = phpser_unserialize(phpser_serialize($v));
        check335($levels === 510 && $out === $v, 'depth acceptance');
        echo "depth accepted\n";
    } catch (Exception $e) {
        check335($levels === 511 && str_contains($e->getMessage(), 'maximum nesting depth (512) exceeded'), 'depth rejection');
        echo "depth rejected\n";
    }
}
?>
--EXPECT--
exact wire and signed/keyed round trips OK
fallback and references OK
depth accepted
depth rejected
