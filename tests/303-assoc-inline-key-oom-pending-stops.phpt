--TEST--
phpser: inline associative keys stop allocating after a pending memory_limit error
--DESCRIPTION--
TAG_ASSOC presizes its table, but inline keys allocate one string per entry.
After PHP queues a soft memory_limit error, scalar values must not let later
key allocations reach the hard limit.
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0' && getenv('USE_TRACKED_ALLOC') !== '1') {
    die('skip memory_limit requires Zend allocator');
}
$v = PHP_VERSION_ID;
if ($v < 80235 || ($v >= 80300 && $v < 80336)
    || ($v >= 80400 && $v < 80427) || ($v >= 80500 && $v < 80512)) {
    die('skip memory_limit errors are not deferred on this PHP release');
}
?>
--INI--
memory_limit=128M
memory_hard_limit_percent=200
--FILE--
<?php
register_shutdown_function(function () {
    echo "shutdown\n";
});
function vi(int $value): string {
    $out = '';
    while ($value >= 128) {
        $out .= chr(($value & 127) | 128);
        $value >>= 7;
    }
    return $out . chr($value);
}
$small = "\x01\x00\x06\x01\x02\x01k\x03\x00";
echo count(phpser_unserialize($small)) === 1 ? "control OK\n" : "control failed\n";
$count = 26000;
$frame = "\x01\x00\x06" . vi($count);
for ($i = 0; $i < $count; $i++) {
    $key = 'k' . str_pad((string) $i, 32, '0', STR_PAD_LEFT);
    $frame .= "\x02" . vi(strlen($key)) . $key . "\x03\x00";
}
unset($key);
gc_mem_caches();
ini_set('memory_limit', (string) (memory_get_usage(true) + 65536));
phpser_unserialize($frame);
echo "no fatal\n";
?>
--EXPECTF--
control OK

Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
