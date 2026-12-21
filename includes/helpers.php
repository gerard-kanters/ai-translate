<?php

namespace AITranslate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shown in the API key field in place of a saved key. The real key never goes to the browser:
 * the AJAX handlers swap this value for the key stored for the selected provider, and saving the
 * form with this value left in the field keeps the stored key.
 */
const KEY_MASK = '••••••••••••';

/**
 * Small helpers that guard public and admin entry points. Kept apart from the files that
 * register hooks so that they can be unit tested.
 */

/**
 * Whether a path points to something inside a base directory, after resolving ".." and symlinks.
 * False when either path does not exist.
 *
 * @param string $path Path to check (a file or directory that exists).
 * @param string $base Base directory.
 * @return bool
 */
function path_is_inside($path, $base)
{
    $real_path = realpath((string) $path);
    $real_base = realpath((string) $base);
    if ($real_path === false || $real_base === false) {
        return false;
    }
    $real_base = rtrim(wp_normalize_path($real_base), '/') . '/';
    return strpos(wp_normalize_path($real_path), $real_base) === 0;
}

/**
 * Count hits against a limit within a time window. The increment is atomic: on the cache server
 * when a persistent object cache is present, otherwise in one SQL statement on the options table.
 * Only when neither works does it fall back to a transient, which two simultaneous requests can
 * both read before either writes. A call over the limit is counted as well.
 *
 * @param string $bucket Name of the counter (a hash of it is used as key).
 * @param int    $limit  Maximum total within the window.
 * @param int    $window Window in seconds.
 * @param int    $amount How much this call adds.
 * @return bool True while the counter stays within the limit.
 */
function rate_limit_hit($bucket, $limit, $window, $amount = 1)
{
    $key = 'ai_translate_rl_' . md5((string) $bucket);
    $amount = max(1, (int) $amount);
    if (wp_using_ext_object_cache()) {
        // Increment first: some cache drop-ins let add() overwrite an existing key, which would reset the counter.
        $count = wp_cache_incr($key, $amount, 'ai_translate');
        if ($count === false) {
            if (wp_cache_add($key, $amount, 'ai_translate', (int) $window)) {
                return $amount <= (int) $limit;
            }
            $count = wp_cache_incr($key, $amount, 'ai_translate');
        }
        if ($count !== false) {
            return (int) $count <= (int) $limit;
        }
    }
    $count = rate_limit_count_in_database($key, $amount, (int) $window);
    if ($count !== null) {
        return $count <= (int) $limit;
    }
    // No usable database: a transient, which two simultaneous requests can both read before either writes
    $count = (int) get_transient($key);
    if ($count + $amount > (int) $limit) {
        return false;
    }
    set_transient($key, $count + $amount, (int) $window);
    return true;
}

/**
 * Raise a counter in the options table and return its new value. The increment is one SQL statement,
 * so simultaneous requests are all counted. The row belongs to one window: its name ends in the time at
 * which the window ends, and rows of finished windows are removed now and then.
 *
 * @return int|null The counter after this call, or null when the database cannot be used.
 */
function rate_limit_count_in_database($key, $amount, $window)
{
    global $wpdb;
    if (!is_object($wpdb) || !isset($wpdb->options) || !method_exists($wpdb, 'query')) {
        return null;
    }
    $now = time();
    $name = $key . '_' . ((int) floor($now / max(1, $window)) + 1) * max(1, $window);

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic counter: one SQL statement raises it, which the cache API cannot do
    // LAST_INSERT_ID(expr) keeps the value this statement produced for this connection, so the count is
    // exactly the one after our own increment, not one that others have raised in the meantime.
    $done = $wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %d, 'no') ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + %d)",
        $name,
        $amount,
        $amount
    ));
    if ($done === false) {
        return null;
    }
    // MySQL reports 1 for a new row (the count is our amount) and 2 for an updated one
    $count = (int) $done === 1 ? $amount : $wpdb->get_var('SELECT LAST_INSERT_ID()');
    if ($count === null || (int) $count < 1) {
        return null;
    }

    // At most every five minutes: remove the rows of windows that have ended
    if (get_transient('ai_translate_rl_cleanup') === false) {
        set_transient('ai_translate_rl_cleanup', 1, 300);
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(SUBSTRING_INDEX(option_name, '_', -1) AS UNSIGNED) < %d",
            $wpdb->esc_like('ai_translate_rl_') . '%',
            $now
        ));
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return (int) $count;
}

/**
 * Check at the start of an admin AJAX handler: the user may manage options and $_POST['nonce'] is a
 * valid nonce for $nonce_action. If not, sends the JSON error the admin page shows and returns null;
 * the handler then returns at once. Otherwise returns the requested POST fields, unslashed and run
 * through sanitize_text_field() (each element for an array), so the handler reads no $_POST itself.
 * A field given as 'name' => 'textarea' uses sanitize_textarea_field(), which keeps line breaks.
 *
 * @param string                     $nonce_action Action the nonce was created for.
 * @param array<int|string,string>   $fields       POST fields the handler needs ('name' or 'name' => 'textarea').
 * @return array<string,string|string[]|null>|null Field => value (null when not posted), or null when refused.
 */
