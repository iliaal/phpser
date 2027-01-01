--TEST--
phpser: failed session encode persists a loud tombstone, not empty
--EXTENSIONS--
phpser
session
--SKIPIF--
<?php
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
session_start();

// Over-depth $_SESSION cannot be encoded. The handler must surface an
// undecodable tombstone marker (not NULL/empty): the engine persists empty
// for NULL, which the next request would read as a brand-new SUCCESS-empty
// session: silent data loss.
$deep = "leaf";
for ($i = 0; $i < 1000; $i++) $deep = [$deep];
$_SESSION = ["deep" => $deep];
$enc = @session_encode();
echo "marker: ", ($enc === "phpser:session-not-serialized") ? "OK" : "FAIL", "\n";
echo "len: ", strlen((string)$enc), "\n";

// The marker is not a valid frame: reading it back fails loudly instead of
// masquerading as an empty session.
$_SESSION = [];
echo (@session_decode((string)$enc) === false) ? "redecode OK\n" : "redecode FAIL\n";

// Data the decoder would refuse to copy into properties is not stored either.
class WideCr006 {
    public function __serialize(): array { return range(0, 300000); }
}
$_SESSION = ["wide" => new WideCr006];
echo "wide: ", @session_encode() === $enc ? "OK" : "FAIL", "\n";

$_SESSION = [];
session_write_close();

// A serialization hook that throws must not leave an empty store either. PHP
// 8.6 skips the write; earlier versions write whatever the encoder returns.
class BoomCr006 {
    public function __serialize(): array { throw new Exception("boom"); }
}
session_id('cr006boom');
session_start();
$_SESSION = ['kept' => 'before'];
session_write_close();
$file = sys_get_temp_dir() . '/sess_cr006boom';
$before = file_get_contents($file);
session_start();
$_SESSION['bad'] = new BoomCr006();
try {
    @session_write_close();
} catch (Exception $e) {
    echo "caught: ", $e->getMessage(), "\n";
}
$expected = PHP_VERSION_ID >= 80600 ? $before : 'phpser:session-not-serialized';
echo "store: ", (file_get_contents($file) === $expected ? "OK" : "FAIL"), "\n";
echo "DONE\n";
?>
--CLEAN--
<?php
@unlink(sys_get_temp_dir() . '/sess_cr006boom');
?>
--EXPECT--
marker: OK
len: 29
redecode OK
wide: OK
caught: boom
store: OK
DONE
