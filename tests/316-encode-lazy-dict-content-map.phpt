--TEST--
phpser: the encoder builds the dict content map on first lookup with the same dedup result
--EXTENSIONS--
phpser
--FILE--
<?php
function distinct_string_316(string $value): string {
    return substr($value . "\0", 0, strlen($value));
}

function collision_key_316(int $bits): string {
    $key = '';
    for ($i = 0; $i < 8; $i++) {
        $key .= ($bits & (1 << $i)) ? "\x01\x20" : "\x00\x41";
    }
    return $key;
}

// Each word is seen once, then again, which moves it into the dict.
function dict_list_316(array $words): array {
    return array_merge($words, $words);
}

// Six dict entries and no content lookup: no later string matches one by
// length and first byte.
$words = ['a', 'bb', 'ccc', 'dddd', 'eeeee', 'ffffff'];
$plain = dict_list_316($words);
$plain[] = 'ggggggg';
$blob = phpser_serialize($plain);
echo bin2hex($blob), "\n";
echo phpser_unserialize($blob) === $plain ? "no_lookup roundtrip OK\n" : "no_lookup roundtrip FAIL\n";

// The first content lookup comes after dict entry 5 and must find entry 5;
// the second reuses the map it built.
$dup = dict_list_316($words);
$same = $dup;
$dup[] = distinct_string_316('ffffff');
$dup[] = distinct_string_316('eeeee');
$same[] = 'ffffff';
$same[] = 'eeeee';
$dup_blob = phpser_serialize($dup);
echo bin2hex($dup_blob), "\n";
echo $dup_blob === phpser_serialize($same) ? "late_entry_dedup OK\n" : "late_entry_dedup FAIL\n";
echo phpser_unserialize($dup_blob) === $dup ? "late_entry roundtrip OK\n" : "late_entry roundtrip FAIL\n";

// 70 colliding dict entries before the first content lookup: building the
// map hits the collision cut-off, so the copy is written inline.
$keys = [];
for ($i = 0; $i < 70; $i++) {
    $keys[] = collision_key_316($i);
}
$coll = dict_list_316($keys);
$coll[] = distinct_string_316($keys[3]);
$coll_blob = phpser_serialize($coll);
echo bin2hex(substr($coll_blob, -20)), "\n";
echo strlen($coll_blob), "\n";
echo phpser_unserialize($coll_blob) === $coll ? "collision roundtrip OK\n" : "collision roundtrip FAIL\n";
?>
--EXPECT--
0106016102626203636363046464646405656565656506666666666666070d0c01610c0262620c036363630c04646464640c0565656565650c066666666666660500050105020503050405050c0767676767676767
no_lookup roundtrip OK
0106016102626203636363046464646405656565656506666666666666070e0c01610c0262620c036363630c04646464640c0565656565650c0666666666666605000501050205030504050505050504
late_entry_dedup OK
late_entry roundtrip OK
05450c1001200120004100410041004100410041
2613
collision roundtrip OK
