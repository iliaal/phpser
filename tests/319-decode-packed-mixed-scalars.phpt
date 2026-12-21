--TEST--
phpser: packed-mixed scalar fast path decodes lists and table columns identically
--EXTENSIONS--
phpser
--FILE--
<?php
declare(strict_types=1);

function heap_list(array $src): array {
    $out = [];
    foreach ($src as $v) $out[] = is_string($v) ? substr($v . "\0", 0, strlen($v)) : $v;
    return $out;
}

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

// 1. Standalone TAG_PACKED_MIXED length boundaries: n=0, n=1, n=2.
// Wire: ver=1, dict_len=0, TAG_PACKED_MIXED (0x07), n, ...
var_dump(phpser_unserialize("\x01\x00\x07\x00") === []);
var_dump(phpser_unserialize("\x01\x00\x07\x01\x02") === [true]);
var_dump(@phpser_unserialize("\x01\x00\x07\x01\x03\x80") === null);
var_dump(phpser_unserialize("\x01\x00\x07\x02\x00\x02") === [null, true]);

// 2. All scalar types + 2-byte dict indices + inline strings + nested containers
// inside an outer list to verify cursor sync after dec_decode_packed_mixed.
$dictWords = [];
for ($i = 0; $i < 140; $i++) {
    $dictWords[] = "w_" . $i;
}
$shared = ['s' => 1];
$mixed = [
    null, false, true,
    0, -1, 1, 127, -128, 100000, -100000, PHP_INT_MIN, PHP_INT_MAX,
    0.0, -0.0, 1.5, -2.25, INF, -INF, NAN,
    $dictWords[0], $dictWords[135],
    "inline_unique_1",
    ['nested' => [1, 2]],
    $shared, $shared,
    "inline_unique_2",
    true,
];
// Seed all 140 words into the dict before $mixed so $dictWords[135] uses a 2-byte dict index.
$payload = [$dictWords, $dictWords, $mixed, 'sentinel'];
$wire = phpser_serialize($payload);
$dec = phpser_unserialize($wire);
$dm = $dec[2];
$ok = ($dec[3] === 'sentinel')
    && count($dm) === count($mixed)
    && $dm[0] === null && $dm[1] === false && $dm[2] === true
    && $dm[10] === PHP_INT_MIN && $dm[11] === PHP_INT_MAX
    && (fdiv(1.0, $dm[13]) === -INF)
    && $dm[16] === INF && $dm[17] === -INF && is_nan($dm[18])
    && $dm[19] === 'w_0' && $dm[20] === 'w_135'
    && $dm[21] === 'inline_unique_1'
    && $dm[22] === ['nested' => [1, 2]]
    && $dm[23] === $shared && $dm[24] === $shared
    && $dm[25] === 'inline_unique_2' && $dm[26] === true;
echo "standalone mixed: ", $ok ? "ok" : "FAIL", "\n";

// 3. Error and exact boundary checks on dec_decode_packed_mixed.
// Wire helper: ver=1, dict=["a"] (len=1, "a"), TAG_PACKED_MIXED (0x07), n, body
$hdr = "\x01\x01\x01a\x07";
// Valid: dict idx 0 (dict_len - 1), valid 8-byte double
$okBound = phpser_unserialize($hdr . "\x02\x05\x00\x04" . pack('e', 3.25));
var_dump($okBound === ['a', 3.25]);
// Out-of-range dict idx == dict_len (1) after a refcounted inline string
var_dump(@phpser_unserialize($hdr . "\x02\x0c\x02hi\x05\x01") === null);
// Truncated TAG_STR_DICT varint
var_dump(@phpser_unserialize($hdr . "\x02\x0c\x02hi\x05\x80") === null);
// Truncated TAG_DOUBLE (7 bytes instead of 8)
var_dump(@phpser_unserialize($hdr . "\x02\x0c\x02hi\x041234567") === null);
// Truncated TAG_LONG varint
var_dump(@phpser_unserialize($hdr . "\x02\x0c\x02hi\x03\x80") === null);
// Truncated TAG_STR_INLINE
var_dump(@phpser_unserialize($hdr . "\x02\x0c\x02hi\x0c\x05ab") === null);
// Truncated mid-array (pos >= len after multi-byte element)
var_dump(@phpser_unserialize($hdr . "\x03\x04" . pack('e', 1.0) . "\x00") === null);
// Invalid tag 0xff
var_dump(@phpser_unserialize($hdr . "\x02\x0c\x02hi\xff") === null);
// Truncated nested container
var_dump(@phpser_unserialize($hdr . "\x02\x0c\x02hi\x07\x02\x00") === null);

