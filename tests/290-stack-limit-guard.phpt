--TEST--
phpser: nesting deeper than the remaining C stack fails cleanly instead of crashing
--EXTENSIONS--
phpser
--SKIPIF--
<?php
require __DIR__ . '/290-small-stack.inc';
skipIfSmallStackUnavailable();
?>
--FILE--
<?php
require __DIR__ . '/290-small-stack.inc';

onSmallStack(static function () {
    $a = 42;
    for ($i = 0; $i < 511; $i++) { $a = [$a]; }
    try {
        phpser_serialize($a);
        echo "encode: no error\n";
    } catch (Error $e) {
        echo "encode: ", str_contains($e->getMessage(), "Maximum call stack size") ? "stack error" : $e->getMessage(), "\n";
    }
    $deep = "\x01\x00" . str_repeat("\x07\x01", 510) . "\x00";
    var_dump(phpser_unserialize($deep) === null);
    $shallow = "\x01\x00" . str_repeat("\x07\x01", 16) . "\x00";
    var_dump(phpser_unserialize($shallow) !== null);
    $a = 42;
    for ($i = 0; $i < 16; $i++) { $a = [$a]; }
    var_dump(phpser_unserialize(phpser_serialize($a)) === $a);
});
?>
--EXPECT--
encode: stack error
bool(true)
bool(true)
bool(true)
