<?php

namespace AITranslate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP-CLI commands for AI Translate.
 *
 * The class itself does not depend on WP-CLI; it is registered in ai-translate.php only when
 * WP-CLI is running. collect_suspects() holds the logic and is unit tested.
 */
class AI_CLI
{
    /**
     * Find stored segments whose translation is identical to the source text without a
     * legitimate reason (see AI_Identical), and optionally delete them so they get translated
     * again on the next page view.
     *
     * The segment store only keeps a hash of the source text, so the source texts are taken
     * from the rendered pages in the default language: the same segments the plugin translates
     * (text nodes, alt/title/aria-label/placeholder/value attributes, menu items).
     *
     * Without --delete nothing is changed (dry run).
     *
     * ## OPTIONS
     *
     * [--lang=<codes>]
     * : Comma-separated target languages. Default: every enabled language except the default one.
     *
     * [--url=<urls>]
     * : Comma-separated URLs (default language) to read the source texts from.
     * Default: the homepage plus published posts and pages.
     *
     * [--limit=<n>]
     * : Maximum number of posts/pages to read when --url is not given.
     * ---
     * default: 200
     * ---
     *
     * [--delete]
     * : Delete the rows found. Without this flag only a list is shown.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp ai-translate identical-segments
     *     wp ai-translate identical-segments --lang=en,id
     *     wp ai-translate identical-segments --url=https://example.com/packages/ --delete
     *
     * @param array $args       Positional arguments (unused).
     * @param array $assoc_args Named arguments.
     */
    public function identical_segments($args, $assoc_args): void
    {
        $default = (string) AI_Lang::default();
        $langs = isset($assoc_args['lang']) && $assoc_args['lang'] !== ''
            ? array_filter(array_map('trim', explode(',', (string) $assoc_args['lang'])))
            : array_values(array_diff(AI_Translate_Core::enabled_languages(), [$default]));
        if ($langs === []) {
            \WP_CLI::error('No target languages.');
        }

        $urls = isset($assoc_args['url']) && $assoc_args['url'] !== ''
            ? array_filter(array_map('trim', explode(',', (string) $assoc_args['url'])))
            : self::default_urls((int) ($assoc_args['limit'] ?? 200));

        $segments = [];
        $progress = \WP_CLI\Utils\make_progress_bar('Reading pages', count($urls));
        foreach ($urls as $url) {
            $resp = wp_remote_get($url, [ 'timeout' => 30, 'redirection' => 3 ]);
            $progress->tick();
            if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) !== 200) {
                \WP_CLI::warning('Could not read ' . $url);
                continue;
            }
            $plan = AI_DOM::plan((string) wp_remote_retrieve_body($resp));
            foreach (($plan['segments'] ?? []) as $seg) {
                $segments[] = [ 'text' => (string) ($seg['text'] ?? ''), 'type' => (string) ($seg['type'] ?? 'node') ];
            }
        }
        $progress->finish();

        $settings = AI_Translate_Core::settings();
        $whitelist = isset($settings['brand_whitelist']) && is_array($settings['brand_whitelist']) && $settings['brand_whitelist'] !== []
            ? array_map('strtolower', $settings['brand_whitelist'])
            : ['wordpress'];
        $hours = isset($settings['cache_expiration']) ? (int) $settings['cache_expiration'] : (14 * 24);

        $rows = self::collect_suspects($segments, $langs, $default, $whitelist, static function (string $lang, array $hashes) use ($hours): array {
            return AI_Segment_Store::get_many($lang, $hashes, $hours * HOUR_IN_SECONDS);
        });

        if ($rows === []) {
            \WP_CLI::success(sprintf('No suspect identical segments found (%d source texts checked).', count($segments)));
            return;
        }

        \WP_CLI\Utils\format_items((string) ($assoc_args['format'] ?? 'table'), $rows, ['lang', 'type', 'text', 'hash']);

        if (empty($assoc_args['delete'])) {
            \WP_CLI::log(sprintf('%d row(s) found. Dry run: nothing deleted. Run again with --delete to remove them.', count($rows)));
            return;
        }
        $deleted = 0;
        $byLang = [];
        foreach ($rows as $row) {
            $byLang[$row['lang']][] = $row['hash'];
        }
        foreach ($byLang as $lang => $hashes) {
            $deleted += AI_Segment_Store::delete_hashes((string) $lang, $hashes);
        }
        \WP_CLI::success(sprintf('%d row(s) deleted. Clear the page cache of the affected pages so they are translated again.', $deleted));
    }

    /**
     * Find stored translations that equal their source text without a legitimate reason.
     *
     * @param array<int,array{text:string,type:string}> $segments  Source segments from default-language pages.
     * @param string[]                                    $langs     Target languages.
     * @param string                                      $source    Default (source) language.
     * @param string[]                                    $whitelist Lowercased brand terms.
     * @param callable(string,string[]):array<string,string> $lookup Returns hash => stored translation.
     * @return array<int,array{lang:string,type:string,text:string,hash:string}>
     */
    public static function collect_suspects(array $segments, array $langs, string $source, array $whitelist, callable $lookup): array
    {
        $unique = [];
        foreach ($segments as $seg) {
            $text = trim((string) ($seg['text'] ?? ''));
            if ($text === '' || mb_strlen($text) < 2) {
                continue;
            }
            $type = (string) ($seg['type'] ?? 'node');
            $unique[strtolower($type) . '|' . $text] = [ 'text' => $text, 'type' => $type ];
        }
        $rows = [];
        foreach ($langs as $lang) {
            $lang = (string) $lang;
            $byHash = [];
            foreach ($unique as $seg) {
                $byHash[AI_Segment_Store::hash($seg['type'], $seg['text'], $lang)] = $seg;
            }
            if ($byHash === []) {
                continue;
            }
            $stored = $lookup($lang, array_keys($byHash));
            foreach ($stored as $hash => $translation) {
                if (!isset($byHash[$hash])) {
                    continue;
                }
                $seg = $byHash[$hash];
                if (AI_Identical::is_suspect($seg['text'], (string) $translation, $lang, $whitelist, $source)) {
                    $rows[] = [ 'lang' => $lang, 'type' => $seg['type'], 'text' => $seg['text'], 'hash' => (string) $hash ];
                }
            }
        }
        return $rows;
    }

    /**
     * Homepage plus published posts and pages of public post types, in the default language.
     *
     * @return string[]
     */
    private static function default_urls(int $limit): array
    {
        $urls = [ home_url('/') ];
        $types = get_post_types([ 'public' => true ]);
        unset($types['attachment']);
        $ids = get_posts([
            'post_type' => array_values($types),
            'post_status' => 'publish',
            'numberposts' => max(1, $limit),
            'fields' => 'ids',
            'orderby' => 'modified',
            'order' => 'DESC',
        ]);
        foreach ($ids as $id) {
            $link = get_permalink((int) $id);
            if (is_string($link) && $link !== '') {
                $urls[] = $link;
            }
        }
        return array_values(array_unique($urls));
    }
}
