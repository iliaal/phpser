--TEST--
phpser: dynamic object properties stop after a pending memory_limit error
--DESCRIPTION--
NULL values take the scalar decode fast path. A TAG_OBJECT with many distinct
dynamic properties must stop inserting after PHP queues a soft memory_limit
error. A dictionary-only control at each limit proves the header can decode.
--EXTENSIONS--
phpser
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open disabled');
}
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
memory_limit=256M
--FILE--
<?php
function vi(int $value): string {
    $out = '';
    while ($value >= 128) {
        $out .= chr(($value & 127) | 128);
        $value >>= 7;
    }
    return $out . chr($value);
}
$dir = sys_get_temp_dir() . '/phpser-302-' . md5(__DIR__);
@mkdir($dir);
$count = 50000;
$dict = "\x01" . vi($count + 1) . "\x08stdClass";
$props = '';
for ($i = 1; $i <= $count; $i++) {
    $key = 'p' . $i;
    $dict .= vi(strlen($key)) . $key;
    $props .= vi($i) . "\x00";
}
$full = $dict . "\x0a\x00" . vi($count) . $props;
$control = $full;
$control[strlen($dict)] = "\x00";
file_put_contents("$dir/full.bin", $full);
file_put_contents("$dir/control.bin", $control);
file_put_contents("$dir/child.php", <<<'PHP'
<?php
register_shutdown_function(function () { echo "shutdown\n"; });
$frame = file_get_contents($argv[1]);
gc_mem_caches();
if (ini_set('memory_limit', $argv[2]) === false) {
    echo "limit rejected\n";
    exit(1);
}
$value = phpser_unserialize($frame, ['allowed_classes' => false]);
echo 'decoded=', count((array) $value), "\n";
PHP);
$php = getenv('TEST_PHP_EXECUTABLE') ?: PHP_BINARY;
$extra = (string) getenv('TEST_PHP_EXTRA_ARGS');
function run_case(string $path, int $limit): array {
    global $php, $extra, $dir;
    $cmd = escapeshellarg($php) . " -n $extra -d display_errors=1 -d html_errors=0"
        . ' -d memory_limit=128M -d memory_hard_limit_percent=200 '
        . escapeshellarg("$dir/child.php") . ' ' . escapeshellarg($path)
        . ' ' . escapeshellarg((string) $limit);
    $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($process), $output];
}
$controls = 0;
$soft = 0;
$hard = 0;
$unexpected = 0;
foreach ([4, 5, 6] as $mb) {
    $limit = $mb * 1024 * 1024;
    [$status, $output] = run_case("$dir/control.bin", $limit);
    if ($status !== 0 || !str_contains($output, "decoded=0\n")) {
        continue;
    }
    $controls++;
    [$status, $output] = run_case("$dir/full.bin", $limit);
    if ($status === 137 || str_contains($output, 'Hard memory limit')) {
        $hard++;
    } elseif ($status !== 0 && str_contains($output, 'Allowed memory size')
        && str_contains($output, "shutdown\n")) {
        $soft++;
    } elseif ($status !== 0) {
        $unexpected++;
    }
}
echo 'control=', $controls > 0 ? 'OK' : 'missing', "\n";
echo 'soft=', $soft > 0 ? 'OK' : 'missing', "\n";
echo 'hard=', $hard === 0 ? 'none' : 'found', "\n";
echo 'unexpected=', $unexpected === 0 ? 'none' : 'found', "\n";
?>
--CLEAN--
<?php
$dir = sys_get_temp_dir() . '/phpser-302-' . md5(__DIR__);
foreach (glob("$dir/*") as $file) {
    @unlink($file);
}
@rmdir($dir);
?>
--EXPECT--
control=OK
soft=OK
hard=none
unexpected=none
