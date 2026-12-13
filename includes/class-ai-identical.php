<?php

namespace AITranslate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Decides whether a "translation" that equals its source text may be accepted.
 *
 * The model sometimes returns a source text unchanged ("Pakketten" for English). Some texts are
 * legitimately the same in both languages: brand names, addresses, numbers, codes, URLs. Those
 * are accepted at once. Every other identical result is treated as a failed attempt: it gets one
 * retry with the strict prompt, and if it stays identical it is only used provisionally (see
 * AI_Segment_Store::set_provisional()), never stored permanently on the first try.
 *
 * Kept free of WordPress calls apart from apply_filters(), so it can be unit tested.
 */
class AI_Identical
{
    /**
     * Street name suffixes that, followed by a house number, mark a text as an address.
     * Covers the languages sites using this plugin are mostly written in.
     */
    private const STREET_SUFFIXES = 'straat|laan|weg|plein|singel|gracht|kade|dijk|dreef|hof|pad|steeg|park|baan|ring|dam|markt|wal|veld|erf|'
        . 'strasse|straße|gasse|allee|platz|'
        . 'street|st\.?|road|rd\.?|avenue|ave\.?|lane|drive|way|square|'
        . 'rue|chemin|boulevard|bd\.?|place|via|calle|avenida';

    /**
     * Whether the two strings are the same text, ignoring surrounding whitespace and case.
     */
    public static function is_identical(string $src, string $tr): bool
    {
        $src = trim($src);
        $tr = trim($tr);
        if ($src === '' || $tr === '') {
            return false;
        }
        return mb_strtolower($src) === mb_strtolower($tr);
    }

    /**
     * Whether a translation equals its source and is not one of the legitimate cases, so it
     * must not be accepted as a real translation.
     *
     * @param string[] $whitelist Lowercased brand names / terms that never get translated.
     */
    public static function is_suspect(string $src, string $tr, string $targetLang, array $whitelist, ?string $sourceLang = null): bool
    {
        if (!self::is_identical($src, $tr)) {
            return false;
        }
        return !self::is_legitimate($src, $targetLang, $whitelist, $sourceLang);
    }

    /**
     * Whether a text may legitimately stay unchanged in the target language.
     *
     * @param string[] $whitelist Lowercased brand names / terms that never get translated.
     */
    public static function is_legitimate(string $text, string $targetLang, array $whitelist, ?string $sourceLang = null): bool
    {
        $text = trim($text);
        if ($text === '') {
            return true;
        }
        $result = self::check($text, $targetLang, $whitelist, $sourceLang);
        if (function_exists('apply_filters')) {
            /**
             * Filter whether a text may stay identical to its source in the target language.
             *
             * @param bool   $result     Built-in decision.
             * @param string $text       Source text.
             * @param string $targetLang Target language code.
             */
            $result = (bool) apply_filters('ai_translate_identical_is_legitimate', $result, $text, $targetLang);
        }
        return $result;
    }

    private static function check(string $text, string $targetLang, array $whitelist, ?string $sourceLang): bool
    {
        // Same source and target language: nothing to translate.
        if ($sourceLang !== null && $sourceLang !== '' && strtolower($sourceLang) === strtolower($targetLang)) {
            return true;
        }

        if (self::matches_whitelist($text, $whitelist)) {
            return true;
        }

        $letters = preg_match_all('/\p{L}/u', $text);
        $digits = preg_match_all('/\p{N}/u', $text);
        // No letters at all: numbers, prices, dates, symbols.
        if ($letters === 0) {
            return true;
        }
        // Mostly digits: phone numbers, order numbers, "3x 250 ml".
        if ($digits >= $letters) {
            return true;
        }

        // E-mail addresses, URLs, @handles, file names.
        if (preg_match('/^\S+@\S+\.\S+$/u', $text) || preg_match('#^(https?://|www\.)\S+$#iu', $text) || preg_match('/^@\w+$/u', $text)
            || preg_match('/^[\w\-]+\.(pdf|docx?|xlsx?|pptx?|zip|jpe?g|png|gif|svg|webp|mp4|mp3|csv|txt)$/iu', $text)) {
            return true;
        }

        // Postcodes: "5591 CA Heeze", "5591CA", "10115 Berlin", "B-2000 Antwerpen".
        if (preg_match('/\b\d{4}\s?[A-Z]{2}\b/u', $text) || preg_match('/^([A-Z]{1,2}-)?\d{4,5}\s+\p{Lu}\p{L}+/u', $text)) {
            return true;
        }

        // Street + house number: "Rulselaan 7", "Hoofdstraat 12a", "Main Street 5", "12 Main Street".
        $suffix = '(' . self::STREET_SUFFIXES . ')';
        if (preg_match('/^[\p{L}\'\.\- ]*' . $suffix . '\s+\d+[a-zA-Z]?(\s?-\s?\d+[a-zA-Z]?)?(,.*)?$/iu', $text)
            || preg_match('/^\d+[a-zA-Z]?\s+[\p{L}\'\.\- ]*' . $suffix . '(,.*)?$/iu', $text)) {
            return true;
        }

        // Product/model codes: a single token mixing letters and digits ("A4", "ISO-9001", "v2.4.5").
        if (!preg_match('/\s/u', $text) && $digits > 0 && preg_match('/^[\p{L}\p{N}\.\-_\/]+$/u', $text)) {
            return true;
        }

        // Text that is already in the target language ("Read more" on an English page, "Email").
        if (self::looks_like_target_language($text, $targetLang)) {
            return true;
        }

        // Person names: "Jan de Vries", "Anna van der Berg", or an attribution "- Jan Jansen".
        // (The old check accepted any text containing "de ", "het " or "een ", which let whole
        // Dutch sentences through untranslated.)
        if (preg_match('/^(-\s+)?\p{Lu}\p{Ll}+\s+(van|de|der|den|van der|van den|ter|ten|von|du|le|la)\s+\p{Lu}\p{L}+$/u', $text)) {
            return true;
        }
        if (preg_match('/^-\s+\p{Lu}\p{Ll}+(\s+\p{Lu}\p{Ll}+){1,2}$/u', $text)) {
            return true;
        }

        return false;
    }

