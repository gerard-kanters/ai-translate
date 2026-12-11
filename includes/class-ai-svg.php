<?php

namespace AITranslate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Translate text inside SVG images from the media library.
 *
 * An SVG diagram keeps its text in <text> elements, so it can be translated like page text. For
 * every <img> that points to a local .svg under the uploads directory, plan() collects the texts as
 * extra segments for the page's own translate_plan() call. apply() writes a translated copy to the
 * page cache of the target language and points src (and a link to the same file) at that copy.
 *
 * The copy is named after a hash of the source file, so an edited SVG gets a new copy. Clearing the
 * page cache removes the copies together with the pages that use them.
 */
final class AI_SVG
{
    /** Bump when the output changes, so existing copies are rebuilt. */
    const VERSION = '1';

    /** Larger files are left alone. */
    const MAX_BYTES = 1048576;

    /** Smallest font size factor when a translation is longer than the source text. */
    const MIN_FONT_SCALE = 0.7;

    /**
     * Collect the SVG files on a page and the texts that still need a translation.
     *
     * @param string $html Page HTML in the source language.
     * @param string $lang Target language.
     * @return array{segments: array<int, array{id:string,text:string,type:string}>, files: array<string, array<string,mixed>>}
     */
    public static function plan($html, $lang): array
    {
        $plan = ['segments' => [], 'files' => []];
        $lang = sanitize_key((string) $lang);
        if (!is_string($html) || $html === '' || $lang === '' || stripos($html, '.svg') === false) {
            return $plan;
        }
        $uploads = wp_upload_dir();
        if (!is_array($uploads) || empty($uploads['basedir']) || empty($uploads['baseurl'])) {
            return $plan;
        }
        $targetDir = self::target_dir($lang);
        if ($targetDir === '') {
            return $plan;
        }
        $hosts = self::local_hosts((string) $uploads['baseurl']);

        $idsByText = [];
        foreach (self::find_svg_urls($html) as $raw) {
            $loc = self::locate($raw, (string) $uploads['baseurl'], (string) $uploads['basedir'], $hosts);
            if ($loc === null) {
                continue;
            }
            $source = self::read_source($loc['path'], (string) $uploads['basedir']);
            if ($source === null) {
                continue;
            }
            $name = self::target_name($loc['path'], $source);
            $file = [
                'source' => $source,
                'target' => $targetDir . $name,
                'url' => $loc['prefix'] . self::target_url_suffix($lang, $name),
                'texts' => [],
            ];
            if (is_file($file['target'])) {
                $file['source'] = null; // Already translated; only the URL needs rewriting.
                $plan['files'][$raw] = $file;
                continue;
            }
            $texts = self::extract_texts($source);
            if ($texts === []) {
                continue;
            }
            foreach ($texts as $text) {
                if (!isset($idsByText[$text])) {
                    $idsByText[$text] = 'svg' . count($idsByText);
                    $plan['segments'][] = ['id' => $idsByText[$text], 'text' => $text, 'type' => 'node'];
                }
                $file['texts'][$text] = $idsByText[$text];
            }
            $plan['files'][$raw] = $file;
        }
        return $plan;
    }

    /**
     * Write the translated copies and point the page at them.
     *
     * @param string               $html         Translated page HTML.
     * @param array<string,mixed>  $plan         Result of plan().
     * @param array<string,string> $translations Segment id => translated text.
     * @return string
     */
    public static function apply($html, array $plan, array $translations): string
    {
        $html = (string) $html;
        if (empty($plan['files']) || !is_array($plan['files'])) {
            return $html;
        }
        $urlMap = [];
        foreach ($plan['files'] as $raw => $file) {
            if ($file['source'] === null) {
                $urlMap[(string) $raw] = (string) $file['url'];
                continue;
            }
            $map = [];
            foreach ($file['texts'] as $text => $id) {
                if (isset($translations[$id]) && is_string($translations[$id]) && trim($translations[$id]) !== '') {
                    $map[(string) $text] = trim($translations[$id]);
                }
            }
            if ($map === []) {
                continue;
            }
            $translated = self::translate_svg((string) $file['source'], $map);
            if ($translated === null || !self::write_file((string) $file['target'], $translated)) {
                continue;
            }
            $urlMap[(string) $raw] = (string) $file['url'];
        }
        return self::rewrite_urls($html, $urlMap);
    }

