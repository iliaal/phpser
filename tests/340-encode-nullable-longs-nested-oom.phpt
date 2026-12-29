--TEST--
phpser: stop after a nullable integer list exhausts memory while encoding object properties
--DESCRIPTION--
A deferred Zend memory_limit error can leave the requested allocation usable.
If the nullable-long writer continues after this error, the next property can
force a second buffer growth past the hard limit before the request shuts down.
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (PHP_INT_SIZE < 8) die('skip fixture requires 64-bit integer varints');
if (getenv('USE_ZEND_ALLOC') === '0' && getenv('USE_TRACKED_ALLOC') !== '1') die('skip memory_limit requires Zend allocator');
?>
--INI--
memory_limit=256M
--FILE--
<?php
register_shutdown_function(function () { echo "shutdown\n"; });
$values = array_fill(0, 1 << 19, PHP_INT_MAX);
// 11 bytes per integer, one per null. Leave only a few bytes of slack
// in the 4 KiB-aligned body buffer after the object and list prefixes.
for ($i = 0; $i < 52840; $i++) $values[$i] = null;
gc_mem_caches();
ini_set('memory_limit', (string)(memory_get_usage(true) + 1024 * 1024));
// The second property forces another reserve if the list's OOM guard is lost.
phpser_serialize((object)['a' => $values, 'b' => 42]);
echo "no fatal\n";
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
