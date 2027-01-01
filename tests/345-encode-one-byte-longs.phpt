--TEST--
phpser: one-byte integer lists preserve exact wire bytes, affine selection and mixed values
--EXTENSIONS--
phpser
--INI--
phpser.key=one-byte-list-key-0123456789abcdef
--FILE--
<?php
function vi345(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function check345(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected encoding or decoded value');
}
function bytes345(array $v): string {
    return "\x01\x00\x08".vi345(count($v)).implode('',array_map(
        fn($x)=>chr($x < 0 ? -2*$x-1 : 2*$x),$v));
}
$hash = hash_init('sha256');
function record345(mixed $v): void {
    global $hash;
    $wire = phpser_serialize($v);
    check345(serialize(phpser_unserialize($wire)) === serialize($v));
    hash_update($hash, strlen($wire).':'.$wire);
}
foreach ([4,7,8,9,31,63,64,65,127,128,129,256,257,8192] as $n) {
    $list = [];
    for ($i=0; $i<$n; $i++) $list[] = (($i*37+($i>>2)*13)%128)-64;
    $list[1] = $list[0]; // Non-affine at every tested length.
    check345(phpser_serialize($list) === bytes345($list));
    record345($list);
    record345(['id'=>42,'adjustments'=>$list]);
    $key = str_repeat('K', 32);
    check345(phpser_unserialize_signed(phpser_serialize_signed($list,$key),$key) === $list);
    check345(phpser_unserialize_keyed(phpser_serialize_keyed($list,'small'),'small') === $list);
    foreach (array_unique([0,1,7,intdiv($n,2),$n-2,$n-1]) as $pos) {
        if ($pos >= $n) continue;
        foreach ([-65,64,-8193,8192,-2147483647 - 1,2147483647,null,false,true,0.0,'0',[]] as $other) {
            $v = $list;
            $v[$pos] = $other;
            record345($v);
            record345(['adjustments'=>$v]);
        }
    }
    record345(array_fill(0,$n,0));
    record345(range(-64,-64+$n-1));
    record345(array_map(fn($i)=>1000000+($i%7),range(0,$n-1)));
}
echo hash_final($hash), "\n";
?>
--EXPECT--
33d997e4db78f9a2eb2dd2409dcd9710ec588f57ae5f8185d5f1e61749341780
