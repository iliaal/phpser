--TEST--
phpser: table encoding stops on deferred scratch-allocation memory errors
--EXTENSIONS--
phpser
--FILE--
<?php
// Ordinary layouts and schema mismatch controls run on every build.
foreach ([1, 32, 33, 64, 128] as $cols) {
    $row = [];
    for ($i = 0; $i < $cols; $i++) $row["c$i"] = $i % 7;
    $rows = array_fill(0, 4, $row);
    foreach ([$rows, [$row, array_reverse($row, true)], ['nested' => $rows]] as $value) {
        if (phpser_unserialize(phpser_serialize($value)) !== $value
            || phpser_unserialize_signed(phpser_serialize_signed($value, 'test-key'), 'test-key') !== $value) {
            exit("FAIL: table control\n");
        }
    }
}
unset($row, $rows, $value);

if (PHP_INT_SIZE < 8 || PHP_OS_FAMILY !== 'Linux'
    || ini_get('memory_hard_limit_percent') === false
    || getenv('USE_ZEND_ALLOC') === '0') {
    echo "done\n";
    return;
}
if (!is_readable('/proc/self/maps') || !function_exists('proc_open')) {
    exit("FAIL: required Linux child-process support\n");
}
$module = null;
foreach (file('/proc/self/maps', FILE_IGNORE_NEW_LINES) as $mapping) {
    if (preg_match('~\s(/\S+/phpser\.so)$~', $mapping, $match)) {
        $module = $match[1];
        break;
    }
}
if ($module === null) exit("FAIL: located module\n");

function child(array $command): array {
    $p = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) exit("FAIL: child launch\n");
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($p), $out];
}
$code = <<<'CODE'
[$mode, $margin] = array_slice($argv, 1);
$row = [];
for ($i = 0; $i < 8192; $i++) $row["c$i"] = 1;
$rows = array_fill(0, 64, $row);
if ($mode === 'nested') {
    // Leave less than one tag's worst-case reservation in the 1 MiB body.
    // Falling back after the queued OOM would force another large allocation.
    $rows = [str_repeat('x', 1048564), $rows];
}
register_shutdown_function(static function () {
    echo 'shutdown: ', phpser_unserialize(phpser_serialize(42)) === 42 ? 'usable' : 'wrong', "\n";
});
gc_mem_caches();
if (ini_set('memory_hard_limit_percent', '101') === false) exit("FAIL: hard limit\n");
$limit = memory_get_usage(true) + (int)$margin;
if (ini_set('memory_limit', (string)$limit) === false) exit("FAIL: memory limit\n");
echo "start $limit\n";
$wire = match ($mode) {
    'plain', 'nested' => phpser_serialize($rows),
    'signed' => phpser_serialize_signed($rows, 'test-key'),
    'keyed' => phpser_serialize_keyed($rows, 'test'),
};
echo "returned\n";
CODE;

$prefix = ['/usr/bin/env', 'USE_ZEND_ALLOC=0', 'USE_TRACKED_ALLOC=1', PHP_BINARY, '-n'];
[$status, $available] = child([...$prefix, '-r', 'echo memory_get_usage() > 0 ? "tracked" : "unavailable";']);
if ($status !== 0 || !in_array($available, ['tracked', 'unavailable'], true)) {
    exit("FAIL: tracked allocator probe ($status) $available\n");
}
if ($available === 'tracked') {
    // Tight margins put the first deferred error in each successive allocation:
    // 8192 key pointers, 8192 type masks, then 8192 * 64 cell pointers.
    foreach (['plain', 'signed', 'keyed', 'nested'] as $mode) {
        $cases = $mode === 'nested' ? [[1108576, 65536], [1138576, 32768]]
            : [[60000, 65536], [90000, 32768], [4250000, 4194304]];
        foreach ($cases as [$margin, $bytes]) {
            [$status, $out] = child([
                ...$prefix, '-d', "extension=$module", '-d', 'memory_limit=128M',
                '-d', 'phpser.key=test-0123456789abcdef0123456789abcdef',
                '-r', $code, '--', $mode, (string)$margin,
            ]);
            if ($status !== 255 || !preg_match('/^start (\d+)$/m', $out, $match)
                || !str_contains($out, "Allowed memory size of {$match[1]} bytes exhausted")
                || !str_contains($out, "tried to allocate $bytes bytes")
                || !str_contains($out, 'shutdown: usable')
                || str_contains($out, 'Hard memory limit') || str_contains($out, 'returned')) {
                echo "FAIL $mode/$margin ($status)\n$out";
            }
        }
    }
}
echo "done\n";
?>
--EXPECT--
done
