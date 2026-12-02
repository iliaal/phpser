--TEST--
phpser: session encode that exhausts the C stack, directly or in a nested hook, warns and stores the failure marker
--EXTENSIONS--
phpser
session
--SKIPIF--
<?php
if (@ini_set('session.serialize_handler', 'phpser') === false) {
    die('skip phpser built without session support (HAVE_PHP_SESSION undefined)');
}
require __DIR__ . '/290-small-stack.inc';
skipIfSmallStackUnavailable();
?>
--INI--
session.serialize_handler=phpser
session.save_handler=files
session.use_cookies=0
session.cache_limiter=
--FILE--
<?php
require __DIR__ . '/290-small-stack.inc';

class Hop {
    public function __construct(public $next) {}
    public function __serialize(): array {
        $a = $this->next;
        for ($i = 0; $i < 100; $i++) { $a = [$a]; }
        return ['s' => phpser_serialize($a)];
    }
    public function __unserialize(array $data): void {}
}

class Fake {
    public function __serialize(): array {
        throw new Error("Maximum call stack size of 1 bytes (zend.max_allowed_stack_size - zend.reserved_stack_size) reached. Infinite recursion?");
    }
    public function __unserialize(array $data): void {}
}

onSmallStack(static function () {
    session_save_path(sys_get_temp_dir());
    session_start();
    // The handler has no frame to throw into at request-end auto-save, so the
    // stack error degrades to a warning like the depth cap does.
    $a = 42;
    for ($i = 0; $i < 511; $i++) { $a = [$a]; }
    $_SESSION = ['deep' => $a];
    var_dump(session_encode());

    // A nested phpser_serialize() from __serialize() reports the low stack as the
    // engine's Error; the handler stores the marker for it too.
    $leaf = 1;
    for ($h = 0; $h < 20; $h++) { $leaf = new Hop($leaf); }
    $_SESSION = ['hops' => $leaf];
    var_dump(session_encode());

    // An Error the application throws with the same message is not a stack
    // failure and propagates unchanged.
    $_SESSION = ['fake' => new Fake];
    try {
        var_dump(session_encode());
    } catch (Error $e) {
        echo get_class($e), ": ", $e->getMessage(), "\n";
    }
    $_SESSION = [];
    session_write_close();
    echo "DONE\n";
});
?>
--EXPECTF--
Warning: session_encode(): phpser: $_SESSION not serialized — nesting exhausted the C stack in %s on line %d
string(29) "phpser:session-not-serialized"

Warning: session_encode(): phpser: $_SESSION not serialized — nesting exhausted the C stack in %s on line %d
string(29) "phpser:session-not-serialized"

Warning: session_encode(): phpser: $_SESSION not serialized — an exception was thrown during serialization in %s on line %d
Error: Maximum call stack size of 1 bytes (zend.max_allowed_stack_size - zend.reserved_stack_size) reached. Infinite recursion?
DONE
