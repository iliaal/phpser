--TEST--
phpser: a reference only one slot holds decodes as a value, even when a shared ancestor array reaches it twice
--EXTENSIONS--
phpser
--FILE--
<?php
// The local $x dies on return, so slot 2 holds a reference with refcount 1.
function held_once(mixed $x): array { return [$x, $x, &$x]; }

function check(string $label, array $v, callable $write, callable $read): void {
    $native = unserialize(serialize($v));
    $copy = phpser_unserialize(phpser_serialize($v));
    $write($native);
    $write($copy);
    echo $label, ": ", var_export($read($copy), true),
        $read($copy) === $read($native) ? " (matches native)" : " (native: " . var_export($read($native), true) . ")",
        "\n";
}

// The shared array is the grandparent of the reference, not its parent.
$x = [held_once(1.5)];
check("scalar", [$x, $x],
    function (array &$a) { $a[0][0][2] = 9; },
    fn(array $a) => $a[1][0][2]);

$x = [held_once([1])];
check("array value", [$x, $x, $x],
    function (array &$a) { $a[2][0][2][] = 2; },
    fn(array $a) => count($a[0][0][2]) . "/" . count($a[1][0][2]));

$x = [held_once("s"), new stdClass];
check("beside object", [$x, $x],
    function (array &$a) { $a[0][0][2] = "t"; },
    fn(array $a) => $a[1][0][2] . ($a[0][1] === $a[1][1] ? " same object" : " two objects"));

// A reference two slots hold still aliases after the round trip.
$y = 1;
$x = [[&$y]];
check("shared reference", [$x, $x],
    function (array &$a) { $a[0][0][0] = 5; },
    fn(array $a) => $a[1][0][0]);
?>
--EXPECT--
scalar: 1.5 (matches native)
array value: '1/1' (matches native)
beside object: 's same object' (matches native)
shared reference: 5 (matches native)
