# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Wide-table encoding stops after a deferred PHP memory-limit error while
  allocating column keys, type masks or cell pointers, freeing the gathered
  scratch storage without retrying the same list through the generic encoder.

### Changed

- Share the five table-column decoding loops between buffered and direct
  row layouts, retaining their separate partial-column cleanup behavior.

## [0.12.1] - 2027-01-01

### Performance

- Dense integer lists of at least 64 cells that do not select affine
  encoding now skip delta sizing when their first, middle and last cells
  fit a single zigzag-varint byte and a two-ended scan validates every cell
  (-64 through 63). Plain integer runs with an exact one-byte-per-cell
  payload, including shorter runs, write bytes directly. Encoding 8,192
  generated signed inventory adjustments used 61.5% less CPU, positive
  small quantities 65.2% less, and a record wrapping the adjustments 62.8%
  less (median paired reductions of seven alternating process pairs,
  PHP 8.4.28, AMD EPYC 9V74 Linux x86-64). Wide, mixed-width, short and
  delta controls showed no reliable gain; a late non-integer control
  showed a noisy 15.1% median slowdown. Wire bytes and values are unchanged.

- Dense lists of at least 64 elements below the depth limit with equal null
  or double endpoints now reserve the exact mixed payload if the second,
  middle and penultimate samples contain only nulls or doubles and establish
  both types, and the full list validates. Encoding 8,192 generated nullable
  temperature readings with `phpser_serialize()` took 11.95 µs instead of
  26.72 µs with double endpoints (55.3% less median CPU time), and 12.20 µs
  instead of 40.93 µs with null endpoints (70.2% less), across nine alternating
  process pairs on PHP 8.4.28, AMD EPYC 9V74 Linux x86-64. A record wrapping
  the same readings took 12.41 µs instead of 34.91 µs (64.4% less). The
  opposite-endpoint, homogeneous and mixed-type controls showed no reliable
  gain; wire bytes and decoded values are unchanged.

- Inside arrays and objects, inline strings and array keys of up to 31 bytes, which `phpser_serialize()` writes for text it stores once, decode with a fixed-size copy and allocation, unless the payload ends right after them. For a 1,000-row PDO SQLite result with an id, a name, an email, a city, a price and a date, `phpser_unserialize()` took 72.8 µs instead of 89.0 µs, for a list of its emails 8.8 µs instead of 12.0 µs and for a map from email to name 29.7 µs instead of 32.8 µs (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.60GHz). Lists of 32-byte strings showed no clear change. Decoded values, their memory and rejected payloads are unchanged.
- Decoding packed string lists batches references for a prefix of eight
  identical one-byte dictionary indices at a time. Synthetic dispatch-status
  lists with 4,096 entries in groups of 512 took 8.45 µs instead of 12.60 µs
  per `phpser_unserialize()` decode and release (19.7% median paired CPU
  reduction, 11 randomized pairs, PHP 8.4.28, AMD EPYC 9V74 Linux x86-64).
  A 16,384-entry list with the same grouping took 28.22 instead of 39.63 µs
  (29.4% median paired reduction). Alternating entries and short or
  misaligned runs showed no reliable gain; groups of three had a noisy
  11.5% paired slowdown. Direct typed table-column decoders are unchanged.
  The common packed-list decoder is also used by signed and keyed decode,
  session and APCu; wire bytes, values and rejected frames are unchanged.
- Packed-string list decoding also batches references for eight-cell
  prefixes with two repeating one-byte dictionary indices, after an
  initial grouped prefix if present. Both indices and all bytes are
  validated before acquiring references. Decoding and releasing 8,192
  generated alternating shipment status cells used 57.6% less CPU,
  a grouped-to-alternating list 45.8% less and a record wrapping the
  alternating list 53.3% less (median paired reductions over seven
  alternating process pairs, PHP 8.4.28, AMD EPYC 9V74 Linux x86-64).
  Grouped, three-cycle, short and wide-index controls showed no reliable
  difference; unique strings had a noisy 12.4% median paired slowdown.
  Wire bytes, values and rejected payloads are unchanged.
- Dense lists of at least 64 elements below the depth limit, whose first,
  second, middle, penultimate and last cells sample only integers or nulls
  and include both types, reserve the exact mixed-list payload after
  validating every cell. Encoding an 8,192-reading synthetic nullable
  inventory-adjustment channel with `phpser_serialize()` took 19.30 µs
  instead of 35.97 µs (46.3% less CPU time, medians of seven alternating
  process pairs, PHP 8.4.28, AMD EPYC 9V74 Linux x86-64). Mixed-type and
  homogeneous controls retain their original writer; timings were noisy
  and no general speedup is claimed. Wire bytes and values are unchanged.
  The validation walks in from both ends, so a list with another type near
  its end falls back early: with one string 17 cells before the end of
  4,096, encoding takes 25.4 µs as in 0.12.0 instead of 31.7 µs (medians of
  25 rounds, PHP 8.5.13, Intel Core i9-13950HX Linux x86-64).
- Nested lists of rows with the same keys decode faster: a table of up to 64 rows decodes its first column without a buffer and, from the fourth repeat of one of the 16 key lists that decoding remembers, copies a prepared row if it has up to 64 columns, as single arrays already did. `phpser_unserialize()` of 200 posts with 2 to 4 tags each took 35.85 µs instead of 40.26 µs, 200 orders with 2 to 5 lines each 39.39 µs instead of 44.76 µs, and a category tree of 341 nodes 18.30 µs instead of 20.26 µs (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.60GHz). Lists of 65 and of 1,000 rows showed no clear change. Decoded values and rejected payloads are unchanged.
- Nested lists of rows can encode faster when an earlier list of rows had the same columns, in payloads past 2,048 body bytes: the column names are first compared with those that followed last time. For decoded JSON, `phpser_serialize()` of 200 orders with 2 to 4 lines each took 32.0 µs instead of 36.3 µs, 200 posts with tags and comments 68.4 µs instead of 74.9 µs, and simdjson's `citm_catalog.json` 421 µs instead of 448 µs (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.30GHz).
  Nested lists that gain nothing, for example because their columns keep changing, took 3 to 6% longer in the same test. Decoded values are unchanged.

### Fixed

- Before PHP 8.6, a session save in which a serialization hook throws no longer
  stores an empty session. ext/session writes an empty string when a serializer
  returns nothing, so the handler now stores the encode-failure marker, and the
  next `session_start()` warns and destroys the session instead of silently
  starting an empty one. The earlier data is still lost. PHP 8.6+ skips the
  write and keeps it.
- Arrays with many integer keys that share their low bits, such as 1,500
  multiples of 4,096 or time-ordered 64-bit ids, decode again instead of being
  rejected. Payloads already stored decode too. See SECURITY.md for what this
  means when decoding untrusted input.
- Large lists of objects whose class has `__serialize()` but no `__unserialize()`
  decode again instead of being rejected, for example 140,000 objects that
  return an empty array. Payloads already stored decode too, unless the returned
  data is still too large for the decoder, as when 100 objects return the same
  3,000-element array. For such data `phpser_serialize()` now throws instead of
  returning a payload that cannot be decoded, and the session handler warns and
  stores its encode-failure marker. Defining `__unserialize()` avoids the limit.
- Lists of thousands of objects whose private property names, which include the
  class name, are longer than 128 bytes decode again instead of being rejected.
  Names up to 256 bytes no longer count against the decoder's work allowance.

## [0.12.0] - 2026-12-28

### Changed

