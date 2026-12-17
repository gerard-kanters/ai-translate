<?php

namespace AITranslate;

/**
 * Inject and adjust SEO-related tags on translated pages.
 */
final class AI_SEO
{
    /** Maximum length of generated meta descriptions (roughly what search results show). */
    private const META_DESCRIPTION_MAX = 160;

    /** @var array<string,string> In-request translation cache keyed by "{lang}|{md5(text)}". */
    private static $metaTranslationCache = [];

    /**
     * Inject hreflang/canonical and translate simple meta labels.
     *
     * @param string $html
     * @param string $lang
     * @return string
     */
    public static function inject($html, $lang)
    {
        if (is_admin()) {
            return $html;
        }

        $default = AI_Lang::default();
        if ($lang === null) {
            return $html;
        }

        // Parse HTML into DOM
        $doc = new \DOMDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $htmlToLoad = self::ensureUtf8($html);
        $flags = LIBXML_HTML_NODEFDTD;
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $htmlToLoad, $flags);
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);

        $xpath = new \DOMXPath($doc);

        // Apply all SEO modifications to the DOM
        self::inject_dom($doc, $xpath, $lang);

        $result = $doc->saveHTML();
        
        // Remove XML declaration added by loadHTML (causes quirks mode)
        $result = preg_replace('/<\?xml[^?]*\?>\s*/i', '', $result);
        
        // Preserve DOCTYPE from original HTML to avoid quirks mode
        if (preg_match('/^(<!DOCTYPE[^>]*>)/i', (string) $html, $docMatch)) {
            // Ensure we don't duplicate if saveHTML already includes it
            if (stripos($result, '<!DOCTYPE') === false) {
                $result = $docMatch[1] . "\n" . $result;
            }
        }
        
        // Preserve original <body> framing to avoid theme structure conflicts
        // Extract only the <head> from DOMDocument result and merge with original HTML body
        if (preg_match('/<head\b[^>]*>([\s\S]*?)<\/head>/i', (string) $result, $headNew) &&
            preg_match('/<head\b[^>]*>([\s\S]*?)<\/head>/i', (string) $html, $headOrig) &&
            preg_match('/<body\b[^>]*>([\s\S]*?)<\/body>/i', (string) $html, $bodyOrig)) {
            
            $newHead = (string) $headNew[1];
            $origBodyTag = (string) $bodyOrig[0];
            
            // Build result: DOCTYPE + updated head + original body
            $doctype = '';
            if (preg_match('/^(<!DOCTYPE[^>]*>)/i', (string) $html, $doctypeMatch)) {
                $doctype = $doctypeMatch[1] . "\n";
            }
            
            $htmlTag = '<html';
            if (preg_match('/<html\b([^>]*)>/i', (string) $html, $htmlMatch)) {
                $htmlTag = '<html' . $htmlMatch[1] . '>';
            }
            
            $result = $doctype . $htmlTag . "\n<head>" . $newHead . "</head>\n" . $origBodyTag . "</html>";
        }
        
        return $result;
    }

    /**
     * Apply all SEO modifications to an already-parsed DOMDocument.
     * Modifies the document in place. Used by combined DOM pass in AI_OB.
     *
     * @param \DOMDocument $doc   Parsed HTML document.
     * @param \DOMXPath    $xpath XPath instance for the document.
     * @param string       $lang  Target language code.
     * @return void
     */
    public static function inject_dom(\DOMDocument $doc, \DOMXPath $xpath, string $lang): void
    {
        $default = AI_Lang::default();
        if ($default === null) {
            return;
        }

        $head = $doc->getElementsByTagName('head')->item(0);
        if (!$head) {
            $head = $doc->createElement('head');
            $htmlEl = $doc->getElementsByTagName('html')->item(0);
            if ($htmlEl) {
                $htmlEl->insertBefore($head, $htmlEl->firstChild);
            } else {
                $doc->insertBefore($head, $doc->firstChild);
            }
        }

        $isTranslatedLang = strtolower((string)$lang) !== strtolower((string)$default);

        if ($isTranslatedLang) {
            self::batchTranslateMeta(self::collectMetaTexts($doc, $xpath), $default, $lang);
        }

        // Translate <title> content for non-default languages
        try {
            if ($isTranslatedLang) {
                $titleNode = $doc->getElementsByTagName('title')->item(0);
                if ($titleNode) {
                    $origTitle = trim((string) $titleNode->textContent);
                    if ($origTitle !== '') {
                        $newTitle = self::maybeTranslateMeta($origTitle, $default, $lang);
                        if (is_string($newTitle) && $newTitle !== '') {
                            while ($titleNode->firstChild) { $titleNode->removeChild($titleNode->firstChild); }
                            $titleNode->appendChild($doc->createTextNode($newTitle));
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fail-safe: keep original title on error
        }

        // 1) Meta Description
        $metaDescNodes = $xpath->query('//head/meta[translate(@name, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="description"]');
        $existingMetaDesc = null;
        if ($metaDescNodes && $metaDescNodes->length > 0) {
            $item = $metaDescNodes->item(0);
            if ($item instanceof \DOMElement) {
                $existingMetaDesc = $item;
            }
        }
        
        $desc = self::computeMetaDescription();
        $shouldReplace = false;

        // An SEO plugin owns the descriptions: keep its text and only translate it.
        $seoManaged = self::seoPluginManagesMeta();
        if ($seoManaged && $existingMetaDesc !== null && trim((string) $existingMetaDesc->getAttribute('content')) !== '') {
            $desc = '';
        }

        if ($existingMetaDesc === null) {
            $shouldReplace = true;
        } else {
            $existingContent = trim((string) $existingMetaDesc->getAttribute('content'));
            if ($isTranslatedLang) {
                $shouldReplace = true;
            } elseif (is_front_page() || is_home()) {
                $homepage = self::get_homepage_meta_description();
                if ($homepage !== '') {
                    if ($existingContent === '' || $existingContent !== $homepage) {
                        $shouldReplace = true;
                    }
                } elseif ($existingContent === '') {
                    $shouldReplace = true;
                }
            } elseif ($existingContent === '') {
                $shouldReplace = true;
            }
        }
        
        if ($shouldReplace && $desc !== '') {
            $finalDesc = self::maybeTranslateMeta($desc, $default, $lang, self::metaDescriptionTarget($lang));
            $finalDesc = self::truncateMetaDescription($finalDesc, self::META_DESCRIPTION_MAX, $lang);
            if ($finalDesc !== '') {
                if ($existingMetaDesc !== null) {
                    $existingMetaDesc->setAttribute('content', $finalDesc);
                } else {
                    $meta = $doc->createElement('meta');
                    $meta->setAttribute('name', 'description');
                    $meta->setAttribute('content', $finalDesc);
                    $head->appendChild($meta);
                    $head->appendChild($doc->createTextNode("\n"));
                }
            }
        } else {
            if ($isTranslatedLang && $existingMetaDesc !== null && $desc === '') {
                $existingContent = trim((string) $existingMetaDesc->getAttribute('content'));
                if ($existingContent !== '') {
                    $finalDesc = self::maybeTranslateMeta($existingContent, $default, $lang, self::metaDescriptionTarget($lang));
                    if (!$seoManaged) {
                        $finalDesc = self::truncateMetaDescription($finalDesc, self::META_DESCRIPTION_MAX, $lang);
                    }
                    if ($finalDesc !== '') {
                        $existingMetaDesc->setAttribute('content', $finalDesc);
                    }
                }
            }
        }

        // 2) Open Graph
        $ogTitleMissing = self::isOgMissing($xpath, 'og:title');
        $ogDescMissing = self::isOgMissing($xpath, 'og:description');
        $ogImageMissing = self::isOgMissing($xpath, 'og:image');
        $ogUrlMissing   = self::isOgMissing($xpath, 'og:url');
        
        $ogLocale = '';
        $langNorm = strtolower(trim((string) $lang));
        if ($langNorm !== '') {
            if (preg_match('/^([a-z]{2})[-_](.+)$/i', $langNorm, $m)) {
                $langPart = strtolower($m[1]);
                $regionPart = strtoupper(preg_replace('/[^a-z]/i', '', $m[2]));
                if ($regionPart !== '') {
                    $ogLocale = $langPart . '_' . $regionPart;
                }
            }
            if ($ogLocale === '') {
                // Keep og:locale in step with the <html lang> value (en-GB -> en_GB).
                $htmlLang = AI_OB::getLangAttribute($langNorm);
                if (strpos($htmlLang, '-') !== false) {
                    $ogLocale = str_replace('-', '_', $htmlLang);
                }
            }
            if ($ogLocale === '') {
                $ogLocaleMap = [
                    'en' => 'en_US', 'nl' => 'nl_NL', 'de' => 'de_DE', 'fr' => 'fr_FR',
                    'es' => 'es_ES', 'it' => 'it_IT', 'pt' => 'pt_PT', 'ru' => 'ru_RU',
                    'ka' => 'ka_GE', 'fi' => 'fi_FI', 'sv' => 'sv_SE', 'no' => 'no_NO',
                    'da' => 'da_DK', 'pl' => 'pl_PL', 'cs' => 'cs_CZ', 'sk' => 'sk_SK',
                    'hu' => 'hu_HU', 'ro' => 'ro_RO', 'bg' => 'bg_BG', 'hr' => 'hr_HR',
                    'sl' => 'sl_SI', 'el' => 'el_GR', 'tr' => 'tr_TR', 'ar' => 'ar_SA',
                    'he' => 'he_IL', 'hi' => 'hi_IN', 'ja' => 'ja_JP', 'ko' => 'ko_KR',
                    'zh' => 'zh_CN', 'th' => 'th_TH', 'vi' => 'vi_VN', 'id' => 'id_ID',
                    'uk' => 'uk_UA', 'kk' => 'kk_KZ', 'et' => 'et_EE', 'ga' => 'ga_IE',
                    'lv' => 'lv_LV', 'lt' => 'lt_LT', 'mt' => 'mt_MT',
                ];
                $ogLocale = $ogLocaleMap[$langNorm] ?? $langNorm;
            }
        }
        
        if ($ogLocale !== '') {
            $existingOgLocale = $xpath->query('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:locale"]');
            if ($existingOgLocale && $existingOgLocale->length > 0) {
                for ($i = $existingOgLocale->length - 1; $i >= 0; $i--) {
                    $ogLocaleElem = $existingOgLocale->item($i);
                    if ($ogLocaleElem instanceof \DOMElement) {
                        $parent = $ogLocaleElem->parentNode;
                        if ($parent) {
                            $parent->removeChild($ogLocaleElem);
                        }
                    }
                }
            }
            $meta = $doc->createElement('meta');
            $meta->setAttribute('property', 'og:locale');
            $meta->setAttribute('content', $ogLocale);
            $head->appendChild($meta);
            $head->appendChild($doc->createTextNode("\n"));
        }
        
        $shouldReplaceOgDesc = $isTranslatedLang;
        if (!$isTranslatedLang && (is_front_page() || is_home())) {
            $homepage = self::get_homepage_meta_description();
            if ($homepage !== '') {
                $shouldReplaceOgDesc = true;
            }
        }
        if ($ogDescMissing) {
            $shouldReplaceOgDesc = true;
        }
        
        $shouldReplaceOgImage = (is_front_page() || is_home());

        if ($ogTitleMissing || $shouldReplaceOgDesc || $ogImageMissing || $ogUrlMissing || $shouldReplaceOgImage) {
            $ogTitle = '';
            if ($ogTitleMissing) {
                $titleNode = $doc->getElementsByTagName('title')->item(0);
                if ($titleNode) {
                    $ogTitle = trim((string) $titleNode->textContent);
                }
                if ($ogTitle === '') {
                    if (is_singular()) {
                        $postId = get_queried_object_id();
                        if ($postId) {
                            $ogTitle = (string) get_the_title($postId);
                        }
                    } elseif (is_front_page() || is_home()) {
                        $ogTitle = (string) get_bloginfo('description');
                    } elseif (is_archive()) {
                        $ogTitle = (string) get_the_archive_title();
                    }
                }
                if ($ogTitle !== '' && $isTranslatedLang) {
                    $ogTitle = self::maybeTranslateMeta($ogTitle, $default, $lang);
                }
            }

            $ogDesc = '';
            if ($shouldReplaceOgDesc && !($seoManaged && !$ogDescMissing)) {
                $ogDesc = self::computeMetaDescription();
                if ($ogDesc !== '') {
                    $ogDesc = self::maybeTranslateMeta($ogDesc, $default, $lang, self::metaDescriptionTarget($lang));
                    $ogDesc = self::truncateMetaDescription($ogDesc, self::META_DESCRIPTION_MAX, $lang);
                }
            }

            $ogImage = '';
            $ogImageInfo = null;
            if ($ogImageMissing || $shouldReplaceOgImage) {
                if ($shouldReplaceOgImage) {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook prefixed with plugin slug equivalent (ai_translate)
                    $logoId = apply_filters('ai_translate_homepage_logo_id', null);
                    if ($logoId && $logoId > 0) {
                        $ogImageInfo = self::socialImage((int) $logoId);
                    }
                }
                if ($ogImageInfo === null && is_singular()) {
                    $postId = get_queried_object_id();
                    if ($postId && has_post_thumbnail($postId)) {
                        $ogImageInfo = self::socialImage((int) get_post_thumbnail_id($postId));
                    }
                }
                if ($ogImageInfo === null) {
                    $logoId = get_theme_mod('custom_logo');
                    if ($logoId) {
                        $ogImageInfo = self::socialImage((int) $logoId);
                    }
                }
                if ($ogImageInfo !== null) {
                    $ogImage = $ogImageInfo['url'];
                }
            }

            $ogUrl = '';
            if ($ogUrlMissing) {
                $currentAbs = self::currentPageUrlAbsolute();
                $path = AI_URL::rewrite_single_href($currentAbs, $lang, $default);
                if (is_string($path) && $path !== '') {
                    if (preg_match('#^https?://#i', $path)) {
                        $ogUrl = $path;
                    } else {
                        $ogUrl = home_url($path);
                    }
                }
                if ($ogUrl === '') {
                    $ogUrl = $currentAbs;
                }
            }

            if ($ogTitleMissing && $ogTitle !== '') {
                $meta = $doc->createElement('meta');
                $meta->setAttribute('property', 'og:title');
                $meta->setAttribute('content', trim($ogTitle));
                $head->appendChild($meta);
                $head->appendChild($doc->createTextNode("\n"));
            }
            if ($shouldReplaceOgDesc && $ogDesc !== '') {
                $existingOgDesc = $xpath->query('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:description"]');
                if ($existingOgDesc && $existingOgDesc->length > 0) {
                    $ogDescElem = $existingOgDesc->item(0);
                    if ($ogDescElem instanceof \DOMElement) {
                        $ogDescElem->setAttribute('content', trim($ogDesc));
                    }
                } else {
                    $meta = $doc->createElement('meta');
                    $meta->setAttribute('property', 'og:description');
                    $meta->setAttribute('content', trim($ogDesc));
                    $head->appendChild($meta);
                    $head->appendChild($doc->createTextNode("\n"));
                }
            } elseif ($isTranslatedLang && $shouldReplaceOgDesc && $ogDesc === '') {
                $existingOgDesc = $xpath->query('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:description"]');
                if ($existingOgDesc && $existingOgDesc->length > 0) {
                    $ogDescElem = $existingOgDesc->item(0);
                    if ($ogDescElem instanceof \DOMElement) {
                        $existingContent = trim((string) $ogDescElem->getAttribute('content'));
                        if ($existingContent !== '') {
                            $translatedOgDesc = self::maybeTranslateMeta($existingContent, $default, $lang, self::metaDescriptionTarget($lang));
                            if (!$seoManaged) {
                                $translatedOgDesc = self::truncateMetaDescription($translatedOgDesc, self::META_DESCRIPTION_MAX, $lang);
                            }
                            if ($translatedOgDesc !== '') {
                                $ogDescElem->setAttribute('content', trim($translatedOgDesc));
                            }
                        }
                    }
                }
            }
            if (($ogImageMissing || $shouldReplaceOgImage) && $ogImage !== '') {
                $existingOgImage = $xpath->query('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:image"]');
                if ($existingOgImage && $existingOgImage->length > 0) {
                    $ogImageElem = $existingOgImage->item(0);
                    if ($ogImageElem instanceof \DOMElement) {
                        $ogImageElem->setAttribute('content', esc_url_raw($ogImage));
                    }
                } else {
                    $meta = $doc->createElement('meta');
                    $meta->setAttribute('property', 'og:image');
                    $meta->setAttribute('content', esc_url_raw($ogImage));
                    $head->appendChild($meta);
                    $head->appendChild($doc->createTextNode("\n"));
                }
                if ($ogImageInfo !== null) {
                    self::syncOgImageProperties($xpath, $ogImageInfo);
                }
            }
            if ($isTranslatedLang) {
                $existingOgImageAlt = $xpath->query('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:image:alt"]');
                if ($existingOgImageAlt && $existingOgImageAlt->length > 0) {
                    $ogImageAltElem = $existingOgImageAlt->item(0);
                    if ($ogImageAltElem instanceof \DOMElement) {
                        $existingAlt = trim((string) $ogImageAltElem->getAttribute('content'));
                        if ($existingAlt !== '') {
                            $translatedAlt = self::maybeTranslateMeta($existingAlt, $default, $lang);
                            if (is_string($translatedAlt) && $translatedAlt !== '') {
                                $ogImageAltElem->setAttribute('content', trim($translatedAlt));
                            }
                        }
                    }
                }
            }
            if ($ogUrlMissing && $ogUrl !== '') {
                $meta = $doc->createElement('meta');
                $meta->setAttribute('property', 'og:url');
                $meta->setAttribute('content', esc_url_raw($ogUrl));
                $head->appendChild($meta);
                $head->appendChild($doc->createTextNode("\n"));
            }
        }

        // 3) hreflang alternates
        self::injectHreflang($doc, $xpath, $head, $lang, $default);

        // 4) canonical: collapse accidental double slashes, then make sure it is self-referencing
        self::normalizeCanonical($xpath);
        self::ensureCanonical($doc, $xpath, $head, $lang, $default);
    }

    /**
     * True when an SEO plugin that writes its own meta descriptions is active.
     * Filter `ai_translate_seo_plugin_active` lets other setups opt in or out.
     *
     * @return bool
     */
    public static function seoPluginManagesMeta(): bool
    {
        $active = defined('WPSEO_VERSION')
            || defined('RANK_MATH_VERSION')
            || defined('AIOSEO_VERSION')
            || defined('SEOPRESS_VERSION')
            || defined('THE_SEO_FRAMEWORK_VERSION')
            || defined('SLIM_SEO_VER');
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook prefixed with plugin slug equivalent (ai_translate)
        return (bool) apply_filters('ai_translate_seo_plugin_active', $active);
    }

    /**
     * Make sure translated pages carry a canonical that points to themselves.
     * Adds one when missing, and replaces one that points to the default-language URL.
     * Search results and 404 pages are left alone.
     *
     * @param \DOMDocument $doc
     * @param \DOMXPath $xpath
     * @param \DOMElement $head
     * @param string $lang
     * @param string $default
     * @return void
     */
    private static function ensureCanonical($doc, $xpath, $head, $lang, $default): void
    {
        if ((function_exists('is_404') && is_404()) || (function_exists('is_search') && is_search())) {
            return;
        }
        $postId = is_singular() ? (int) get_queried_object_id() : 0;
        $currentAbs = self::currentPageUrlAbsolute();
        $selfUrl = self::buildHreflangUrl($currentAbs, (string) $lang, (string) $default, $postId);
        if ($selfUrl === '') {
            return;
        }

        $nodes = $xpath->query('//link[translate(@rel, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="canonical"]');
        if (!$nodes || $nodes->length === 0) {
            $el = $doc->createElement('link');
            $el->setAttribute('rel', 'canonical');
            $el->setAttribute('href', esc_url_raw($selfUrl));
            $head->appendChild($doc->createTextNode("\n"));
            $head->appendChild($el);
            $head->appendChild($doc->createTextNode("\n"));
            return;
        }

        // A theme and a plugin may both print one; several canonicals can cancel each other out.
        for ($i = $nodes->length - 1; $i > 0; $i--) {
            $extra = $nodes->item($i);
            if ($extra && $extra->parentNode) {
                $extra->parentNode->removeChild($extra);
            }
        }

        if (strtolower((string) $lang) === strtolower((string) $default)) {
            return;
        }
        $defaultUrl = self::buildHreflangUrl($currentAbs, (string) $default, (string) $default, $postId);
        $first = $nodes->item(0);
        if ($defaultUrl !== '' && $first instanceof \DOMElement
            && rtrim($first->getAttribute('href'), '/') === rtrim($defaultUrl, '/')) {
            $first->setAttribute('href', esc_url_raw($selfUrl));
        }
    }

    /**
     * Site root URL without the language prefix that the home_url filter adds on
     * translated requests. Always ends with a single slash.
     *
     * @return string
     */
    public static function homeRoot(): string
    {
        return trailingslashit((string) get_option('home', get_option('siteurl', '')));
    }

    /**
     * Collapse repeated slashes in the path of an existing rel=canonical
     * (e.g. https://example.com/en// becomes https://example.com/en/).
     *
     * @param \DOMXPath $xpath
     * @return void
     */
    private static function normalizeCanonical(\DOMXPath $xpath): void
    {
        $nodes = $xpath->query('//link[translate(@rel, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="canonical"]');
        if (!$nodes) {
            return;
        }
        foreach ($nodes as $node) {
            if (!($node instanceof \DOMElement)) {
                continue;
            }
            $href = trim($node->getAttribute('href'));
            $fixed = $href;
            $parts = preg_split('/([?#])/', $fixed, 2, PREG_SPLIT_DELIM_CAPTURE);
            if (is_array($parts) && isset($parts[0])) {
                $parts[0] = preg_replace('#(?<!:)/{2,}#', '/', $parts[0]);
                $fixed = implode('', $parts);
            }
            if ($fixed !== '' && $fixed !== $href) {
                $node->setAttribute('href', $fixed);
            }
        }
    }

    /**
     * Generate hreflang tags as plain text strings.
     *
     * @param string $lang
     * @param string $default
     * @return string
     */
    private static function generateHreflangTags($lang, $default)
    {
        $enabled = AI_Translate_Core::enabled_languages();
        $detectable = AI_Translate_Core::detectable_languages();
        $langs = array_values(array_unique(array_merge($enabled, $detectable)));
        if (is_string($default) && $default !== '' && !in_array($default, $langs, true)) {
            $langs[] = $default;
        }

        $currentAbs = self::currentPageUrlAbsolute();
        $defaultUrl = '';
        
        $post_id = 0;
        if (is_singular()) {
            $post_id = get_queried_object_id();
        }

        $tags = [];
        foreach ($langs as $lc) {
            $lc = sanitize_key((string) $lc);
            
            $href = self::buildHreflangUrl($currentAbs, $lc, $default, $post_id);
            if ($href === '') {
                continue;
            }
            
            if ($lc === $default) {
                $defaultUrl = $href;
            }
            
            $tags[] = '<link rel="alternate" hreflang="' . esc_attr($lc) . '" href="' . esc_url($href) . '" />';
        }

        if (is_string($default) && $default !== '') {
            if ($defaultUrl === '') {
                $defaultUrl = self::buildHreflangUrl($currentAbs, $default, $default, $post_id);
            }
            if ($defaultUrl !== '') {
                $tags[] = '<link rel="alternate" hreflang="x-default" href="' . esc_url($defaultUrl) . '" />';
            }
        }

        return implode("\n", $tags);
    }

    /**
     * Delegate to centralized active domain resolver.
     *
     * @return string
     */
    private static function get_active_domain()
    {
        return AI_Translate_Core::get_active_domain();
    }

    /**
     * Delegate to centralized homepage meta description.
     *
     * @return string
     */
    private static function get_homepage_meta_description()
    {
        return AI_Translate_Core::get_homepage_meta_description();
    }

    /**
     * Delegate to centralized website context.
     *
     * @return string
     */
    private static function get_website_context()
    {
        return AI_Translate_Core::get_website_context();
    }

    /**
     * Compute a meta description candidate in the site's default language.
     *
     * @return string
     */
    private static function computeMetaDescription()
    {
        // Homepage setting first
        if (is_front_page() || is_home()) {
            $homepage = self::get_homepage_meta_description();
            if ($homepage !== '') {
                return $homepage;
            }
        }
        if (is_singular() && !(is_front_page() || is_home())) {
            $postId = get_queried_object_id();
            if ($postId) {
                $excerpt = (string) get_post_field('post_excerpt', $postId, 'raw');
                if (trim($excerpt) !== '') {
                    return $excerpt;
                }
                $content = (string) get_post_field('post_content', $postId, 'raw');
                $stripped = wp_strip_all_tags(strip_shortcodes($content));
                return (string) wp_trim_words($stripped, 55, '');
            }
        }
        $blogdesc = (string) get_option('blogdescription', '');
        return $blogdesc;
    }

    /**
     * Translate a small meta string when needed using the batch API.
     *
     * @param string $text
     * @param string $default
     * @param string $lang
     * @param int    $maxChars Length the model is asked to stay within (0 = no limit), for meta descriptions.
     * @return string
     */
    private static function maybeTranslateMeta($text, $default, $lang, int $maxChars = 0)
    {
        if (!is_string($text) || $text === '') {
            return '';
        }
        if (!$default || !$lang || strtolower((string)$lang) === strtolower((string)$default)) {
            return $text;
        }
        if (preg_match('/^[a-z0-9\-]+$/i', trim($text)) && strpos($text, ' ') === false && strpos($text, '-') !== false) {
            return $text;
        }

        $cacheKey = $lang . '|' . md5($text);
        if (isset(self::$metaTranslationCache[$cacheKey])) {
            return self::$metaTranslationCache[$cacheKey];
        }

        $plan = ['segments' => [ ['id' => 'm', 'text' => (string)$text, 'type' => 'node'] ]];
        $ctx = [
            'website_context' => self::get_website_context(),
        ];
        if ($maxChars > 0) {
            $ctx['max_chars'] = $maxChars;
        }
        $res = AI_Batch::translate_plan($plan, $default, $lang, $ctx);
        $segs = isset($res['segments']) && is_array($res['segments']) ? $res['segments'] : [];
        $translated = isset($segs['m']) ? (string) $segs['m'] : $text;

        self::$metaTranslationCache[$cacheKey] = $translated;
        return $translated;
    }

    /**
     * Pre-translate multiple meta texts in a single API call.
     * Results are stored in $metaTranslationCache so subsequent
     * maybeTranslateMeta() calls return instantly from cache.
     *
     * @param string[] $texts  Raw texts to translate.
     * @param string   $default Source language.
     * @param string   $lang    Target language.
     */
    /**
     * Turn meta texts into translate_plan() segments: skips empty strings, slug-like tokens and
     * texts already in the per-request cache, and de-duplicates.
     *
     * @param string[] $texts
     * @param string   $lang
     * @param string   $idPrefix Prefix for the segment ids.
     * @return array<int, array{id:string,text:string,type:string}>
     */
    private static function buildMetaSegments(array $texts, $lang, string $idPrefix): array
    {
        $segments = [];
        $seen = [];
        $idx = 0;
        foreach ($texts as $text) {
            if (!is_string($text) || trim($text) === '') {
                continue;
            }
            if (preg_match('/^[a-z0-9\-]+$/i', trim($text)) && strpos($text, ' ') === false && strpos($text, '-') !== false) {
                continue;
            }
            $dedupKey = md5($text);
            if (isset($seen[$dedupKey]) || isset(self::$metaTranslationCache[$lang . '|' . $dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;
            $segments[] = ['id' => $idPrefix . $idx, 'text' => $text, 'type' => 'node'];
            $idx++;
        }
        return $segments;
    }

    /**
     * Register texts the page translation already produced in the target language, so the meta
     * pass does not send them to the API again. The head is translated together with the page
     * (title, meta description), and inject_dom() then collects those translated strings as if they
     * were source text: one extra sequential API round trip per page, for a result that is the same
     * text. Short or single-word strings are left out: they may be source text that does need
     * translating (for example a breadcrumb "Home" next to a menu item that kept the English word).
     *
     * @param array<string,mixed> $translations Segment id => translated text.
     * @param string              $lang         Target language.
     */
    public static function mark_translated(array $translations, $lang): void
    {
        if (!is_string($lang) || $lang === '') {
            return;
        }
        foreach ($translations as $value) {
            if (!is_string($value)) {
                continue;
            }
            $trimmed = trim($value);
            if (mb_strlen($trimmed) < 12 || !preg_match('/\s/', $trimmed)) {
                continue;
            }
            self::$metaTranslationCache[$lang . '|' . md5($trimmed)] = $trimmed;
            if ($trimmed !== $value) {
                self::$metaTranslationCache[$lang . '|' . md5($value)] = $value;
            }
        }
    }

    /**
     * Segments for the meta texts that inject_dom(), translateTwitterCards() and translateJsonLd()
     * translate later, each in its own sequential API round trip. Adding these to the page's own
     * translate_plan() call translates them in the same parallel stage; the later calls then find
     * every text in the segment cache and make no API request.
     *
     * @param string $html Page HTML in the default language.
     * @param string $lang Target language.
     * @return array<int, array{id:string,text:string,type:string}>
     */
    public static function prefetch_segments($html, $lang): array
    {
        $default = AI_Lang::default();
        if ($default === null || !is_string($html) || $html === '' || strtolower((string) $lang) === strtolower((string) $default)) {
            return [];
        }

        $texts = [];

        // <title>, meta description, og:description, og:image:alt, post title (same source as inject_dom)
        try {
            $doc = new \DOMDocument();
            $internalErrors = libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="utf-8" ?>' . self::ensureUtf8($html), LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();
            libxml_use_internal_errors($internalErrors);
            $texts = self::collectMetaTexts($doc, new \DOMXPath($doc));
        } catch (\Throwable $e) {
            $texts = [];
        }

        // Twitter Card tags (same pattern as translateTwitterCards)
        $twitterNames = ['twitter:text:title', 'twitter:title', 'twitter:description', 'twitter:image:alt'];
        $names = implode('|', array_map(function ($n) { return preg_quote($n, '#'); }, $twitterNames));
        if (preg_match_all('#<meta\s+name="(?:' . $names . ')"\s+content="([^"]+)"[^>]*>#i', $html, $twitterMatches) && !empty($twitterMatches[1])) {
            foreach ($twitterMatches[1] as $raw) {
                $decoded = html_entity_decode($raw, ENT_QUOTES, 'UTF-8');
                if (trim($decoded) !== '') {
                    $texts[] = $decoded;
                }
            }
        }

        // JSON-LD (same collector as translateJsonLd)
        if (preg_match_all('#<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $ldBlocks) && !empty($ldBlocks[1])) {
            foreach ($ldBlocks[1] as $raw) {
                $json = json_decode($raw, true);
                if (is_array($json)) {
                    self::collectJsonLdTexts($json, $texts);
                }
            }
        }

        return self::buildMetaSegments($texts, $lang, 'pf');
    }

    private static function batchTranslateMeta(array $texts, $default, $lang): void
    {
        if (empty($texts) || !is_string($default) || !is_string($lang)
            || $default === '' || $lang === '' || strtolower($lang) === strtolower($default)) {
            return;
        }

        $segments = self::buildMetaSegments($texts, $lang, 's');

        if (empty($segments)) {
            return;
        }

        $plan = ['segments' => $segments];
        $ctx = ['website_context' => self::get_website_context()];
        $res = AI_Batch::translate_plan($plan, $default, $lang, $ctx);
        $segs = isset($res['segments']) && is_array($res['segments']) ? $res['segments'] : [];

        foreach ($segments as $seg) {
            $id = $seg['id'];
            $origText = $seg['text'];
            $translated = isset($segs[$id]) ? trim((string) $segs[$id]) : '';
            if ($translated !== '') {
                self::$metaTranslationCache[$lang . '|' . md5($origText)] = $translated;
            }
        }
    }

    /**
     * Gather all meta/SEO texts from the DOM that may need translation.
     * Used to pre-populate the translation cache in a single batch call.
     *
     * @param \DOMDocument $doc
     * @param \DOMXPath    $xpath
     * @return string[]
     */
    private static function collectMetaTexts(\DOMDocument $doc, \DOMXPath $xpath): array
    {
        $texts = [];

        $titleNode = $doc->getElementsByTagName('title')->item(0);
        if ($titleNode) {
            $t = trim((string) $titleNode->textContent);
            if ($t !== '') {
                $texts[] = $t;
            }
        }

        $desc = self::computeMetaDescription();
        if ($desc !== '') {
            $texts[] = $desc;
        }

        $metaDescNodes = $xpath->query('//head/meta[translate(@name, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="description"]');
        if ($metaDescNodes && $metaDescNodes->length > 0) {
            $item = $metaDescNodes->item(0);
            if ($item instanceof \DOMElement) {
                $c = trim((string) $item->getAttribute('content'));
                if ($c !== '') {
                    $texts[] = $c;
                }
            }
        }

        $ogDescNodes = $xpath->query('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:description"]');
        if ($ogDescNodes && $ogDescNodes->length > 0) {
            $item = $ogDescNodes->item(0);
            if ($item instanceof \DOMElement) {
                $c = trim((string) $item->getAttribute('content'));
                if ($c !== '') {
                    $texts[] = $c;
                }
            }
        }

        $ogAltNodes = $xpath->query('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:image:alt"]');
        if ($ogAltNodes && $ogAltNodes->length > 0) {
            $item = $ogAltNodes->item(0);
            if ($item instanceof \DOMElement) {
                $c = trim((string) $item->getAttribute('content'));
                if ($c !== '') {
                    $texts[] = $c;
                }
            }
        }

        if (function_exists('is_singular') && is_singular()) {
            $postId = get_queried_object_id();
            if ($postId) {
                $postTitle = (string) get_the_title($postId);
                if ($postTitle !== '') {
                    $texts[] = $postTitle;
                }
            }
        }

        return $texts;
    }

    /**
     * Inject hreflang alternate links into <head>.
     *
     * @param \DOMDocument $doc
     * @param \DOMXPath $xpath
     * @param \DOMElement $head
     * @param string $current
     * @param string $default
     * @return void
     */
    private static function injectHreflang($doc, $xpath, $head, $current, $default)
    {
        // Search results are noindex and have no per-language equivalent.
        if (function_exists('is_search') && is_search()) {
            return;
        }

        // Remove all existing hreflang alternate links to ensure clean injection
        // This prevents conflicts with incorrectly generated hreflang tags from other sources
        $links = $xpath->query('//head/link[@rel="alternate" and @hreflang]');
        if ($links) {
            foreach ($links as $lnk) {
                if ($lnk instanceof \DOMElement && $lnk->parentNode) {
                    $lnk->parentNode->removeChild($lnk);
                }
            }
        }

        $enabled = AI_Translate_Core::enabled_languages();
        $detectable = AI_Translate_Core::detectable_languages();
        $langs = array_values(array_unique(array_merge($enabled, $detectable)));
        if (is_string($default) && $default !== '' && !in_array($default, $langs, true)) {
            $langs[] = $default;
        }

        $currentAbs = self::currentPageUrlAbsolute();
        $defaultUrl = '';
        
        // Determine post_id for singular pages to enable slug translation
        $post_id = 0;
        if (is_singular()) {
            $post_id = get_queried_object_id();
        }

        foreach ($langs as $lc) {
            $lc = sanitize_key((string) $lc);
            
            // Build URL with translated slug if available
            $href = self::buildHreflangUrl($currentAbs, $lc, $default, $post_id);
            if ($href === '') {
                continue;
            }
            
            if ($lc === $default) {
                $defaultUrl = $href;
            }
            $el = $doc->createElement('link');
            $el->setAttribute('rel', 'alternate');
            $el->setAttribute('hreflang', $lc);
            $el->setAttribute('href', esc_url_raw($href));
            $head->appendChild($doc->createTextNode("\n"));
            $head->appendChild($el);            
        }

        // x-default equals default language URL
        if (is_string($default) && $default !== '' ) {
            if ($defaultUrl === '') {
                $defaultUrl = self::buildHreflangUrl($currentAbs, $default, $default, $post_id);
            }
            if ($defaultUrl !== '') {
                $el = $doc->createElement('link');
                $el->setAttribute('rel', 'alternate');
                $el->setAttribute('hreflang', 'x-default');
                $el->setAttribute('href', esc_url_raw($defaultUrl));
                $head->appendChild($doc->createTextNode("\n"));
                $head->appendChild($el);
                $head->appendChild($doc->createTextNode("\n"));
            }
        }
    }
    
    /**
     * Build hreflang URL with translated slug for a given language.
     *
     * @param string $currentUrl
     * @param string $targetLang
     * @param string $default
     * @param int $post_id
     * @return string
     */
    private static function buildHreflangUrl($currentUrl, $targetLang, $default, $post_id)
    {
        // A separate posts page (is_home without is_front_page) has its own (translated) slug,
        // not the homepage URL. is_singular() is false there, so callers pass post_id 0.
        $blogPageId = self::separateBlogPageId();
        if ($blogPageId > 0) {
            $post_id = $blogPageId;
        } elseif (is_front_page() || is_home()) {
            // For homepage
            if (strtolower($targetLang) === strtolower($default)) {
                return self::homeRoot();
            }
            return home_url('/' . $targetLang . '/');
        }

        // For singular posts/pages with slug translation
        if ($post_id > 0 && function_exists('ai_translate_build_translated_path')) {
            $path = ai_translate_build_translated_path((int) $post_id, $targetLang, $default, '/');
            if ($path !== null && $path !== '') {
                return home_url($path);
            }
        }
        
        // Fallback: use basic rewrite (language prefix only)
        $path = AI_URL::rewrite_single_href($currentUrl, $targetLang, $default);
        // An absolute URL means the href was left untouched (no per-language path): omit the tag
        // instead of producing https://host/https://host/.
        if (!is_string($path) || $path === '' || preg_match('#^[a-z][a-z0-9+.\-]*://#i', $path)) {
            return '';
        }
        return home_url($path);
    }

    /**
     * Return the translated URL for a post and language (same URL as hreflang uses).
     * Use this for warm cache, crawlers, or any code that needs the canonical translated URL.
     *
     * @param int    $post_id Post ID (0 = homepage).
     * @param string $lang    Language code.
     * @return string Full URL or empty string on failure.
     */
    public static function get_translated_url($post_id, $lang)
    {
        $lang    = sanitize_key((string) $lang);
        $default = AI_Lang::default();
        if ($default === null || $default === '') {
            return '';
        }

        $front_page_id = (int) get_option('page_on_front');
        if ($front_page_id > 0 && (int) $post_id === $front_page_id) {
            if (strtolower($lang) === strtolower($default)) {
                return self::homeRoot();
            }
            return home_url('/' . $lang . '/');
        }

        if ((int) $post_id === 0) {
            if (strtolower($lang) === strtolower($default)) {
                return self::homeRoot();
            }
            return home_url('/' . $lang . '/');
        }

        // 404 page: use a non-existent path to trigger a 404 response
        if ((int) $post_id === -1) {
            return home_url('/' . $lang . '/ait-404-cache-warm/');
        }

        if (function_exists('ai_translate_build_translated_path')) {
            $path = ai_translate_build_translated_path((int) $post_id, $lang, $default, '/');
            if ($path !== null && $path !== '') {
                return home_url($path);
            }
        }

        $currentUrl = get_permalink((int) $post_id);
        if (!$currentUrl) {
            return '';
        }
        $path = AI_URL::rewrite_single_href($currentUrl, $lang, $default);
        if (!is_string($path) || $path === '') {
            return '';
        }
        return home_url($path);
    }

    /**
     * Determine if a given Open Graph property is missing.
     *
     * @param \DOMXPath $xpath
     * @param string $prop
     * @return bool
     */
    private static function isOgMissing($xpath, $prop)
    {
        // Search entire document, not just <head>. DOMDocument may move OG tags from
        // Jetpack/Yoast/RankMath to <body> when placeholder <div>s break <head> structure.
        $q = sprintf('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="%s"]', strtolower($prop));
        $nodes = $xpath->query($q);
        return !($nodes && $nodes->length > 0);
    }

    /** Largest original file used for og:image; bigger files are often refused by social platforms. */
    private const SOCIAL_IMAGE_MAX_BYTES = 5 * 1024 * 1024;

    /**
     * Image of an attachment that social platforms can show (JPEG, PNG or GIF).
     *
     * Plugins that map uploads to AVIF or WebP make wp_get_attachment_image_url() return such a
     * file, which LinkedIn and others do not display. In that case the original upload is used
     * when it is JPEG, PNG or GIF and below 5 MB, otherwise a JPEG copy of the size from the
     * attachment's 'sources' metadata. Without either the regular image is kept.
     *
     * @param int    $attachmentId
     * @param string $size
     * @return array{url:string,width:int,height:int,mime:string}|null
     */
    public static function socialImage(int $attachmentId, string $size = 'large'): ?array
    {
        if ($attachmentId <= 0) {
            return null;
        }
        $src = wp_get_attachment_image_src($attachmentId, $size);
        if (!is_array($src) || !is_string($src[0] ?? null) || $src[0] === '') {
            return null;
        }
        $url = (string) $src[0];
        $current = [
            'url' => $url,
            'width' => (int) ($src[1] ?? 0),
            'height' => (int) ($src[2] ?? 0),
            'mime' => self::imageMimeFromName($url),
        ];
        if (!in_array($current['mime'], ['image/avif', 'image/webp'], true)) {
            return $current;
        }

        $originalUrl = wp_get_original_image_url($attachmentId);
        $originalPath = wp_get_original_image_path($attachmentId);
        if (is_string($originalUrl) && $originalUrl !== '' && is_string($originalPath) && $originalPath !== '') {
            $mime = self::imageMimeFromName($originalPath);
            $bytes = @filesize($originalPath);
            if (self::isSocialMime($mime) && is_int($bytes) && $bytes > 0 && $bytes < self::SOCIAL_IMAGE_MAX_BYTES) {
                $dims = wp_getimagesize($originalPath);
                return [
                    'url' => $originalUrl,
                    'width' => is_array($dims) ? (int) ($dims[0] ?? 0) : 0,
                    'height' => is_array($dims) ? (int) ($dims[1] ?? 0) : 0,
                    'mime' => $mime,
                ];
            }
        }

        $meta = wp_get_attachment_metadata($attachmentId);
        if (is_array($meta)) {
            $sized = $meta['sizes'][$size] ?? null;
            $entry = is_array($sized) ? $sized : $meta;
            $file = $entry['sources']['image/jpeg']['file'] ?? '';
            if (is_string($file) && $file !== '') {
                $base = substr($url, 0, (int) strrpos($url, '/') + 1);
                return [
                    'url' => $base . wp_basename($file),
                    'width' => (int) ($entry['width'] ?? 0),
                    'height' => (int) ($entry['height'] ?? 0),
                    'mime' => 'image/jpeg',
                ];
            }
        }

        return $current;
    }

    /**
     * Keep og:image:width, og:image:height, og:image:type and og:image:secure_url in line with
     * the image written to og:image, where the page already has those tags.
     *
     * @param \DOMXPath $xpath
     * @param array{url:string,width:int,height:int,mime:string} $image
     */
    private static function syncOgImageProperties(\DOMXPath $xpath, array $image): void
    {
        $values = [
            'og:image:width' => $image['width'] > 0 ? (string) $image['width'] : '',
            'og:image:height' => $image['height'] > 0 ? (string) $image['height'] : '',
            'og:image:type' => $image['mime'],
            'og:image:secure_url' => stripos($image['url'], 'https://') === 0 ? esc_url_raw($image['url']) : '',
        ];
        foreach ($values as $prop => $value) {
            if ($value === '') {
                continue;
            }
            $nodes = $xpath->query(sprintf('//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="%s"]', $prop));
            if ($nodes && $nodes->length > 0) {
                $node = $nodes->item(0);
                if ($node instanceof \DOMElement) {
                    $node->setAttribute('content', $value);
                }
            }
        }
    }

    /**
     * Image type from a file name or URL, by extension.
     *
     * @param string $name
     * @return string
     */
    private static function imageMimeFromName(string $name): string
    {
        $path = (string) wp_parse_url($name, PHP_URL_PATH);
        $ext = strtolower(pathinfo($path !== '' ? $path : $name, PATHINFO_EXTENSION));
        $map = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'jpe' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
        ];
        return $map[$ext] ?? '';
    }

    /**
     * @param string $mime
     * @return bool
     */
    private static function isSocialMime(string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true);
    }

    /**
     * Length a translated meta description should stay within, asked of the model so it rarely
     * needs cutting: Chinese, Japanese and Korean characters take about twice the width of Latin
     * ones in search results.
     *
     * @param string $lang
     * @return int
     */
    private static function metaDescriptionTarget($lang): int
    {
        return in_array(self::baseLang($lang), ['zh', 'ja', 'ko'], true) ? 80 : 155;
    }

    /**
     * Base language code: "zh-CN" and "pt_BR" become "zh" and "pt".
     *
     * @param string $lang
     * @return string
     */
    private static function baseLang($lang): string
    {
        $parts = preg_split('/[-_]/', strtolower((string) $lang));
        return (string) ($parts[0] ?? '');
    }

    /**
     * Shorten a meta description to at most $max characters without cutting a word in half.
     * Prefers the last sentence end within the limit (no suffix then), then a word boundary:
     * a space, or for languages written without spaces (Chinese, Japanese, Thai) a punctuation
     * mark. Anything but a sentence end gets a single "…".
     *
     * @param string $text
     * @param int    $max
     * @param string $lang
     * @return string
     */
    private static function truncateMetaDescription($text, $max, $lang)
    {
        $text = trim((string) $text);
        if ($text === '' || mb_strlen($text) <= $max) {
            return $text;
        }
        $suffix = "\u{2026}";

        // A sentence end in the second half of the limit: ". ! ?" followed by whitespace,
        // or a full-width mark, which needs no space after it.
        $minSentence = (int) floor($max * 0.4);
        $window = mb_substr($text, 0, $max + 1);
        if (preg_match_all('/[.!?](?=\s)|[\x{3002}\x{FF01}\x{FF1F}]/u', $window, $m, PREG_OFFSET_CAPTURE)) {
            for ($i = count($m[0]) - 1; $i >= 0; $i--) {
                $end = mb_strlen(substr($window, 0, $m[0][$i][1])) + 1;
                if ($end > $max) {
                    continue;
                }
                if ($end >= $minSentence) {
                    return rtrim(mb_substr($text, 0, $end));
                }
                break;
            }
        }

        // Otherwise cut at a word boundary, leaving room for the suffix.
        $room = $max - mb_strlen($suffix);
        $cut = mb_substr($text, 0, $room);
        $next = mb_substr($text, $room, 1);
        $noSpaces = in_array(self::baseLang($lang), ['zh', 'ja', 'th'], true);

        $breakAt = null;
        if ($noSpaces) {
            if (preg_match_all('/[\x{3001}\x{FF0C}\x{3002},]/u', $cut, $p, PREG_OFFSET_CAPTURE)) {
                $last = end($p[0]);
                $breakAt = mb_strlen(substr($cut, 0, $last[1]));
            }
        }
        if ($breakAt === null) {
            if (preg_match('/\s/u', $next)) {
                $breakAt = mb_strlen($cut);
            } else {
                $lastSpace = mb_strrpos($cut, ' ');
                if ($lastSpace !== false && $lastSpace > 0) {
                    $breakAt = $lastSpace;
                }
            }
        }
        if ($breakAt !== null && $breakAt > 0) {
            $cut = mb_substr($cut, 0, $breakAt);
        }

        // Drop a dangling comma, dash or colon before the ellipsis.
        $cut = preg_replace('/[\s,;:\-\x{2013}\x{2014}\x{3001}\x{FF0C}]+$/u', '', $cut);
        return $cut . $suffix;
    }

    /**
     * Delegate to centralized UTF-8 helper.
     *
     * @param string $html
     * @return string
     */
    private static function ensureUtf8($html)
    {
        return AI_DOM::ensureUtf8($html);
    }

    /**
     * Whether a two-letter path segment is one of the site's languages.
     *
     * @param string $code
     * @return bool
     */
    private static function isKnownLanguage(string $code): bool
    {
        $known = array_merge(
            AI_Translate_Core::enabled_languages(),
            AI_Translate_Core::detectable_languages(),
            [(string) AI_Lang::default()]
        );
        return in_array(strtolower($code), array_map('strtolower', array_map('strval', $known)), true);
    }

    /**
     * Compute absolute URL for the current page.
     *
     * @return string
     */
    /**
     * Post ID of the posts page when the current view is a separate blog index
     * (static front page plus a posts page), otherwise 0.
     *
     * @return int
     */
    private static function separateBlogPageId()
    {
        if (!is_home() || is_front_page()) {
            return 0;
        }
        return max(0, (int) get_option('page_for_posts'));
    }

    private static function currentPageUrlAbsolute()
    {
        if (is_singular()) {
            $postId = get_queried_object_id();
            if ($postId) {
                $p = get_permalink($postId);
                if (is_string($p) && $p !== '') return (string) $p;
            }
        }
        $blogPageId = self::separateBlogPageId();
        if ($blogPageId > 0) {
            $p = get_permalink($blogPageId);
            if (is_string($p) && $p !== '') return (string) $p;
        }
        if (is_front_page() || is_home()) {
            return self::homeRoot();
        }
        // Archives: use the request path without its language prefix, so every target
        // language is built from the original-language path.
        $path = ai_translate_request_path(true);
        $reqLang = ai_translate_lang_in_path($path);
        if ($reqLang !== null && self::isKnownLanguage($reqLang)) {
            $path = ai_translate_strip_lang_prefix($path, $reqLang);
        }
        return self::homeRoot() . ltrim($path, '/');
    }

    /**
     * Translate Twitter Card meta tags in final HTML.
     * Runs on the fully assembled HTML (after DOMDocument + placeholder restore)
     * because DOMDocument may move Jetpack meta tags out of <head> when
     * preceding script/style placeholders break the head structure.
     *
     * @param string $html Full HTML output.
     * @param string $lang Target language code.
     * @return string HTML with translated Twitter Card meta tags.
     */
    public static function translateTwitterCards($html, $lang)
    {
        $default = AI_Lang::default();
        if ($default === null || strtolower((string) $lang) === strtolower((string) $default)) {
            return $html;
        }

        $twitterNames = ['twitter:text:title', 'twitter:title', 'twitter:description', 'twitter:image:alt'];
        $names = implode('|', array_map(function ($n) { return preg_quote($n, '#'); }, $twitterNames));
        $pattern = '#(<meta\s+name="(?:' . $names . ')"\s+content=")([^"]+)("[^>]*>)#i';

        if (preg_match_all($pattern, $html, $allMatches) && !empty($allMatches[2])) {
            $texts = [];
            foreach ($allMatches[2] as $raw) {
                $decoded = html_entity_decode($raw, ENT_QUOTES, 'UTF-8');
                if (trim($decoded) !== '') {
                    $texts[] = $decoded;
                }
            }
            self::batchTranslateMeta($texts, $default, $lang);
        }

        return preg_replace_callback($pattern, function ($m) use ($default, $lang) {
            $original = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            if (trim($original) === '') {
                return $m[0];
            }
            $translated = self::maybeTranslateMeta($original, $default, $lang);
            if (!is_string($translated) || $translated === '' || $translated === $original) {
                return $m[0];
            }
            return $m[1] . esc_attr($translated) . $m[3];
        }, $html);
    }

    /**
     * Translate JSON-LD BreadcrumbList name fields in final HTML.
     * Called after script placeholders have been restored.
     *
     * @param string $html Full HTML output.
     * @param string $lang Target language code.
     * @return string HTML with translated JSON-LD.
     */
    public static function translateJsonLd($html, $lang)
    {
        $default = AI_Lang::default();
        if ($default === null || strtolower((string) $lang) === strtolower((string) $default)) {
            return $html;
        }

        if (preg_match_all('#<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $allBlocks) && !empty($allBlocks[1])) {
            $texts = [];
            foreach ($allBlocks[1] as $raw) {
                $json = json_decode($raw, true);
                if (is_array($json)) {
                    self::collectJsonLdTexts($json, $texts);
                }
            }
            if (!empty($texts)) {
                self::batchTranslateMeta($texts, $default, $lang);
            }
        }

        return preg_replace_callback(
            '#(<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>)(.*?)(</script>)#is',
            function ($m) use ($default, $lang) {
                $json = json_decode($m[2], true);
                if (!is_array($json)) {
                    return $m[0];
                }

                $changed = self::translateJsonLdNode($json, $default, $lang);
                if (!$changed) {
                    return $m[0];
                }

                $encoded = wp_json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (!is_string($encoded) || $encoded === '') {
                    return $m[0];
                }
                return $m[1] . $encoded . $m[3];
            },
            $html
        );
    }    /**
     * Recursively translate name/description fields in JSON-LD BreadcrumbList nodes.
     *
     * @param array  &$node   JSON-LD node (modified in place).
     * @param string $default Default language.
     * @param string $lang    Target language.
     * @return bool Whether any field was translated.
     */
    /**
     * Recursively collect translatable text values from a JSON-LD structure.
     *
     * @param array    $node   JSON-LD node.
     * @param string[] &$texts Collected texts (appended in place).
     */
    private static function collectJsonLdTexts(array $node, array &$texts): void
    {
        $type = $node['@type'] ?? '';
        if ($type === 'BreadcrumbList' && isset($node['itemListElement']) && is_array($node['itemListElement'])) {
            foreach ($node['itemListElement'] as $item) {
                if (isset($item['name']) && is_string($item['name']) && trim($item['name']) !== '') {
                    $texts[] = $item['name'];
                }
            }
        }
        // WooCommerce Product schema: only name/description are user-facing prose;
        // offers, sku, brand and ratings must stay untouched.
        if ($type === 'Product') {
            foreach (['name', 'description'] as $field) {
                if (isset($node[$field]) && is_string($node[$field]) && trim($node[$field]) !== '') {
                    $texts[] = $node[$field];
                }
            }
        }
        if (isset($node['@graph']) && is_array($node['@graph'])) {
            foreach ($node['@graph'] as $graphNode) {
                if (is_array($graphNode)) {
                    self::collectJsonLdTexts($graphNode, $texts);
                }
            }
        }
    }

    /** JSON-LD types (CreativeWork family) that carry an inLanguage property. */
    private const JSONLD_LANGUAGE_TYPES = [
        'WebSite', 'WebPage', 'CollectionPage', 'ItemPage', 'AboutPage', 'ContactPage',
        'FAQPage', 'SearchResultsPage', 'ProfilePage', 'Article', 'BlogPosting', 'NewsArticle',
        'TechArticle', 'Blog',
    ];

    /**
     * Point an internal URL in structured data at the current language.
     * External URLs and values that are not URLs are returned unchanged.
     *
     * @param mixed  $url
     * @param string $lang
     * @param string $default
     * @return mixed
     */
    private static function localizeJsonLdUrl($url, $lang, $default)
    {
        if (!is_string($url) || $url === '') {
            return $url;
        }
        $home = self::homeRoot();
        $homeHost = wp_parse_url($home, PHP_URL_HOST);
        $host = wp_parse_url($url, PHP_URL_HOST);
        if (!$host || !$homeHost || strcasecmp((string) $host, (string) $homeHost) !== 0) {
            return $url;
        }
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $sub = rtrim((string) wp_parse_url($home, PHP_URL_PATH), '/');
        $rel = ($sub !== '' && str_starts_with($path, $sub)) ? substr($path, strlen($sub)) : $path;
        if ($rel === '' || $rel === '/') {
            return home_url('/' . $lang . '/');
        }
        $rewritten = AI_URL::rewrite_single_href($url, $lang, $default);
        if (!is_string($rewritten) || $rewritten === '' || preg_match('#^[a-z][a-z0-9+.\-]*://#i', $rewritten)) {
            return $url;
        }
        return home_url($rewritten);
    }

    private static function translateJsonLdNode(array &$node, $default, $lang)
    {
        $type = $node['@type'] ?? '';
        $changed = false;

        // inLanguage must describe the page as served, not the language it was written in.
        if (array_intersect(self::JSONLD_LANGUAGE_TYPES, (array) $type)) {
            $htmlLang = AI_OB::getLangAttribute((string) $lang);
            if (($node['inLanguage'] ?? null) !== $htmlLang) {
                $node['inLanguage'] = $htmlLang;
                $changed = true;
            }
        }

        if ($type === 'BreadcrumbList' && isset($node['itemListElement']) && is_array($node['itemListElement'])) {
            foreach ($node['itemListElement'] as &$item) {
                if (isset($item['item']) && is_string($item['item'])) {
                    $localized = self::localizeJsonLdUrl($item['item'], (string) $lang, (string) $default);
                    if ($localized !== $item['item']) {
                        $item['item'] = $localized;
                        $changed = true;
                    }
                }
                if (isset($item['name']) && is_string($item['name']) && trim($item['name']) !== '') {
                    $translated = self::maybeTranslateMeta($item['name'], $default, $lang);
                    if (is_string($translated) && $translated !== '' && $translated !== $item['name']) {
                        $item['name'] = $translated;
                        $changed = true;
                    }
                }
            }
            unset($item);
        }
        // WooCommerce Product schema: translate name/description only (see collector).
        if ($type === 'Product') {
            foreach (['name', 'description'] as $field) {
                if (isset($node[$field]) && is_string($node[$field]) && trim($node[$field]) !== '') {
                    $translated = self::maybeTranslateMeta($node[$field], $default, $lang);
                    if (is_string($translated) && $translated !== '' && $translated !== $node[$field]) {
                        $node[$field] = $translated;
                        $changed = true;
                    }
                }
            }
        }
        // Handle @graph arrays (used by Yoast and others)
        if (isset($node['@graph']) && is_array($node['@graph'])) {
            foreach ($node['@graph'] as &$graphNode) {
                if (is_array($graphNode)) {
                    if (self::translateJsonLdNode($graphNode, $default, $lang)) {
                        $changed = true;
                    }
                }
            }
            unset($graphNode);
        }        return $changed;
    }
}
