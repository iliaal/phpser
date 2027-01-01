--TEST--
phpser: many objects with private properties of a class with a long name round-trip
--EXTENSIONS--
phpser
--FILE--
<?php
$class = 'LongName' . str_repeat('x', 232);
eval("class $class {
    private \$a = null; private \$b = null; private \$c = null; private \$d = null;
    public function __sleep() { return ['a', 'b', 'c', 'd']; }
}");
$list = [];
for ($i = 0; $i < 5000; $i++) $list[] = new $class;
var_dump(phpser_unserialize(phpser_serialize($list)) == $list);
?>
--EXPECT--
bool(true)