- In payloads past 2,048 body bytes, strings and array keys of three or more bytes that repeat as separate copies, as in `json_decode()` results and lists of objects from a database, are now stored once while at least a quarter of the recent strings repeat. For `json_decode($json, true)` of simdjson's 632 KB `twitter.json`, the payload takes 145,028 instead of 410,478 bytes, `phpser_unserialize()` took 306 µs instead of 357 µs and kept 1.30 MB instead of 1.93 MB, and `phpser_serialize()` took 324 µs instead of 254 µs. For 1,000 objects with a status and a city in separate copies, it is 63,505 instead of 79,339 bytes, 55 µs instead of 67 µs to decode and 89 µs instead of 61 µs to encode (median of 11 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.30GHz). A payload can grow slightly when the repeated strings are short. Decoded values are unchanged, and 0.11.0 reads the new payloads.
- In the same payloads, a dynamic property or array key is first compared with the one that followed the same key last time, before it is looked up. `phpser_serialize()` of simdjson's `citm_catalog.json` decoded into objects took 806 µs instead of 1,196 µs (same setup as above).
- The two string groupings below, and the one for table columns without nulls, now take up to 255 distinct strings instead of 8, if those are at most half of the cells and start repeating early. For a 1,000-row PDO SQLite result with an id, a total and a `city` column of 30 values, `phpser_serialize()` took 14.5 µs instead of 15.9 µs and `phpser_unserialize()` 20.6 µs instead of 29.1 µs, and the payload takes 10,398 instead of 22,311 bytes; the column alone, from `PDO::FETCH_COLUMN`, took 5.5 µs instead of 7.4 µs, 1.9 µs instead of 9.7 µs and 1,377 instead of 13,290 bytes (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.30GHz). Data that turns out too varied pays for the unused scan: 9.9 µs instead of 6.6 µs to encode 1,000 cells whose last 400 are all different. Decoded values are unchanged, and 0.11.0 reads the new payloads.
- Below the depth limit, a dense list of 32 or more strings, or strings and nulls, with one to eight distinct strings stores each string that occurs at least twice as one dictionary entry, even when every cell has its own copy, as `PDO::FETCH_COLUMN` returns them. A 1,000-row SQLite `status` column with four values takes 1,041 instead of 10,005 bytes; `phpser_serialize()` took 3.0 µs instead of 5.7 µs, `phpser_unserialize()` 1.5 µs instead of 8.6 µs and the decoded list kept 20,712 instead of 56,536 bytes (median of 41 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.30GHz). A payload can grow when the repeated strings are very short or when the new entries push later dictionary indices past 127. Decoded values are unchanged, and 0.11.0 reads the new payloads.
- In columnar tables below the depth limit, a column that holds nulls, one to eight distinct strings and nothing else stores each string found in two or more cells as one dictionary entry, even when every cell has its own copy, as database drivers return them. A 1,000-row PDO SQLite result with an id, a total and a nullable `coupon` column (four values, a quarter null) takes 5,648 instead of 11,564 bytes, and `phpser_unserialize()` took 23.4 µs instead of 29.2 µs and kept 396,792 instead of 423,672 bytes; `phpser_serialize()` took 18.6 µs instead of 17.7 µs (median of 41 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.30GHz). A payload can grow when the repeated strings are very short or when the new entries push later dictionary entries past index 127. Decoded values are unchanged, and 0.11.0 reads the new payloads.
- Decoding `TAG_PACKED_MIXED` lists of at least two elements and `TAG_PACKED_MIXED` columns in columnar tables decodes `null`, boolean, integer, double and dictionary-string cells with local cursor and dictionary variables instead of going through `decode_value_hot()` per element; 0- or 1-element lists, inline strings, containers and references still use their existing decode paths. Decoding 16,384 nulls, 8,192 booleans, 8,192 nullable integers, 8,192 nullable doubles and a 2,000-row table with four mixed scalar columns with `phpser_unserialize()` took 15.64 µs instead of 29.17 µs (-46.4% time), 7.85 µs instead of 13.72 µs (-42.8% time), 21.93 µs instead of 35.72 µs (-38.6% time), 12.42 µs instead of 18.01 µs (-31.1% time) and 59.96 µs instead of 67.98 µs (-11.8% time) (median of 5 interleaved processes, 9 reps per process, PHP 8.4.27, Linux x86-64, Intel Xeon Processor, `-g -O2`). Wire bytes, decoded values and rejected payloads are unchanged.
- Decoding a columnar table reuses the previous row's array when a row's string-list cell repeats that row's bytes, instead of building a copy. Decoding the `bench.php` `rowset_distinct_1000` shape with `phpser_unserialize()` took 43.7 µs instead of 64.6 µs and kept 429,280 instead of 644,632 bytes (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.10GHz). Wire bytes and decoded values are unchanged.
- When the top-level array passed to `phpser_serialize()` is also held elsewhere, as a passed variable is, strings with one reference under it no longer go through the encoder's pointer cache on that array's own walk, unless an array between them and the top is itself shared or immutable. Encoding the `bench.php` `dto_1000`, `catalog` and `rowset_1000` shapes took 54.8 µs instead of 65.3 µs, 62.5 µs instead of 73.2 µs and 33.9 µs instead of 38.3 µs (median of 5 runs of 31 samples, PHP 8.3.6, Intel Xeon Processor @ 2.30GHz, Linux x86-64). Wire bytes change only for a payload that reaches its top array again; decoded values are unchanged.
- The encoder builds its dictionary content map only when a lookup gets past its filters, which now also check a string's first byte and length together. Encoding the `bench.php` `jwks` shape with `phpser_serialize()` took 331 ns instead of 416 ns (median of 5 runs of 31 samples, PHP 8.3.6, Intel Xeon @ 2.30GHz, Linux x86-64). A payload holding a separate equal copy of one of four or more dictionary strings still builds it. Wire bytes are unchanged.
- Dense lists of at least 64 nulls and doubles with one null and one double
  at opposite ends reserve their existing mixed-list payload once below the
  depth limit. Encoding an 8,192-sample temperature channel with missing
  readings took 8.59 µs instead of 58.40 µs with `phpser_serialize()`
  (PHP 8.4.28, AMD EPYC 9V74 Linux x86-64). Wire bytes and decoded values
  are unchanged.
- Decoding reuses the duplicate- and numeric-key check for a key list that an earlier array or table in the same payload already passed. Decoding the `bench.php` `eloquent_coll_30` and `wallet` shapes with `phpser_unserialize()` took 18.44 µs instead of 21.94 µs and 92.97 µs instead of 108.22 µs (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.10GHz). Decoded values and rejected payloads are unchanged.
- Decoding remembers 16 instead of 4 key lists per payload, so that nested arrays of more shapes skip the duplicate- and numeric-key check when a shape returns. From its fourth repeat on, an array with up to 64 keys starts as a copy of a prepared hash table instead of linking each key. `phpser_unserialize()` of simdjson's `twitter.json`, decoded into arrays, took 150 µs instead of 173 µs, 300 nested orders with optional parts 139 µs instead of 163 µs, and 1,000 12-column rows keyed by id 70 µs instead of 81 µs (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.30GHz). Decoded values and rejected payloads are unchanged.
- Decoding checks a key list of 4 to 64 keys for duplicates with a small stack table instead of comparing every pair or, from 33 keys on, building a hash table. This covers `phpser_unserialize()`, `phpser_unserialize_signed()`, `phpser_unserialize_keyed()`, the session handler and the APCu serializer. `phpser_unserialize()` of simdjson's `twitter.json`, decoded into arrays, took 221 µs instead of 306 µs, and 300 records with 20 of 26 optional fields each took 56 µs instead of 114 µs (median of 21 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.10GHz). Lists of two, three or 65 keys showed no clear change (within 3%). Decoded values and rejected payloads are unchanged.
- Dense lists of at least 64 nulls now write their existing mixed-list tags in one fill when the encoder is below the depth limit. Encoding a sensor snapshot with eight offline channels and 16,384 slots per channel took 140.14 µs instead of 567.25 µs in `phpser_serialize()` on Linux x86-64 (AMD EPYC 9V74, PHP 8.4.28). Wire bytes and decoded values are unchanged.
- When the encoder packs a table of four or more rows into columns, all-integer columns reserve the selected plain or delta payload size. A 16,384-row ledger used 16% less peak PHP memory on Linux x86-64 (1,590,208 to 1,328,064 bytes). Wire output and decoded values are unchanged.
- Packed string lists encoded entirely as existing dictionary indices reserve for the current index width. A 65,536-entry status page used 332,096 instead of 594,240 bytes of peak PHP memory on PHP 8.4, AMD EPYC 9V74 x86-64 Linux. Wire bytes and decoded values are unchanged.
- In columnar tables with at least 64 rows, fill a string column in one
  pass when every cell refers to the same string already assigned a one-byte
  dictionary index. Serializing 4,096 dispatch rows with repeated lane labels
  took 144.28 → 99.07 µs on AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28).
  Wire bytes and decoded values are unchanged.
