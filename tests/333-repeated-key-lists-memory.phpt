--TEST--
phpser: up to 16 key lists of up to 64 keys get a table to copy at their fourth repeat
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0') die('skip memory accounting requires Zend allocator');
?>
--FILE--
<?php
function vi_333(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr($n & 127 | 128); $n >>= 7; }
    return $s . chr($n);
}
// Runs when the whole payload is decoded, before the decoder drops its own
// tables, so memory use here minus memory use afterwards is what those take.
class Probe_333 {
    public static int $during = 0;
    public function __unserialize(array $data): void { self::$during = memory_get_usage(); }
}
// $lists key lists of $n keys over one set of names, each starting at another
// name, $times times as ASSOC_DICT arrays of nulls, then the probe. The lists
// take turns, or each comes $times times in a row.
function frame_333(int $lists, int $n, int $times, bool $in_row): string {
    $names = 80;
    $s = "\x02" . vi_333($names + 1);
    for ($i = 0; $i < $names; $i++) $s .= "\x05" . sprintf('key%02d', $i);
    $s .= vi_333(9) . 'Probe_333' . "\x07" . vi_333($lists * $times + 1);
    for ($i = 0; $i < $lists * $times; $i++) {
        $list = $in_row ? intdiv($i, $times) : $i % $lists;
        $s .= "\x13" . vi_333($n);
        for ($k = 0; $k < $n; $k++) $s .= vi_333(($list + $k) % $names);
        $s .= str_repeat("\x00", $n);
    }
    return $s . "\x0e" . vi_333($names) . "\x07\x00";
}
function tables_333(string $frame): int {
    if (phpser_unserialize($frame) === null) echo "REJECTED\n";
    $value = phpser_unserialize($frame);
    return Probe_333::$during - memory_get_usage();
}
// What repeats add, in units of what one repeated list adds.
function copied_333(int $lists, int $n, bool $in_row, int $times = 6): int|float {
    $extra = fn(int $lists, int $times) => tables_333(frame_333($lists, $n, $times, $in_row))
        - tables_333(frame_333($lists, $n, 1, $in_row));
    return $extra($lists, $times) === 0 ? 0 : $extra($lists, $times) / $extra(1, 6);
}
foreach ([[1, 64], [5, 64], [15, 64], [16, 64], [17, 64], [16, 63], [16, 65]] as [$lists, $n]) {
    echo "$lists lists of $n keys in turn: ", copied_333($lists, $n, false), " tables\n";
}
foreach ([16, 17, 40] as $lists) {
    echo "$lists lists, six times in a row: ", copied_333($lists, 64, true), " tables\n";
}
foreach ([4, 5] as $times) {
    echo "3 lists, $times times: ", copied_333(3, 64, false, $times), " tables\n";
}

// Nothing stays allocated, after success or a payload cut inside a repeat.
$frame = frame_333(20, 10, 6, true);
$run = function () use ($frame) {
    for ($cut = strlen($frame) - 200; $cut < strlen($frame); $cut++) phpser_unserialize(substr($frame, 0, $cut));
    phpser_unserialize($frame);
    return memory_get_usage();
};
$run();
var_dump($run() === $run());
?>
--EXPECT--
1 lists of 64 keys in turn: 1 tables
5 lists of 64 keys in turn: 5 tables
15 lists of 64 keys in turn: 15 tables
16 lists of 64 keys in turn: 16 tables
17 lists of 64 keys in turn: 0 tables
16 lists of 63 keys in turn: 16 tables
16 lists of 65 keys in turn: 0 tables
16 lists, six times in a row: 16 tables
17 lists, six times in a row: 16 tables
40 lists, six times in a row: 16 tables
3 lists, 4 times: 0 tables
3 lists, 5 times: 3 tables
bool(true)