function ajax_guard($nonce_action, array $fields = [])
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Insufficient permissions to perform this action.', 'ai-translate')]);
        return null;
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if ($nonce === '' || !wp_verify_nonce($nonce, (string) $nonce_action)) {
        wp_send_json_error(['message' => __('Security check failed (nonce). Refresh the page and try again.', 'ai-translate')]);
        return null;
    }
    $values = [];
    foreach ($fields as $key => $value) {
        $field = is_int($key) ? $value : $key;
        if (!isset($_POST[$field])) {
            $values[$field] = null;
        } elseif (is_array($_POST[$field])) {
            $values[$field] = array_map('sanitize_text_field', wp_unslash($_POST[$field]));
        } elseif (!is_int($key) && $value === 'textarea') {
            $values[$field] = sanitize_textarea_field(wp_unslash($_POST[$field]));
        } else {
            $values[$field] = sanitize_text_field(wp_unslash($_POST[$field]));
        }
    }
    return $values;
}

/**
 * A text setting that can differ per domain (website context, homepage meta description). With
 * multi-domain caching on, the value stored for $domain in "{$key}_per_domain"; when that is empty,
 * the shared $key, unless $fallback is false. Without multi-domain caching, the shared $key. Trimmed.
 *
 * @param array<string,mixed> $settings The plugin settings.
 * @param string              $key      Setting key, e.g. 'website_context'.
 * @param string              $domain   The domain to look up.
 * @param bool                $fallback Whether an empty per-domain value falls back to the shared one.
 * @return string
 */
function per_domain_text(array $settings, string $key, string $domain, bool $fallback = true): string
{
    if (!empty($settings['multi_domain_caching'])) {
        $per_domain = $settings[$key . '_per_domain'] ?? null;
        $value = is_array($per_domain) ? trim((string) ($per_domain[$domain] ?? '')) : '';
        if ($value !== '' || !$fallback) {
            return $value;
        }
    }
    return trim((string) ($settings[$key] ?? ''));
}

/**
 * Split the languages over a fixed number of columns for the admin checklists: $per_column each,
 * whatever does not fit goes into the last column. Keys (language codes) are kept.
 *
 * @param array<string,string> $languages  Code => name.
 * @param int                  $per_column Languages per column.
 * @param int                  $count      Number of columns.
 * @return array<int,array<string,string>> Exactly $count columns, empty ones included.
 */
function language_columns(array $languages, int $per_column = 13, int $count = 3): array
{
    $columns = array_pad(array_chunk($languages, $per_column, true), $count, []);
    foreach (array_slice($columns, $count) as $overflow) {
        $columns[$count - 1] += $overflow;
    }
    return array_slice($columns, 0, $count);
}

/**
 * Host of the current request without port: HTTP_HOST, else SERVER_NAME, else the host of home_url(),
 * else 'default'. Key for the per-domain cache directory and per-domain texts. Not cached; code that
 * runs in a normal request uses AI_Translate_Core::get_active_domain(), which keeps the result.
 *
 * @return string
 */
function detect_active_domain(): string
{
    $domain = '';
    if (!empty($_SERVER['HTTP_HOST'])) {
        $domain = sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST']));
        if (strpos($domain, ':') !== false) {
            $domain = (string) strtok($domain, ':');
        }
    }
    if ($domain === '' && !empty($_SERVER['SERVER_NAME'])) {
        $domain = sanitize_text_field(wp_unslash($_SERVER['SERVER_NAME']));
    }
    if ($domain === '') {
        $domain = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    }
    return $domain !== '' ? $domain : 'default';
}

/**
 * Locales to try for a translation file, most specific first: nl_NL_formal gives
 * nl_NL_formal, nl_NL, nl.
 *
 * @param string $locale WordPress locale.
 * @return string[]
 */
function locale_fallbacks(string $locale): array
{
    $parts = explode('_', $locale);
    $chain = [$locale];
    if (count($parts) >= 2) {
        $chain[] = $parts[0] . '_' . $parts[1];
    }
    $chain[] = $parts[0];
    return array_values(array_unique($chain));
}

/**
 * Whether a language code is one this site offers: the default language and the languages the
 * site has enabled or detects. Language codes come from URLs and request parameters, so anything
 * that spends translation credits for a language must check this first.
 *
 * @param string $lang Language code from the request.
 * @return bool
 */
function lang_is_offered($lang)
{
    $lang = strtolower(trim((string) $lang));
    if ($lang === '') {
        return false;
    }
    $allowed = array_merge(
        [(string) AI_Lang::default()],
        (array) AI_Lang::enabled(),
        (array) AI_Lang::detectable()
    );
    foreach ($allowed as $code) {
        if ($lang === strtolower((string) $code)) {
            return true;
        }
    }
    return false;
}

/**
 * Whether an update of a post changes what its page shows: content, title, excerpt or password.
 *
 * @param object $before Post before the update.
 * @param object $after  Post after the update.
 * @return bool
 */
function post_page_fields_changed($before, $after): bool
{
    foreach (['post_content', 'post_title', 'post_excerpt', 'post_password'] as $field) {
        if ((string) ($before->$field ?? '') !== (string) ($after->$field ?? '')) {
            return true;
        }
    }
    return false;
}

/**
 * Whether changed WooCommerce product properties can show on listings as well as on the product page.
 * Counters that move with every order do not; the stock quantity has its own hook.
 *
 * @param string[] $props Changed properties, as reported by WooCommerce.
 * @return bool
 */
function product_props_affect_listings(array $props): bool
{
    return array_diff($props, ['stock_quantity', 'total_sales']) !== [];
}
