--TEST--
phpser: a malformed mangled property key fails the decode without a notice
--EXTENSIONS--
phpser
--INI--
phpser.key=mangled-key-test-key-0123456789abcdef
--FILE--
<?php
#[AllowDynamicProperties]
class P { public $a; protected $c = 1; private $d = 2; }
// __serialize without __unserialize: the data array becomes properties.
class M {
    protected $c = 1;
    private $d = 2;
    public function __construct(private array $data = []) {}
    public function __serialize(): array { return $this->data; }
}

$notices = [];
set_error_handler(function (int $no, string $msg) use (&$notices) {
    $notices[] = $msg;
    return true;
});

function show(string $label, $r, array &$notices): void {
    $out = is_object($r) ? json_encode((array) $r) : var_export($r, true);
    echo $label, ': ', $out, $notices ? ' notices: ' . implode(' | ', $notices) : '', "\n";
    $notices = [];
}

$keys = [
    'nul only'        => "\0",
    'two bytes'       => "\0P",
    'empty class'     => "\0\0c",
    'no second nul'   => "\0*\nc",
    'nul at last'     => "\0*c\0",
    'empty prop'      => "\0*\0",
    'long, no nul'    => "\0" . str_repeat('a', 70),
    'protected'       => "\0*\0c",
    'private'         => "\0%s\0d",
];

// Named-key object path (a dynamic property makes the encoder name every
// key): patch the protected key in P's wire layout.
$p = new P;
$p->dyn = 1;
$base = phpser_serialize($p);
$needle = chr(4) . "\0*\0c";
var_dump(substr_count($base, $needle));
foreach ($keys as $label => $k) {
    $k = sprintf($k, 'P');
    $bytes = str_replace($needle, chr(strlen($k)) . $k, $base);
    show("slot $label", phpser_unserialize($bytes), $notices);
}

// __serialize data applied as properties.
foreach ($keys as $label => $k) {
    $k = sprintf($k, 'M');
    show("data $label", phpser_unserialize(phpser_serialize(new M([$k => 5]))), $notices);
}

// Signed and keyed payloads of the same shape throw, with no notice first.
$bad = new M(["\0*\nc" => 5]);
$key = str_repeat('k', 32);
try {
    phpser_unserialize_signed(phpser_serialize_signed($bad, $key), $key);
} catch (Throwable $e) {
    show('signed ' . get_class($e), $e->getMessage(), $notices);
}
try {
    phpser_unserialize_keyed(phpser_serialize_keyed($bad, 'ctx'), 'ctx');
} catch (Throwable $e) {
    show('keyed ' . get_class($e), $e->getMessage(), $notices);
}
?>
--EXPECT--
int(1)
slot nul only: NULL
slot two bytes: NULL
slot empty class: NULL
slot no second nul: NULL
slot nul at last: NULL
slot empty prop: NULL
slot long, no nul: NULL
slot protected: {"a":null,"\u0000*\u0000c":1,"\u0000P\u0000d":2,"dyn":1}
slot private: {"a":null,"\u0000*\u0000c":1,"\u0000P\u0000d":2,"dyn":1}
data nul only: NULL
data two bytes: NULL
data empty class: NULL
data no second nul: NULL
data nul at last: NULL
data empty prop: NULL
data long, no nul: NULL
data protected: {"\u0000*\u0000c":5,"\u0000M\u0000d":2}
data private: {"\u0000*\u0000c":1,"\u0000M\u0000d":5}
signed Exception: 'phpser: signed payload failed to decode'
keyed Exception: 'phpser: signed payload failed to decode'