- Encoding dense integer lists of four or more values now reserves the selected plain or delta payload size rather than ten bytes per integer. Wire output and decoded values are unchanged.
- Encoding, decoding, `phpser_serialize_signed()` and `phpser_serialize_keyed()` and their unserialize counterparts, the APCu serializer, and the signed session handler take less time. The encoder defers array duplication and pinning until a userland hook can run, and emits dense packed and unshared associative arrays in dedicated loops; the decoder reads varints inline and caches class layouts per request; keyed calls and the APCu serializer cache the HMAC-SHA256 inner and outer midstates of `phpser.key` and of the last derived subkey per thread, instead of a copy of the key and the subkey. On aarch64 (Neoverse-N1, PHP 8.4.28 NTS), the `ab.php` rowset, DTO, Eloquent collection and wallet shapes take 21-40% less encode time and 15-32% less decode time, packed arrays 9-15% less encode time, small and medium keyed values 20-31% less encode time, APCu stores 15-22% less and fetches 7-14% less, and signed session encode and decode 49% and 41% less. Dense packed decode, `deep_50` encode and top-level scalar encode moved less than 1.2%. The 24 plain and signed benchmark payloads keep their sizes.
- Encoding a table whose rows all share one refcounted array holding only scalars no longer duplicates that array in memory. Wire output and decoded values are unchanged.
- Dense lists of 64 or more booleans write the existing one-byte tags into a single reserved buffer when the encoder is below its depth limit. Encoding an 8,192-flag availability snapshot with `phpser_serialize()` took 7.56 µs instead of 29.46 µs on PHP 8.4.28, Linux x86-64 (AMD EPYC 9V74). Wire bytes and decoded values are unchanged.
- Dense lists of at least 64 cells that start with a boolean and contain only
  booleans and nulls now write their mixed-list tags into one reserved buffer
  below the depth limit. Serializing an availability snapshot with 8,192
  flags took 5.25 µs instead of 45.92 µs on AMD EPYC 9V74 Linux x86-64
  (PHP 8.4.28), with identical wire bytes and decoded values.
- Dense lists of at least 64 cells that start with null and contain only
  nulls and booleans now write their mixed-list tags into one reserved buffer
  below the depth limit. Serializing a status snapshot with 8,192 readings
  took 5.60 µs instead of 50.99 µs on AMD EPYC 9V74 Linux x86-64
  (PHP 8.4.28), with identical wire bytes and decoded values.
- A string that a `__serialize()` or other encode hook builds and returns with no other reference, such as a `format('Y-m-d')` or `strtoupper()` result, is no longer deduplicated against equal strings in the first 2,048 body bytes, or where too few strings repeat for the grouping above, so payloads that repeat such strings can grow. Decoded values are unchanged.
- Classify dense lists that start with a float four type checks at a time, falling back to mixed encoding when a non-float appears. Encoding a 65,536-reading temperature list took 56.15 instead of 71.94 µs in `phpser_serialize()` on PHP 8.4.28, AMD EPYC 9V74 Linux x86-64. Wire bytes are unchanged.
- The columnar table encoder reuses the previous row's string grouping and
  dictionary lookup when consecutive cells refer to the same string instance.
  In `phpser_serialize()`, 16,384 rows grouped by current and previous
  status took 315.32 → 200.49 µs on AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28).
  Wire bytes and decoded values are unchanged.

### Performance

- Mixed packed lists of at least 64 values now decode leading null and float
  elements directly before falling back to general scalar dispatch. Decoding
  10,000 nullable floats (10% null) took 27.31 instead of 48.27 µs in
  `phpser_unserialize()` (40% median paired reduction across 15 alternating
  processes, and 13.7% fewer Callgrind instructions; PHP 8.5.13, Linux x86-64,
  Intel Core i9-13950HX). Wire bytes and decoded values are unchanged; database
  rowsets (including nullable float columns), DTOs and heterogeneous mixed lists
  showed no clear gain.
- Mixed packed lists of at least 64 values now decode their leading null and
  boolean tags in groups of eight, falling back at the first group containing
  another tag. Decoding a cached availability snapshot of eight independent
  channels with 8,192 nullable flags each took 72.35 instead of 110.00 µs in
  `phpser_unserialize()` (34% less; median of 17 paired processes, AMD EPYC 9V74
  Linux x86-64, PHP 8.4.28). Wire bytes and decoded values are unchanged;
  mixed non-boolean lists, rowsets and numeric-list controls showed no clear gain.
- `phpser_unserialize()` sizes the property table of a `stdClass` object once and stores its properties directly. simdjson's `twitter.json`, decoded into objects, took 213 µs instead of 346 µs, 1,000 objects with four properties 71 µs instead of 100 µs, and 200 with 20 properties 34 µs instead of 73 µs.
  (Median of 41 processes, PHP 8.3.6, Linux x86-64, Intel Xeon Processor @ 2.10GHz.) Subclasses and other classes decode as before, 1,000 objects of a `stdClass` subclass in 101 µs instead of 100 µs. Decoded values are unchanged.

### Fixed

- Decoding a columnar table with many rows, an array with many keys or an object with many properties now stops at a pending memory_limit error, so the request ends with the memory_limit fatal instead of the process exiting at the hard limit (PHP 8.2.35, 8.3.36, 8.4.27, 8.5.12 and later).
- Decoding no longer throws a `TypeError` ("Cannot assign null to property") when a typed property holds a reference to the array that contains its object, as after `$item->list = &$list; $list[] = $item;`. This affected `phpser_unserialize()`, the signed and keyed decoders and the session handler. Payloads already stored decode too.
- A PHP reference that only one slot holds no longer decodes as a reference shared between copies when a shared ancestor array reaches it twice, so writing through one copy no longer changes the others. It encodes as its value, as COW separation treats it, unless its value is the array that holds it, which COW separation keeps as a reference.
- Passing live `ArrayObject` storage directly to `phpser_serialize()` no longer reads freed memory when a `__serialize()` hook, directly or in a nested value, appends to that `ArrayObject` and grows its storage.
- `make test` no longer fails `tests/257-offheap-string-oom-pending.phpt` when PHP scans a directory for additional INI files, such as `/etc/php.d`. The test's child PHP read that directory and printed a startup warning for each extension it could not load from the build's `modules/` directory.
- `phpser_unserialize()` returns `null` without an `E_NOTICE` ("Illegal" or "Corrupt member variable name") when an object of a class that declares properties carries a malformed `\0`-prefixed property key; the signed and keyed decoders throw without it.

