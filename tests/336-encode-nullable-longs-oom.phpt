--TEST--
phpser: nullable integer reserve stops when a memory-limit error is pending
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
$values = array_fill(0, 2097152, 63);
for ($i = 0; $i < count($values); $i += 9) $values[$i] = null;
gc_mem_caches();
ini_set('memory_limit', (string)(memory_get_usage(true) + 1024 * 1024));
phpser_serialize($values);
echo "no fatal\n";
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
