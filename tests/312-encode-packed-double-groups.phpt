--TEST--
phpser: grouped packed-double detection preserves the wire and mixed lanes
--EXTENSIONS--
phpser
--FILE--
<?php
$samples = [-0.0, 0.0, 1.5, -2.75, INF, -INF, 0.125, -47.5, 8.25, 7.0];
$wireHash = hash_init('sha256');

foreach ([1, 4, 5, 6, 8, 9, 10] as $length) {
    $v = array_slice($samples, 0, $length);
    $b = phpser_serialize($v);
    hash_update($wireHash, $b);
    $got = phpser_unserialize($b);
    var_dump($got === $v && pack('e*', ...$got) === pack('e*', ...$v));
}

// An integer in each grouped lane and the scalar tail must keep its own type.
for ($lane = 1; $lane < count($samples); $lane++) {
    $v = $samples;
    $v[$lane] = 17;
    $nested = ['readings' => $v, 'offset' => 4];
    $b = phpser_serialize($nested);
    hash_update($wireHash, $b);
    var_dump(phpser_unserialize($b) === $nested);
}
echo hash_final($wireHash), "\n";

$nullableWireHash = hash_init('sha256');
foreach ([63, 64, 65, 257] as $length) {
    $v = [];
    for ($i = 0; $i < $length - 1; $i++) {
        $v[] = $i % 4 === 0 ? null : $samples[$i % count($samples)];
    }
    $v[] = -0.0;
    foreach ([$v, array_reverse($v)] as $series) {
        $lateMixed = $series;
        $lateMixed[$length - 2] = 17;
        foreach ([$series, ['sensor' => $series], $lateMixed] as $input) {
            $wire = phpser_serialize($input);
            hash_update($nullableWireHash, $wire);
            if (serialize(phpser_unserialize($wire)) !== serialize($input)) {
                throw new RuntimeException('Nullable double lane or fallback changed');
            }
        }
    }
}
echo hash_final($nullableWireHash), "\n";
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
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
12628f2144711ef087aaed2086bd3623056be7db52caade21b26f2b5778a1232
cc69031c2d4cad71c0cebc5bf4b2d61723c4e6a441452fef42ae2434f037aaa5
