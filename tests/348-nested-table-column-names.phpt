--TEST--
phpser: nested tables with the same columns share the dictionary entries of their names
--EXTENSIONS--
phpser
--FILE--
<?php

// json_decode() allocates the keys of every row separately.
function table_348(array $row, int $rows = 2): array {
    return json_decode(json_encode(array_fill(0, $rows, $row)), true);
}

// Number of dictionary entries, a varint after the version byte; also checks the
// round trip.
function entries_348(array $value): int|string {
    $blob = phpser_serialize($value);
    if (serialize(phpser_unserialize($blob)) !== serialize($value)) return 'DIFFERENT';
    $size = ord($blob[1]);
    return $size < 0x80 ? $size : ($size & 0x7f) | ord($blob[2]) << 7;
}

// The names are remembered once a string was written past 2048 body bytes and the
// dictionary has four entries.
$pad = [str_repeat('p', 2100), 'a string past them'];

echo "same columns:\n";
foreach ([1, 2, 3, 50] as $tables) {
    $value = $pad;
    for ($i = 0; $i < $tables; $i++) $value[] = table_348(['id' => $i, 'qty' => $i * 2]);
    echo "$tables: ", entries_348($value), "\n";
}
echo "without the text: ", entries_348([1, table_348(['id' => 1, 'qty' => 2]), table_348(['id' => 1, 'qty' => 2])]), "\n";

echo "other columns:\n";
$sets = [
    'other name' => [['id' => 1, 'qty' => 2], ['id' => 1, 'sum' => 2]],
    'other first name' => [['id' => 1, 'qty' => 2], ['no' => 1, 'qty' => 2]],
    'other order' => [['id' => 1, 'qty' => 2], ['qty' => 1, 'id' => 2]],
    'one more' => [['id' => 1, 'qty' => 2], ['id' => 1, 'qty' => 2, 'sum' => 3]],
    'one less' => [['id' => 1, 'qty' => 2], ['id' => 1]],
    // Equal hashes and lengths.
    'colliding names' => [['Ez' => 1, 'qty' => 2], ['FY' => 1, 'qty' => 2]],
    'longer name' => [['id' => 1, 'qty' => 2], ['id' => 1, 'qty2' => 2]],
];
foreach ($sets as $label => [$one, $two]) {
    $value = $pad;
    for ($i = 0; $i < 6; $i++) $value[] = table_348($i % 2 ? $two : $one);
    echo "$label: ", entries_348($value), "\n";
}

// More names than the 256 remembered indexes.
$value = $pad;
for ($round = 0; $round < 3; $round++) {
    for ($i = 0; $i < 400; $i++) $value[] = table_348(["a$i" => 1, "b$i" => 2, "c$i" => 3]);
}
echo "1200 names: ", entries_348($value), "\n";

// Rows of an array and a table share what is remembered.
$value = $pad;
for ($i = 0; $i < 4; $i++) {
    $value[] = table_348(['id' => $i, 'qty' => 1]);
    $value[] = ['only' => table_348(['id' => $i, 'qty' => 1])[0]];
}
echo "rows and tables: ", entries_348($value), "\n";

echo "wide table: ", entries_348([...$pad, table_348(array_fill_keys(array_map(fn($i) => "w$i", range(1, 40)), 1)),
    table_348(array_fill_keys(array_map(fn($i) => "w$i", range(1, 40)), 2))]), "\n";

?>
--EXPECT--
same columns:
1: 2
2: 4
3: 4
50: 4
without the text: 4
other columns:
other name: 4
other first name: 4
other order: 4
one more: 5
one less: 4
colliding names: 4
longer name: 4
1200 names: 1200
rows and tables: 5
wide table: 40
