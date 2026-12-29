--TEST--
phpser: inline strings and keys of every short length decode from any place in the frame
--EXTENSIONS--
phpser
--FILE--
<?php
function vi_337(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function str_337(string $s): string {
    return "\x0c" . vi_337(strlen($s)) . $s;
}

// Frames that hold $s in each place an inline string can be, followed by $nulls
// one-byte nulls, and the values they stand for.
function frames_337(string $s, int $nulls): array {
    $v = str_337($s);
    $tail = str_repeat("\x00", $nulls);
    $n = vi_337(2 + $nulls);
    $padding = array_fill(0, $nulls, null);
    $rows = [['a' => [true], 'b' => $s], ['a' => $s, 'b' => [true]]];
    foreach ($padding as $null) $rows[] = ['a' => null, 'b' => null];
    $pairs = '';
    $map = ["k$s" => $s];
    for ($i = 0; $i < $nulls; $i++) {
        $pairs .= "\x00" . vi_337(2 * $i) . "\x00";
        $map[$i] = null;
    }
    return [
        'list' => ["\x01\x00\x07$n\x02$v$tail", [true, $s, ...$padding]],
        'columns' => ["\x01\x02\x01a\x01b\x15$n\x02\x00\x01\x07\x07\x01\x02$v$tail\x07$v\x07\x01\x02$tail", $rows],
        'map' => ["\x01\x00\x06" . vi_337(1 + $nulls) . "\x02" . vi_337(1 + strlen($s)) . "k$s$v$pairs", $map],
    ];
}

$bytes = "0\x001.5\xff\x80\x0c\x02 'text' \x7f\r\n\x1f past 31 bytes, and then a few more";
$frames = $wrong = $accepted = 0;
foreach ([...range(0, 40), 60] as $length) {
    $s = substr($bytes, 0, $length);
    // The short-string code copies whole 8-byte steps. In the list, they end one byte
    // past the frame, at its end and one byte before that.
    $step = 8 - $length % 8;
    foreach ([0, 1, $step - 1, $step, $step + 1, 40] as $nulls) {
        foreach (frames_337($s, $nulls) as $name => [$frame, $value]) {
            $frames++;
            if (serialize(phpser_unserialize($frame)) !== serialize($value)) {
                $wrong++;
                echo "WRONG $name, length $length, $nulls nulls\n";
            }
            // Every frame that stops early is refused.
            if ($nulls > 1) continue;
            for ($cut = strlen($frame) - 1; $cut > 0; $cut--) {
                if (@phpser_unserialize(substr($frame, 0, $cut)) !== null) $accepted++;
            }
        }
    }
}
echo "$frames frames, $wrong wrong, $accepted cut frames accepted\n";

// A length that is one byte past the end.
foreach ([1, 31, 32, 127] as $claimed) {
    var_dump(@phpser_unserialize("\x01\x00\x07\x01\x0c" . chr($claimed) . str_repeat('x', $claimed - 1)));
}

// The byte after the string is the property index 0x35, a digit, so a string that
// lost its closing NUL converts to another number.
$names = '';
for ($i = 1; $i <= 0x35; $i++) $names .= "\x04" . sprintf('p%03d', $i);
foreach ([1, 7, 8, 15, 16, 23, 24, 31] as $length) {
    $digits = str_repeat('1', $length);
    $object = phpser_unserialize("\x01\x36\x08stdClass$names\x0a\x00\x02\x01" . str_337($digits)
        . "\x35" . str_337(str_repeat('z', 40)));
    if ($object->p001 !== $digits || (float) $object->p001 !== (float) $digits
        || $object->p053 !== str_repeat('z', 40)) echo "WRONG NUMBER at $length\n";
}

// A length spread over two bytes, which phpser itself never writes below 128, takes
// the general code. Both ways keep the same amount of memory.
function kept_337(int $length, int $size_bytes): int {
    $size = $size_bytes === 1 ? chr($length) : chr($length | 128) . "\x00";
    $frame = "\x01\x00\x07\x40" . str_repeat("\x0c$size" . str_repeat('m', $length), 64);
    $before = memory_get_usage();
    $value = phpser_unserialize($frame);
    if (implode('', $value) !== str_repeat('m', 64 * $length)) echo "WRONG VALUE at $length\n";
    return memory_get_usage() - $before;
}
kept_337(0, 1);
kept_337(0, 2);
foreach (range(0, 39) as $length) {
    if (kept_337($length, 1) !== kept_337($length, 2)) echo "DIFFERENT MEMORY at $length\n";
}

// Changing one decoded string leaves an equal one alone.
$pair = phpser_unserialize("\x01\x00\x07\x04" . str_repeat(str_337('shared?'), 4));
$pair[0][0] = 'S';
$pair[1] .= '!';
echo implode(' ', $pair), "\n";
?>
--EXPECT--
756 frames, 0 wrong, 0 cut frames accepted
NULL
NULL
NULL
NULL
Shared? shared?! shared? shared?
