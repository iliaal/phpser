--TEST--
phpser: string-cache resize corpus keeps its wire digest and round-trips
--EXTENSIONS--
phpser
--FILE--
<?php
require __DIR__ . '/288-string-cache-corpus.inc';
// Digest of the corpus, the same with the 2x cache growth of the builds before
// 27daed0; string_cache_corpus_digest() also checks every round trip.
var_dump(string_cache_corpus_digest() === 'a85a76706dd475217e0dbc078da5dceacfa99f08d08ec67e2fd483f7ed69215e');
?>
--EXPECT--
bool(true)