## [0.11.0] - 2026-11-20

### Added

- PHP 8.6 prebuilt binaries, built against PHP 8.6.0: Windows (TS/NTS, x86 and x64), Linux glibc (x86_64, arm64), and macOS arm64.

### Changed

- `phpser_serialize()`, `phpser_serialize_signed()` and `phpser_serialize_keyed()` write a top-level null, bool, int, float, or string of at most 4 GiB straight into the result, without the encoder's string cache, dictionary or intermediate body buffer. On Linux x86-64 (GCC 14), the `bench.php --extended` `string_15` and `int_single` shapes take 52-56% less encode time, a 4 KiB string 55% less and a 1 MiB string 91% less; signed encodes of the same small values take 7-17% less. Arrays, objects, references and strings over 4 GiB take the general path as before. Wire output and decoded values are unchanged.
- The encoder's per-call string cache grows 4x instead of 2x while it has 2048 or fewer slots; above that it still doubles. An encode whose cache starts at 2048 or fewer slots (32 without a size hint) and caches more distinct strings than that starting size skips intermediate resizes: 2,239 strings take 5 resizes and 1,360 re-inserts instead of 9 and 4,080. One that resizes but caches no more than its starting size (17 to 32 strings without a hint) does the same single resize into a table twice as large. On the `bench.php --extended` app shapes, `catalog` takes 26-28% less encode time, `eloquent_model` 11-13%, `wallet` 8-12% and `eloquent_coll_30` 3-5%; the other measured shapes moved less than 4%. The cache can end up twice its previous size; at 1,025 entries that is 64 KiB more peak memory on 64-bit builds. Wire output and decoded values are unchanged.
- Decoder string dictionaries allocate only their declared pointer slots, avoiding an unused sentinel slot and an extra allocator page at page-sized boundaries. Wire output and decoded values are unchanged.
- Repeated object, reference, and shared-array identities no longer grow the encoder identity table when it is half full, avoiding an unnecessary allocation and rehash. Wire output and decoded values are unchanged.
- An `allowed_classes` option that is neither an array nor a bool now throws `TypeError` instead of `ValueError` on every supported PHP version, including 8.2 and 8.3, matching native `unserialize()`. Code that catches `ValueError` for this case must catch `TypeError`.

### Fixed

- Windows builds no longer refuse to start on a PHP patch release older than the one they were built against. The startup version check added in 0.10.2 now applies only on Linux and macOS, where a missing symbol would otherwise end the process mid-request; on Windows a missing symbol already fails when the DLL loads. The 0.10.2 and 0.10.3 Windows DLLs refuse to start on any earlier patch of their minor, so on Windows upgrade PHP to the latest patch or install the next release.
- On ZTS builds, `session.auto_start=1` with `session.serialize_handler=phpser` no longer crashes the first request on each new thread (FrankenPHP, embed SAPI); ext/session decoded the stored session before phpser had set up the thread.
- On PHP 8.3 and later, encoding throws the engine's "Maximum call stack size" `Error` and decoding rejects the payload when the C stack runs low, instead of crashing; this covers deep nesting on small thread stacks, such as musl's 128 KiB default, and `__serialize()` methods that call `phpser_serialize()` recursively. The session handler warns and stores its encode-failure marker instead, as it does for over-deep values; when a nested `__serialize()` hook runs out of stack during the request-end auto-save, the engine still reports the uncaught `Error`, as it does for any exception thrown by a hook there.
- A ZTS thread released through `ts_free_thread()` now wipes its cached signing keys and derived subkeys before its thread-local storage is freed; before, only the thread running module shutdown wiped its copy.
- Encoding an object with many properties, one whose `__sleep()` returns a long member list, or rows that share a wide string-key schema now stops at a pending memory_limit error, so the request ends with the memory_limit fatal instead of the process exiting at the hard limit (PHP 8.2.35, 8.3.36, 8.4.27, 8.5.12 and later).
- A long `allowed_classes` list passed to the unserialize functions now stops being copied at a pending memory_limit error, so the request ends with the memory_limit fatal instead of the process exiting at the hard limit (same PHP versions).
- Match native `allowed_classes` option-type errors and PHP 8.4+ stringable entries and exact diagnostics, including PHP 8.6 embedded-NUL names. Retain the allowlist during string conversion; PHP 8.2/8.3 keep their string-only entry restriction.
- Reject invalid class names in `allowed_classes` with `ValueError` on PHP 8.4 and later, matching native `unserialize()`, before any decode hooks run. This applies to plain, signed, and keyed decoding; PHP 8.2 and 8.3 behavior is unchanged.
- On PHP 8.6, `__sleep` warnings and the anonymous-class "Serialization of ... is not allowed" exception now print names with embedded NUL bytes in full, as native `serialize()` does; phpser cut them at the first NUL, so a duplicate protected member was reported as `""`.

## [0.10.3] - 2026-11-01

### Fixed

- Call `unserialize_callback_func` for object classes that autoloading cannot find, as native `unserialize()` does; frameworks that throw there to turn a stale cached class into a cache miss got an incomplete object or `null` instead.
- Autoloaders that run during a phpser decode now get their own `serialize()`/`unserialize()` reference tables, as with native `unserialize()`; a nested call could emit or resolve back-references against the outer table.
- Correct the security support table to reflect the latest-minor-only policy for 0.10.x.

## [0.10.2] - 2026-10-30

### Security

- Decoding a positional object of a class denied by `allowed_classes` no longer lowercases and hashes its whole class name again for each object. A 1 MB payload that repeated a long class name could take a minute of CPU (CWE-400; contributed by Nicolas Grekas).
- Encode no longer reads freed heap when a `__serialize` hook deletes a later row of a top-level `ArrayObject` or `ArrayIterator` storage array. The columnar path now pins top-level rows like nested ones (CWE-416; contributed by Nicolas Grekas).
- `phpser_serialize_signed()` and `phpser_unserialize_signed()` mark their `$key` parameter with `#[\SensitiveParameter]`, so exception traces no longer contain the signing key (CWE-532; contributed by Nicolas Grekas).

### Changed

- On PHP 8.3+, the extension refuses to start when the running PHP is an older patch release than the one it was compiled against, with a startup warning naming both versions, instead of loading and later ending the process with an undefined-symbol error. PHP reports `Unable to start phpser module` and exits; install a build for the running PHP version or build from source.
- Linux and macOS prebuilt binaries are built against PHP 8.4.27 and 8.5.12, so they include the memory_limit stop described under 0.10.0, and require PHP 8.4.27+ or 8.5.12+. On an earlier patch the extension refuses to start with the warning above; PIE still selects the prebuilt binary there, so build from source on those patches.

### Fixed

- Building phpser statically into a ZTS PHP no longer fails to link with a duplicate `_tsrm_ls_cache` symbol.

## [0.10.1] - 2026-10-26

### Fixed

- The 0.10.0 Linux and macOS prebuilt binaries failed on PHP 8.4 releases before 8.4.27 and 8.5 releases before 8.5.12 with an undefined-symbol error (`smart_str_ferealloc`), because they were compiled against the newest patch release; source builds were unaffected. Prebuilt binaries now compile against the oldest patch release of each PHP minor (8.4.1, 8.5.0), so they omit the memory_limit stop described under 0.10.0; build from source to get it on 8.4.27+ and 8.5.12+.

## [0.10.0] - 2026-10-26

### Changed

