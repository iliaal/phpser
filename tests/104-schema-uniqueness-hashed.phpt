--TEST--
phpser: schema uniqueness on the hashed branch (ncols > 64): unique round-trips, forged dup rejected
--EXTENSIONS--
phpser
--FILE--
<?php
// Above 64 schema keys, uniqueness uses a hashed set. Cover valid 70-key
// rows and a signed 65-key schema containing a duplicate.
$key = str_repeat("k", 32);
function v($n){ $o=""; while($n>=0x80){ $o.=chr(($n&0x7f)|0x80); $n>>=7;} return $o.chr($n); }
function sign($b,$k){ return $b . hash_hmac('sha256',$b,$k,true); }

// --- Part A: 70 distinct string keys per row, signed round-trip == native ---
$rows = [];
for ($r = 0; $r < 3; $r++) {
    $row = [];
    for ($c = 0; $c < 70; $c++) $row["col$c"] = $r * 100 + $c;
    $rows[] = $row;
}
$back = phpser_unserialize_signed(phpser_serialize_signed($rows, $key), $key);
var_dump(serialize($back) === serialize($rows));   // 70-col unique -> add_new path
var_dump(count($back[0]) === 70);

// --- Part B: forged signed TABLE, 65 schema cols, col 64 repeats col 0 ---
$ncols = 65;
$dict = "";
for ($i = 0; $i < 64; $i++) $dict .= v(strlen("c$i")) . "c$i";   // dict = [c0..c63]
$schema = "";
for ($i = 0; $i < 64; $i++) $schema .= v($i);                    // schema keys c0..c63
$schema .= v(0);                                                 // 65th key repeats c0
$cols = "";
for ($i = 0; $i < $ncols; $i++) {
    $val = $i * 10;
    // TAG_PACKED_LONGS column: tag byte + nrows cells (nrows=1 here, from the
    // TABLE header; no per-column count). One zigzag varint for the cell.
    $cols .= "\x08" . v($val << 1);
}
$body = "\x02" . v(64) . $dict . "\x15" . v(1) . v($ncols) . $schema . $cols;
try {
    phpser_unserialize_signed(sign($body, $key), $key);
    echo "dup_reject FAIL (no throw)\n";
} catch (\Exception $e) {
    echo (strpos($e->getMessage(), "failed to decode") !== false)
        ? "dup_reject OK\n" : "dup_reject FAIL (" . $e->getMessage() . ")\n";
}
echo "ok\n";
?>
--EXPECT--
bool(true)
bool(true)
dup_reject OK
ok
