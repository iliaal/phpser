--TEST--
phpser: TAG_TABLE wire v2: columnar homogeneous rowset with typed column runs
--EXTENSIONS--
phpser
--FILE--
<?php

function mk_rowset(int $rows): array {
    $out = [];
    for ($i = 0; $i < $rows; $i++) {
        $out[] = [
            'id' => $i,
            'user_id' => 1000 + ($i % 3),
            'name' => 'row_' . $i,
            'created_at' => '2026-05-19T12:00:00Z',
            'amount' => $i * 1.07,
            'active' => ($i % 2) === 0,
            'tags' => ['a', 'b', 'c'],
        ];
    }
    return $out;
}

$data = mk_rowset(5);
$blob = phpser_serialize($data);

echo ($blob[0] === "\x02") ? "version_v2 OK\n" : "version_v2 FAIL\n";
// Value body must start with TAG_TABLE (0x15) after the dict header.
$pos = 1;
$ndict = ord($blob[$pos++]);
for ($i = 0; $i < $ndict; $i++) {
    $len = ord($blob[$pos++]);
    $pos += $len;
}
echo ($blob[$pos] === "\x15") ? "tag_table OK\n" : "tag_table FAIL\n";

$rt = phpser_unserialize($blob);
echo (serialize($rt) === serialize($data)) ? "rowset_roundtrip OK\n" : "rowset_roundtrip FAIL\n";

// Single row stays off TAG_TABLE.
$one = [['id' => 1, 'name' => 'x']];
echo (strpos(phpser_serialize($one), "\x15") === false) ? "single_row_no_table OK\n" : "single_row_no_table FAIL\n";

// Truncated TAG_TABLE rejects cleanly.
echo (phpser_unserialize("\x02\x00\x15\x01\x01\x00") === null) ? "trunc_reject OK\n" : "trunc_reject FAIL\n";

// The first string column warms the dictionary before the second column.
// Keep first/last equal when inserting a different interior value.
foreach (['short', 'warm', 'interior change', 'wide index'] as $kind) {
    $rows = [];
    $n = $kind === 'short' ? 63 : 64;
    for ($i = 0; $i < $n; $i++) {
        $rows[] = [
            'id' => 1200 + $i,
            'lane' => 'dispatch',
            'previous_lane' => $kind === 'interior change' && $i === $n - 2
                ? 'review' : 'dispatch',
        ];
    }
    $value = $rows;
    if ($kind === 'wide index') {
        // The preceding table interns its 130 column names first.
        $prefix = [];
        for ($i = 0; $i < 130; $i++) $prefix["property_$i"] = $i;
        $value = ['prefix' => [$prefix, $prefix], 'rows' => $rows];
    }
    $wire = phpser_serialize($value);
    echo $kind, ': ', phpser_unserialize($wire) === $value ? 'same' : 'changed',
        ' ', hash('sha256', $wire), "\n";
}
?>
--EXPECT--
version_v2 OK
tag_table OK
rowset_roundtrip OK
single_row_no_table OK
trunc_reject OK
short: same 6fcae0c52e2469547e907d8606a2143f8dfbffc07f65dab75130b4ea3731434e
warm: same 6fc7bffc85eabfe09f7168e56f6e4f9c5b56637fd317083bd9dbaa61dc2a0057
interior change: same 5540636a03e848d007deda8c51251c73788d83e4c4aa638c610f81fa9c344f87
wide index: same 6d2dd5f704172bfa79e3affed46895a70a17f6f30923707f7290cf773f9d4c59
