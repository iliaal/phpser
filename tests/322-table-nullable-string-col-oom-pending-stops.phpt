--TEST--
phpser: a nullable string column stops storing single-use strings once a memory_limit error is pending
--DESCRIPTION--
Under deferred memory_limit errors (PHP 8.2.35+, 8.3.36+, 8.4.27+, 8.5.12+) an
allocation past the limit succeeds and queues the error, up to a hard limit that
_exit()s the process. The column's single-use strings are copied into the
payload one by one, so that loop must check PHPSER_HAS_OOM() for the request to
end with the ordinary fatal and run its shutdown functions.
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0' && getenv('USE_TRACKED_ALLOC') !== '1') die('skip memory_limit requires Zend allocator');
?>
--INI--
memory_limit=1G
--FILE--
<?php
register_shutdown_function(function () { echo "shutdown\n"; });
// Seven strings of 6 MB occur once each. The repeated "ab" is what keeps the
// column off the generic path, whose own loop has this check.
$rows = [['z' => null], ['z' => null]];
$big = str_repeat('x', 6 * 1024 * 1024);
for ($i = 0; $i < 7; $i++) {
    $rows[] = ['z' => $big . $i];
}
$rows[] = ['z' => substr('ab#', 0, -1)];
$rows[] = ['z' => substr('ab#', 0, -1)];
unset($big);
gc_mem_caches();
ini_set('memory_limit', (string)(memory_get_usage(true) + 2 * 1024 * 1024));
phpser_serialize($rows);
echo "no fatal\n";
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
