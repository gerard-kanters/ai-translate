<?php

namespace AITranslate;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own slug table; WordPress has no API for it and rows are kept in a per-request cache

/**
 * Persistent translated slugs per post and language.
 */
final class AI_Slugs
{
    /** Most posts whose slug rows are kept in memory at once (a warm-up run loops over many). */
    private const ROW_CACHE_MAX_POSTS = 50;

    /**
     * Slug-map rows read in this request: post id => language => row.
     *
     * @var array<int,array<string,array<string,mixed>>>
     */
    private static $rowCache = [];

    /**
     * Create slug map table if not exists.
     *
     * @return void
     */
    public static function install_table()
    {
        global $wpdb;
        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            post_id BIGINT(20) UNSIGNED NOT NULL,
            lang VARCHAR(10) NOT NULL,
            source_slug VARCHAR(200) NOT NULL,
            translated_slug VARCHAR(200) NOT NULL,
            source_version VARCHAR(32) NOT NULL,
            updated_gmt DATETIME NOT NULL,
            PRIMARY KEY (post_id, lang),
            KEY lang_slug (lang, translated_slug),
            KEY source_slug (source_slug),
            KEY translated_slug (translated_slug),
            KEY lang_updated (lang, updated_gmt),
            KEY post_id_updated (post_id, updated_gmt)
        ) {$charset_collate};";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        // Slug history: previous translated slugs per post+lang, used by 404-recovery
        // to redirect visitors who follow an outdated translated URL.
        $history = self::history_table_name();
        $sql_history = "CREATE TABLE IF NOT EXISTS {$history} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            lang VARCHAR(10) NOT NULL,
            translated_slug VARCHAR(200) NOT NULL,
            replaced_gmt DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY lang_slug (lang, translated_slug),
            KEY post_lang (post_id, lang)
        ) {$charset_collate};";
        dbDelta($sql_history);

        // Invalidate cached schema detection so detect_schema() re-checks after table change
        delete_transient('ai_translate_slugs_schema');

        // Only ensure indexes exist if this is a fresh installation (not on every init)
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) === $table;
        if (!$table_exists) {
            self::ensure_indexes();
        }
    }

    /**
     * Ensure all required indexes exist on the slug map table
     * Called during table creation and plugin updates
     *
     * @return void
     */
    public static function ensure_indexes()
    {
        global $wpdb;

        $table = self::table_name();

        // Check if table exists first
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) !== $table) {
            return;
        }

        // Check if table has the expected new schema (contains 'lang' and 'source_slug' columns)
        $cols = $wpdb->get_col($wpdb->prepare("SHOW COLUMNS FROM %i", $table), 0);
        $has_new_schema = in_array('lang', $cols, true) && in_array('source_slug', $cols, true) && in_array('updated_gmt', $cols, true);
        if (!$has_new_schema) {
            // Table still has old schema, skip index management to avoid errors
            return;
        }

        // Get existing indexes – column 2 of SHOW INDEX is Key_name
        $existing_indexes_result = $wpdb->get_col($wpdb->prepare(
            "SHOW INDEX FROM %i WHERE Key_name != 'PRIMARY'",
            $table
        ), 2);

        $indexes_to_check = [
            'lang_slug',
            'source_slug',
            'translated_slug',
            'lang_updated',
            'post_id_updated'
        ];

        foreach ($indexes_to_check as $index_name) {
            if (!in_array($index_name, $existing_indexes_result, true)) {
                // Index doesn't exist, try to create it
                $index_definitions = [
                    'lang_slug' => "ADD KEY lang_slug (lang, translated_slug)",
                    'source_slug' => "ADD KEY source_slug (source_slug)",
                    'translated_slug' => "ADD KEY translated_slug (translated_slug)",
                    'lang_updated' => "ADD KEY lang_updated (lang, updated_gmt)",
                    'post_id_updated' => "ADD KEY post_id_updated (post_id, updated_gmt)"
                ];

                // $table is plugin-owned table name from $wpdb->prefix; $index_definitions is a hardcoded
                // ADD KEY clause whitelisted by $index_name (already constrained by foreach over fixed list).
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
                $result = $wpdb->query("ALTER TABLE `{$table}` " . $index_definitions[$index_name]);
                if ($result === false) {
                    // Silently ignore errors - indexes might already exist or table might be locked
                    // Don't log errors to avoid spam in debug logs
                }
            }
        }
    }

    /**
     * Resolve a translated path to a post ID.
     *
     * @param string $lang
     * @param string $path path without leading language (e.g., "paketten")
     * @return int|null
     */
    public static function resolve_path_to_post($lang, $path)
    {
        global $wpdb;
        $table = self::table_name();
        $slug = trim($path, '/');
        if ($slug === '') return null;
        // Normaliseer URL-gecodeerd path (bijv. Hongaarse slugs) naar UTF-8 zodat exacte match werkt
        if (strpos($slug, '%') !== false) {
            $decoded = rawurldecode($slug);
            if (mb_check_encoding($decoded, 'UTF-8')) {
                $slug = $decoded;
            }
        }
        $schema = self::detect_schema();
        $colLang = $schema === 'original' ? 'language_code' : 'lang';
        $colTrans = 'translated_slug';
        $colSource = $schema === 'original' ? 'original_slug' : 'source_slug';
        
        // Exact match first (support both schemas), but exclude attachments and password-protected
        // posts. Two distinct posts with identical titles get the same translated_slug for a given
        // language (duplicate rows in this table); without ORDER BY, "LIMIT 1" is non-deterministic
        // and could intermittently resolve a public translated URL to an unrelated password-protected
        // post. Fetch all candidates, ordered deterministically, and skip invalid ones.
        $candidate_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM %i WHERE %i = %s AND translated_slug = %s ORDER BY post_id ASC",
            $table,
            $colLang,
            $lang,
            $slug
        ));
        if (!empty($candidate_ids)) {
            foreach ($candidate_ids as $candidate_id) {
                $post = get_post((int) $candidate_id);
                if ($post && $post->post_status === 'publish' && is_post_type_viewable($post->post_type) && $post->post_type !== 'attachment' && empty($post->post_password)) {
                    return (int) $candidate_id;
                }
            }
        }
        
        // Also try exact match with URL-encoded slugs in database
        $rows_encoded = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, translated_slug FROM %i WHERE %i = %s AND translated_slug LIKE %s",
            $table,
            $colLang,
            $lang,
            '%' . $wpdb->esc_like('%') . '%'
        ), ARRAY_A);
        if (is_array($rows_encoded)) {
            foreach ($rows_encoded as $row) {
                $stored = isset($row[$colTrans]) ? (string) $row[$colTrans] : '';
                if ($stored === '' || strpos($stored, '%') === false) continue;
                $stored_decoded = rawurldecode($stored);
                if (mb_check_encoding($stored_decoded, 'UTF-8') && $stored_decoded === $slug) {
                    $post_id = (int) $row['post_id'];
                    // Verify it's not an attachment
                    $post = get_post($post_id);
                    if ($post && $post->post_status === 'publish' && is_post_type_viewable($post->post_type) && $post->post_type !== 'attachment') {
                        self::fix_encoded_slug_in_db($post_id, $lang, $stored);
                        return $post_id;
                    }
                }
            }
        }
        
        // Fallback to original slug: if translated slug doesn't match, try matching against source slug
        // This handles cases where the URL still uses the original slug (e.g., /it/blogs/ when translated slug is /it/blog/)
        // Prefer posts that already have a translation entry for this language (even if slug differs)
        $post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM %i WHERE %i = %s AND %i = %s LIMIT 1",
            $table,
            $colSource,
            $slug,
            $colLang,
            $lang
        ));
        if ($post_id && is_post_type_viewable(get_post_type($post_id))) return (int) $post_id;
        
        // Final fallback: match source slug regardless of language (for posts that might not have translation entry yet)
        $post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM %i WHERE %i = %s LIMIT 1",
            $table,
            $colSource,
            $slug
        ));
        if ($post_id && is_post_type_viewable(get_post_type($post_id))) return (int) $post_id;

        // Absolute last fallback: search directly in wp_posts by post_name.
        // Handles fresh installations where the slug map is still empty.
        $post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item','attachment','custom_css','jp_img_sitemap','jp_sitemap','jp_sitemap_master','wds-slider','fmemailverification','is_search_form','oembed_cache') LIMIT 1",
            $slug
        ));
        // Internal types such as the Customizer's custom_css have no public URL: never route to them.
        if ($post_id && is_post_type_viewable(get_post_type($post_id))) return (int) $post_id;

        // Fallback for wrongly stored URL-encoded slugs (e.g. Hungarian): request path may be
        // decoded ("fellépés-...") or still encoded ("fell%c3%a9p%c3%a9s-..."); DB may contain encoded.
        // Compare both sides in decoded form.
        $slug_normalized = (strpos($slug, '%') !== false) ? rawurldecode($slug) : $slug;
        if ($slug_normalized !== $slug && !mb_check_encoding($slug_normalized, 'UTF-8')) {
            $slug_normalized = $slug;
        }
        $encoded_like = '%' . $wpdb->esc_like('%') . '%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, translated_slug FROM %i WHERE %i = %s AND translated_slug LIKE %s",
            $table,
            $colLang,
            $lang,
            $encoded_like
        ), ARRAY_A);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $stored = isset($row['translated_slug']) ? (string) $row['translated_slug'] : '';
                if ($stored === '') continue;
                $stored_decoded = rawurldecode($stored);
                if ($stored_decoded === $slug_normalized || $stored_decoded === $slug) {
                    $post_id = (int) $row['post_id'];
                    if (is_post_type_viewable(get_post_type($post_id)) && get_post_type($post_id) !== 'attachment') {
                        self::fix_encoded_slug_in_db($post_id, $lang, $stored);
                        return $post_id;
                    }
                }
            }
        }

        // Fuzzy fallback LAST: handle truncated prefixes (e.g., 'kketten' vs 'pakketten').
        // Must run after ALL exact matches (translated + source slug); otherwise a shorter
        // slug that happens to be a prefix of the requested slug wins over an exact
        // source-slug match (e.g. 'winkel' [shop] hijacking '/ka/winkelwagen/' [cart]).
        // Hierarchical paths (parent/child) are not truncated prefixes: 'parent' matching
        // 'parent/child' would resolve the child URL to the parent page and 301 away.
        if (strpos($slug, '/') !== false) {
            return null;
        }
        // Only match if translated_slug is a prefix of the requested slug (truncated prefix case).
        // A valid prefix is strictly shorter than the requested slug, so filter by CHAR_LENGTH upfront.
        // This avoids fetching the entire language partition — only prefix candidates are returned.
        $slug_char_len = mb_strlen($slug);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, translated_slug FROM %i WHERE %i = %s AND CHAR_LENGTH(translated_slug) < %d ORDER BY CHAR_LENGTH(translated_slug) DESC LIMIT 100",
            $table,
            $colLang,
            $lang,
            $slug_char_len
        ), ARRAY_A);
        $best_match = null;
        $best_match_length = 0;
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $translated = isset($row[$colTrans]) ? (string) $row[$colTrans] : '';
                if ($translated === '') continue;
                // Decode if URL-encoded
                if (strpos($translated, '%') !== false) {
                    $translated_decoded = rawurldecode($translated);
                    if (mb_check_encoding($translated_decoded, 'UTF-8')) {
                        $translated = $translated_decoded;
                    }
                }
                // Check if translated slug is a prefix of the requested slug (truncated prefix)
                // IMPORTANT: Only match if it's actually a truncated prefix, not if the slug is longer
                // This means the translated slug must be shorter than the requested slug
                if (str_starts_with($slug, $translated) && mb_strlen($translated) < mb_strlen($slug)) {
                    $translated_length = mb_strlen($translated);
                    // Keep the longest matching prefix
                    if ($translated_length > $best_match_length) {
                        $best_match = $row;
                        $best_match_length = $translated_length;
                    }
                }
            }
        }
        if ($best_match !== null) {
            $post_id = (int) $best_match['post_id'];
            // Verify it's not an attachment
            $post = get_post($post_id);
            if ($post && is_post_type_viewable($post->post_type) && $post->post_type !== 'attachment') {
                // Fix encoded slug in DB if needed
                $stored_original = isset($best_match[$colTrans]) ? (string) $best_match[$colTrans] : '';
                if (strpos($stored_original, '%') !== false) {
                    $translated_decoded = rawurldecode($stored_original);
                    if (mb_check_encoding($translated_decoded, 'UTF-8') && $stored_original !== $translated_decoded) {
                        self::fix_encoded_slug_in_db($post_id, $lang, $stored_original);
                    }
                }
                return $post_id;
            }
        }
        return null;
    }

    /**
     * Replace URL-encoded translated_slug with UTF-8 so future lookups match without fallback.
     *
     * @param int $post_id Post ID
     * @param string $lang Language code
     * @param string $encoded_slug Current stored (encoded) slug
     */
    private static function fix_encoded_slug_in_db($post_id, $lang, $encoded_slug)
    {
        $decoded = rawurldecode($encoded_slug);
        if ($decoded === $encoded_slug || !mb_check_encoding($decoded, 'UTF-8')) {
            return;
        }
        global $wpdb;
        $table = self::table_name();
        $schema = self::detect_schema();
        $colLang = $schema === 'original' ? 'language_code' : 'lang';
        $colSource = $schema === 'original' ? 'original_slug' : 'source_slug';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT %i FROM %i WHERE post_id = %d AND %i = %s",
            $colSource,
            $table,
            $post_id,
            $colLang,
            $lang
        ), ARRAY_A);
        if (!is_array($row) || empty($row[$colSource])) {
            return;
        }
        $source_slug = (string) $row[$colSource];
        $version = md5($source_slug);
        self::upsert_row($post_id, $lang, $source_slug, $decoded, $version);
    }

    /**
     * Resolve any slug (source or translated) to source slug.
     * If post_type is provided, filters by that type to handle slug conflicts.
     *
     * @param string $path Slug to resolve
     * @param string|null $post_type Optional post type to filter by
     * @return string|null Source slug or null
     */
    public static function resolve_any_to_source_slug($path, $post_type = null)
    {
        global $wpdb;
        $table = self::table_name();
        $slug = trim($path, '/');
        if ($slug === '') return null;
        $schema = self::detect_schema();
        $colSource = $schema === 'original' ? 'original_slug' : 'source_slug';
        
        // If post_type is specified, filter by it to handle slug conflicts
        if ($post_type !== null) {
            // Get all posts with this translated slug, then filter by post_type
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT post_id, %i FROM %i WHERE translated_slug = %s",
                $colSource,
                $table,
                $slug
            ), ARRAY_A);
            
            if (!empty($rows)) {
                foreach ($rows as $row) {
                    $post_id = (int) $row['post_id'];
                    $post = get_post($post_id);
                    if ($post && $post->post_type === $post_type) {
                        return isset($row[$colSource]) ? (string) $row[$colSource] : null;
                    }
                }
            }
        }
        
        // Default behavior: return first match (for backward compatibility)
        $source = $wpdb->get_var($wpdb->prepare("SELECT %i FROM %i WHERE translated_slug = %s LIMIT 1", $colSource, $table, $slug));
        if ($source) return (string) $source;

        // Fallback: match URL-encoded stored slug (e.g. Hungarian)
        $encoded_like = '%' . $wpdb->esc_like('%') . '%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, %i, translated_slug FROM %i WHERE translated_slug LIKE %s",
            $colSource,
            $table,
            $encoded_like
        ), ARRAY_A);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $stored = isset($row['translated_slug']) ? (string) $row['translated_slug'] : '';
                if ($stored !== '' && rawurldecode($stored) === $slug) {
                    return isset($row[$colSource]) ? (string) $row[$colSource] : null;
                }
            }
        }
        return null;
    }

    /**
     * Get or create a translated slug for a post and language.
     *
     * @param int $post_id
     * @param string $lang target language
     * @param bool $allow_translate When false, only return existing slug (no API/segment cache write). Use when serving from page cache.
     * @return string|null translated slug
     */
    public static function get_or_generate($post_id, $lang, $allow_translate = true)
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0) return null;
        // Menu items and builder templates have titles but no public permalink.
        // Never let their translated titles claim a real page's route.
        if (!is_post_type_viewable(get_post_type($post_id)) || get_post_type($post_id) === 'attachment') return null;
        $default = AI_Lang::default();
        if ($default === null) return null;
        // Homepage should always be '/{lang}/'
        $front_id = (int) get_option('page_on_front');
        if ($front_id > 0 && $post_id === $front_id) {
            if (!$allow_translate) {
                $row = self::get_row($post_id, $lang);
                return ($row && isset($row['translated_slug'])) ? (string) $row['translated_slug'] : '';
            }
            // Store empty translated slug for consistency
            $source_slug_hp = self::get_source_slug($post_id);
            $version_hp = md5($source_slug_hp);
            self::upsert_row($post_id, $lang, (string)$source_slug_hp, '', $version_hp);
            return '';
        }
        $source_slug = self::get_source_slug($post_id);
        if ($source_slug === '') return null;
        
        // For default language: return source slug directly (no translation needed)
        if (strtolower($lang) === strtolower($default)) {
            return $source_slug;
        }

        // Keep slugs in default language: always render the source slug, ALSO when a
        // translated mapping already exists. This check must run before the row lookup
        // below, otherwise the setting only affects posts that were never translated.
        // Existing mappings are intentionally left in place: old translated URLs keep
        // resolving via the slug map and 301 to the source-slug URL (parse_request).
        if ((bool) AI_Translate_Core::get_setting('keep_slugs_in_english', false)) {
            return $source_slug;
        }

        $version = md5($source_slug);

        $row = self::get_row($post_id, $lang);
        if ($row && isset($row['translated_slug']) && $row['translated_slug'] !== '' && (!isset($row['source_version']) || $row['source_version'] === $version)) {
            $existing = (string) $row['translated_slug'];
            // Validate existing stored slug: if it looks truncated (suffix of source with >=2 lost chars), fallback to source
            if (!$allow_translate) {
                return $existing;
            }
            if (str_ends_with($source_slug, $existing) && (strlen($source_slug) - strlen($existing)) >= 2) {
                self::upsert_row($post_id, $lang, $source_slug, $source_slug, $version);
                return $source_slug;
            }
            return $existing;
        }

        // When serving from page cache we must not trigger translation (no segment cache write)
        if (!$allow_translate) {
            return null;
        }

        // The language usually comes from the URL. A code the site does not offer ("/zz/contact/")
        // must not cost a translation call or leave rows behind. Existing mappings (above) still work.
        if (!lang_is_offered($lang)) {
            return $source_slug;
        }

        // Translate the post TITLE (natural language) instead of the slug-string itself.
        // LLMs handle real prose far better than slug-fragments and the result is then
        // converted to a URL-safe slug locally via sanitize_title()/Unicode fallback.
        $post_obj = get_post($post_id);
        $source_title = ($post_obj && isset($post_obj->post_title)) ? (string) $post_obj->post_title : '';
        $source_for_translation = ($source_title !== '') ? $source_title : $source_slug;
        $segment_type = ($source_title !== '') ? 'title' : 'meta';

        $plan = [
            'segments' => [ ['id' => 'slug', 'text' => $source_for_translation, 'type' => $segment_type] ],
        ];

        $ctx = [
            'website_context' => AI_Translate_Core::get_website_context(),
            'is_title' => ($segment_type === 'title'),
        ];
        // Always translate from original default language to target
        $res = AI_Batch::translate_plan($plan, $default, $lang, $ctx);
        $translations = is_array($res['segments'] ?? null) ? $res['segments'] : [];
        $translated = isset($translations['slug']) ? (string) $translations['slug'] : '';
        // Fallback: if provider missing or translation failed, keep source slug to avoid broken URLs
        if ($translated === '') {
            $translated = $source_slug;
        }
        // Build slug. For non-Latin scripts (Arabic, Cyrillic, Greek, CJK, etc.) skip
        // sanitize_title() because it urlencodes the result; we want readable native
        // characters in the database. Use a Unicode-aware cleaner instead.
        // Latin-script text with accents (French 'cannelé', Spanish 'añadir') must NOT
        // take that branch: accented URL characters cause percent-encoding/normalization
        // mismatches in browsers and redirects (redirect loops, 404s). remove_accents()
        // transliterates those to ASCII — exactly what WordPress core does for post_name —
        // so only text that is still non-ASCII afterwards is treated as non-Latin script.
        $hasNonAscii = preg_match('/[^\x00-\x7F]/', remove_accents($translated)) === 1;
        if ($hasNonAscii) {
            $tmp = mb_strtolower((string) $translated);
            $tmp = preg_replace('/[^\p{L}\p{N}\s\-]+/u', '', $tmp);
            $tmp = preg_replace('/[\s_]+/u', '-', (string) $tmp);
            $tmp = trim(preg_replace('/-+/u', '-', (string) $tmp), '-');
            $translated_slug = (string) $tmp;
        } else {
            $translated_slug = sanitize_title($translated);
            if ($translated_slug === '' || $translated_slug === '-') {
                $tmp = preg_replace('/[^\p{L}\p{N}\s\-]+/u', '', $translated);
                $tmp = preg_replace('/[\s_]+/u', '-', (string) $tmp);
                $tmp = trim(preg_replace('/-+/u', '-', (string) $tmp), '-');
                $translated_slug = (string) $tmp;
            } else {
                $translated_slug = preg_replace('/-+/u', '-', (string) $translated_slug);
                $translated_slug = trim((string) $translated_slug, '-');
            }
        }
        
        // Cap slug length on a word boundary; we now translate full titles so trim instead of reject.
        $maxLength = 60;
        if (mb_strlen($translated_slug) > $maxLength) {
            $cut = mb_substr($translated_slug, 0, $maxLength);
            $lastHyphen = mb_strrpos($cut, '-');
            if ($lastHyphen !== false && $lastHyphen >= 20) {
                $cut = mb_substr($cut, 0, $lastHyphen);
            }
            $translated_slug = trim($cut, '-');
        }
        
        // Guard: if translation looks like a suffix of the source (lost leading chars), fallback to source slug
        if ($translated_slug !== '' && str_ends_with($source_slug, $translated_slug) && (strlen($source_slug) - strlen($translated_slug)) >= 2) {
            $translated_slug = $source_slug;
        }
        if ($translated_slug === '') return null;

        self::upsert_row($post_id, $lang, $source_slug, $translated_slug, $version);
        
        return $translated_slug;
    }

    public const WARMUP_HOOK = 'ai_translate_slug_warmup';
    private const WARMUP_LOCK = 'ai_translate_slug_warmup_lock';
    private const WARMUP_BATCH = 25;
    private const WARMUP_MAX_POSTS = 1000;

    /**
     * Queue the one-time slug warm-up (hooked to init). It used to run inside the request of
     * whoever visited first after installing: up to 1000 pages x every language, one API call at
     * a time, with no time limit, and the "done" flag was only set at the very end, so every
     * following request started over. It now runs in WP-Cron, a batch at a time.
     */
    public static function schedule_warmup(): void
    {
        if (get_option('ai_translate_slug_warmup_done') || get_transient(self::WARMUP_LOCK)) {
            return;
        }
        if (!wp_next_scheduled(self::WARMUP_HOOK, [0])) {
            wp_schedule_single_event(time() + 15, self::WARMUP_HOOK, [0]);
        }
    }

    /**
     * Cron callback: generate the translated slugs of published pages and posts (so that
     * language-prefixed URLs resolve before the first visit) for one batch, then queue the next.
     *
     * @param int $offset Index in the list of published pages and posts to continue from.
     */
    public static function run_warmup($offset = 0): void
    {
        if (get_option('ai_translate_slug_warmup_done')) {
            return;
        }
        $default = AI_Lang::default();
        $langs = [];
        foreach (array_unique(array_merge(
            (array) AI_Translate_Core::enabled_languages(),
            (array) AI_Translate_Core::detectable_languages()
        )) as $lang) {
            $lang = sanitize_key((string) $lang);
            if ($lang !== '' && ($default === null || strtolower($lang) !== strtolower($default))) {
                $langs[] = $lang;
            }
        }
        if ($default === null || $langs === []) {
            update_option('ai_translate_slug_warmup_done', 1);
            return;
        }
        // Without a translation service every slug would be stored as its source: wait until one is set up.
        $settings = AI_Translate_Core::settings();
        $provider = (string) ($settings['api_provider'] ?? '');
        if ($provider === '' || empty($settings['models'][$provider]) || AI_Translate_Core::api_key_for($settings, $provider) === '') {
            return;
        }

        $offset = max(0, (int) $offset);
        if ($offset >= self::WARMUP_MAX_POSTS) {
            update_option('ai_translate_slug_warmup_done', 1);
            delete_transient(self::WARMUP_LOCK);
            return;
        }
        set_transient(self::WARMUP_LOCK, 1, 15 * MINUTE_IN_SECONDS);
        if (function_exists('set_time_limit')) {
            @set_time_limit(280); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged -- long background job
        }
        $pages = get_posts([
            'post_type' => ['page', 'post'],
            'post_status' => 'publish',
            'posts_per_page' => self::WARMUP_BATCH,
            'offset' => $offset,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            'no_found_rows' => true,
            'update_post_term_cache' => false,
            'update_post_meta_cache' => false,
        ]);
        if (empty($pages)) {
            update_option('ai_translate_slug_warmup_done', 1);
            delete_transient(self::WARMUP_LOCK);
            return;
        }
        $deadline = microtime(true) + 150;
        $processed = 0;
        foreach ($pages as $pid) {
            if ($processed > 0 && microtime(true) > $deadline) {
                break;
            }
            // All languages in parallel first; the loop then reads them from the segment cache
            self::prime((int) $pid, $langs);
            foreach ($langs as $lang) {
                self::get_or_generate((int) $pid, $lang);
            }
            $processed++;
        }
        wp_schedule_single_event(time() + 10, self::WARMUP_HOOK, [$offset + $processed]);
    }

    /**
     * Translate the title behind a post's slug into several languages in parallel and store the
     * results in the segment cache. get_or_generate() then finds them there, so a loop over many
     * languages (a page being published) costs one API round trip instead of one per language.
     *
     * @param int      $post_id
     * @param string[] $langs Target languages.
     * @return void
     */
    public static function prime($post_id, array $langs): void
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || !is_post_type_viewable(get_post_type($post_id)) || get_post_type($post_id) === 'attachment') {
            return;
        }
        $default = AI_Lang::default();
        if ($default === null) {
            return;
        }
        $front_id = (int) get_option('page_on_front');
        if (($front_id > 0 && $post_id === $front_id) || (bool) AI_Translate_Core::get_setting('keep_slugs_in_english', false)) {
            return;
        }
        $source_slug = self::get_source_slug($post_id);
        if ($source_slug === '') {
            return;
        }
        $version = md5($source_slug);
        $needed = [];
        foreach ($langs as $lang) {
            $lang = sanitize_key((string) $lang);
            if ($lang === '' || strtolower($lang) === strtolower($default)) {
                continue;
            }
            $row = self::get_row($post_id, $lang);
            if ($row && isset($row['translated_slug']) && $row['translated_slug'] !== '' && (!isset($row['source_version']) || $row['source_version'] === $version)) {
                continue;
            }
            $needed[] = $lang;
        }
        if (count($needed) < 2) {
            return; // a single language takes the same time on the normal path
        }
        // Same text, type and context as get_or_generate() uses, so the cache entry matches.
        $post_obj = get_post($post_id);
        $source_title = ($post_obj && isset($post_obj->post_title)) ? (string) $post_obj->post_title : '';
        $source_for_translation = ($source_title !== '') ? $source_title : $source_slug;
        $segment_type = ($source_title !== '') ? 'title' : 'meta';
        AI_Batch::prefetch_for_languages(
            [ ['id' => 'slug', 'text' => $source_for_translation, 'type' => $segment_type] ],
            $needed,
            $default,
            [
                'website_context' => AI_Translate_Core::get_website_context(),
                'is_title' => ($segment_type === 'title'),
            ]
        );
    }

    /**
     * Fallback: find post_id for a translated slug when direct lookup fails.
     * Prefers non-attachment posts (service, page, post).
     * 
     * @param string $translated_slug The translated slug to search for
     * @param string $lang Language code
     * @return int|null Post ID or null if not found
     */
    public static function resolve_translated_slug_to_post($translated_slug, $lang)
    {
        global $wpdb;
        $table = self::table_name();
        $schema = self::detect_schema();
        $colLang = $schema === 'original' ? 'language_code' : 'lang';
        
        // Find all posts with this translated slug
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id FROM %i WHERE translated_slug = %s AND %i = %s",
            $table,
            $translated_slug,
            $colLang,
            $lang
        ), ARRAY_A);
        
        if (empty($rows)) {
            return null;
        }
        
        // Prefer non-attachment posts
        foreach ($rows as $row) {
            $post_id = (int) $row['post_id'];
            $post = get_post($post_id);
            if ($post && $post->post_status === 'publish' && is_post_type_viewable($post->post_type) && $post->post_type !== 'attachment') {
                return $post_id;
            }
        }
        
        // Fallback: return first post if all are attachments
        foreach ($rows as $row) {
            $post_id = (int) $row['post_id'];
            $post = get_post($post_id);
            if ($post && $post->post_status === 'publish' && is_post_type_viewable($post->post_type)) {
                return $post_id;
            }
        }
        
        return null;
    }

    /**
     * Find all post IDs whose translated slug equals the given value, in any language.
     * Used by 404-recovery to recognise URLs that were typed/linked with a translated
     * slug from a different language (e.g. /en/over-ons/ where 'over-ons' is the NL slug)
     * or with a previously valid translated slug (e.g. an outdated translation).
     * Excludes attachments via the post_type check performed by the caller.
     *
     * @param string $translated_slug The translated slug to search for.
     * @return array<int> De-duplicated list of post IDs (empty when no match).
     */
    public static function find_post_ids_by_translated_slug($translated_slug)
    {
        global $wpdb;
        $slug = trim((string) $translated_slug, '/');
        if ($slug === '') return [];
        if (strpos($slug, '%') !== false) {
            $decoded = rawurldecode($slug);
            if (mb_check_encoding($decoded, 'UTF-8')) {
                $slug = $decoded;
            }
        }
        $ids = [];

        // Current slug map.
        $table = self::table_name();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT post_id FROM %i WHERE translated_slug = %s",
            $table,
            $slug
        ), ARRAY_A);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $pid = isset($row['post_id']) ? (int) $row['post_id'] : 0;
                if ($pid > 0) {
                    $ids[$pid] = true;
                }
            }
        }

        // History: previously stored translated slugs (from before re-translation).
        $history = self::history_table_name();
        $hist_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT post_id FROM %i WHERE translated_slug = %s",
            $history,
            $slug
        ), ARRAY_A);
        if (is_array($hist_rows)) {
            foreach ($hist_rows as $row) {
                $pid = isset($row['post_id']) ? (int) $row['post_id'] : 0;
                if ($pid > 0) {
                    $ids[$pid] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * Auto-discover the intended post ID for a 404 slug using fallback strategies.
     *
     * Order:
     *  1. Exact match on source_slug in any language (handles source-slug requests on a translated path).
     *  2. Exact match on translated_slug in any language (handles cross-language slug typed on wrong /lang/).
     *  3. Fuzzy similarity scoring across translated_slug AND source_slug in ALL languages,
     *     combining Jaccard with an overlap-coefficient bonus so a slug fully contained in
     *     another (e.g. "ai-sahayak" inside "ai-sahayak-gyan-pranali") matches as well.
     *
     * @param string $slug The 404 slug (basename, language and CPT prefix already stripped).
     * @param string $lang The requested language code.
     * @return int|null The discovered post ID, or null if ambiguous/not found.
     */
    public static function discover_post_id_for_404_slug($slug, $lang)
    {
        global $wpdb;
        $slug = trim((string) $slug, '/');
        if ($slug === '') return null;

        $table = self::table_name();
        $schema = self::detect_schema();
        $colLang = $schema === 'original' ? 'language_code' : 'lang';
        $colSource = $schema === 'original' ? 'original_slug' : 'source_slug';

        // Strategy 1: Exact match on source_slug (any language row, source slug is identical across rows for the same post).
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_id FROM %i WHERE %i = %s",
            $table,
            $colSource,
            $slug
        ));
        if (is_array($rows)) {
            $rows = array_values(array_unique(array_map('intval', $rows)));
            if (count($rows) === 1) {
                return (int) $rows[0];
            }
        }

        // Strategy 2: Exact match on translated_slug in ANY language.
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_id FROM %i WHERE translated_slug = %s",
            $table,
            $slug
        ));
        if (is_array($rows)) {
            $rows = array_values(array_unique(array_map('intval', $rows)));
            if (count($rows) === 1) {
                return (int) $rows[0];
            }
        }

        // Strategy 3: Fuzzy scoring across translated_slug AND source_slug in ALL languages.
        // Both Jaccard and Overlap-coefficient (containment) are used so a strict subset of words
        // (e.g. shortened slug, slug with one extra leading word) is still recognised.
        // Includes history rows so previously-stored translations also count as candidates.
        $current_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, %i AS src, translated_slug AS tsl FROM %i",
            $colSource,
            $table
        ), ARRAY_A);
        $history = self::history_table_name();
        $history_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, '' AS src, translated_slug AS tsl FROM %i",
            $history
        ), ARRAY_A);
        $all_rows = array_merge(
            is_array($current_rows) ? $current_rows : [],
            is_array($history_rows) ? $history_rows : []
        );
        if (empty($all_rows)) {
            return null;
        }

        $best_score = 0.0;
        $best_pid = null;
        $ambiguous_pids = [];

        // Score every distinct candidate slug once per post.
        $seen = [];
        foreach ($all_rows as $row) {
            $pid = (int) ($row['post_id'] ?? 0);
            if ($pid <= 0) continue;
            $candidates = [
                (string) ($row['src'] ?? ''),
                (string) ($row['tsl'] ?? ''),
            ];
            foreach ($candidates as $cand) {
                $cand = trim($cand);
                if ($cand === '' || $cand === $slug) {
                    // Exact matches were handled above; skip to avoid skewing the score.
                    continue;
                }
                $key = $pid . '|' . $cand;
                if (isset($seen[$key])) continue;
                $seen[$key] = true;

                $score = self::similarity_score($slug, $cand);
                if ($score <= 0.0) continue;

                if ($score > $best_score + 0.01) {
                    $best_score = $score;
                    $best_pid = $pid;
                    $ambiguous_pids = [$pid => true];
                } elseif (abs($score - $best_score) < 0.01) {
                    $ambiguous_pids[$pid] = true;
                }
            }
        }

        // Acceptable when one unique post wins above the threshold. Multiple candidate slugs
        // for the SAME post stay unambiguous; only different posts at the same top score block.
        if ($best_score >= 0.55 && $best_pid > 0 && count($ambiguous_pids) === 1) {
            return (int) $best_pid;
        }

        return null;
    }

    /**
     * Combined similarity score for two slugs.
     *
     * Returns max(jaccard, discounted overlap coefficient). The overlap coefficient
     * (|A ∩ B| / min(|A|,|B|)) catches the "subset of words" case that Jaccard penalises,
     * but is only used when the smaller side has at least 2 words to avoid false positives
     * from a single common short token (e.g. "ai", "de").
     *
     * @param string $a
     * @param string $b
     * @return float Score in [0.0, 1.0].
     */
    private static function similarity_score($a, $b)
    {
        $words_a = self::slug_words($a);
        $words_b = self::slug_words($b);
        if (empty($words_a) || empty($words_b)) return 0.0;

        $intersection = array_intersect($words_a, $words_b);
        $union = array_unique(array_merge($words_a, $words_b));
        $jaccard = count($union) > 0 ? count($intersection) / count($union) : 0.0;

        $min_size = min(count($words_a), count($words_b));
        $overlap = 0.0;
        if ($min_size >= 2 && count($intersection) >= 2) {
            // Discount factor 0.85 keeps the overlap signal strong but not as strong as a perfect Jaccard.
            $overlap = (count($intersection) / $min_size) * 0.85;
        }

        return max($jaccard, $overlap);
    }

    /**
     * Tokenise a slug into a unique, lowercased word set.
     *
     * @param string $slug
     * @return array<int,string>
     */
    private static function slug_words($slug)
    {
        $slug = strtolower((string) $slug);
        $words = preg_split('/[-_\s]+/u', $slug, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($words)) return [];
        return array_values(array_unique($words));
    }

    /**
     * Append a previously stored translated slug to the history table so 404-recovery
     * can map outdated translated URLs back to their post.
     *
     * @param int    $post_id
     * @param string $lang
     * @param string $old_translated_slug Previous translated slug (must be non-empty).
     * @return void
     */
    public static function record_history($post_id, $lang, $old_translated_slug)
    {
        $old = trim((string) $old_translated_slug, '/');
        if ($post_id <= 0 || $lang === '' || $old === '') {
            return;
        }
        global $wpdb;
        $history = self::history_table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            $history,
            [
                'post_id'         => (int) $post_id,
                'lang'            => (string) $lang,
                'translated_slug' => (string) $old,
                'replaced_gmt'    => gmdate('Y-m-d H:i:s'),
            ],
            ['%d', '%s', '%s', '%s']
        );
    }

    /**
     * Copy every stored translated slug into the history table, so 404-recovery still sends the
     * translated URLs to their post after the slug map is cleared. Slugs already in the history are
     * skipped.
     *
     * @return int|null Rows added to the history, or null when the copy failed.
     */
    public static function archive_all_to_history(): ?int
    {
        global $wpdb;
        $lang_col = self::detect_schema() === 'original' ? 'language_code' : 'lang';
        $history = self::history_table_name();
        $added = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (post_id, lang, translated_slug, replaced_gmt)
             SELECT s.post_id, s.%i, s.translated_slug, %s
             FROM %i s
             WHERE s.translated_slug <> ''
               AND NOT EXISTS (
                   SELECT 1 FROM %i h
                   WHERE h.post_id = s.post_id AND h.lang = s.%i AND h.translated_slug = s.translated_slug
               )",
            $history,
            $lang_col,
            gmdate('Y-m-d H:i:s'),
            self::table_name(),
            $history,
            $lang_col
        ));
        return $added === false ? null : (int) $added;
    }

    /**
     * Resolve translated slug to post ID, filtered by post_type to handle slug conflicts.
     *
     * @param string $translated_slug The translated slug
     * @param string $lang Language code
     * @param string $post_type Expected post type
     * @return int|null Post ID or null
     */
    public static function resolve_translated_slug_to_post_by_type($translated_slug, $lang, $post_type)
    {
        global $wpdb;
        $table = self::table_name();
        $schema = self::detect_schema();
        $colLang = $schema === 'original' ? 'language_code' : 'lang';
        
        // Find all posts with this translated slug
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, translated_slug FROM %i WHERE translated_slug = %s AND %i = %s",
            $table,
            $translated_slug,
            $colLang,
            $lang
        ), ARRAY_A);

        // Fallback: match URL-encoded stored slug (e.g. Hungarian); compare in decoded form
        if (empty($rows)) {
            $slug_norm = (strpos($translated_slug, '%') !== false) ? rawurldecode($translated_slug) : $translated_slug;
            if ($slug_norm !== $translated_slug && !mb_check_encoding($slug_norm, 'UTF-8')) {
                $slug_norm = $translated_slug;
            }
            $encoded_like = '%' . $wpdb->esc_like('%') . '%';
            $rows_enc = $wpdb->get_results($wpdb->prepare(
                "SELECT post_id, translated_slug FROM %i WHERE %i = %s AND translated_slug LIKE %s",
                $table,
                $colLang,
                $lang,
                $encoded_like
            ), ARRAY_A);
            if (is_array($rows_enc)) {
                foreach ($rows_enc as $row) {
                    $stored = isset($row['translated_slug']) ? (string) $row['translated_slug'] : '';
                    if ($stored === '') continue;
                    $stored_decoded = rawurldecode($stored);
                    if ($stored_decoded === $slug_norm || $stored_decoded === $translated_slug) {
                        $post_id = (int) $row['post_id'];
                        self::fix_encoded_slug_in_db($post_id, $lang, $stored);
                        $rows = [ $row ];
                        break;
                    }
                }
            }
        }

        if (empty($rows)) {
            return null;
        }

        // First try: find post with matching post_type
        foreach ($rows as $row) {
            $post_id = (int) $row['post_id'];
            $post = get_post($post_id);
            if ($post && $post->post_status === 'publish' && $post->post_type === $post_type) {
                return $post_id;
            }
        }

        return null;
    }

    /**
     * Return the post_name (slug) of a post as stored in the database.
     *
     * @param int $post_id
     * @return string Empty string when the post does not exist.
     */
    private static function get_source_slug($post_id)
    {
        $post = get_post($post_id);
        if (!$post) return '';
        // Use post_name (basename); hierarchical support can be added later via get_page_uri
        return (string) $post->post_name;
    }

    /**
     * Fetch a single slug-map row for the given post and language.
     * Returns a normalised associative array with at least 'source_slug', 'translated_slug',
     * and 'source_version' keys regardless of the underlying schema version.
     *
     * @param int    $post_id
     * @param string $lang
     * @return array<string,mixed>|null Null when no row exists.
     */
    private static function get_row($post_id, $lang)
    {
        global $wpdb;
        $post_id = (int) $post_id;
        $schema = self::detect_schema();
        $colLang = $schema === 'original' ? 'language_code' : 'lang';
        // The language switcher and hreflang ask for every language of the same post on each
        // page view. Read all rows of the post in one query and keep them for this request.
        if (!isset(self::$rowCache[$post_id])) {
            if (count(self::$rowCache) >= self::ROW_CACHE_MAX_POSTS) {
                self::$rowCache = [];
            }
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE post_id = %d", self::table_name(), $post_id), ARRAY_A);
            $byLang = [];
            foreach (is_array($rows) ? $rows : [] as $r) {
                if (is_array($r) && isset($r[$colLang])) {
                    $byLang[(string) $r[$colLang]] = $r;
                }
            }
            self::$rowCache[$post_id] = $byLang;
        }
        $row = self::$rowCache[$post_id][(string) $lang] ?? null;
        if (!is_array($row)) {
            return null;
        }
        if ($schema === 'original') {
            // Normalize keys for original schema so callers can read a unified shape
            $row['source_slug'] = isset($row['original_slug']) ? (string) $row['original_slug'] : '';
            // Compute a virtual source_version for comparison without altering DB schema
            $row['source_version'] = md5(self::get_source_slug((int) $post_id));
            if (!isset($row['translated_slug'])) {
                $row['translated_slug'] = '';
            }
        }
        return $row;
    }

    /**
     * Insert or replace a slug-map row. Removes orphaned rows when the source slug has changed.
     *
     * @param int    $post_id
     * @param string $lang            Target language code.
     * @param string $source_slug     Original (default-language) slug.
     * @param string $translated_slug Translated slug to store.
     * @param string $version         MD5 of the source slug used for staleness detection.
     * @return void
     */
    private static function upsert_row($post_id, $lang, $source_slug, $translated_slug, $version)
    {
        global $wpdb;
        $table = self::table_name();
        $schema = self::detect_schema();
        $now = gmdate('Y-m-d H:i:s');

        // Look at the existing row so we can (a) record outdated translated slugs in
        // history and (b) clean up orphaned mappings when source_slug changed.
        $existing = self::get_row($post_id, $lang);
        $existing_translated = ($existing && isset($existing['translated_slug'])) ? (string) $existing['translated_slug'] : '';
        if ($existing_translated !== '' && $existing_translated !== (string) $translated_slug) {
            self::record_history((int) $post_id, (string) $lang, $existing_translated);
        }

        if ($existing && isset($existing['source_slug']) && $existing['source_slug'] !== '' && $existing['source_slug'] !== $source_slug) {
            // Source slug changed - delete the old mapping
            if ($schema === 'original') {
                $colLang = 'language_code';
            } else {
                $colLang = 'lang';
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->delete($table, ['post_id' => (int) $post_id, $colLang => (string) $lang], ['%d', '%s']);
        }
        
        if ($schema === 'original') {
            // Original schema
            $wpdb->replace(
                $table,
                [
                    'post_id' => (int) $post_id,
                    'original_slug' => (string) $source_slug,
                    'translated_slug' => (string) $translated_slug,
                    'language_code' => (string) $lang,
                    'created_at' => $now,
                ],
                ['%d','%s','%s','%s','%s']
            );
        } else {
            // New schema (this plugin)
            $wpdb->replace(
                $table,
                [
                    'post_id' => (int) $post_id,
                    'lang' => (string) $lang,
                    'source_slug' => (string) $source_slug,
                    'translated_slug' => (string) $translated_slug,
                    'source_version' => (string) $version,
                    'updated_gmt' => $now,
                ],
                ['%d','%s','%s','%s','%s','%s']
            );
        }
        unset(self::$rowCache[(int) $post_id]);
    }

    /**
     * Forget the slug-map rows read in this request (tests, or after bulk changes to the table).
     *
     * @return void
     */
    public static function flush_row_cache(): void
    {
        self::$rowCache = [];
    }

    /**
     * Return the fully-qualified slug-map table name.
     *
     * @return string
     */
    private static function table_name()
    {
        global $wpdb;
        // Align with original plugin table name for compatibility
        return $wpdb->prefix . 'ai_translate_slugs';
    }

    /**
     * Return the fully-qualified slug-history table name.
     *
     * @return string
     */
    private static function history_table_name()
    {
        global $wpdb;
        return $wpdb->prefix . 'ai_translate_slug_history';
    }

    /**
     * Detect whether table uses original schema (language_code/original_slug) or new (lang/source_slug).
     * @return string 'original'|'new'
     */
    private static function detect_schema()
    {
        static $schema = null;
        if ($schema !== null) return $schema;

        // Check persistent transient to avoid SHOW COLUMNS on every request
        $cached = get_transient('ai_translate_slugs_schema');
        if ($cached !== false && in_array($cached, ['original', 'new'], true)) {
            $schema = $cached;
            return $schema;
        }

        global $wpdb;
        $table = self::table_name();
        $cols = $wpdb->get_col($wpdb->prepare("SHOW COLUMNS FROM %i", $table), 0);
        if (!is_array($cols)) {
            // Safe default: assume original to avoid querying non-existent 'lang'/'source_slug'
            $schema = 'original';
            set_transient('ai_translate_slugs_schema', $schema, DAY_IN_SECONDS);
            return $schema;
        }
        $hasLanguageCode = in_array('language_code', $cols, true);
        $hasOriginalSlug = in_array('original_slug', $cols, true);
        $hasLang = in_array('lang', $cols, true);
        $hasSourceSlug = in_array('source_slug', $cols, true);
        if ($hasLanguageCode || $hasOriginalSlug) {
            $schema = 'original';
        } elseif ($hasLang && $hasSourceSlug) {
            $schema = 'new';
        } else {
            // Ambiguous: prefer original to prevent SQL errors against 'lang'/'source_slug'
            $schema = 'original';
        }
        set_transient('ai_translate_slugs_schema', $schema, DAY_IN_SECONDS);
        return $schema;
    }
}


