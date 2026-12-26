--TEST--
phpser: strings and keys that repeat as separate copies are stored once in larger payloads
--EXTENSIONS--
phpser
--FILE--
<?php

// Every call returns its own allocation, as json_decode() and database drivers do.
function own_325(string $value): string {
    return substr($value . "\0", 0, strlen($value));
}

// Number of dictionary entries, a varint after the version byte; also checks the
// round trip.
function entries_325(mixed $value): int|string {
    $blob = phpser_serialize($value);
    if (serialize(phpser_unserialize($blob)) !== serialize($value)) return 'DIFFERENT';
    $size = ord($blob[1]);
    return $size < 0x80 ? $size : ($size & 0x7f) | ord($blob[2]) << 7;
}

// A nested list, so that neither the column nor the list grouping sees the strings.
function nest_325(array $strings): array {
    return array_map(fn($string) => [1, own_325($string)], $strings);
}

function unique_325(int $count, string $prefix = 'unique'): array {
    return array_map(fn($i) => $prefix . $i, range(1, $count));
}

final class Row325 {
    public ?string $status = null;
    public ?string $city = null;
}

$rows = [];
for ($i = 0; $i < 200; $i++) {
    $row = new Row325;
    $row->status = own_325(['pending', 'paid', 'shipped'][$i % 3]);
    $row->city = own_325('City number ' . $i % 40);
    $rows[] = $row;
}
echo "objects: ", entries_325($rows), "\n";

// Rows of different shapes; a table takes only equal ones.
$items = [];
for ($i = 0; $i < 200; $i++) {
    $items[] = ['identifier' => $i, 'kind' => ['type' => 'kind ' . $i % 5]] + ($i % 2 ? ['optional' => 'yes'] : []);
}
$json = json_encode($items);
echo "json arrays: ", entries_325(json_decode($json, true)), "\n";
echo "json objects: ", entries_325(json_decode($json)), "\n";

echo "From 2048 bytes on:\n";
foreach ([2047, 2048] as $offset) {
    // 16 bytes besides the padding come before the first copy.
    $value = [1.5, str_repeat('p', $offset - 16), [own_325('repeated')], [own_325('repeated')]];
    echo "$offset: ", entries_325($value), "\n";
}

$pad = [str_repeat('p', 2100)];
echo "From 3 bytes on:\n";
foreach (['ab', 'abc', 'abcd', str_repeat('long', 5000)] as $string) {
    echo strlen($string), ": ", entries_325([$pad, ...nest_325([$string, $string])]), "\n";
}

echo "Under 16 repeats in 64 strings pause it for 448:\n";
foreach ([[15, 10], [16, 10], [16, 100], [15, 447], [15, 448]] as [$repeats, $skipped]) {
    $strings = unique_325(64 - 2 * $repeats);
    for ($i = 0; $i < $repeats; $i++) array_push($strings, "early$i", "early$i");
    array_push($strings, 'one more', ...unique_325($skipped, 'middle'));
    array_push($strings, 'late', 'late');
    echo "$repeats, $skipped: ", entries_325([$pad, ...nest_325($strings)]) - $repeats, "\n";
}

// "first" is long gone from the table of recent strings, not from the dictionary.
$strings = ['first', 'first'];
for ($i = 0; $i < 400; $i++) {
    array_push($strings, 'often' . $i % 4, 'often' . $i % 3, 'often' . $i % 2, ...unique_325(6, "group $i "));
}
echo "found again: ", entries_325([$pad, ...nest_325([...$strings, 'first', 'first'])]), "\n";

// Same length and same bytes wherever the hash reads: only a compare tells them apart.
$failed = [];
for ($at = 0; $at < 80; $at++) {
    $strings = [];
    foreach (['b', 'c', 'b', 'c', 'c', 'b', 'b', 'd', 'd'] as $byte) {
        $string = str_repeat('a', 80);
        $string[$at] = $byte;
        $strings[] = $string;
    }
    if (entries_325([$pad, ...nest_325($strings)]) === 'DIFFERENT') $failed[] = $at;
}
var_dump($failed);

// "kEz" and "kFY" have the same hash and length, and follow the same key.
$lists = [];
for ($i = 0; $i < 30; $i++) {
    $lists[] = ['first' => $i, $i % 3 ? 'kEz' : 'kFY' => 'v' . $i];
}
$json = json_encode([$pad, ...$lists, ['x' => [1]]]);
echo "colliding keys: ", entries_325(json_decode($json, true)), " ", entries_325(json_decode($json)), "\n";

// Two copies of a key get an entry each while the dictionary is tiny. Later lists
// take the index that followed last time, so both copies then use the first entry.
foreach (['array', 'object'] as $type) {
    [$one, $two] = [own_325('samekey'), own_325('samekey')];
    $list = function (string ...$keys) use ($type) {
        $list = array_fill_keys($keys, 1);
        return $type === 'array' ? $list : (object) $list;
    };
    $value = [1.5, $list('before'), $list('before'), $list($one), $list($one), $list($two), $list($two),
        ...$pad, [own_325('starts the table')], $list($one), $list($two)];
    entries_325($value) === 'DIFFERENT' && print("DIFFERENT\n");
    echo "$type: ", bin2hex(substr(phpser_serialize($value), -10)), "\n";
}

// A hook that changes a string already in the payload leaves the payload as it was.
class Hook325 {
    public function __serialize(): array {
        $GLOBALS['shared'][1][0][0] = 'X';
        $GLOBALS['shared'][2] = null;
        return ['copy' => own_325('mutable string')];
    }
    public function __unserialize(array $data): void {
        echo json_encode($data), "\n";
    }
}
$shared = [$pad, [own_325('mutable string')], [own_325('mutable string')], new Hook325, [own_325('mutable string')]];
$back = phpser_unserialize(phpser_serialize($shared));
unset($back[0], $back[3]);
echo json_encode($back), "\n";
?>
--EXPECT--
objects: 44
json arrays: 10
json objects: 11
From 2048 bytes on:
2047: 0
2048: 1
From 3 bytes on:
2: 0
3: 1
4: 1
20000: 1
Under 16 repeats in 64 strings pause it for 448:
15, 10: 0
16, 10: 1
16, 100: 0
15, 447: 0
15, 448: 1
found again: 5
array(0) {
}
colliding keys: 3 6
array: 13010103021301010302
object: 010203020a0001020302
{"copy":"mutable string"}
{"1":["mutable string"],"2":["mutable string"],"4":["mutable string"]}
