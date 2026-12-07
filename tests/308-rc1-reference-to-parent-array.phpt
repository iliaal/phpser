--TEST--
phpser: a reference only one slot holds stays a reference when its value is the array that holds it
--EXTENSIONS--
phpser
--FILE--
<?php
// After unset($a), the last slot of $b holds a refcount-1 reference whose
// value is $b's own array. zend_array_dup keeps such a reference
// (Zend/zend_hash.c, zend_array_dup_element), so writing through a plain copy
// changes both levels; the decoded value must behave the same way.
function check(string $label, array $b, callable $write, callable $read): void {
    $copy = $b;
    $r = phpser_unserialize(phpser_serialize($b));
    $write($copy);
    $write($r);
    echo $label, ": ", json_encode($read($r)),
        $read($r) === $read($copy) ? " (matches copy)" : " (copy: " . json_encode($read($copy)) . ")",
        "\n";
}

$a = [1];
$a[1] = &$a;
$b = $a;
unset($a);
check("self reference", $b,
    function (array &$v) { $v[1][0] = 'X'; },
    fn(array $v) => [$v[0], $v[1][0], $v[1][1][0]]);

// A nested array walked before the reference must not stand in for the parent.
$a = [[0]];
$a[1] = &$a;
$b = $a;
unset($a);
check("after nested array", $b,
    function (array &$v) { $v[1][0] = 'X'; },
    fn(array $v) => [$v[0], $v[1][0], $v[1][1][0]]);
?>
--EXPECT--
self reference: [1,"X","X"] (matches copy)
after nested array: [[0],"X","X"] (matches copy)
