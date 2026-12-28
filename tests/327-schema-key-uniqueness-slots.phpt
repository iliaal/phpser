--TEST--
phpser: schema key lists around 64 keys reject duplicates and keep the collision and comparison limits
--EXTENSIONS--
phpser
--FILE--
<?php
function vi_327(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}

// Decodes a list of $arrays TAG_ASSOC_DICT arrays with NULL values over the
// dictionary $dict, or for 'rowset' TAG_ROWSETs of one such row. The first has
// the keys $idx, each later one the same keys in another order, so that 32 or
// more keys never repeat one of the key lists that the decoder remembers. Three
// keys have six orders, which it does. For 'same' all keep the first order.
function decodes_327(array $dict, array $idx, int $arrays = 1, string $mode = 'turn'): bool {
    $s = "\x02" . vi_327(count($dict));
    foreach ($dict as $key) $s .= vi_327(strlen($key)) . $key;
    $s .= "\x07" . vi_327($arrays);
    $want = [];
    for ($a = 0; $a < $arrays; $a++) {
        $s .= ($mode === 'rowset' ? "\x14\x01" : "\x13") . vi_327(count($idx)) . implode('', array_map('vi_327', $idx))
            . str_repeat("\x00", count($idx));
        $row = array_fill_keys(array_map(fn($i) => $dict[$i], $idx), null);
        $want[] = $mode === 'rowset' ? [$row] : $row;
        if ($mode === 'same') continue;
        $idx[] = array_shift($idx);
        if ($a % 3 === 2) [$idx[0], $idx[1]] = [$idx[1], $idx[0]];
    }
    $got = phpser_unserialize($s);
    if ($got === null) return false;
    if ($got !== $want) echo "WRONG VALUE\n";
    return true;
}

// Strings of one length that all have the same hash. Its low byte is 250, so
// that slots taken in turn from there pass the end of a table of 256.
function colliding_327(int $count, int $length): array {
    $keys = [];
    for ($i = 0; $i < $count; $i++) {
        $key = '';
        for ($bit = 0; $bit < 7; $bit++) $key .= $i >> $bit & 1 ? 'Ez' : 'FY';
        $key = str_pad($key, $length - 1, 'p');
        $hash = 5381;
        for ($c = 0; $c < $length - 1; $c++) $hash = $hash * 33 + ord($key[$c]) & 0xff;
        $keys[] = $key . chr(250 - $hash * 33 & 0xff);
    }
    return $keys;
}

echo "every pair of positions:\n";
foreach ([2, 3, 8, 32, 33, 63, 64, 65] as $n) {
    foreach (['short' => array_map(fn($i) => "key$i", range(1, $n)),
              'colliding' => colliding_327(min($n, 64), 15)] as $name => $keys) {
        $count = count($keys);
        $missed = 0;
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                // The same dictionary entry twice, then an equal copy of it.
                $idx = range(0, $count - 1);
                $idx[$j] = $i;
                $missed += decodes_327($keys, $idx);
                $copy = $keys;
                $copy[$j] = $keys[$i];
                $missed += decodes_327($copy, range(0, $count - 1));
            }
        }
        echo "$count $name: ", decodes_327($keys, range(0, $count - 1)) ? 'accepted' : 'REJECTED',
            ", $missed duplicates missed\n";
    }
}

echo "keys with one hash:\n";
foreach ([63, 64, 65] as $n) {
    echo "$n: ", decodes_327(colliding_327($n, 15), range(0, $n - 1)) ? 'accepted' : 'rejected', "\n";
}

// Equal hashes cost their length from 65 bytes on; every array is charged.
echo "comparison budget:\n";
foreach ([[3, 10000], [3, 10000, 'rowset'], [3, 10000, 'same'], [32, 65, 'same'], [32, 65], [33, 65], [64, 64], [64, 65]] as $case) {
    [$n, $length, $mode] = $case + [2 => 'turn'];
    $keys = colliding_327($n, $length);
    $arrays = 1;
    while ($arrays < 80 && decodes_327($keys, range(0, $n - 1), $arrays, $mode)) $arrays++;
    echo "$n keys of $length bytes", ", $mode: ", $arrays < 80 ? "rejected from $arrays arrays on" : 'accepted', "\n";
}
?>
--EXPECT--
every pair of positions:
2 short: accepted, 0 duplicates missed
2 colliding: accepted, 0 duplicates missed
3 short: accepted, 0 duplicates missed
3 colliding: accepted, 0 duplicates missed
8 short: accepted, 0 duplicates missed
8 colliding: accepted, 0 duplicates missed
32 short: accepted, 0 duplicates missed
32 colliding: accepted, 0 duplicates missed
33 short: accepted, 0 duplicates missed
33 colliding: accepted, 0 duplicates missed
63 short: accepted, 0 duplicates missed
63 colliding: accepted, 0 duplicates missed
64 short: accepted, 0 duplicates missed
64 colliding: accepted, 0 duplicates missed
65 short: accepted, 0 duplicates missed
64 colliding: accepted, 0 duplicates missed
keys with one hash:
63: accepted
64: accepted
65: rejected
comparison budget:
3 keys of 10000 bytes, turn: rejected from 68 arrays on
3 keys of 10000 bytes, rowset: rejected from 68 arrays on
3 keys of 10000 bytes, same: rejected from 68 arrays on
32 keys of 65 bytes, same: rejected from 8 arrays on
32 keys of 65 bytes, turn: rejected from 8 arrays on
33 keys of 65 bytes, turn: rejected from 7 arrays on
64 keys of 64 bytes, turn: accepted
64 keys of 65 bytes, turn: rejected from 3 arrays on
