--TEST--
phpser: a typed property can hold a reference to the array that contains its object
--EXTENSIONS--
phpser
--FILE--
<?php
class Item { public ?array $list = null; public string $name = ''; }
class Strict { public array $list; public string $name = ''; }
class Loose { public iterable $list = []; public string $name = ''; }

function item(string $class, array &$list, string $name): object {
    $o = new $class;
    $o->list = &$list;
    $o->name = $name;
    return $o;
}

$shapes = [];

$list = [];
foreach (['a', 'b', 'c'] as $n) $list[] = item('Item', $list, $n);
$shapes['packed list'] = ["\x11\x07", ['l' => &$list]];

$assoc = [];
foreach (['x', 'y'] as $n) $assoc[$n] = item('Strict', $assoc, $n);
$shapes['assoc'] = ["\x11\x06", ['l' => &$assoc]];

$dict = [];
$dict['k'] = item('Loose', $dict, 'n');
$shapes['assoc, dictionary keys'] = ["\x11\x13", [[['k' => 1], ['k' => 2]], 'l' => &$dict]];

$table = [];
foreach ([1, 2] as $n) $table[] = ['id' => $n, 'item' => item('Item', $table, "t$n")];
$shapes['table'] = ["\x11\x15", ['l' => &$table]];

foreach ($shapes as $label => [$tags, $value]) {
    $wire = phpser_serialize($value);
    $copy = phpser_unserialize($wire);
    $same = serialize($copy) === serialize(unserialize(serialize($value)));

    // The property and the array are one reference in the copy.
    $copy['l']['added'] = 5;
    $first = reset($copy['l']);
    $first = is_array($first) ? $first['item'] : $first;

    // Every truncated frame fails cleanly.
    $bad = 0;
    for ($i = 0; $i < strlen($wire); $i++) {
        if (phpser_unserialize(substr($wire, 0, $i)) !== null) $bad++;
    }
    echo $label, ": ", str_contains($wire, $tags) ? "tag" : "OTHER TAG",
        ", ", $same ? "matches native" : "DIFFERS",
        ", added ", $first->list['added'], ", truncated accepted $bad\n";
}

// ROWSET has no encoder: two rows of one column, reference id 0.
$rowset = "\x02\x02\x04Item\x01o\x07\x01\x11\x14\x02\x01\x01\x12\x00\x01\x10\x00\x00";
$copy = phpser_unserialize($rowset);
$copy[0]['added'] = 6;
echo "rowset: added ", $copy[0][0]['o']->list['added'], "\n";

// A reference to an object is already usable while the object decodes.
class Node { public ?Node $child = null; public ?Node $parent = null; }
$root = new Node;
$root->child = new Node;
$root->child->parent = &$root;
$copy = phpser_unserialize(phpser_serialize([&$root]));
var_dump($copy[0]->child->parent === $copy[0]);

// A type that does not accept an array still rejects the reference.
class Number { public int $list = 0; }
try {
    phpser_unserialize("\x02\x01\x06Number\x07\x01\x11\x07\x01\x12\x00\x01\x10\x00");
    echo "accepted\n";
} catch (TypeError $e) {
    echo $e->getMessage(), "\n";
}
?>
--EXPECT--
packed list: tag, matches native, added 5, truncated accepted 0
assoc: tag, matches native, added 5, truncated accepted 0
assoc, dictionary keys: tag, matches native, added 5, truncated accepted 0
table: tag, matches native, added 5, truncated accepted 0
rowset: added 6
bool(true)
Cannot assign array to property Number::$list of type int
