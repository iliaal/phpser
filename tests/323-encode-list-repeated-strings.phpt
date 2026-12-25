--TEST--
phpser: lists of few distinct strings, with or without nulls, store repeated strings once
--EXTENSIONS--
phpser
--FILE--
<?php

// Every call returns its own allocation, as database drivers do for each cell.
function own_323(?string $value): ?string {
    return $value === null ? null : substr($value . "\0", 0, strlen($value));
}

function own_list_323(array $values): array {
    return array_map('own_323', $values);
}

function same_323($value): bool {
    return serialize(phpser_unserialize(phpser_serialize($value))) === serialize($value);
}

function dict_size_323(array $value): int {
    return ord(phpser_serialize($value)[1]);
}

// Dictionary of two, then one index per cell.
$list = own_list_323(array_merge(...array_fill(0, 16, ['ab', 'cd'])));
echo bin2hex(phpser_serialize($list)), "\n";
var_dump(same_323($list));

// With nulls: "ab" goes through the dictionary, "cd" occurs once and stays
// inline. The list may start with either type.
$nulls = array_fill(0, 28, null);
echo bin2hex(phpser_serialize(own_list_323(['ab', ...$nulls, 'ab', 'cd', 'ab']))), "\n";
echo bin2hex(phpser_serialize(own_list_323([...$nulls, 'ab', 'cd', 'ab', null]))), "\n";
var_dump(same_323(own_list_323(['ab', ...$nulls, 'ab', 'cd', 'ab'])));
var_dump(same_323(own_list_323([...$nulls, 'ab', 'cd', 'ab', null])));

$words = ['pending', 'running', 'stopped', 'expired', 'refused', 'blocked', 'shipped', 'invalid', 'ordered'];
$cycle = function (int $distinct, int $count, bool $null_led = false) use ($words): array {
    $values = $null_led ? [null] : [];
    while (count($values) < $count) {
        $values[] = $words[count($values) % $distinct];
    }
    return own_list_323($values);
};

// Dictionary entries by length and by number of distinct strings.
foreach ([[3, 31], [3, 32], [3, 33], [1, 32], [7, 32], [8, 32], [9, 32]] as [$distinct, $count]) {
    $list = $cycle($distinct, $count);
    $null_led = $cycle($distinct, $count, true);
    echo "$distinct distinct in $count: ", dict_size_323($list), ' and ', dict_size_323($null_led), ' entries, ',
        same_323($list) && same_323($null_led) ? 'same' : 'DIFFERENT', "\n";
}

// Without nulls, a string that occurs once gets an entry too.
$list = $cycle(7, 40);
$list[20] = own_323('ordered');
var_dump(dict_size_323($list), same_323($list));

// With nulls and no repeats: no dictionary entry.
var_dump(dict_size_323(own_list_323([null, ...array_slice($words, 0, 8), ...$nulls])));

// Another type in the middle or at the end keeps the generic path.
foreach ([1, 1.5, true, ['x']] as $other) {
    $middle = $last = $null_led = $cycle(3, 40);
    $middle[20] = $last[39] = $null_led[20] = $other;
    $null_led[0] = null;
    var_dump(max(array_map('dict_size_323', [$middle, $last, $null_led])) === 0
        && same_323($middle) && same_323($last) && same_323($null_led));
}
$list = $cycle(3, 40);
$list[21] = &$list[20];
$copy = phpser_unserialize(phpser_serialize($list));
$copy[20] = 'changed';
var_dump(same_323($list), $copy[21]);

// Every length around the 8- and 16-byte comparisons, with one byte changed at
// each position, and lengths that share their first and last bytes.
$failed = [];
for ($length = 1; $length <= 26; $length++) {
    for ($at = 0; $at < $length; $at++) {
        $a = str_repeat('a', $length);
        $b = $a;
        $b[$at] = 'b';
        $list = own_list_323(array_merge(...array_fill(0, 12, [$a, $b, $a . 'a'])));
        if (!same_323($list) || dict_size_323($list) !== 3) $failed[] = "$length/$at";
    }
}
var_dump(implode(' ', $failed));
var_dump(same_323(own_list_323(array_merge(...array_fill(0, 8, ['', "\0", "\0\0", "\0\0\0", "\0\0\0\0", null])))));

// Lengths around the 1,024-byte stack buffer, with a long single-use string.
foreach ([1023, 1024, 1025, 3000] as $count) {
    $list = $cycle(7, $count);
    $null_led = $cycle(7, $count, true);
    $null_led[1] = $null_led[$count - 1] = str_repeat('L', 5000);
    $long = $null_led;
    $long[$count - 1] = str_repeat('M', 5000);
    $ninth = $list;
    $ninth[$count - 1] = 'eighth';
    $ninth[$count - 2] = 'ninth';
    echo "$count: ", same_323($list) && same_323($null_led) && same_323($long) && same_323($ninth)
        ? 'same' : 'DIFFERENT', "\n";
}

// One-, two- and three-byte dictionary indices: the payload ends in 45,000
// equal cells, each an index and, with nulls, a tag before it.
foreach ([1, 127, 128, 16383, 16384] as $index) {
    $names = [];
    for ($i = 0; $i < $index; $i++) {
        $names[] = "name$i";
    }
    foreach ([[], [null]] as $lead) {
        $value = [$names, array_reverse($names), own_list_323([...$lead, ...array_fill(0, 45000, 'pending')])];
        $blob = phpser_serialize($value);
        for ($width = 1; $width < 6; $width++) {
            if (str_ends_with($blob, str_repeat(substr($blob, -$width), 45000))) break;
        }
        echo "index $index: $width byte(s), ", same_323($value) ? 'same' : 'DIFFERENT', "\n";
    }
}

// Without nulls, a cell reserves room for its index only, not for a tag too.
$list = $cycle(1, 262144);
$before = memory_get_usage();
memory_reset_peak_usage();
$blob = phpser_serialize($list);
var_dump(memory_get_peak_usage() - $before < 1000000);

// The nesting limit is the one a list with too many distinct strings has.
$limit = function (array $value): int {
    for ($depth = 1; $depth < 600; $depth++) {
        $value = [$value];
        try {
            phpser_serialize($value);
        } catch (Exception $e) {
            if (!str_contains($e->getMessage(), 'maximum nesting depth')) throw $e;
            return $depth;
        }
    }
    return -1;
};
$ids = own_list_323(array_map(fn($i) => "id$i", range(1, 40)));
var_dump(dict_size_323($ids) === 0 && $limit($cycle(3, 40)) === $limit($ids));

$list = $cycle(4, 100);
var_dump(phpser_unserialize_signed(phpser_serialize_signed($list, 'k'), 'k') === $list);
?>
--EXPECT--
01020261620263640b200001000100010001000100010001000100010001000100010001000100010001
bool(true)
0101026162072005000000000000000000000000000000000000000000000000000000000005000c0263640500
010102616207200000000000000000000000000000000000000000000000000000000005000c026364050000
bool(true)
bool(true)
3 distinct in 31: 0 and 0 entries, same
3 distinct in 32: 3 and 3 entries, same
3 distinct in 33: 3 and 3 entries, same
1 distinct in 32: 1 and 1 entries, same
7 distinct in 32: 7 and 7 entries, same
8 distinct in 32: 8 and 8 entries, same
9 distinct in 32: 9 and 9 entries, same
int(8)
bool(true)
int(0)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
string(7) "changed"
string(0) ""
bool(true)
1023: same
1024: same
1025: same
3000: same
index 1: 1 byte(s), same
index 1: 2 byte(s), same
index 127: 1 byte(s), same
index 127: 2 byte(s), same
index 128: 2 byte(s), same
index 128: 3 byte(s), same
index 16383: 2 byte(s), same
index 16383: 3 byte(s), same
index 16384: 3 byte(s), same
index 16384: 4 byte(s), same
bool(true)
bool(true)
bool(true)