- **Compatibility change:** encoding `Closure` and other objects marked not serializable now throws an `Exception`, matching native `serialize()`, instead of silently encoding `NULL`. Nested occurrences abort the entire frame across plain, signed, keyed, C API, and session encoding. Resource handling is unchanged. Callers must handle the exception before writing cache values. Sessions are affected too: on PHP 8.5 and earlier, an explicit save (for example `session_write_close()`) of a session that holds such an object throws and stores an empty session, so the whole session is lost on the next request; PHP 8.6+ skips the write and keeps the previous data, and an automatic save at shutdown ends the request with an uncaught exception. Check `$_SESSION` for closures before upgrading.

### Fixed

- Fixed a use-after-free when a nested serialization callback resets a lazy proxy on PHP 8.4+ (reported by Henry Paradiz).
- On PHP 8.2.35, 8.3.36, 8.4.27, and 8.5.12, `phpser_serialize()`, `phpser_serialize_signed()`, and `phpser_serialize_keyed()` stop encoding, and `phpser_unserialize()`, `phpser_unserialize_signed()`, `phpser_unserialize_keyed()`, the session handler, and the APCu serializer stop decoding, once a memory_limit error is pending. The request ends with the ordinary memory_limit fatal and runs its shutdown functions, instead of allocating up to the hard limit and exiting the process. A payload whose declared element count or string length would size an allocation past memory_limit ends the same way, before that allocation is made, including a payload in APCu shared memory.

### Documentation

- Include keyed decoding in the class-allowlist, failure-signaling, and recursion-depth contracts throughout the README and security guide.
- Source installation instructions locate the active PHP configuration instead of assuming `/etc/php/conf.d`, and distinguish CLI from server SAPIs.
- On 32-bit builds, `phpser_unserialize_signed()` and `phpser_unserialize_keyed()` throw an `Exception` for out-of-range wire integers, where `phpser_unserialize()` returns `null`.
- String dictionary promotion and per-encode string cache memory are described as implemented.
- Session serializer support follows the target PHP's `HAVE_PHP_SESSION` for both `phpize` and `Makefile.dev` builds, and registration requires a startup load.

### For contributors

- A/B benchmarks average the two middle samples for even repetition counts, matching `bench.php`; both harnesses retain fractional median GC counters.
- `bench.php --html` names the reference column actually measured instead of always naming igbinary.
- `Makefile.dev` requires `PHP_SRC` to point at a configured php-src tree instead of defaulting to `~/php-src-8.4-opt`; run `make -f Makefile.dev clean` after changing `PHP_SRC`, `CC`, `CFLAGS`, or `LDFLAGS`.

## [0.9.0] - 2026-10-13

### Added

- `apc.serializer=phpser` APCu serializer, registered when phpser and APCu load at startup.
- `phpser.key` INI setting signs APCu values and keyed payloads with HMAC-SHA256 bound to a per-store context; keys under 32 bytes fail closed.
- `phpser_serialize_keyed()` and `phpser_unserialize_keyed()` sign with `phpser.key`.
- `php_phpser_api.h` C API (`phpser_api_serialize()`, `phpser_api_unserialize()`, `phpser_api_version()`) for other extensions; failed verification returns its own code.
- `phpinfo()` reports keyed signing status and APCu serializer registration, a startup `php` binding, and whether APCu has called phpser in the process.

### Changed

- On GCC and Clang, `phpser.so` exports only `get_module` and the C API.

### Fixed

- Loading phpser with `dl()` no longer registers its session serializer, which ext/session would keep calling after the module unloads.

## [0.8.0] - 2026-10-13

### Added

- `phpser.session_key` INI setting signs session frames with HMAC-SHA256 bound to the session ID; tampered, unsigned, and cross-session blobs are rejected before decoding, and keys under 32 bytes fail closed. `phpinfo()` reports signing as enabled, disabled, invalid, or inactive.

### Fixed

- Forked GC benchmark samples that exit without a result now mark only their serializer cell as unavailable instead of aborting the extended report.
- `ab.php` clamps `BENCH_ITERS` to at least 1.

## [0.7.1] - 2026-10-11

### Security

- Legacy SPL handlers inherit the decoder's class allowlist and nesting limit; native serialization contexts are restored after exceptions and fatal errors.
- Failed or skipped wakeup hooks suppress object destructors, and failed reference decoding leaves valid cleanup state. Nested reference wrappers are rejected before construction.
- Empty associative arrays reuse immutable storage. TABLE/ROWSET rows and fallback object-property copies share a bounded allocation allowance; large encoder inputs fall back to ordinary array tags.
- Long-key comparisons and bucket walks consume a cumulative work budget. Encoder dictionary collisions disable content deduplication while preserving pointer reuse and round-trips.
- Re-encoding shared arrays behind object references no longer expands their logical tree repeatedly; object identity and property-reference aliases are preserved.
- SECURITY.md distinguishes allocation and key-work limits from uncached class resolution, application hooks, and recursive walks of decoded graphs.

### Performance

- Plain objects (no `__sleep`, `__serialize`, or `__unserialize`) keep the positional `TAG_OBJECT_SLOTS` form after `get_object_vars()`, `foreach`, or `var_dump()` builds their property table.

### Changed

- Objects with a built property table follow the positional rules of untouched ones: a class missing at decode keeps only its name, a property inserted mid-class misplaces values (TypeError when types clash), and hooks that mutate later properties see the tail snapshot.

### Fixed

- Lazy ghosts and proxies with `__sleep` encoded their uninitialized properties; they now initialize first, as `serialize()` does.
- `__sleep` names that `serialize()` omits (parent-private, static, virtual, missing, repeated) are omitted with the same warnings.
- Autoloader exceptions abort decoding immediately; enum constant-evaluation failures propagate without dereferencing an invalid case.
- Legacy and magic object tags enforce class serialization restrictions. Unmangled declared properties resolve to their slots, and virtual properties cannot be shadowed by wire data.
- Numeric keys passed to `__unserialize` follow native array semantics. Arrays from internal classes with numeric string keys use ordinary array tags, and integer keys sharing hash buckets round-trip within the work budget.
- Decode pin cleanup retains its fallback in release builds.
- Resource compatibility guidance distinguishes native `int(0)` from phpser's `null`; neither restores the original resource handle.

### For contributors

- `Makefile.dev` supports in-tree PHP builds and tracks header dependencies without conflicting with phpize's generated Makefile.
- Benchmarks honor zero warmup iterations, clamp sample iterations to at least one, retry interrupted child waits, and keep failed samples local to their serializer cell.

## [0.7.0] - 2026-09-29

### Performance

- Decode adds one GC root per result instead of one per object; retained DTO batches with GC on decode 29-31% faster.
- Pointer-shared nested arrays encode once and decode as one refcounted table; a 1000-row rowset decodes 30% faster in 429 KB instead of 645 KB.
- Signed payloads use ARMv8 or SHA-NI SHA-256 and a per-thread key cache; `phpser_unserialize_signed()` is 53-85% faster on aarch64.
- Encoded payloads are allocated at exact size; a held 19-byte payload costs 48 bytes instead of 256.
- Wrapped payloads (`['data' => $rows, 'ttl' => 60]`) encode 5-9% faster from a better-sized intern cache.
- Scalars and small arrays decode 3-16% faster and shuffled integer arrays 15% faster from lower fixed decode costs.

### Changed

- New v2 wire tag `0x18 SHARED_ARRAY`; 0.6.x readers reject payloads that use it, 0.7.0 reads every 0.6.x payload.
- `phpinfo()` reports the HMAC SHA-256 backend and, for `ext/hash`, why it fell back.

### For contributors

- `bench.php --extended` covers single values, wrapped and signed payloads, GC-on retained decode, and Laravel-app shapes.
- Tests 132-157 cover decode GC roots, shared arrays, HMAC vectors, exact-size frames, and app-shaped round trips; CI adds a Linux arm64 lane.

