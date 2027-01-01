/*
  +----------------------------------------------------------------------+
  | Copyright (c) 2025-2026, Ilia Alshanetsky                            |
  | Copyright (c) 2025-2026, Advanced Internet Designs Inc.              |
  +----------------------------------------------------------------------+
  | This source file is subject to the BSD 3-Clause license that is      |
  | bundled with this package in the file LICENSE.                       |
  +----------------------------------------------------------------------+
  | Author: Ilia Alshanetsky <ilia@ilia.ws>                              |
  +----------------------------------------------------------------------+
*/

/* -------------------------------------------------------------------------
 * Session serializer integration. Gated on HAVE_PHP_SESSION from the target
 * PHP build's php_config.h, included through php.h. This applies to both
 * phpize and Makefile.dev builds; session-less PHP builds compile it out.
 * ------------------------------------------------------------------------- */

#include "phpser_int.h"
#include "zend_exceptions.h"

#ifdef HAVE_PHP_SESSION
# include "ext/session/php_session.h"

/* Back-compat wrapper for the session handler, which doesn't take options.
 * Trusted-store assumption: the backend bytes are decoded with no HMAC and
 * ALLOWED_ALL (arbitrary classes instantiate + __wakeup/__unserialize run),
 * so the store must be trusted; app-level signing is a docs-level decision
 * (see SECURITY.md). Exact consumption is enforced: the store framing is
 * authoritative, so trailing bytes are corruption. */
static int phpser_decode_buf(const char *str, size_t str_len, zval *out) {
    return phpser_decode_buf_opts(str, str_len, out, ALLOWED_ALL, NULL, true);
}

#define PHPSER_SESSION_KDF_LABEL "phpser:session:v1"

#define PHPSER_SESSION_KEY_MIN 32
#define PHPSER_SESSION_SID_CACHE_MAX 128

typedef struct {
    bool master_valid;
    uint64_t master_gen;
    const zend_string *master_key;
    uint32_t master_inner[8];
    uint32_t master_outer[8];
    bool sub_valid;
    uint64_t sub_gen;
    const zend_string *sub_key;
    size_t sid_len;
    char sid[PHPSER_SESSION_SID_CACHE_MAX];
    uint32_t sub_inner[8];
    uint32_t sub_outer[8];
} phpser_session_hmac_cache;

ZEND_TLS phpser_session_hmac_cache session_hmac_cache;

void phpser_session_mshutdown(void) {
    ZEND_SECURE_ZERO(&session_hmac_cache, sizeof(session_hmac_cache));
}

static zend_always_inline void phpser_session_cache_drop(void) {
    if (UNEXPECTED(session_hmac_cache.master_valid || session_hmac_cache.sub_valid)) {
        ZEND_SECURE_ZERO(&session_hmac_cache, sizeof(session_hmac_cache));
    }
}

typedef enum {
    PHPSER_SKEY_UNSET = 0,
    PHPSER_SKEY_OK,
    PHPSER_SKEY_SHORT,
} phpser_skey_status;

static phpser_skey_status phpser_session_key_lookup(zend_string **out) {
    zend_string *key;
    if (EXPECTED(PHPSER_G(session_key_gen) != 0)) {
        key = PHPSER_G(session_key);
    } else {
        zend_ini_entry *entry = zend_hash_str_find_ptr(EG(ini_directives),
                                                       "phpser.session_key",
                                                       sizeof("phpser.session_key") - 1);
        key = entry ? entry->value : NULL;
        PHPSER_G(session_key) = key;
        PHPSER_G(session_key_gen) = 1;
    }
    *out = NULL;
    if (!key || ZSTR_LEN(key) == 0) {
        phpser_session_cache_drop();
        return PHPSER_SKEY_UNSET;
    }
    if (ZSTR_LEN(key) < PHPSER_SESSION_KEY_MIN) {
        phpser_session_cache_drop();
        return PHPSER_SKEY_SHORT;
    }
    *out = key;
    return PHPSER_SKEY_OK;
}

/* With a key set, signing is mandatory in both directions, so an unsigned
 * blob can never be read back. A short key fails closed rather than falling
 * back to unsigned: INI booleans turn `On` into the one-byte key "1". */
