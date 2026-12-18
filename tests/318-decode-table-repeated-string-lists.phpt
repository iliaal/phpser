--TEST--
phpser: table rows whose string list repeats the row above share one decoded array
--EXTENSIONS--
phpser
--FILE--
<?php
// Heap copies, so the encoder sees separate but equal arrays and strings.
function heap_list(array $src): array {
    $out = [];
    foreach ($src as $v) $out[] = is_string($v) ? substr($v . "\0", 0, strlen($v)) : $v;
    return $out;
}

// Holders of each row's list after decode: debug_zval_dump() counts its own
// argument, so a list no other row shares prints 1.
function holders(array $rows, string $col): string {
    $out = [];
    foreach ($rows as $row) {
        ob_start();
        debug_zval_dump($row[$col]);
        $dump = ob_get_clean();
        $out[] = preg_match('/refcount\((\d+)\)/', $dump, $m) ? (int)$m[1] - 1 : 'immutable';
    }
    return implode(' ', $out);
}

function check(string $label, array $rows, string $col): array {
    $decoded = phpser_unserialize(phpser_serialize($rows));
    echo $label, ': ', holders($decoded, $col), ' ', $decoded === $rows ? 'equal' : 'DIFFERENT', "\n";
    return $decoded;
}

$abc = ['a', 'b', 'c'];
$ab = ['a', 'b'];

// Rows 0 and 1 write a, b and c inline and then as dictionary references, so
// string lists start at row 2.
$rows = [];
for ($i = 0; $i < 6; $i++) $rows[] = ['id' => $i, 'tags' => heap_list($abc)];
check('later column', $rows, 'tags');

$rows = [];
for ($i = 0; $i < 6; $i++) $rows[] = ['tags' => heap_list($abc), 'id' => $i];
check('first column', $rows, 'tags');

// Only a list equal to the row directly above is shared, so the ['a', 'b']
// after [1, 2] gets its own array.
$rows = [];
foreach ([$abc, $abc, $abc, $ab, $ab, [1, 2], $ab, $abc, [], [], ['a', 'b', 'C']] as $i => $list) {
    $rows[] = ['id' => $i, 'tags' => heap_list($list)];
}
$decoded = check('runs', $rows, 'tags');

// Writing to row 3's list leaves row 4, which shared it, unchanged.
$decoded[3]['tags'][] = 'z';
$rows[3]['tags'][] = 'z';
var_dump($decoded === $rows, $decoded[4]['tags']);

// Lists that are not all strings are decoded per row.
$rows = [];
for ($i = 0; $i < 4; $i++) $rows[] = ['id' => $i, 'tags' => heap_list([1, 2])];
check('ints', $rows, 'tags');
$rows = [];
for ($i = 0; $i < 4; $i++) $rows[] = ['id' => $i, 'tags' => heap_list(['a', 1])];
check('mixed', $rows, 'tags');

// A payload cut inside a repeated list still fails.
$rows = [];
for ($i = 0; $i < 4; $i++) $rows[] = ['id' => $i, 'tags' => heap_list($abc)];
$payload = phpser_serialize($rows);
$ok = 0;
for ($n = strlen($payload) - 1; $n > 0; $n--) {
    try {
        if (@phpser_unserialize(substr($payload, 0, $n)) !== null) $ok++;
    } catch (Throwable $e) {
    }
}
echo "truncated payloads decoded: $ok\n";

// Rows 1-3 write ['id', 'id'] as dictionary index 0 twice, so the last list
// cut by one byte matches the row above once the terminating NUL is counted.
$rows = [];
for ($i = 0; $i < 4; $i++) $rows[] = ['id' => $i, 'tags' => heap_list(['id', 'id'])];
$payload = phpser_serialize($rows);
var_dump(substr($payload, -8) === "\x0b\x02\x00\x00\x0b\x02\x00\x00");
var_dump(@phpser_unserialize(substr($payload, 0, -1)));
?>
--EXPECT--
later column: 1 1 4 4 4 4 equal
first column: 1 1 4 4 4 4 equal
runs: 1 1 1 2 2 1 1 1 immutable immutable 1 equal
bool(true)
array(2) {
  [0]=>
  string(1) "a"
  [1]=>
  string(1) "b"
}
ints: 1 1 1 1 equal
mixed: 1 1 1 1 equal
truncated payloads decoded: 0
bool(true)
NULL
