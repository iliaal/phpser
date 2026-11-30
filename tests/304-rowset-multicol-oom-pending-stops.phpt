--TEST--
phpser: multi-column ROWSET stops after a pending memory_limit error
--DESCRIPTION--
A pre-sized row with several scalar columns cannot allocate more buckets after
its first insert. The decoder must stop before allocating another row when PHP
has queued a soft memory_limit error.
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (getenv('USE_ZEND_ALLOC') === '0' && getenv('USE_TRACKED_ALLOC') !== '1') {
    die('skip memory_limit requires Zend allocator');
}
$v = PHP_VERSION_ID;
if ($v < 80235 || ($v >= 80300 && $v < 80336)
    || ($v >= 80400 && $v < 80427) || ($v >= 80500 && $v < 80512)) {
    die('skip memory_limit errors are not deferred on this PHP release');
}
?>
--INI--
memory_limit=128M
memory_hard_limit_percent=200
--FILE--
<?php
register_shutdown_function(function () {
    echo "shutdown\n";
});
function vi(int $value): string {
    $out = '';
    while ($value >= 128) {
        $out .= chr(($value & 127) | 128);
        $value >>= 7;
    }
    return $out . chr($value);
}
function rowset(int $rows): string {
    $frame = "\x02\x07";
    for ($col = 0; $col < 7; $col++) {
        $frame .= "\x01" . chr(ord('a') + $col);
    }
    $frame .= "\x14" . vi($rows) . "\x07\x00\x01\x02\x03\x04\x05\x06";
    return $frame . str_repeat("\x00", $rows * 7);
}
$small = phpser_unserialize(rowset(1000), ['allowed_classes' => false]);
echo count($small) === 1000 && count($small[0]) === 7
    ? "control OK\n" : "control failed\n";
unset($small);
phpser_unserialize(rowset(1200000), ['allowed_classes' => false]);
echo "no fatal\n";
?>
--EXPECTF--
control OK

Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
