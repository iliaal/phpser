--TEST--
phpser: two-ended nullable integer scan preserves odd centers and edge fallbacks
--EXTENSIONS--
phpser
--FILE--
<?php
function vi339(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function expected339(array $list): string {
    $wire = "\x01\x00\x07" . vi339(count($list));
    foreach ($list as $v) {
        $wire .= substr(phpser_serialize($v), 2);
    }
    return $wire;
}
function check339(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}

// Even and odd lengths around thresholds, with maximum-width varints at the
// exact center (lo == hi on odd counts) and at both ends.
foreach ([64, 65, 66, 67, 127, 128, 257, 4096, 4097] as $n) {
    $mid = intdiv($n, 2);
    foreach ([null, 0, -1, PHP_INT_MAX, PHP_INT_MIN] as $centerVal) {
        $a = array_fill(0, $n, PHP_INT_MAX);
        $a[0] = null;
        $a[1] = PHP_INT_MIN;
        $a[$mid] = $centerVal;
        $a[$n - 2] = null;
        $a[$n - 1] = PHP_INT_MAX;
        $wire = phpser_serialize($a);
        check339($wire === expected339($a), "wire mismatch n=$n");
        check339(phpser_unserialize($wire) === $a, "round-trip mismatch n=$n");
    }
}
echo "even and odd centers OK\n";

// Mismatches and references at early, middle, and late positions (inside and
// beyond the last-16 window) must fall back cleanly and preserve exact output.
foreach ([65, 4096, 4097] as $n) {
    $base = [];
    for ($i = 0; $i < $n; $i++) {
        $base[] = ($i % 9 === 0) ? null : ($i + 1);
    }
    $mid = intdiv($n, 2);
    $positions = array_unique(array_filter([
        2, 6, 16, 17, $mid - 1, $mid, $mid + 1,
        $n - 100, $n - 17, $n - 16, $n - 3,
    ], static fn(int $p) => $p > 1 && $p < $n - 2));

    foreach ($positions as $pos) {
        foreach (['NA', 3.5, true, [], (object)['k' => 1]] as $breaker) {
            $v = $base;
            $v[$pos] = $breaker;
            $wire = phpser_serialize($v);
            if (!is_object($breaker)) {
                check339($wire === expected339($v), "breaker wire n=$n pos=$pos");
            }
            check339(serialize(phpser_unserialize($wire)) === serialize($v), "breaker round-trip n=$n pos=$pos");
        }
        $ref = 77;
        $v = $base;
        $v[$pos] = &$ref;
        $v[($pos === 2) ? 3 : 2] = &$ref;
        $out = phpser_unserialize(phpser_serialize($v));
        $out[$pos] = 88;
        check339($out[($pos === 2) ? 3 : 2] === 88 && $ref === 77, "ref alias n=$n pos=$pos");
    }
}
echo "early, middle, and late fallbacks OK\n";
?>
--EXPECT--
even and odd centers OK
early, middle, and late fallbacks OK
