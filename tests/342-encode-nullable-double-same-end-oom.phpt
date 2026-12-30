--TEST--
phpser: equal-endpoint nullable double list respects a pending memory-limit error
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
$values = array_fill(0, 1 << 19, 1.125);
for ($i = 1; $i <= 52738; $i++) $values[$i] = null;
gc_mem_caches();
ini_set('memory_limit', (string)(memory_get_usage(true) + 1024 * 1024));
phpser_serialize((object)['a' => $values, 'b' => 42]);
echo "no fatal\n";
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