    /**
     * Raw src values of <img> tags that point to an .svg file.
     *
     * @param string $html
     * @return string[]
     */
    public static function find_svg_urls($html): array
    {
        $urls = [];
        if (preg_match_all('#<img\b[^>]*?\ssrc=(["\'])([^"\'<>]+?\.svg(?:\?[^"\'<>]*)?)\1#i', (string) $html, $m)) {
            foreach ($m[2] as $url) {
                $urls[$url] = true;
            }
        }
        return array_keys($urls);
    }

    /**
     * Map an image URL to a file under the uploads directory.
     *
     * @param string   $raw     Raw src value.
     * @param string   $baseurl Uploads base URL.
     * @param string   $basedir Uploads base directory.
     * @param string[] $hosts   Hosts that serve this site (lowercase).
     * @return array{path:string,prefix:string}|null Path of the file, and the part of the URL up to
     *         and including the uploads path (used to build the URL of the copy on the same host).
     */
    public static function locate($raw, $baseurl, $basedir, array $hosts): ?array
    {
        $url = html_entity_decode((string) $raw, ENT_QUOTES, 'UTF-8');
        $uploadsPath = rtrim((string) wp_parse_url((string) $baseurl, PHP_URL_PATH), '/');
        if ($uploadsPath === '') {
            return null;
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['path'])) {
            return null;
        }
        if (!empty($parts['host']) && !in_array(strtolower((string) $parts['host']), $hosts, true)) {
            return null;
        }
        $path = rawurldecode((string) $parts['path']);
        if (stripos($path, $uploadsPath . '/') !== 0 || strtolower(substr($path, -4)) !== '.svg') {
            return null;
        }
        $relative = substr($path, strlen($uploadsPath) + 1);
        if ($relative === '' || strpos($relative, '..') !== false || stripos($relative, 'ai-translate/') === 0) {
            return null;
        }
        $pos = stripos($url, $uploadsPath . '/');
        if ($pos === false) {
            return null;
        }
        return [
            'path' => rtrim((string) $basedir, '/\\') . '/' . $relative,
            'prefix' => substr($url, 0, $pos + strlen($uploadsPath)),
        ];
    }

    /**
     * Texts inside <text> elements, trimmed and de-duplicated. Texts without a letter (arrows,
     * numbers) are left out.
     *
     * @param string $svg
     * @return string[]
     */
    public static function extract_texts($svg): array
    {
        $doc = self::load($svg);
        if ($doc === null) {
            return [];
        }
        $texts = [];
        foreach (self::text_nodes($doc) as $node) {
            $text = trim((string) $node->nodeValue);
            if ($text !== '' && preg_match('/\p{L}/u', $text)) {
                $texts[$text] = true;
            }
        }
        return array_keys($texts);
    }

    /**
     * Replace the texts of an SVG. A <text> element whose text gets clearly longer gets a smaller
     * font-size, so it stays about as wide as the original (at least MIN_FONT_SCALE of the size).
     *
     * @param string               $svg
     * @param array<string,string> $map Source text (trimmed) => translation.
     * @return string|null Null when the SVG cannot be parsed.
     */
    public static function translate_svg($svg, array $map): ?string
    {
        $doc = self::load($svg);
        if ($doc === null) {
            return null;
        }
        $xpath = new \DOMXPath($doc);
        $textElements = $xpath->query('//*[local-name()="text"][not(ancestor::*[local-name()="text"])]');
        $before = [];
        if ($textElements) {
            foreach ($textElements as $i => $el) {
                $before[$i] = mb_strlen(trim((string) $el->textContent));
            }
        }
        foreach (self::text_nodes($doc) as $node) {
            $value = (string) $node->nodeValue;
            $trimmed = trim($value);
            if ($trimmed === '' || !isset($map[$trimmed])) {
                continue;
            }
            preg_match('/^\s*/u', $value, $lead);
            preg_match('/\s*$/u', $value, $trail);
            $node->data = ($lead[0] ?? '') . $map[$trimmed] . ($trail[0] ?? '');
        }
        if ($textElements) {
            foreach ($textElements as $i => $el) {
                $old = $before[$i] ?? 0;
                $new = mb_strlen(trim((string) $el->textContent));
                if ($old < 4 || $new <= $old * 1.1) {
                    continue;
                }
                self::scale_font($el, max(self::MIN_FONT_SCALE, $old / $new));
            }
        }
        $out = $doc->saveXML($doc->documentElement);
        return is_string($out) && $out !== '' ? $out : null;
    }

    /**
     * Point src, href and lazy-load attributes that hold one of the old URLs at the new one.
     *
     * @param string               $html
     * @param array<string,string> $urlMap Raw old URL => new URL.
     * @return string
     */
    public static function rewrite_urls($html, array $urlMap): string
    {
        $html = (string) $html;
        foreach ($urlMap as $old => $new) {
            $variants = array_unique([(string) $old, htmlspecialchars((string) $old, ENT_QUOTES, 'UTF-8', false)]);
            foreach ($variants as $variant) {
                $pattern = '#(\s(?:src|href|data-src|data-lazy-src|data-orig-file)=)(["\'])' . preg_quote($variant, '#') . '\2#i';
                $replacement = esc_url((string) $new);
                $html = (string) preg_replace_callback($pattern, static function ($m) use ($replacement) {
                    return $m[1] . $m[2] . $replacement . $m[2];
                }, $html);
            }
        }
        return $html;
    }

    /**
     * Directory for translated copies: next to the page cache of the language.
     *
     * @param string $lang
     * @return string Path with trailing slash, or '' when unknown.
     */
    private static function target_dir($lang): string
    {
        $page = AI_Cache::get_file_path(AI_Cache::key($lang, 'svg', ''));
        if (!is_string($page) || $page === '') {
            return '';
        }
        // {base}/{lang}/pages/xx/hash.html -> {base}/{lang}/svg/
        return trailingslashit(dirname($page, 3)) . 'svg/';
    }

    /**
     * URL path of a copy below the uploads base URL; mirrors target_dir().
     *
     * @param string $lang
     * @param string $name
     * @return string
     */
    private static function target_url_suffix($lang, $name): string
    {
        $uploads = wp_upload_dir();
        $base = wp_normalize_path(trailingslashit((string) $uploads['basedir']));
        $dir = wp_normalize_path(self::target_dir($lang));
        $relative = strpos($dir, $base) === 0 ? substr($dir, strlen($base)) : 'ai-translate/cache/' . $lang . '/svg/';
        return '/' . implode('/', array_map('rawurlencode', explode('/', trim($relative, '/')))) . '/' . rawurlencode($name);
    }

    /**
     * File name of a copy: source name plus a hash of its content.
     *
     * @param string $path
     * @param string $source
     * @return string
     */
    private static function target_name($path, $source): string
    {
        $base = sanitize_file_name(pathinfo((string) $path, PATHINFO_FILENAME));
        if ($base === '') {
            $base = 'image';
        }
        return $base . '-' . substr(md5(self::VERSION . '|' . $source), 0, 12) . '.svg';
    }

    /**
     * Hosts of this site: the uploads host and the requested host.
     *
     * @param string $baseurl
     * @return string[]
     */
    private static function local_hosts($baseurl): array
    {
        $hosts = [];
        $host = wp_parse_url((string) $baseurl, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $hosts[] = strtolower($host);
        }
        if (!empty($_SERVER['HTTP_HOST'])) {
            $requested = strtolower(sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_HOST'])));
            $requested = (string) preg_replace('/:\d+$/', '', $requested);
            if ($requested !== '') {
                $hosts[] = $requested;
            }
        }
        $withWww = [];
        foreach ($hosts as $h) {
            $withWww[] = $h;
            $withWww[] = strpos($h, 'www.') === 0 ? substr($h, 4) : 'www.' . $h;
        }
        return array_values(array_unique($withWww));
    }

    /**
     * Read a source SVG, only when it is a regular file inside the uploads directory.
     *
     * @param string $path
     * @param string $basedir
     * @return string|null
     */
    private static function read_source($path, $basedir): ?string
    {
        if (!is_file($path) || !path_is_inside($path, $basedir)) {
            return null;
        }
        $size = @filesize($path);
        if ($size === false || $size <= 0 || $size > self::MAX_BYTES) {
            return null;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file inside uploads
        $content = @file_get_contents($path);
        return is_string($content) && stripos($content, '<svg') !== false ? $content : null;
    }

    /**
     * Write a copy atomically (temporary file, then rename).
     *
     * @param string $target
     * @param string $content
     * @return bool
     */
    private static function write_file($target, $content): bool
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return false;
        }
        $tmp = $target . '.' . uniqid('', true) . '.tmp';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- plugin-owned cache file
        if (@file_put_contents($tmp, $content) === false) {
            return false;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace of a plugin-owned cache file
        if (!@rename($tmp, $target)) {
            wp_delete_file($tmp);
            return false;
        }
        return true;
    }

    /**
     * Parse an SVG without network access or entity expansion.
     *
     * @param string $svg
     * @return \DOMDocument|null
     */
    private static function load($svg): ?\DOMDocument
    {
        $svg = (string) $svg;
        if ($svg === '' || stripos($svg, '<!ENTITY') !== false) {
            return null;
        }
        $doc = new \DOMDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);
        if (!$ok || !$doc->documentElement || strtolower($doc->documentElement->localName) !== 'svg') {
            return null;
        }
        return $doc;
    }

    /**
     * Text nodes inside <text> elements (including tspan and textPath).
     *
     * @param \DOMDocument $doc
     * @return \DOMText[]
     */
    private static function text_nodes(\DOMDocument $doc): array
    {
        $xpath = new \DOMXPath($doc);
        $nodes = $xpath->query('//*[local-name()="text"]//text()');
        $out = [];
        if ($nodes) {
            foreach ($nodes as $node) {
                if ($node instanceof \DOMText && !($node instanceof \DOMCdataSection)) {
                    $out[] = $node;
                }
            }
        }
        return $out;
    }

    /**
     * Multiply the font-size of a <text> element (attribute or inline style) by a factor.
     *
     * @param \DOMElement $el
     * @param float       $factor
     * @return void
     */
    private static function scale_font(\DOMElement $el, $factor): void
    {
        $scale = static function ($m) use ($factor) {
            $size = round((float) $m[1] * $factor, 1);
            return rtrim(rtrim(number_format($size, 1, '.', ''), '0'), '.') . ($m[2] ?? '');
        };
        $style = (string) $el->getAttribute('style');
        if ($style !== '' && preg_match('/font-size\s*:\s*[0-9.]+/i', $style)) {
            $el->setAttribute('style', (string) preg_replace_callback('/(font-size\s*:\s*)([0-9.]+)(px)?/i', static function ($m) use ($scale) {
                return $m[1] . $scale([$m[0], $m[2], $m[3] ?? '']);
            }, $style));
            return;
        }
        $attr = (string) $el->getAttribute('font-size');
        if ($attr !== '' && preg_match('/^\s*([0-9.]+)(px)?\s*$/i', $attr, $m)) {
            $el->setAttribute('font-size', $scale($m));
        }
    }
}
