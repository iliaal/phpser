--TEST--
phpser: alternating dictionary decode does not write protected interned strings
--EXTENSIONS--
phpser
opcache
--INI--
opcache.enable_cli=1
opcache.protect_memory=1
opcache.file_update_protection=0
--SKIPIF--
<?php
if (!function_exists('opcache_get_status') || PHP_OS_FAMILY === 'Windows') {
    die('skip protected OPcache not available');
}
?>
--FILE--
<?php
$a = 'phpser protected alternate status first';
$b = 'phpser protected alternate status second';
$wire = "\x01\x02" . chr(strlen($a)) . $a . chr(strlen($b)) . $b
    . "\x0b\x10" . str_repeat("\x00\x01", 8);
$decoded = phpser_unserialize($wire);
if ($decoded !== array_merge(...array_fill(0, 8, [$a, $b]))) {
    throw new RuntimeException('wrong decoded values');
}
// Both literals are interned in protected OPcache storage; writing either
// reference counter would fault. Keep the comparison above as a value check.
debug_zval_dump($decoded[0], $decoded[1]);
?>
--EXPECT--
string(39) "phpser protected alternate status first" interned
string(40) "phpser protected alternate status second" interned