// 4. Columnar TAG_TABLE mixed columns: both col 0 (dec_table_column) and col 1 (dec_table_column_direct).
$abc = ['a', 'b', 'c'];
$tbl = [];
$vals = [null, false, true, 42, -99999, 1.5, 'w_0', 'fresh_inline', heap_list($abc), heap_list($abc), null, heap_list($abc), true];
foreach ($vals as $i => $v) {
    $tbl[] = [
        'c0' => is_array($v) ? heap_list($v) : $v,
        'c1' => is_array($v) ? heap_list($v) : $v,
        'tail' => $i,
    ];
}
$tblWire = phpser_serialize($tbl);
$tblDec = phpser_unserialize($tblWire);
echo "table equal: ", $tblDec === $tbl ? "ok" : "FAIL", "\n";

// Verify scalar cell between two identical TAG_PACKED_STRINGS resets prev in both col 0 and col 1.
$rows = [
    ['tags' => heap_list($abc), 'id' => 0],
    ['tags' => heap_list($abc), 'id' => 1],
    ['tags' => heap_list($abc), 'id' => 2],
    ['tags' => heap_list($abc), 'id' => 3],
    ['tags' => null,            'id' => 4],
    ['tags' => heap_list($abc), 'id' => 5],
];
$d0 = phpser_unserialize(phpser_serialize($rows));
echo "col0 holders: ", holders([$d0[2], $d0[3], $d0[5]], 'tags'), "\n";

$rows2 = [
    ['id' => 0, 'tags' => heap_list($abc)],
    ['id' => 1, 'tags' => heap_list($abc)],
    ['id' => 2, 'tags' => heap_list($abc)],
    ['id' => 3, 'tags' => heap_list($abc)],
    ['id' => 4, 'tags' => null],
    ['id' => 5, 'tags' => heap_list($abc)],
];
$d1 = phpser_unserialize(phpser_serialize($rows2));
echo "col1 holders: ", holders([$d1[2], $d1[3], $d1[5]], 'tags'), "\n";

// 5. Truncation sweep on mixed-column table (covers col 0 and col 1 error paths).
$truncOk = 0;
for ($n = strlen($tblWire) - 1; $n > 0; $n--) {
    if (@phpser_unserialize(substr($tblWire, 0, $n)) !== null) $truncOk++;
}
echo "table truncated decoded: $truncOk\n";

// 6. Malformed scalar in TAG_TABLE col 0 and col 1 (out-of-range dict idx, truncated double/long).
// Wire: ver=2, dict=["c0","c1"], TAG_TABLE(0x15), nrows=2, ncols=2, keys=[0,1],
//       col0=TAG_PACKED_MIXED(0x07), col1=TAG_PACKED_MIXED(0x07)
$thdr = "\x02\x02\x02c0\x02c1\x15\x02\x02\x00\x01";
// Valid baseline table: col0=[null, "c0"], col1=[1.5, 7]
$tvalid = phpser_unserialize($thdr . "\x07\x00\x05\x00\x07\x04" . pack('e', 1.5) . "\x03\x0e");
var_dump($tvalid === [['c0' => null, 'c1' => 1.5], ['c0' => 'c0', 'c1' => 7]]);
// Col 0 bad dict idx (2 == dict_len)
var_dump(@phpser_unserialize($thdr . "\x07\x0c\x01x\x05\x02\x07\x00\x00") === null);
// Col 1 bad dict idx (2 == dict_len)
var_dump(@phpser_unserialize($thdr . "\x07\x00\x00\x07\x0c\x01x\x05\x02") === null);
// Col 0 truncated double (7 bytes)
var_dump(@phpser_unserialize($thdr . "\x07\x00\x041234567") === null);
// Col 1 truncated double (7 bytes)
var_dump(@phpser_unserialize($thdr . "\x07\x00\x00\x07\x00\x041234567") === null);
// Col 0 truncated long
var_dump(@phpser_unserialize($thdr . "\x07\x00\x03\x80") === null);
// Col 1 truncated long
var_dump(@phpser_unserialize($thdr . "\x07\x00\x00\x07\x00\x03\x80") === null);
// Col 0 pos >= len on a 1-column table (row 0 double consumes all remaining bytes; without pos>=len, terminating NUL would decode as TAG_NULL)
var_dump(@phpser_unserialize("\x02\x01\x02c0\x15\x02\x01\x00\x07\x04" . pack('e', 1.0)) === null);
// Col 1 pos >= len
var_dump(@phpser_unserialize($thdr . "\x07\x00\x00\x07\x00") === null);
?>
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
standalone mixed: ok
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
table equal: ok
col0 holders: 2 2 1
col1 holders: 2 2 1
table truncated decoded: 0
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
