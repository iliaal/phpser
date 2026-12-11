--TEST--
phpser: dense boolean lists retain exact wire bytes and depth behavior
--EXTENSIONS--
phpser
--INI--
phpser.key=boolean-list-root-key-0123456789abcdef
--FILE--
<?php
$key = 'boolean-list-test-key-0123456789abcdef';
$flags = array_map(static fn(int $i): bool => $i % 11 < 7, range(0, 255));
$cases = [
    array_slice($flags, 0, 63), array_slice($flags, 0, 64),
    array_fill(0, 64, false), $flags, ['flags' => $flags],
    array_replace($flags, [32 => null]), array_replace($flags, [255 => 1]),
    array_replace($flags, [190 => ['status' => true]]),
];
$ref = true;
$cases[8] = $flags;
$cases[8][128] = &$ref;
unset($ref);
$digest = hash_init('sha256');
foreach ($cases as $data) {
    $plain = phpser_serialize($data);
    $signed = phpser_serialize_signed($data, $key);
    $keyed = phpser_serialize_keyed($data, 'boolean-list');
    var_dump(phpser_unserialize($plain) === $data
        && phpser_unserialize_signed($signed, $key) === $data
        && phpser_unserialize_keyed($keyed, 'boolean-list') === $data);
    hash_update($digest, $plain . $signed . $keyed);
}
echo hash_final($digest), "\n";
foreach ([510, 511] as $levels) {
    $value = $flags;
    for ($i = 0; $i < $levels; $i++) $value = ['child' => $value];
    try {
        var_dump(phpser_unserialize(phpser_serialize($value)) === $value);
    } catch (Exception $e) {
        echo $e->getMessage(), "\n";
    }
}
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
253b9172aaff4f0d51c93022e23e176cb3fc9f18105d3d3b03b1d9da31f18961
bool(true)
phpser: maximum nesting depth (512) exceeded
