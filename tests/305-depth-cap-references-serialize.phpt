--TEST--
phpser: references and __serialize() results each take a depth level (README depth cap)
--EXTENSIONS--
phpser
--FILE--
<?php

// Each reference wraps its array in one more encode_value_ex() level, and an
// object with __serialize() encodes its returned array one level below the
// object, so these shapes reach the 512 cap in half the nesting.
// Plain arrays reach 512 (tests/097-depth-cap-boundary.phpt).
function tree(int $n): array {
    $tree = [];
    $node = &$tree;
    for ($i = 0; $i < $n; $i++) { $node['children'] = []; $node = &$node['children']; }
    unset($node);
    return $tree;
}

class Link {
    public $next;
    public function __serialize(): array { return ['next' => $this->next]; }
    public function __unserialize(array $a): void { $this->next = $a['next']; }
}
function chain(int $n): mixed {
    $v = 0;
    for ($i = 0; $i < $n; $i++) { $o = new Link; $o->next = $v; $v = $o; }
    return $v;
}

function check(string $label, mixed $v): void {
    try {
        $rt = phpser_unserialize(phpser_serialize($v));
        echo $label, ": ", $rt == $v ? "round-trips" : "MISMATCH", "\n";
    } catch (Exception $e) {
        echo $label, ": ", $e->getMessage(), "\n";
    }
}

check("refs 255", tree(255));
check("refs 256", tree(256));
check("__serialize 255", chain(255));
check("__serialize 256", chain(256));
?>
--EXPECT--
refs 255: round-trips
refs 256: phpser: maximum nesting depth (512) exceeded
__serialize 255: round-trips
__serialize 256: phpser: maximum nesting depth (512) exceeded