static phpser_skey_status phpser_session_key(zend_string **out) {
    phpser_skey_status st = phpser_session_key_lookup(out);
    if (UNEXPECTED(st == PHPSER_SKEY_SHORT)) {
        php_error_docref(NULL, E_WARNING,
            "phpser.session_key must be at least %d bytes; session data rejected",
            PHPSER_SESSION_KEY_MIN);
    }
    return st;
}

const char *phpser_session_signing_status(void) {
    zend_string *key;
    switch (phpser_session_key_lookup(&key)) {
    case PHPSER_SKEY_OK: {
        zend_string *name = ZSTR_INIT_LITERAL("session.serialize_handler", 0);
        zend_string *handler = zend_ini_get_value(name);
        zend_string_release_ex(name, 0);
        if (!handler || !zend_string_equals_literal(handler, PHP_PHPSER_EXTNAME)) {
            return "inactive (key set, but session.serialize_handler is not phpser)";
        }
        return "enabled";
    }
    case PHPSER_SKEY_SHORT:
        return "invalid (phpser.session_key shorter than 32 bytes; sessions rejected)";
    default:
        return "disabled";
    }
}

/* Tag over the frame under a per-session-ID subkey. Binding the ID stops a
 * store writer from copying another user's validly signed blob into their
 * own session file; the label keeps session tags distinct from
 * phpser_serialize_signed() tags under the same key. */
static int phpser_session_tag(const zend_string *key, const char *frame, size_t frame_len,
                              unsigned char tag[PHPSER_HMAC_TAG_LEN]) {
    zend_string *sid = PS(id);
    if (UNEXPECTED(!sid)) {
        return -1;
    }
    phpser_session_hmac_cache *c = &session_hmac_cache;
    uint64_t gen = PHPSER_G(session_key_gen);
    size_t sid_len = ZSTR_LEN(sid);
    bool cacheable_sid = sid_len <= PHPSER_SESSION_SID_CACHE_MAX;

    if (EXPECTED(cacheable_sid && c->sub_valid && c->sub_gen == gen && c->sub_key == key
                 && c->sid_len == sid_len
                 && memcmp(c->sid, ZSTR_VAL(sid), sid_len) == 0)) {
        return phpser_hmac_sha256_midstate(c->sub_inner, c->sub_outer,
                                           (const unsigned char *) frame, frame_len, tag);
    }

    if (!c->master_valid || c->master_gen != gen || c->master_key != key) {
        ZEND_SECURE_ZERO(c, sizeof(*c));
        if (phpser_hmac_prepare_midstate((const unsigned char *) ZSTR_VAL(key),
                                         ZSTR_LEN(key),
                                         c->master_inner, c->master_outer) != 0) {
            ZEND_SECURE_ZERO(c, sizeof(*c));
            return -1;
        }
        c->master_valid = true;
        c->master_gen = gen;
        c->master_key = key;
    }

    size_t label_len = sizeof(PHPSER_SESSION_KDF_LABEL);
    size_t msg_len = label_len + sid_len;
    unsigned char stack_msg[128];
    unsigned char *msg = msg_len <= sizeof(stack_msg) ? stack_msg : emalloc(msg_len);
    memcpy(msg, PHPSER_SESSION_KDF_LABEL, label_len);
    memcpy(msg + label_len, ZSTR_VAL(sid), sid_len);

    unsigned char subkey[PHPSER_HMAC_TAG_LEN];
    int rc = phpser_hmac_sha256_midstate(c->master_inner, c->master_outer,
                                         msg, msg_len, subkey);
    if (msg != stack_msg) efree(msg);
    if (rc != 0) {
        ZEND_SECURE_ZERO(subkey, sizeof(subkey));
        return -1;
    }

    if (cacheable_sid) {
        rc = phpser_hmac_prepare_midstate(subkey, sizeof(subkey),
                                          c->sub_inner, c->sub_outer);
        ZEND_SECURE_ZERO(subkey, sizeof(subkey));
        if (rc != 0) {
            c->sub_valid = false;
            ZEND_SECURE_ZERO(c->sub_inner, sizeof(c->sub_inner));
            ZEND_SECURE_ZERO(c->sub_outer, sizeof(c->sub_outer));
            return -1;
        }
        c->sub_valid = true;
        c->sub_gen = gen;
        c->sub_key = key;
        c->sid_len = sid_len;
        memcpy(c->sid, ZSTR_VAL(sid), sid_len);
        return phpser_hmac_sha256_midstate(c->sub_inner, c->sub_outer,
                                           (const unsigned char *) frame, frame_len, tag);
    }

    uint32_t tmp_inner[8], tmp_outer[8];
    rc = phpser_hmac_prepare_midstate(subkey, sizeof(subkey), tmp_inner, tmp_outer);
    ZEND_SECURE_ZERO(subkey, sizeof(subkey));
    if (rc == 0) {
        rc = phpser_hmac_sha256_midstate(tmp_inner, tmp_outer,
                                         (const unsigned char *) frame, frame_len, tag);
    }
    ZEND_SECURE_ZERO(tmp_inner, sizeof(tmp_inner));
    ZEND_SECURE_ZERO(tmp_outer, sizeof(tmp_outer));
    return rc;
}

