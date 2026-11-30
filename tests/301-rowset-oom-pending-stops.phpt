--TEST--
phpser: ROWSET stops allocating rows after a pending memory_limit error
--DESCRIPTION--
A NULL cell takes the scalar decode fast path. A large ROWSET must stop
building rows when PHP queues a soft memory_limit error, so the request ends
with the ordinary fatal and runs shutdown instead of hitting the hard limit.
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
$small = "\x02\x01\x01a\x14" . vi(1000) . "\x01\x00" . str_repeat("\x00", 1000);
echo count(phpser_unserialize($small, ['allowed_classes' => false])) === 1000
    ? "control OK\n" : "control failed\n";
$rows = 1200000;
$frame = "\x02\x01\x01a\x14" . vi($rows) . "\x01\x00" . str_repeat("\x00", $rows);
$frame = str_pad($frame, 8 * 1024 * 1024, "\x00");
phpser_unserialize($frame, ['allowed_classes' => false]);
echo "no fatal\n";
?>
--EXPECTF--
control OK

Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown
