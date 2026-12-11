--TEST--
phpser: dense null lists keep mixed-list wire bytes and enforce depth
--EXTENSIONS--
phpser
--INI--
phpser.key=null-list-root-key-0123456789abcdef
--FILE--
<?php
$key = 'null-list-test-key-0123456789abcdef';
$nulls = array_fill(0, 256, null);
$ref = null;
$withRef = $sparse = $nulls;
$withRef[128] = &$ref;
unset($sparse[32], $ref);
$cases = [
    array_slice($nulls, 0, 63),
    array_slice($nulls, 0, 64),
    $nulls,
    ['readings' => $nulls],
    array_replace($nulls, [0 => false]),
    array_replace($nulls, [32 => false]),
    array_replace($nulls, [253 => 1]),
    array_replace($nulls, [255 => 1]),
    $withRef,
    $sparse,
];
$digest = hash_init('sha256');
$checked = 0;
foreach ($cases as $data) {
    $plain = phpser_serialize($data);
    $signed = phpser_serialize_signed($data, $key);
    $keyed = phpser_serialize_keyed($data, 'null-list');
    if (phpser_unserialize($plain) !== $data
        || phpser_unserialize_signed($signed, $key) !== $data
        || phpser_unserialize_keyed($keyed, 'null-list') !== $data) {
        throw new RuntimeException("Round trip changed case $checked");
    }
    hash_update($digest, $plain . $signed . $keyed);
    $checked++;
}
echo "$checked cases matched\n", hash_final($digest), "\n";
foreach ([510, 511] as $levels) {
    $value = $nulls;
    for ($i = 0; $i < $levels; $i++) $value = ['child' => $value];
    try {
        $wire = phpser_serialize($value);
        echo "encode accepted\n";
        var_dump(phpser_unserialize($wire) === $value);
    } catch (Exception $e) {
        echo $e->getMessage(), "\n";
    }
}
--EXPECT--
10 cases matched
3c02fc7b4a70ba7aac039b7f071361ae6863a5b02bc9bbc4e657f6a07ecd8a48
encode accepted
bool(true)
phpser: maximum nesting depth (512) exceeded
