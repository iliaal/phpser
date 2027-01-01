--TEST--
phpser: the buffered and direct table column decoders preserve each wire tag and reject partial columns
--EXTENSIONS--
phpser
--FILE--
<?php
function vi351(int $n): string {
    $s = '';
    while ($n >= 128) { $s .= chr(($n & 127) | 128); $n >>= 7; }
    return $s . chr($n);
}
function zz351(int $n): string {
    return vi351($n < 0 ? -2 * $n - 1 : 2 * $n);
}
function table351(int $n, array $columns): string {
    return "\x02\x04\x01a\x01b\x03red\x04blue\x15" . vi351($n)
        . "\x02\x00\x01" . implode('', $columns);
}
function col351(int $tag, int $n): array {
    $bytes = chr($tag);
    $vals = [];
    for ($i = 0; $i < $n; $i++) {
        switch ($tag) {
            case 8:
                $v = ($i % 2 ? -1 : 1) * ($i * 131 + 3);
                $bytes .= zz351($v);
                break;
            case 9:
                $v = $i / 4 + 0.5;
                $bytes .= pack('e', $v);
                break;
            case 11:
                $v = $i % 2 ? 'red' : 'blue';
                $bytes .= chr($i % 2 ? 2 : 3);
                break;
            case 22:
                $v = -4096 + $i * 17;
                $bytes .= zz351($i ? 17 : $v);
                break;
            case 7:
                [$v, $wire] = match ($i % 7) {
                    0 => [null, "\x00"],
                    1 => [true, "\x02"],
                    2 => ['blue', "\x05\x03"],
                    3 => ['x', "\x0c\x01x"],
                    4 => [str_repeat('L', 50), "\x0c\x32" . str_repeat('L', 50)],
                    5 => [[1, 2], "\x08\x02\x02\x04"],
                    6 => [[1, 2], "\x08\x02\x02\x04"],
                };
                $bytes .= $wire;
                break;
        }
        $vals[] = $v;
    }
    return [$bytes, $vals];
}
function check351(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
foreach ([1, 2, 63, 64, 65, 128] as $n) {
    foreach ([8, 9, 11, 22, 7] as $first) {
        foreach ([8, 9, 11, 22, 7] as $second) {
            [$a, $av] = col351($first, $n);
            [$b, $bv] = col351($second, $n);
            $expected = array_map(fn($x, $y) => ['a' => $x, 'b' => $y], $av, $bv);
            $wire = table351($n, [$a, $b]);
            $value = phpser_unserialize($wire);
            check351($value === $expected, "$n/$first/$second");
            foreach ($value as $i => $row) {
                check351($row['a'] === $av[$i] && $row['b'] === $bv[$i], 'bucket lookup');
            }
            if ($n > 1 && $first === 11) {
                $value[0]['a'] .= '!';
                check351($value[1]['a'] === $av[1], 'string survives COW');
            }
            foreach ([1, 2, 3] as $cut) {
                check351(@phpser_unserialize(substr($wire, 0, -$cut)) === null,
                    "truncated final column $n/$first/$second/$cut");
            }
        }
    }
}
// Large table first column is buffered, small tables go straight to buckets.
// The malformed cell follows a nonempty valid prefix in each layout.
foreach ([8, 64, 65, 128] as $n) {
    foreach ([8 => "\x80\x80\x80\x80\x80\x80\x80\x80\x80\x80\x02",
              11 => "\x04", 22 => "\x80\x80\x80\x80\x80\x80\x80\x80\x80\x80\x02",
              7 => "\xff"] as $tag => $bad) {
        [$good, $gv] = col351(8, $n);
        foreach ([1, intdiv($n, 2), $n - 1] as $before) {
            [$prefix] = col351($tag, $before);
            [$tail] = col351($tag, $n - $before - 1);
            $broken = $prefix . $bad . substr($tail, 1);
            foreach ([[$broken, $good], [$good, $broken]] as $columns) {
                check351(@phpser_unserialize(table351($n, $columns)) === null,
                    "bad $n/$tag/$before");
                check351(phpser_unserialize(table351($n, [$good, $good]))
                    === array_map(fn($v) => ['a' => $v, 'b' => $v], $gv), 'decode after failure');
            }
        }
    }
    [$doubles] = col351(9, $n);
    check351(@phpser_unserialize(table351($n, [substr($doubles, 0, -1), ''])) === null,
        "short buffered/direct double column $n");
}
echo "OK\n";
?>
--EXPECT--
OK
