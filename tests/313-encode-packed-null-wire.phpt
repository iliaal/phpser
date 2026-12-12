--TEST--
phpser: dense null-led lists keep mixed-list wire bytes and enforce depth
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
$nullable = array_replace($nulls, [29 => true, 33 => false, 110 => true]);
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
    array_slice($nullable, 0, 63),
    array_slice($nullable, 0, 64),
    ['readings' => $nullable],
    array_replace($nullable, [255 => true]), // Boolean tail.
    array_replace($nulls, [253 => false]), // Scalar remainder after null groups.
    array_replace($nullable, [29 => 'offline']), // First cell of non-null group.
    array_replace($nullable, [150 => 1]),
    array_replace($nullable, [253 => 1]),
    array_replace($nullable, [255 => 1]),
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
foreach ([[$nulls, 510], [$nulls, 511], [$nullable, 510], [$nullable, 511]] as [$value, $levels]) {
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
19 cases matched
076caf99f0e743c551a9110c28808c663279b81bac955b436c3b788e1b36b1fb
encode accepted
bool(true)
phpser: maximum nesting depth (512) exceeded
encode accepted
bool(true)
phpser: maximum nesting depth (512) exceeded
