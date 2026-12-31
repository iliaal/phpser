--TEST--
phpser: a session encode past memory_limit does not store the failure marker
--DESCRIPTION--
The memory_limit fatal reports the failure itself. The marker would make the
next session_start() fail for a session that only ran out of memory once.
--EXTENSIONS--
phpser
session
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0' && getenv('USE_TRACKED_ALLOC') !== '1') die('skip memory_limit requires Zend allocator');
if (@ini_set('session.serialize_handler', 'phpser') === false) {
    die('skip phpser built without session support (HAVE_PHP_SESSION undefined)');
}
?>
--INI--
memory_limit=256M
session.serialize_handler=phpser
session.save_handler=files
session.use_cookies=0
session.use_strict_mode=0
session.cache_limiter=
--FILE--
<?php
session_save_path(sys_get_temp_dir());
session_id('phpseroom350');
register_shutdown_function(function () {
    $stored = (string) @file_get_contents(sys_get_temp_dir() . '/sess_phpseroom350');
    echo "marker stored: ", $stored === 'phpser:session-not-serialized' ? "yes" : "no", "\n";
});
session_start();
$rows = [];
for ($i = 0; $i < 20000; $i++) $rows[] = str_repeat(chr(97 + $i % 26), 1000) . $i;
$_SESSION['rows'] = $rows;
ini_set('memory_limit', (string)(memory_get_usage() + 4 * 1024 * 1024));
session_write_close();
echo "no fatal\n";
?>
--CLEAN--
<?php
@unlink(sys_get_temp_dir() . '/sess_phpseroom350');
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d%Amarker stored: no%A
