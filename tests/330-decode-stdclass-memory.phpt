--TEST--
phpser: a stdClass property table is allocated once while decoding, only when needed, and released
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0') die('skip memory accounting requires Zend allocator');
?>
--FILE--
<?php
function vi_330(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}

// Peak memory of a decode beyond what the result keeps.
function extra_330(string $frame): int {
    memory_reset_peak_usage();
    $before = memory_get_usage();
    $value = phpser_unserialize($frame);
    return memory_get_peak_usage() - max($before, memory_get_usage());
}

// One dictionary, read as the properties of an object and as the keys of an array.
$n = 10000;
$head = "\x01" . vi_330($n + 1) . "\x08stdClass";
for ($i = 1; $i <= $n; $i++) $head .= "\x08" . sprintf('key%05d', $i);
$indices = array_map('vi_330', range(1, $n));
$frames = ['array' => "$head\x13" . vi_330($n) . implode('', $indices) . str_repeat("\x00", $n),
    'stdClass' => "$head\x0a\x00" . vi_330($n) . implode("\x00", $indices) . "\x00"];
if ((array) phpser_unserialize($frames['stdClass']) !== phpser_unserialize($frames['array'])) echo "WRONG VALUE\n";
array_map('extra_330', $frames);
// Growing from 8,192 to 16,384 slots holds both tables at once, over 300 kB more on 64-bit PHP.
$more = extra_330($frames['stdClass']) - extra_330($frames['array']);
echo $more < 100000 ? 'allocated once' : "grown, $more bytes more than an array", "\n";

function kept_330(callable $make): int {
    $before = memory_get_usage();
    $value = $make();
    return memory_get_usage() - $before;
}
$empty = "\x01\x01\x08stdClass\x0a\x00\x00";
$native = fn() => new stdClass;
$decoded = fn() => phpser_unserialize($empty);
foreach ([$native, $decoded] as $make) kept_330($make);
echo kept_330($decoded) === kept_330($native) ? 'no table without properties' : 'a table without properties', "\n";

// Names nothing else uses, so a missed release shows. The second frame repeats
// each of them, and the third has an unknown value tag last.
$names = '';
for ($i = 1; $i <= 20; $i++) $names .= "\x08" . sprintf('leak%04d', $i);
$props = implode("\x00", array_map('vi_330', range(1, 20))) . "\x00";
$head = "\x01\x15\x08stdClass$names\x0a\x00";
foreach (['released' => "$head\x14$props", 'released with overwrites' => "$head\x28$props$props",
          'released when rejected' => "$head\x14" . substr($props, 0, -1) . "\xff"] as $label => $frame) {
    phpser_unserialize($frame);
    $before = memory_get_usage();
    for ($i = 0; $i < 100; $i++) phpser_unserialize($frame);
    echo memory_get_usage() === $before ? $label : 'NOT ' . $label, "\n";
}
?>
--EXPECT--
allocated once
no table without properties
released
released with overwrites
released when rejected