    /**
     * Words that are the same in practically every language, so an identical result is fine
     * for any target language.
     */
    private const INTERNATIONAL_WORDS = [
        'email', 'e-mail', 'blog', 'vlog', 'login', 'online', 'offline', 'webinar', 'webinars', 'podcast', 'podcasts',
        'workflow', 'workflows', 'dashboard', 'software', 'hardware', 'app', 'apps', 'wifi', 'wi-fi', 'chat', 'ok',
        'look-and-feel', 'faq', 'faqs', 'url', 'pdf', 'api', 'saas', 'cms', 'seo', 'crm', 'erp', 'ict', 'it',
    ];

    /**
     * Common English website words. Dutch/German false friends ("over", "door", "die", "men",
     * "brief", "gift", "kind", "wet") are left out on purpose: those must be translated.
     */
    private const ENGLISH_WORDS = [
        'a', 'an', 'the', 'and', 'or', 'to', 'of', 'for', 'with', 'by', 'from', 'on', 'at', 'in', 'into', 'out', 'up',
        'down', 'off', 'all', 'any', 'more', 'less', 'most', 'our', 'your', 'you', 'we', 'us', 'my', 'me', 'it', 'its',
        'this', 'that', 'these', 'here', 'now', 'today', 'new', 'free', 'yes', 'no', 'not', 'how', 'what', 'why', 'who',
        'when', 'where', 'read', 'learn', 'about', 'view', 'see', 'show', 'hide', 'next', 'previous', 'prev', 'back',
        'home', 'contact', 'search', 'submit', 'send', 'cancel', 'close', 'open', 'save', 'edit', 'delete', 'add',
        'remove', 'log', 'sign', 'register', 'account', 'profile', 'settings', 'privacy', 'policy', 'terms',
        'conditions', 'cookie', 'cookies', 'accept', 'decline', 'phone', 'address', 'name', 'message', 'subscribe',
        'newsletter', 'news', 'events', 'event', 'team', 'careers', 'jobs', 'services', 'service', 'products',
        'product', 'pricing', 'prices', 'price', 'shop', 'cart', 'checkout', 'order', 'orders', 'download',
        'downloads', 'upload', 'share', 'follow', 'like', 'comments', 'comment', 'reply', 'posts', 'page', 'pages',
        'help', 'support', 'questions', 'question', 'answers', 'features', 'feature', 'solutions', 'solution',
        'overview', 'details', 'summary', 'timeline', 'minutes', 'projects', 'project', 'packages', 'package',
        'plans', 'plan', 'welcome', 'thanks', 'thank', 'get', 'started', 'start', 'try', 'watch', 'video', 'videos',
        'photos', 'gallery', 'click', 'continue', 'skip', 'done', 'look', 'feel', 'website', 'cloud', 'menu',
        'information', 'info', 'company', 'customers', 'customer', 'partners', 'partner', 'case', 'cases', 'studies',
        'study', 'story', 'stories', 'resources', 'documentation', 'docs', 'guide', 'guides', 'tutorial', 'tutorials',
        'demo', 'trial', 'month', 'year', 'monthly', 'yearly', 'per', 'user', 'users', 'item', 'items', 'filter',
        'sort', 'all', 'latest', 'popular', 'related', 'categories', 'category', 'tags', 'tag', 'archive', 'author',
    ];

    /**
     * Cheap check whether a short text is already written in the target language. Only words
     * from the lists above count, so an unknown word (any Dutch word) makes it fail.
     */
    public static function looks_like_target_language(string $text, string $targetLang): bool
    {
        $lower = mb_strtolower(trim($text));
        if (in_array($lower, self::INTERNATIONAL_WORDS, true)) {
            return true;
        }
        $base = strtolower(substr($targetLang, 0, 2));
        if ($base !== 'en') {
            return false;
        }
        // Only plain ASCII words, at most a short phrase.
        if (!preg_match('/^[a-z][a-z\'\- ]*[a-z.!?:]?$/', $lower)) {
            return false;
        }
        $words = preg_split('/[\s\-]+/', rtrim($lower, '.!?:'), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($words) || $words === [] || count($words) > 6) {
            return false;
        }
        foreach ($words as $word) {
            $word = trim($word, "'");
            if (!in_array($word, self::ENGLISH_WORDS, true) && !in_array($word, self::INTERNATIONAL_WORDS, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether the text is, or contains as a whole word, one of the whitelisted terms.
     *
     * @param string[] $whitelist
     */
    public static function matches_whitelist(string $text, array $whitelist): bool
    {
        $lower = mb_strtolower(trim($text));
        foreach ($whitelist as $term) {
            $term = mb_strtolower(trim((string) $term));
            if ($term === '') {
                continue;
            }
            if ($lower === $term) {
                return true;
            }
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($term, '/') . '(?![\p{L}\p{N}])/u', $lower)) {
                return true;
            }
        }
        return false;
    }
}
