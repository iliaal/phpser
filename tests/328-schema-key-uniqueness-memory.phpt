--TEST--
phpser: checking up to 64 schema keys for duplicates allocates nothing
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0') die('skip memory accounting requires Zend allocator');
?>
--FILE--
<?php
// A TAG_ASSOC_DICT frame of $n keys whose last key is dictionary entry $last.
function frame_328(int $n, int $last): string {
    $dict = '';
    for ($i = 0; $i < $n; $i++) $dict .= "\x05" . sprintf('key%02d', $i);
    return "\x02" . chr($n) . $dict . "\x13" . chr($n)
        . implode('', array_map('chr', range(0, $n - 2))) . chr($last) . str_repeat("\x00", $n);
}

function peak_328(string $frame): int {
    memory_reset_peak_usage();
    $before = memory_get_usage();
    if (phpser_unserialize($frame) !== null) echo "ACCEPTED\n";
    return memory_get_peak_usage() - $before;
}

foreach ([2, 32, 33, 64, 65] as $n) {
    // Entry $n is out of range, which ends the decode before the check. The
    // duplicate ends it in the check, before the array is allocated.
    [$unchecked, $duplicate] = [frame_328($n, $n), frame_328($n, 0)];
    peak_328($unchecked);
    echo "$n keys: ", peak_328($duplicate) === peak_328($unchecked) ? 'nothing' : 'a table', "\n";
}
?>
--EXPECT--
2 keys: nothing
32 keys: nothing
33 keys: nothing
64 keys: nothing
65 keys: a table