PS_SERIALIZER_ENCODE_FUNC(phpser) {
    /* PS(http_session_vars) is the $_SESSION zval reference. Deref before
     * encoding so the wire format stores a plain array, not IS_REFERENCE. */
    zval *session_vars = &PS(http_session_vars);
    if (Z_TYPE_P(session_vars) == IS_REFERENCE) {
        session_vars = Z_REFVAL_P(session_vars);
    }
    /* throw_on_overflow=false: auto-save runs at request shutdown with no
     * execution frame, where an exception becomes an uncaught fatal. Degrade
     * to the E_WARNING session.c uses for write failures. */
    zend_string *key;
    if (UNEXPECTED(phpser_session_key(&key) == PHPSER_SKEY_SHORT)) {
        return zend_string_init(PHPSER_SESSION_TOMBSTONE,
                               sizeof(PHPSER_SESSION_TOMBSTONE) - 1, 0);
    }
    phpser_enc_status status = PHPSER_ENC_OK;
    zend_string *out = NULL;
#ifdef ZEND_CHECK_STACK_LIMIT
    /* A hook's nested phpser_serialize() reports a low C stack as the
     * engine's Error, not through this encode's status. */
    phpser_stack_track stack_track;
    bool nested_stack_error = false;
    phpser_stack_error_track(&stack_track);
    zend_try {
        out = phpser_encode_zval_ex(session_vars,
                                    /* throw_on_overflow */ false, &status,
                                    key ? PHPSER_HMAC_TAG_LEN : 0);
    } zend_catch {
        phpser_stack_error_untrack(&stack_track);
        zend_bailout();
    } zend_end_try();
    nested_stack_error = phpser_stack_error_untrack(&stack_track);
#else
    out = phpser_encode_zval_ex(session_vars,
                                /* throw_on_overflow */ false, &status,
                                key ? PHPSER_HMAC_TAG_LEN : 0);
#endif
    if (out && key) {
        unsigned char *tail = (unsigned char *) ZSTR_VAL(out) + ZSTR_LEN(out);
        if (UNEXPECTED(phpser_session_tag(key, ZSTR_VAL(out), ZSTR_LEN(out), tail) != 0)) {
            php_error_docref(NULL, E_WARNING,
                "phpser: $_SESSION not serialized — no active session ID to sign for");
            zend_string_release(out);
            return zend_string_init(PHPSER_SESSION_TOMBSTONE,
                                   sizeof(PHPSER_SESSION_TOMBSTONE) - 1, 0);
        }
        ZSTR_LEN(out) += PHPSER_HMAC_TAG_LEN;
        ZSTR_VAL(out)[ZSTR_LEN(out)] = '\0';
    }
    if (UNEXPECTED(!out)) {
        switch (status) {
        case PHPSER_ENC_SIZE:
            php_error_docref(NULL, E_WARNING,
                "phpser: $_SESSION not serialized — a value exceeds the 4 GiB "
                "wire-format limit");
            break;
        case PHPSER_ENC_COPIES:
            php_error_docref(NULL, E_WARNING,
                "phpser: $_SESSION not serialized — data returned by __serialize() "
                "is too large to decode into properties");
            break;
        case PHPSER_ENC_EXCEPTION:
#ifdef ZEND_CHECK_STACK_LIMIT
            /* Treated like the outer encode running out of stack, so neither
             * save path persists an empty session. */
            if (!PHPSER_HAS_OOM() && nested_stack_error) {
                zend_clear_exception();
                php_error_docref(NULL, E_WARNING,
                    "phpser: $_SESSION not serialized — nesting exhausted the C stack");
                break;
            }
#endif
            /* Encode exceptions propagate to the save caller.
             * A pending memory_limit error reports itself as the fatal. */
            if (!PHPSER_HAS_OOM()) {
                php_error_docref(NULL, E_WARNING,
                    "phpser: $_SESSION not serialized — an exception was thrown during serialization");
            }
#if PHP_VERSION_ID < 80600
            /* ext/session writes an empty string for NULL, which reads back
             * as a new session: persist the marker below instead. After a
             * memory_limit error keep NULL: the fatal reports the failure,
             * and the next request must be able to start a session. */
            if (!PHPSER_HAS_OOM()) {
                break;
            }
#endif
            /* PHP 8.6 skips the write for NULL: the stored data stays. */
            return NULL;
        case PHPSER_ENC_DEPTH:
            php_error_docref(NULL, E_WARNING,
                "phpser: $_SESSION not serialized — nesting depth exceeds %d",
                MAX_DEPTH);
            break;
        case PHPSER_ENC_STACK:
            php_error_docref(NULL, E_WARNING,
                "phpser: $_SESSION not serialized — nesting exhausted the C stack");
            break;
        default:
            php_error_docref(NULL, E_WARNING,
                "phpser: $_SESSION not serialized — encoding failed");
            break;
        }
        /* Before PHP 8.6, NULL encodes persist as empty strings, which decode
         * as new sessions. Persist an invalid marker so the next read reports the data loss. */
        return zend_string_init(PHPSER_SESSION_TOMBSTONE,
                               sizeof(PHPSER_SESSION_TOMBSTONE) - 1, 0);
    }
    return out;
}
PS_SERIALIZER_DECODE_FUNC(phpser) {
    zval decoded;
    zend_string *key;
    if (UNEXPECTED(phpser_session_key(&key) == PHPSER_SKEY_SHORT)) {
        return FAILURE;
    }
    if (key && vallen > 0) {
        unsigned char tag[PHPSER_HMAC_TAG_LEN];
        if (vallen == sizeof(PHPSER_SESSION_TOMBSTONE) - 1
            && memcmp(val, PHPSER_SESSION_TOMBSTONE, vallen) == 0) {
            php_error_docref(NULL, E_WARNING,
                "phpser: session data is the encode-failure marker, not decoded");
            return FAILURE;
        }
        if (vallen <= PHPSER_HMAC_TAG_LEN
            || phpser_session_tag(key, val, vallen - PHPSER_HMAC_TAG_LEN, tag) != 0
            || !phpser_ct_eq(tag, (const unsigned char *) val + vallen - PHPSER_HMAC_TAG_LEN,
                             PHPSER_HMAC_TAG_LEN)) {
            php_error_docref(NULL, E_WARNING,
                "phpser: session data failed HMAC verification, not decoded");
            return FAILURE;
        }
        vallen -= PHPSER_HMAC_TAG_LEN;
    }
    if (vallen == 0) {
        /* Empty storage represents a new session; it has no wire version byte. */
        array_init(&decoded);
    } else if (phpser_decode_buf(val, vallen, &decoded) < 0) {
        return FAILURE;
    } else if (Z_TYPE(decoded) != IS_ARRAY) {
        /* A non-array root cannot populate $_SESSION. */
        zval_ptr_dtor(&decoded);
        return FAILURE;
    }
    if (!Z_ISUNDEF(PS(http_session_vars))) {
        zval_ptr_dtor(&PS(http_session_vars));
    }
    ZVAL_NEW_REF(&PS(http_session_vars), &decoded);
    Z_ADDREF_P(&PS(http_session_vars));
    /* Keep the userland $_SESSION symbol bound to the new session reference. */
    zend_hash_str_update_ind(&EG(symbol_table), "_SESSION", sizeof("_SESSION") - 1,
                             &PS(http_session_vars));
    return SUCCESS;
}
#else
void phpser_session_mshutdown(void) {}
#endif /* HAVE_PHP_SESSION */