## [0.6.2] - 2026-09-04

### Security

- Class-typed slots are now verified on decode. A payload smuggling a wrong-class
  object into a typed property is rejected instead of installed silently.
- Session reads of scalar or object payloads now fail instead of silently starting
  an empty session. The engine logs the failure and destroys the session.
- Signed and session payloads with trailing bytes are now rejected. Unsigned decode
  still tolerates them.

### Fixed

- Unknown classes now decode to `__PHP_Incomplete_Class` with the name preserved.
  Positional DTOs with an unavailable class decode to a property-less incomplete.
- Failed session encodes from coder limits persist a tombstone marker, so the next
  read fails loudly instead of resuming an empty session.
- `SECURITY.md` supported versions now track 0.6.x. The README documents the
  corrupt-input triple signal, the encode memory contract, and the id-claim rule.

### Changed

- `bench.php` now matches the published methodology: 35 timed reps, a warmup pass,
  GC held off during timing, median reported with IQR spread.

### For contributors

- Oracle rollup: 075 asserts warning-free null, 102 pins the pre-mutation snapshot,
  060/099 gain truncation/throw canaries, 097 pins v2 boundaries, 080 covers sessions.

## [0.6.1] - 2026-08-30

### Security

- Decode rejects `TAG_ASSOC_DICT`/`TAG_ROWSET`/`TAG_TABLE` frames with numeric-string or duplicate schema keys, which no real array produces; the old fallback routed them through an unbudgeted integer-key hash chain for quadratic decode from a bounded frame (CWE-400).
- Encode no longer reads freed heap when a `__serialize` hook mutates a live `ArrayObject`/`ArrayIterator` storage array it is walking; the generic walk copies a shared nested table and the columnar path pins each row before running hooks (CWE-416).

### For contributors

- `config.m4` and `config.w32` no longer define `HAVE_PHP_SESSION`; php-src's own session extension already provides it, and the header probe gating the duplicate never matched, so the session dependency was declared in a branch that never ran.

## [0.6.0] - 2026-08-04

### Performance

- Decode installs a typed property without the engine verify call when the value's type already matches the declared type exactly; same-class DTO batches decode ~13% faster (aarch64).
- `TAG_TABLE` decode builds row hashtables from a bucket template computed once per table instead of paying a hash insert per cell; rowsets decode ~15% faster (aarch64).
- Encode pre-sizes the string-intern cache from the top-level element count, skipping the per-doubling grow and rehash cascade; object and rowset encode 3-9% faster (aarch64) with identical wire bytes.
- Constant-stride integer arrays (ranges, constant fills) encode as a base-plus-step affine run: `range(0, 9999)` is a 7-byte payload that encodes 57% and decodes 66% faster (aarch64).
- Integer runs and rowset integer columns switch to delta encoding when the differences encode smaller than the values; rowset payloads shrink ~7% at a 2-4% rowset encode cost, decode unchanged.

### Changed

- New wire-v2 tags `TAG_PACKED_DELTA` (0x16) and `TAG_PACKED_AFFINE` (0x17). Payloads containing them decode to `null` on phpser 0.5.x and older, the same rollout contract as `TAG_TABLE`; payloads without integer runs remain byte-identical. Affine runs are capped by a one-million-element budget enforced identically at encode and decode.

### For contributors

- The Windows and Linux/macOS binary workflows accept `workflow_dispatch` and skip publication on it, so the release runners can be exercised on a candidate commit before the tag exists.

## [0.5.0] - 2026-07-27

### Security

- Fixed a use-after-free in signed (`phpser_unserialize_signed`) decode: a forged-but-validly-signed frame carrying a duplicate object-property, assoc, or rowset/table schema key could free an id-registered object on overwrite while a later back-reference still pointed at it. Objects are now pinned unconditionally for the decode pass (the signed fast path previously skipped the pin), and the trusted assoc/schema paths use uniqueness-gated inserts. A valid HMAC proves key possession, not honest-encoder provenance, so the decoder no longer trusts key uniqueness.
- Fixed a use-after-free in encode: a `__serialize`/`__sleep` hook that grows the array being walked through a by-reference alias reallocated the table under the element iterator. The array walk now holds a reference across user hooks so the write copy-on-write-separates instead, mirroring the existing object-property guard. (Native `serialize()` still exhibits this on the same shape.)
- Fixed a use-after-free when a nested serialization hook replaced a referenced `__sleep()` member name after phpser had borrowed its string pointer. The encoder now owns the selected property names until it finishes the object.
- Bounded decoder work on crafted Zend hash collisions. Wire-controlled keys can no longer turn associative arrays, object properties, or rowset schemas into quadratic CPU work.
- Rejected a dictionary count of `UINT32_MAX` before allocation. The previous `dict_len + 1` calculation wrapped to zero before the decoder populated the slots.

### Fixed

- Trusted (signed) `TAG_ASSOC_DICT` decode no longer builds a phantom duplicate-key bucket when a forged-but-signed payload carries a repeated key: the `add_new` fast path is gated on proven key uniqueness (and non-numeric keys) like the rowset/table paths, otherwise it falls back to last-write-wins. This also coerces a canonical integer-string key (e.g. `"5"`) to an int array key on the signed path, matching PHP array semantics.
- Trusted (signed) `TAG_ASSOC` and `TAG_ROWSET`/`TAG_TABLE` decode apply the same uniqueness/numeric-coercion gating: a forged-signed duplicate or canonical-numeric key can no longer produce a phantom bucket or a mistyped string key on the signed path.
- A non-array `__sleep()` return now emits the same `E_WARNING` as native `serialize()` before writing null in the object's place, instead of dropping the value silently.
- Encode aborts with the pending exception when a lazy object's initializer throws during serialization (and when a legacy `Serializable` C serializer returns success with an exception pending), instead of returning a truncated frame the session handler would persist.
- ZTS dynamically-loaded builds now refresh the thread-local storage cache in `RINIT`, not only `MINIT`, so worker threads under a threaded ZTS SAPI don't touch engine globals through an unpopulated cache. NTS builds register no `RINIT` and pay no per-request cost.
- Encode now discards a completed frame if releasing its temporary hook snapshots throws, so the userland and session entry points never return or persist bytes under a pending exception.
- Scalar `__sleep()` member names now raise PHP's native warning and coerce to strings instead of being dropped without a warning.
- A failed class lookup no longer poisons later lookups for the same wire class. An autoloader can make the class available on a later object in the graph. Autoloader cost therefore scales with object count rather than with distinct class names, matching native `unserialize()`; `SECURITY.md` documents the trade-off.
- Encoding an object no longer probes the class function table for `__sleep` before the back-reference check, so a repeated object reference emits `TAG_REF` without a hash lookup (35% faster encode on a back-reference-dominated payload, ~3% on a typical shared-object graph).
- On 32-bit PHP, decode now rejects wire integers outside the `zend_long` range instead of narrowing scalar values, packed runs, table columns, or array keys. Negative array keys are encoded from signed `zend_long` values so their canonical wire form still round-trips under the stricter decoder.

### Changed

- `TAG_TABLE` now deduplicates low-cardinality strings and equal packed-string vectors by content, making distinct-allocation rowsets 53% smaller and 44% faster to decode than igbinary on ARM.
- `TAG_TABLE` decode streams each column into the row arrays instead of materializing the columnar matrix first, dropping peak memory about 12% on large tables (60k x 4: 34.0 MB to 30.0 MB) with no speed change. Rows are materialized only after the first column decodes, so a rejected frame never pays for the rows it claims.
- `TAG_OBJECT_SLOTS` now accepts an older prefix of the current effective slot table; appended properties keep their class defaults and payloads with more slots than the current class still fail. Only append-at-end evolution is safe, since the decoder cannot tell an append from an insertion (README has the detail).

