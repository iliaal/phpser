--TEST--
phpser: table encoding reserves the selected integer column payload
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (PHP_INT_SIZE !== 8 || PHP_DEBUG || getenv('USE_ZEND_ALLOC') === '0') {
    die('skip peak measurement requires a non-debug 64-bit Zend allocator');
}
$start = memory_get_usage();
$probe = str_repeat('x', 100000);
if (memory_get_usage() - $start < 100000) die('skip request allocations are not tracked');
?>
--FILE--
<?php
$rows = [];
for ($i = 0; $i < 16384; ++$i) {
    $rows[] = [
        'id' => 1000000 + $i,
        'account' => 3000000 + ($i >> 1) + ($i % 7),
        'amount' => ($i % 2 === 0 ? -1 : 1) * (900000 + $i),
        'balance' => 2000000 + $i * 2,
        'type' => $i % 7,
        'shard' => $i % 4,
        'valid' => true,
        'region' => 'Canada',
    ];
}
foreach ([3, count($rows)] as $count) {
    $data = array_slice($rows, 0, $count);
    phpser_serialize($data);
    memory_reset_peak_usage();
    $start = memory_get_usage();
    $bytes = phpser_serialize($data);
    $peak = memory_get_peak_usage() - $start;

    // The larger table mixes plain and delta columns. Bound total encoder
    // scratch and output, leaving room for allocator size classes.
    printf("%d %s %s\n", $count, hash('sha256', $bytes),
        phpser_unserialize($bytes) === $data
        && ($count < 4 || $peak < 9 * strlen($bytes)) ? 'OK' : 'FAIL');
}
?>
--EXPECT--
3 c772008f585a33a35f59721324c51dc665f395239830f81864c74432b2e98293 OK
16384 b96539934d64e5f1df7cdbfbc796a7630529b40100d9eca72660a401ab294e25 OK
