--TEST--
phpser: decoding a list of short inline strings past memory_limit ends with the fatal, not a hard-limit process exit
--DESCRIPTION--
Since PHP 8.2.35, 8.3.36, 8.4.27 and 8.5.12 a memory_limit overrun no longer
bails out of the allocation: the error is queued and the allocation succeeds
up to a hard limit that _exit()s the whole process.

Here a million empty strings take about 32 MB (24 MB on 32-bit) next to a 16 MB
list, while the limit sits 20 MB above current usage.
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0' && getenv('USE_TRACKED_ALLOC') !== '1') die('skip memory_limit requires Zend allocator');
?>
--INI--
memory_limit=256M
--FILE--
<?php
register_shutdown_function(function () { echo "shutdown\n"; });
$s = "\x01\x00\x07\x80\x80\x40" . str_repeat("\x0c\x00", 1 << 20);
gc_mem_caches();
ini_set('memory_limit', (string)(memory_get_usage(true) + 20 * 1024 * 1024));
phpser_unserialize($s);
echo "no fatal\n";
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
