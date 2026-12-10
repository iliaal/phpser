--TEST--
phpser: packed string lists reserve for the dictionary's index width
--EXTENSIONS--
phpser
--FILE--
<?php
function encodeStatusPage(array $labels, int $count): void {
    $states = [];
    $nlabels = count($labels);
    for ($i = 0; $i < $count; ++$i) {
        $states[] = $labels[(($i * 17) ^ ($i >> 5)) % $nlabels];
    }
    $data = ['labels' => $labels, 'order' => array_reverse($labels), 'states' => $states];
    phpser_serialize($data);
    memory_reset_peak_usage();
    $start = memory_get_usage();
    $bytes = phpser_serialize($data);
    $peak = memory_get_peak_usage() - $start;

    // The large list uses the small dictionary. Leave room for allocator
    // size classes; the old five-byte bound exceeded this by a wide margin.
    $checkPeak = $count >= 65536 && PHP_INT_SIZE === 8 && !PHP_DEBUG
        && getenv('USE_ZEND_ALLOC') !== '0' && $peak > 0;
    printf("%d %s %s\n", $nlabels, hash('sha256', $bytes),
        phpser_unserialize($bytes) === $data
        && (!$checkPeak || $peak < 7 * strlen($bytes)) ? 'OK' : 'FAIL');
}

encodeStatusPage(['queued', 'running', 'passed', 'skipped', 'failed', 'cancelled', 'review', 'published'], 65536);
foreach ([127, 128, 129] as $count) {
    $labels = [];
    for ($i = 0; $i < $count; ++$i) {
        $labels[] = sprintf('status_%03d', $i);
    }
    encodeStatusPage($labels, 420);
}
?>
--EXPECT--
8 9f409b54f348e14ccf926aa161c9136c148cbb0e55def30448edaf1be9ea0b97 OK
127 4511ff05f83f5366f38a5b1225ad4cac6ff23ab0bbcb8446a383730ddd38ae52 OK
128 486b07da2ad1812f0736ee99333a7ad8a5563f185e2742b0356359cdcdb12255 OK
129 f3209e992b64d8e9a0c2b004ca54cf775ceece710696bb42bb2ebaefa50c6286 OK