### For contributors

- `bench.php` rotates serializer order and rejects reference-contaminated distinct-allocation fixtures before timing.
- Malformed-input tests now require every curated invalid frame and every strict prefix of a valid non-null frame to decode as `null`; the legacy and magic-hook cases now reach the failure branches they name.
- `tests/123` pins the table reject path against allocating its claimed rows; `tests/124` pins the throwing-lazy-initializer abort on the session handler, which `tests/099` cannot observe because the userland path masks it behind the propagating exception.

## [0.4.0] - 2026-07-10

### Changed

- `phpser_unserialize_signed()` now throws instead of returning `null` when a payload verifies but its body fails to decode; a legitimately-signed `null` still decodes. (BC: callers must catch the exception for corrupt signed payloads.)
- `TAG_TABLE` encode gathers columns in one row-major pass instead of O(rows × cols²) per-column rescans; rowset encode ~20% faster (aarch64), no wire-format change.
- Rowset and table (`TAG_ROWSET`/`TAG_TABLE`) decode is ~24% faster (aarch64): dictionary strings resolve against the engine's interned-string table, and unique-schema rows skip the per-key duplicate check. No wire-format change.
- Removed the unreachable `TAG_ROWSET` encode path; `TAG_TABLE` already covers every string-keyed rowset. `TAG_ROWSET` decode is retained for older payloads.

### Fixed

- Fixed a crash decoding a truncated or corrupt `TAG_TABLE` column that dereferenced uninitialized memory during error cleanup (since 0.3.0).
- Rowset/table decode now coerces a canonical integer-string schema key (e.g. `"5"`) to an integer array key, matching PHP array semantics.
- `TAG_OBJECT_MAGIC` decode now fails the payload when a typed property rejects the value, instead of installing properties under a pending `TypeError`.
- A throwing `__serialize`/`__sleep`/`Serializable::serialize` no longer yields a truncated frame; encode aborts and the session handler declines to persist a partial `$_SESSION`.
- An over-4 GiB string or blob is skipped rather than copied into the encode buffer before rejection, avoiding a transient ~2× memory spike.
- The session-encode `E_WARNING` now names the actual cause (depth, the 4 GiB limit, or a throwing hook) instead of always reporting depth.
- `__sleep()` fixes its member set when it returns, matching native `serialize()`; a property created while an earlier member serializes is no longer included.

### Security

- `TAG_OBJECT_SLOTS` decode now routes values through `__unserialize` when the class defines it, like keyed `TAG_OBJECT`, instead of installing raw slots and running `__wakeup`; closes an invariant-rebuild bypass on the untrusted path.
- A `TAG_OBJECT_SLOTS` payload naming a disallowed class is no longer autoloaded; resolution is skipped unless the class is already resident, matching the other object tags.
- Decoding a denied class no longer lets a wire property named `__PHP_Incomplete_Class_Name` overwrite the placeholder's preserved name, which could resurrect an attacker-chosen class on a later decode (since 0.3.0).

## [0.3.0] - 2026-07-03

### Changed

- Wire format v2 (`0x02`) adds `TAG_TABLE` for homogeneous rowsets stored columnar: schema once, then per-column typed runs (`PACKED_LONGS`, `PACKED_DOUBLES`, `PACKED_STRINGS`, or `PACKED_MIXED`). Falls back to `TAG_ROWSET` when column typing does not apply.
- Wire format v2 (`0x02`) adds `TAG_ROWSET` for packed arrays of homogeneous assoc rows: column key schema once, then row-major values only. Falls back to `TAG_PACKED_MIXED` for single rows or mismatched schemas.
- Wire format v2 (`0x02`) adds `TAG_ASSOC_DICT` for assoc arrays whose keys are all dict-bound string refs, dropping the per-key `KEY_STR` tag byte. Row 2+ of a rowset qualifies once field names have upgraded into the dictionary.
- Wire format v2 (`0x02`) adds `TAG_OBJECT_SLOTS` for typed objects whose declared properties are all initialized: values emit in `properties_info_table` order with no per-property key index, and decode installs straight into slots without a `properties_info` hash lookup. Falls back to keyed `TAG_OBJECT` for `__unserialize` classes, uninitialized typed slots, and dynamic props. v1 (`0x01`) payloads still decode.
- Scalar values in assoc, packed-mixed, and object-property loops decode without the full recursive wrapper; HMAC-authenticated decode skips per-object id-table pins. Rowset and DTO decode ~6-8% faster (median of 51 runs, 2000 iters).

### Fixed

