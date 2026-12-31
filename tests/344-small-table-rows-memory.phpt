--TEST--
phpser: tables of up to 64 rows get a row to copy at the fourth repeat of their key list, as single arrays do
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0') die('skip memory accounting requires Zend allocator');
?>
--FILE--
<?php
function vi_344(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr($n & 127 | 128); $n >>= 7; }
    return $s . chr($n);
}
// Runs when the whole payload is decoded, before the decoder drops its own
// tables, so memory use here minus memory use afterwards is what those take.
class Probe_344 {
    public static int $during = 0;
    public function __unserialize(array $data): void { self::$during = memory_get_usage(); }
}
// One key list of $n keys, once per letter in $kinds: a TABLE of $rows rows (t) or
// an ASSOC_DICT array (a), all of nulls, then the probe.
function kept_344(int $n, string $kinds, int $rows = 2): int {
    $s = "\x02" . vi_344($n + 1);
    $keys = '';
    for ($i = 0; $i < $n; $i++) {
        $s .= "\x05" . sprintf('key%02d', $i);
        $keys .= vi_344($i);
    }
    $s .= "\x09Probe_344\x07" . vi_344(strlen($kinds) + 1);
    foreach (str_split($kinds) as $kind) {
        $s .= $kind === 'a'
            ? "\x13" . vi_344($n) . $keys . str_repeat("\x00", $n)
            : "\x15" . vi_344($rows) . vi_344($n) . $keys . str_repeat("\x07" . str_repeat("\x00", $rows), $n);
    }
    $s .= "\x0e" . vi_344($n) . "\x07\x00";
    if (phpser_unserialize($s) === null) echo "REJECTED\n";
    $value = phpser_unserialize($s);
    return Probe_344::$during - memory_get_usage();
}
// What the decoder keeps, in units of the row that five single arrays leave.
function rows_344(int $n, string $kinds, int $rows = 2): int|float {
    $none = kept_344($n, 'a');
    $kept = kept_344($n, $kinds, $rows) - $none;
    return $kept === 0 ? 0 : $kept / (kept_344(min($n, 64), 'aaaaa') - kept_344(min($n, 64), 'a'));
}
foreach ([[64, 'tttt'], [64, 'ttttt'], [64, 'tttttttt'], [64, 'tatat'], [64, 'aattt'], [65, 'tttttttt']] as [$n, $kinds]) {
    echo "$n keys, $kinds: ", rows_344($n, $kinds), "\n";
}
foreach ([1, 64, 65] as $rows) echo "$rows rows: ", rows_344(64, 'ttttt', $rows), "\n";
?>
--EXPECT--
64 keys, tttt: 0
64 keys, ttttt: 1
64 keys, tttttttt: 1
64 keys, tatat: 1
64 keys, aattt: 1
65 keys, tttttttt: 0
1 rows: 1
64 rows: 1
65 rows: 0
