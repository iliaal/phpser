--TEST--
phpser: a throwing lazy-object initializer persists nothing to the session store
--DESCRIPTION--
The encoder converts a pending exception from zend_get_properties_for into
e->failed. tests/099 cannot observe it: on the userland path the pending
exception wins over the return value either way. Without the guard, the
session handler would hand session.c a complete frame with the lazy object
encoded as an empty object, and session.c would write it.
--EXTENSIONS--
phpser
session
--SKIPIF--
<?php
if (PHP_VERSION_ID < 80400) die("skip lazy objects (newLazyGhost) require PHP 8.4+");
if (@ini_set('session.serialize_handler', 'phpser') === false) {
    die('skip phpser built without session support (HAVE_PHP_SESSION undefined)');
}
?>
--INI--
session.serialize_handler=phpser
session.save_handler=files
session.use_cookies=0
session.use_strict_mode=0
session.cache_limiter=
--FILE--
<?php
session_save_path(sys_get_temp_dir());
session_id('probe124');
session_start();

class LazyDto124 { public int $x = 0; public string $y = "payload"; }

$ghost = (new ReflectionClass(LazyDto124::class))
    ->newLazyGhost(function ($o) { throw new RuntimeException("init boom"); });

$_SESSION['before'] = 'AAA';
$_SESSION['obj']    = $ghost;
$_SESSION['after']  = 'BBB';

try {
    session_write_close();
    echo "no throw\n";
} catch (\Throwable $e) {
    echo "threw: ", $e->getMessage(), "\n";
}

// No frame may reach the store: one here would silently drop the object's
// state and read back as an empty object on the next request. PHP 8.6 skips
// the write; earlier versions store the failure marker.
$file = sys_get_temp_dir() . '/sess_probe124';
$expected = PHP_VERSION_ID >= 80600 ? '' : 'phpser:session-not-serialized';
$stored = file_exists($file) ? file_get_contents($file) : null;
echo $stored === $expected ? "no frame stored\n" : var_export($stored, true) . "\n";
?>
--CLEAN--
<?php
@unlink(sys_get_temp_dir() . '/sess_probe124');
?>
--EXPECTF--
Warning: session_write_close(): phpser: $_SESSION not serialized — an exception was thrown during serialization in %s on line %d
threw: init boom
no frame stored
