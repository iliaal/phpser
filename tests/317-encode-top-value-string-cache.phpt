--TEST--
phpser: RC=1 strings in rows only the shared top value holds skip the string cache
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0') die('skip requires the Zend allocator');
$before = memory_get_usage();
$probe = [];
for ($i = 0; $i < 1000; $i++) $probe[] = str_repeat('x', 100);
if (memory_get_usage() - $before < 100000) die('skip request allocations are not tracked');
?>
--FILE--
<?php
// Peak bytes added by one encode; the input and its strings already exist.
function encode_peak(array $value): int {
    phpser_serialize($value);
    memory_reset_peak_usage();
    $start = memory_get_usage();
    $payload = phpser_serialize($value);
    return memory_get_peak_usage() - $start;
}

// $n distinct heap strings in 10 rows that only the top-level list holds.
function rows(int $n): array {
    $rows = [];
    for ($r = 0; $r < 10; $r++) {
        $row = [];
        for ($i = $r; $i < $n; $i += 10) $row[] = "s$i";
        $rows[] = $row;
    }
    return $rows;
}

// Entry 1025 would grow a 2048-slot cache to 8192 slots (+6144 at the peak).
$big = rows(1025);
$small = rows(1024);
$d = encode_peak($big) - encode_peak($small);
echo 'unshared rows: ', $d < 1024 * (PHP_INT_SIZE === 8 ? 16 : 8) ? 'no cache growth' : "cache grew ($d)", "\n";
var_dump(phpser_unserialize(phpser_serialize($big)) === $big);

// The payload reaches the top array again through an object, so that second
// walk is shared and its strings still go through the cache.
function self_held(): array {
    $o = new stdClass;
    $v = ['k' => str_repeat('a', 3) . 'x', 'p' => new stdClass, 'o' => $o];
    $o->a = $v;
    return $v;
}
$v = self_held();
$d = phpser_unserialize(phpser_serialize($v));
var_dump($d['k'], $d['o']->a['k'], $d['p'] === $d['o']->a['p'], $d['o'] === $d['o']->a['o']);
$t = phpser_unserialize(phpser_serialize(self_held()));
var_dump($t['o']->a['k'], $t['p'] === $t['o']->a['p']);
?>
--EXPECT--
unshared rows: no cache growth
bool(true)
string(4) "aaax"
string(4) "aaax"
bool(true)
bool(true)
string(4) "aaax"
bool(true)
