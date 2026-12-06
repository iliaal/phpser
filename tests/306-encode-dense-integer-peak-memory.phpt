--TEST--
phpser: dense integer encoding reserves the selected plain or delta payload
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (PHP_DEBUG) die('skip peak measurement requires a non-debug allocator');
if (getenv('USE_ZEND_ALLOC') === '0') die('skip requires the Zend allocator');
$start = memory_get_usage();
$probe = str_repeat('x', 100000);
if (memory_get_usage() - $start < 100000) die('skip request allocations are not tracked');
?>
--FILE--
<?php
$plain = $delta = [];
for ($i = 0; $i < 10000; $i++) {
    $plain[] = $i % 2 === 0 ? -900000 - $i : 900000 + $i;
    $delta[] = 1000000 + ($i >> 1) + ($i % 7);
}
foreach (['plain' => $plain, 'delta' => $delta] as $kind => $values) {
    phpser_serialize($values);
    memory_reset_peak_usage();
    $start = memory_get_usage();
    $bytes = phpser_serialize($values);
    $peak = memory_get_peak_usage() - $start;

    // Bound scratch plus output with headroom for allocator size classes.
    // The old ten-byte reserve alone exceeded four times the delta frame.
    printf("%s %s %s\n", $kind, hash('sha256', $bytes),
        $peak >= strlen($bytes) && $peak < 4 * strlen($bytes)
        && phpser_unserialize($bytes) === $values ? 'OK' : 'FAIL');
}
?>
--EXPECT--
plain 0e1bf8b4873bdfe7a98936f34fa3863efc90d84b7a1e4d8cb323f519a1acf7e1 OK
delta cadc4028466d434b3405b986ac1cff47e6e1b59efc3156b713c91a9cf07dc352 OK