- Fixed a double-free decoding a trusted `TAG_TABLE` whose column key index is out of range.
- Fixed use-after-free encoding an object whose property `__serialize`/`__sleep` adds a dynamic property mid-walk; the property table is now ref-held during encode, as native `serialize()` does.
- Decode rejects a crafted `TAG_OBJECT` naming a legacy `Serializable` class with no `__unserialize`, matching native `unserialize` (raw property writes would bypass the class's `unserialize()`).
- Re-serializing a filtered `__PHP_Incomplete_Class` now recovers its original class name and drops the magic member, so it round-trips back to the real class once allowed, matching native `serialize()`.
- Encode throws on a string or blob over 4 GiB instead of emitting a payload the decoder's per-string length cap would reject as undecodable.

### Security

- Fixed a memory-exhaustion DoS where a small crafted `TAG_TABLE` payload forced a multi-gigabyte allocation on the untrusted decode path.

## [0.2.0] - 2026-06-11

### Added

- PHP 8.2 support (lowered the minimum from 8.3).

### Changed

- Decode resolves dictionary strings against the engine's interned-string
  table; interned hits skip the per-slot allocation and all refcount traffic.
  Rowset decode ~9%, DTO decode ~11-14% faster (arm64, median of 12).
- Object decode installs declared properties straight into property slots
  via `ce->properties_info` instead of materializing each object's
  properties HashTable; DTO decode a further ~22-25% faster, and decoded
  objects no longer carry the materialized table.
- Typed-string run encode fuses the eligibility scan with emission (one
  intern-cache probe per element instead of two); rowset encode ~6% faster,
  wire bytes unchanged.
- Object encode emits properties in a single pass with a back-patched
  count instead of a count walk plus an emit walk; DTO encode ~4% faster,
  wire bytes unchanged.
- Packed-array encode (numeric, double, and typed-string runs) reserves the
  run's worst-case output capacity once instead of a `smart_str` capacity
  check per element: `packed_1k` encode ~26% faster, rowsets ~2% faster.
  The mixed-run path is unchanged because its recursion can reallocate the
  buffer mid-loop. Wire format and decode output are identical.
- The typed-string packed run reads each element's dictionary index straight
  from the intern-cache slot, since `detect_packed_run` already proved every
  element dict-bound. Rowset encode a further ~5-6% faster; decode and wire
  bytes unchanged.

### Fixed

- `allowed_classes` options carrying PHP references now behave like native
  `unserialize()`. A reference-wrapped option value
  (`['allowed_classes' => &$flag]`) or an allowlist entry left referenced by
  a `foreach (... as &$c)` loop used to throw a spurious ValueError/TypeError
  instead of applying the filter. Both cases failed closed (the decode never
  ran), so this is a compatibility fix.
- A crafted payload with a canonical numeric string array key (`"5"`) now
  decodes to the integer key `5`, matching native `unserialize()` and every
  PHP array write. The untrusted decode path used to keep it as a string
  key, a HashTable state no PHP code can produce, which let an attacker
  smuggle a value past `isset()` / `array_key_exists()` checks that assume
  the key was already coerced. The HMAC-signed path was never affected (the
  encoder only emits integer keys for numeric strings).
- A `__serialize()` that returns a non-array without throwing now raises a
  `TypeError`, matching native PHP, instead of silently encoding the object
  as `null` with no error at write time.
- Decoding a payload whose deferred `__wakeup()` / `__unserialize()` throws
  no longer leaks the decoded object graph. The session decode handler now
  receives a cleared result on this error path, restoring the decoder's
  documented "result is null on failure" contract.

## [0.1.2] - 2026-06-02

### Security

- `phpser_serialize_signed()` and `phpser_unserialize_signed()` now reject an
  empty signing key instead of accepting it. An empty key reduces HMAC-SHA256
  to a fixed, keyless tag that anyone can recompute, so a misconfigured caller
  (e.g. `getenv('SECRET') ?: ''` with the variable unset) would silently emit
  and accept forgeable payloads. Both entry points now throw before any HMAC
  work.

### Changed

- Encode is now faster than igbinary across the whole benchmark suite
  (−14% to −70% depending on shape), where it previously lagged on small
  rowsets (+30%) and object-heavy payloads (+42%). The encoder's intern
  fast path is now an O(1) open-addressed pointer hash instead of a fixed
  linear ring, so unique value strings (names, emails, SKUs) no longer pay
  a linear-scan miss on every occurrence; varint emission reserves its
  worst-case byte count once rather than a capacity check per byte. The
  wire format and decode output are unchanged.
- `dto_mixed`-style payloads (objects interleaved with arrays) are now
  ~17% smaller than igbinary, where they were ~33% larger. The encode
  intern window was widened so repeated value strings (timestamps, status
  enums, currency codes) graduate into the front-loaded dictionary instead
  of re-emitting inline on every row.
- Plain objects with no dynamic-property table now serialize directly from
  their declared property slots instead of materializing a properties
  HashTable, as native `serialize()` does, for faster one-shot (fresh
  object) encode. PHP 8.4 lazy objects fall back to `get_properties()` so
  their initializer runs before serialization.
- `phpser_unserialize_signed()` began decoding associative arrays with
  `add_new` instead of `update`, based on the assumption that signed bodies
  came from this extension's encoder. The unsigned path kept
  last-write-wins collapse. The 0.5.0 security fixes remove that
  provenance assumption and validate key invariants on signed frames too.

## [0.1.1] - 2026-06-01

### Changed

- `phpser_serialize()` and `phpser_serialize_signed()` now throw an
  exception when the value nests deeper than the recursion cap (512)
  instead of silently emitting a truncated payload that
  `phpser_unserialize()` could not decode (it returned `null`, losing all
  data). The session serialize handler emits an `E_WARNING` and returns
  failure instead of handing PHP a partial frame; PHP's session core may
  replace the previous stored payload with empty bytes on that failure.

### Fixed

- Session serialize handler: a brand-new (empty) session is no longer
  rejected. The engine reads back an empty string for a fresh session and
  phpser's decoder treated it as malformed, so every first request emitted
  "Failed to decode session object" and destroyed the session. Empty input
  now decodes as an empty session, matching PHP's native serializers.
- The `allowed_classes` `TypeError` raised by
  `phpser_unserialize_signed()` now names that function rather than
  `phpser_unserialize()`.
- `__unserialize()` and `__wakeup()` are now selected from the class
  definition rather than the on-wire object form, matching native
  `unserialize()`. A class that defines `__unserialize()` but not
  `__serialize()` is now rebuilt through `__unserialize()` instead of by
  raw property writes, and a class with `__serialize()` plus `__wakeup()`
  but no `__unserialize()` now has `__wakeup()` called.

### Security

- Decoding a crafted payload that named a missing enum case, or a class
  constant that is not a case, no longer crashes. The case was validated
  through `zend_enum_get_case()`, whose internal assertion compiles out in
  release builds, so a missing case dereferenced a null pointer and a
  non-case constant was misread as an object pointer. Both are now
  rejected to `null` before any object is built.
- Decoding a crafted object payload that names a non-serializable class
  (`Closure`, `Generator`, `Fiber`) no longer yields a corrupt instance
  that crashes on first access, and naming an interface, trait, or
  abstract class no longer leaves a thrown exception pending past the
  decoder's null-return contract. Both are rejected to `null`, matching
  the classes PHP's native `unserialize()` refuses. Selecting the rebuild
  path from the class (above) also stops a crafted plain-object tag from
  skipping a class's `__unserialize()`/`__wakeup()` invariant rebuild.

## [0.1.0] - 2026-05-20

### Added

- Initial release of the phpser binary serializer.
- `phpser_serialize($value)` / `phpser_unserialize($payload, $options)` for
  framed binary serialization with a front-loaded string dictionary.
- `phpser_serialize_signed($value, $key)` /
  `phpser_unserialize_signed($payload, $key, $options)` for HMAC-SHA256
  tamper detection over untrusted storage (memcached, redis, files).
- `allowed_classes` option on both unserialize entry points, matching
  PHP's native `unserialize()` second-arg behavior (`true` allows all,
  `false` blocks all to `__PHP_Incomplete_Class`, array allowlist).
- `session.serialize_handler = phpser` registration (gated on the
  session extension being available at build time).
- Round-trip coverage: primitives, arrays (packed / assoc / sparse /
  deleted), objects (stdClass + typed properties), references
  (`IS_REFERENCE` sharing preserved), object identity (back-refs
  collapse to `TAG_REF`), cycles, enums, `__serialize`/`__unserialize`,
  `__sleep`/`__wakeup`, and the legacy `Serializable` interface.

[Unreleased]: https://github.com/iliaal/phpser/compare/0.12.1...HEAD
[0.12.1]: https://github.com/iliaal/phpser/releases/tag/0.12.1
[0.12.0]: https://github.com/iliaal/phpser/releases/tag/0.12.0
[0.11.0]: https://github.com/iliaal/phpser/releases/tag/0.11.0
[0.10.3]: https://github.com/iliaal/phpser/releases/tag/0.10.3
[0.10.2]: https://github.com/iliaal/phpser/releases/tag/0.10.2
[0.10.1]: https://github.com/iliaal/phpser/releases/tag/0.10.1
[0.10.0]: https://github.com/iliaal/phpser/releases/tag/0.10.0
[0.9.0]: https://github.com/iliaal/phpser/releases/tag/0.9.0
[0.8.0]: https://github.com/iliaal/phpser/releases/tag/0.8.0
[0.7.1]: https://github.com/iliaal/phpser/releases/tag/0.7.1
[0.7.0]: https://github.com/iliaal/phpser/releases/tag/0.7.0
[0.6.2]: https://github.com/iliaal/phpser/releases/tag/0.6.2
[0.6.1]: https://github.com/iliaal/phpser/releases/tag/0.6.1
[0.6.0]: https://github.com/iliaal/phpser/releases/tag/0.6.0
[0.5.0]: https://github.com/iliaal/phpser/releases/tag/0.5.0
[0.4.0]: https://github.com/iliaal/phpser/releases/tag/0.4.0
[0.3.0]: https://github.com/iliaal/phpser/releases/tag/0.3.0
[0.2.0]: https://github.com/iliaal/phpser/releases/tag/0.2.0
[0.1.2]: https://github.com/iliaal/phpser/releases/tag/0.1.2
[0.1.1]: https://github.com/iliaal/phpser/releases/tag/0.1.1
[0.1.0]: https://github.com/iliaal/phpser/releases/tag/0.1.0
