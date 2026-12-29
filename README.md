=== AI Translate: Free AI Translation, You Pick the Model ===
Contributors: gkanters
Tags: translation, multilingual, woocommerce, seo, artificial intelligence
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 2.4.9
Requires PHP: 8.0
License: GPLv2 or later
License URI: [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html)
Plugin homepage: [https://wordpress.org/plugins/ai-translate](https://wordpress.org/plugins/ai-translate)

Translate your WordPress site into any language with the AI model of your choice. Free plugin, you only pay for tokens. Fast, SEO-friendly.

## Description

AI Translate automatically translates your entire website using advanced artificial intelligence. The plugin translates pages, posts, titles, menus, and more in real time while customers and bots visit your website in their perferred language. Use cache warming to improve performance for first visitors. Choose any model you wish, from frontier models to a locally installed model. 

### What makes AI Translate unique?

**🎯 Smart AI Analysis**
The AI has an option to analyze your website to understand what you do and how you communicate. This ensures translations are tailored to your brand, terminology, and tone of voice.

**⚡ Intelligent Caching**
With intelligent caching, your site runs fast, even with many translations. Translations are automatically updated when you change original content, without extra API costs.

**🌍 SEO-Friendly**
Automatic hreflang tags, translated URL slugs, and proper indexing ensure search engines can properly index all language versions of your site.

## Features

- **🌐 Automatic Translation** - Pages, posts, and custom post types are automatically translated
- **✨ Smart AI** - Generates a summary of your site for context-aware translations.
- **🌍 35+ Languages** - Support for all major world languages and much more.
- **⚡ Fast Caching** - Intelligent cache for better performance and lower costs.
- **🔄 Automatic Updates** - Cache expires immediately of content when the original page changes .
- **🍪 Remembers Preferences** - Saves each visitor's language preference (via cookies).
- **🎨 Easy to Use** - Simple language switcher in the left corner of your website.
- **🔧 Flexible** - Choose your own AI model (OpenAI, Deepseek, or other APIs).
- **🔗 SEO-Friendly** - Also translates URLs for better search engine optimization.
- **🔥 Cache-Warming** - Have all pages pre-translated so they are immediately available to visitors.

## Installation

1. **Install the plugin** - Upload to `/wp-content/plugins/ai-translate/` or install directly via  WordPress (plugin screen)
2. **Activate** - Go to the 'Plugins' menu and activate AI Translate
3. **Configure** - Go to 'Admin > AI Translate' to configure settings
4. **Add API key** - Add your API key and select which languages you want to support
5. **Tip for best performance** - Use Memcached or Redis for even faster caching (optional)

### Permalinks

AI Translate requires **friendly permalinks** to function properly. The plugin automatically sets your permalinks to the "Post name" structure (`/%postname%/`) during activation if they are currently set to "Plain". This is necessary for the language-prefixed URLs (e.g., `/de/`, `/en/`) to work correctly.

If you manually change permalinks to "Plain" after activation, you will see a warning in the WordPress admin, and the language switching will not work as expected.

## Frequently Asked Questions

### What are the costs for using AI Translate?

AI Translate is free to use, but you need an API key from an AI service provider like OpenAI or Deepseek. Costs depend on your usage and the provider you choose. At OpenAI, translating an average 500-word page costs approximately €0.01.

### Which languages are supported?

AI Translate supports 35+ languages including Dutch, English, German, French, Spanish, Italian, Portuguese, Russian, Chinese, Japanese, Korean, Arabic, Hindi, Thai, Georgian, Swedish, Norwegian, Danish, Finnish, Polish, Czech, Greek, Romanian, and more.

### How does caching work?

AI Translate uses a smart caching system that stores translations in WordPress and files. Translations are only regenerated when the original content changes. This saves API costs and improves your website speed.

### Does AI Translate work with all themes?

Yes! AI Translate is designed to work with all WordPress themes. The plugin uses standard WordPress functions, so compatibility is guaranteed.

### How is my privacy protected?

AI Translate only sends website content for translation to the AI service. No personal data, IP addresses, or other privacy-sensitive information is shared. All translations are stored locally in the cache.

### What happens if the AI service is unavailable?

If the AI service is temporarily unavailable, AI Translate displays the original content in the default language. Cached translations remain available and your website continues to work normally.

### How can I optimize performance?

For optimal performance, we recommend:

- Using a caching plugin like Jetpack, WP Rocket, or W3 Total Cache
- Configuring Memcached or Redis for database caching
- Adjusting cache duration based on how often you update content



### Can I use AI Translate for a multilingual webshop?

Yes! AI Translate works with WooCommerce and other e-commerce plugins. Product titles, descriptions, and categories are automatically translated. Note: prices and technical specifications are not translated.

### How often are translations updated?

Translations are only updated when the original content changes. This happens automatically and prevents unnecessary API costs. You can also manually clear the cache via the admin settings.

### Is AI Translate SEO-friendly?

Yes! AI Translate is fully SEO-friendly. It automatically generates hreflang tags, meta tags,  translates URL slugs, and ensures search engines can properly index all language versions. You do not even need additional SEO plugins anymore

### What do I need to do if a language is not translated ?

Not all languages can be translated with all models. So first make sure you use a model that supports the language. Another reason can be that the rewrite rules must be flushed when adding an new language. Disable and enable the plugin will do this. 

### Can I customize the AI prompts?

The AI prompts are optimized for the best translations by analyzing your website and adjusting the tone. You can add extra context about your site in the admin settings, but this should not be necessary.

### What's the difference between "Enabled Languages" and "Detectable Languages"?

**Enabled Languages** are languages visible in the language switcher (the flag button on your website). Visitors can directly select these languages.

**Detectable Languages** are automatically detected based on the visitor's browser language, but are not visible in the switcher. Ideal for languages you want to support without cluttering the interface.

## Configuration

All plugin settings can be found under 'AI Translate' in your WordPress admin menu.

### API Settings

- **🔑 API Provider** - Select a provider of your AI translation API (e.g. OpenAI), or "WordPress AI (Connectors)" to use the AI providers you connected in WordPress 7.0 or later
- **🔐 API Key** - Your API authentication key
- **🤖 Translation Model** - Choose your preferred AI model

### Language Settings

- **🌍 Default Language** - The main language of your website
- **🎯 Enabled Languages** - Languages visible in the language switcher
- **🔍 Detectable Languages** - Automatic translation on browser match, but not in switcher

### Cache Settings

- **⏱️ Cache Duration (days)** - How long translated content stays cached
- **🗑️ Cache Management** - Clear all cache, only transient cache, or cache per language
- **🔄 Automatic cache invalidation** - Cache is only refreshed on content changes

### Advanced Settings

- **📄 Homepage Meta Description** - Set a custom meta description that will be automatically translated.
- **✨ Auto-generate site context** - Let the AI automatically analyze your site for better translations

## Usage

After configuration, AI Translate automatically adds a language switcher to your website (default: bottom left). Visitors can select their preferred language; content is translated instantly or loaded from cache. 

Each visitor's language preference is remembered for future visits.

## Cache

- **📁 Location** - Translations are cached in `/wp-content/uploads/ai-translate/cache/`
- **🧹 Auto-cleanup** - Expired cache is automatically cleaned up
- **🔧 Manual clearing** - Clear cache manually via plugin settings

## Recommended Model Selection

- **💡 OpenAI**: `gpt-6-luna` Good in most languages and the cheapest of the good choices.
- **💰 DeepSeek**: `deepseek-flash` Cost-effective and good in Chinese, Japanese and Korean.
- **🔧 OpenRouter**: `google/gemini-3.1-flash-lite` has a very good price/performance ratio.
- **💡 Groq**: `openai/gpt-oss-120b` Extremely fast, pretty cheap and very good in translating.

These defaults were chosen by benchmarking translation quality in 25 languages against cost, leaving out models that think before answering. They are kept in `includes/default-models.json`, and the plugin checks once a week for an updated list (see External Services). Your own model choice is never changed.

## Development

- 🔗 Path-based language URLs for SEO
- 🚀 Support for more content types and translation improvements are in development
- ⚡ Caching and API optimization are continuously improved

## External Services

AI Translate requires an API key from one of the supported providers, or an AI provider connected in WordPress 7.0 or later (Settings > Connectors). In that case the texts go to that provider through the WordPress AI Client:

#### Data Handling

- 🔒 Only website content for translation is sent—no visitor IP or personal data
- 💾 All translations are cached locally; nothing is shared externally

#### Preferred model list

Once a week the plugin downloads a small public file with the preferred model per provider from `https://raw.githubusercontent.com/gerard-kanters/ai-translate/master/includes/default-models.json` (GitHub). The request is a plain download and sends no data about your site or visitors. If it fails, the list bundled with the plugin is used. Use the `ai_translate_default_models_url` filter to change the address, or return an empty string to turn the download off.

## Requirements

- ✅ WordPress 6.2 or higher
- ✅ PHP 8 or higher
- 🔑 API key for OpenAI, Deepseek, or compatible service, or an AI provider connected under Settings > Connectors (WordPress 7.0 or later)

## Changelog

### 2.4.9
- Better: visitors who click a search result get the page in the language of that result, also when their browser or an earlier visit prefers another language. The homepage still opens in the visitor's own language.
- New: on WordPress 7.0 and later you can choose "WordPress AI (Connectors)" as provider. Translations then use the AI providers you connected under Settings > Connectors, without a separate API key in this plugin.
- Better: when a provider connected in WordPress stops offering your model, translations switch to another model of that same provider and the settings screen says so. Without a suitable replacement, the settings screen asks you to pick another model.
- Better: translations address your visitors in one consistent way, formal or informal (for example "Sie" or "du" in German). The plugin follows the texts of your own site; if these do not show it, the tone in your Website Context. Pages that were already translated change after you clear the cache.
- Better: the settings screen is translated completely again in all 11 languages, and many existing translations are corrected.

### 2.4.8
- Better: the glossary is now a simple list of names that are not translated, one per line, for all languages at once. Upper and lower case do not matter. Lines that repeated a name for every language are shortened to that name; lines with a real translation per language keep working.
- Better: a text that is only such a name, like a menu item, is no longer sent to the AI.
- Better: sentences with bold, italic or linked words are sent to the AI in reading order, which gives better translations.
- Fix: visitors whose saved language is no longer offered got a "not found" page. They now get the page in their browser language or the default language.
- Fix: a changed product price, sale or stock, excerpt or featured image now shows on translated pages right away.
- Fix: the language redirect in the browser keeps the query string, works when WordPress is installed in a subfolder and no longer runs in page builders.
- Fix: with Zero Data Retention on, most translation requests to OpenRouter were sent without the ZDR flag. Every request now carries it.
- Fix: when the API refuses the key, has no credit left or keeps limiting requests, a page view stops after a few calls instead of trying every text again. Texts that were already translated are no longer sent again.
- Safer: pages rendered for logged-in users are no longer stored in the shared translation cache.
- Safer: an unused admin request that returned all plugin settings, including API keys, is removed.

### 2.4.7
- Fix: the language switcher now links straight to the translated page address (for example /de/kontakt/ instead of /de/contact/), the same address as the hreflang tags, also on pages that were already cached. Visitors and search engines no longer go through a redirect, so Google Search Console stops reporting these links as "Page with redirect".
- Fix: on sites with a separate blog page, the hreflang tags of that page pointed to the homepage of each language. They now point to the blog page itself, in each language.
- Fix: clearing the slug cache no longer breaks translated URLs. The current slugs are kept in the slug history first, so old links and search results still redirect to the page.
- Fix: when the translation API fails (invalid key, no credit, retired model), a page that is still in the source language is no longer cached under the language URL.
- Better: when a page cannot be translated again (for example when the API credit has run out), visitors keep seeing the previous translation instead of the untranslated page.
- Better: shorter meta descriptions, and language redirects keep the query string.
- Better: one database lookup less per request for old slugs; admin actions with an expired security token now show a clear error.

### 2.4.6
- New: text inside SVG images from the media library is now translated. Each language gets its own translated copy of the image, and longer translations get a slightly smaller font so the text still fits.
- Fix: chatbots and other scripts on translated pages failed with "Security check failed" or "Unauthorized access to conversation". The cached page contained values that are different for every visitor or expire (nonces, session and user IDs, timestamps). The plugin now replaces them with the values of the current visit when a cached page is served.
- Fix: on translated pages, backslashes in inline scripts were lost (for example the formula delimiters of a chatbot), so text in parentheses was turned into broken, very wide formulas and the chat window scrolled sideways. Scripts are now restored exactly as the original.
- Wordpress 7.2 compliant

### 2.4.3

- Fix: with Claude (Anthropic) as a custom API, long pages were not translated, only the URL was. Claude 5 models think before answering by default, which made translations time out. Thinking is now switched off for translations on api.anthropic.com, and for Claude models on OpenRouter.
- Better: errors about the temperature setting are recognised for every provider, and the request is retried without it.

### 2.4.2

- Better: clearer messages when the provider rejects the API key (401/403), has no credit left (402/429) or limits requests, with a hint for Anthropic (Claude) as a custom API.
- Better: checking an API and model no longer times out on slow "thinking" models, and busy providers are retried.
- New: the plugin measures whether a model thinks while it translates and warns when it always does. Models that refuse to run without thinking (some Gemini versions) now work.
- New: the price per million tokens is shown under the model list when the provider gives it.
- New: a custom API keeps one API key per host (OpenRouter, Anthropic, ...), has a menu with known URLs, offers the Claude models for Anthropic and picks a sensible default model.
- Better: thinking text some models put in the answer is removed from translations, and a saved model that is no longer offered falls back to the provider's default.
- Models that are not text models (music, video, safety filters) are no longer offered.

### 2.4.1

- Safer: on sites without a persistent object cache, many requests at the same moment can no longer get past the limits on the translation endpoint (per visitor per minute and the hourly budget). Every request is now counted.

### 2.4.0

- Safer: the translation endpoint for page texts only accepts languages your site offers and limits requests per visitor and per hour. A cache file can only be deleted from the cache folder.
- Safer: unknown language codes in a URL no longer cost translation credits.
- Faster: translated page addresses for existing pages are prepared in the background, not while a page loads.
- Better: opening the General tab no longer shows "API settings saved" unless something changed. Cache messages show the language and number of files again.
- Fix: titles under "Related posts" (Jetpack) and similar texts that your browser shows after the page has loaded are translated again, also on pages with a Japanese, Korean, Russian or other non-Latin address, and also in the tooltip of the link.
- Fix: short titles are translated as titles. Before, a title of up to four words could come back as a lowercase, hyphenated web address.
- Fix: a search with several words in another language is translated properly and finds the same results as in your own language.
- Better: search engines now start the translation of those titles too, so they see the translated page.
- Better: an address with a language that your site does not offer gives a plain "not found", without a redirect first.
- Better: validating a model no longer repeats a test that already failed.
- Under the hood: the admin settings, the admin page, the text translation endpoint, the routing and the main plugin file are split into smaller parts, with tests for each.

### 2.3.18

- Faster: publishing a page takes a few seconds instead of about a minute, and GPT-6 and DeepSeek models translate about a third faster and cheaper.
- New: optional setting to translate new and updated pages in the background, so visitors never wait for a first translation.
- Better: when you activate a model, the plugin now tests whether it "thinks" while translating and switches that off where it can. This makes translations faster and cheaper and works for models the plugin does not know by name.
- Better: translations are kept in the database, so restarting the cache no longer loses them, and clearing the cache really clears them.
- Better: changing the glossary now updates the texts it applies to.
- Safer: your saved API key is no longer sent to the browser.

### 2.3.17

- Fix: translating a new page is faster. Title, meta description, Twitter Card and JSON-LD texts are translated in the same step as the page instead of in extra steps afterwards.
- Fix: a page title that was already translated is no longer sent to the AI again, which gave odd double translations.
- Fix: Warm Cache runs several languages at the same time, so a new page with 37 languages takes about 40 seconds instead of several minutes. It also no longer waits half a second per language.

### 2.3.16

- Fix: switching API provider in the admin no longer sends the previous provider's key to the new provider.
- Fix: a provider without a saved model no longer gets a model picked and saved automatically.
- Fix: Warm Cache works in batches with progress and no longer stops with an error after 90 seconds.
- Fix: the cache status badge is green when all languages are cached, and the rescan message shows the right number of records.
- Fix: a cleared language shows N/A instead of 01-01-1970, and the admin scripts reload after an update.

### 2.3.15

- Fix: a translated blog URL no longer opens an empty page when a menu item uses the same name as the posts page.
- Fix: the posts page is translated when the homepage is a static page.
- Fix: theme pagination such as ?blogpage=2 shows that page of posts, and each page is cached separately.
- Fix: category and tag links keep their archive address when a page has the same name.

### 2.3.14

- Fix: Support OpenAI GPT-6 which does not support temperature anymore.

### 2.3.13

- Fix: nested parent/child pages no longer mix up in translated URLs. Switching language on a parent page could show the child page instead, and the child URL could redirect to the parent. After updating, clear the translation cache for those pages.



### 2.3.12

- Fix: logged-in administrators now get the shared translation page cache even when Jetpack Subscriptions sets DONOTCACHEPAGE. Translated frontend pages were slow for admins and fast for visitors. Cart, checkout and other session-specific pages still skip the cache.



### 2.3.11

- Fix: WooCommerce star ratings on translated product pages could stay stale in cache when reviews were added programmatically or via importers (review invalidation now hooks wp_insert_comment, which covers every insertion path).
- Fix: product review changes now also flush translated shop and category archive caches, so star ratings on listings stay in sync.
- Fix: permanently deleting an approved review (force delete) now also flushes the translated product/shop/archive caches — the deletion hook fired after the comment row was already gone, so the flush was skipped.
- Fix: the batch-strings catalog validation now also accepts plural catalog forms (msgid_plural / plural msgstr), so rendered strings like "Showing all 5 results" are translated in AJAX-driven WooCommerce UI.
- RTL: Arabic and Hebrew pages now render with dir="rtl" on the html tag.
- New: WooCommerce settings section with option "Do not translate product names" (keeps brand names/SKUs in the original language on product pages, listings and cart tables).
- New: glossary setting — force specific translations per term per language via the translation prompt.
- New: AI Language Switcher block for block themes (FSE) and the block editor.
- Improved: classic WooCommerce notices and the classic mini-cart are now translated after AJAX updates (e.g. add-to-cart), like the block cart already was.
- Improved: product names and attribute values in the block cart/checkout now translate via database validation.
- Improved: JSON-LD Product schema name/description are translated for international rich results.
- Improved: page-builder editor detection now also covers Flatsome UX Builder, Newspaper tagDiv Composer and Avada Live.
- Improved: saving a post now only translates slugs to enabled + detectable languages instead of all 35+, speeding up post saves and WooCommerce bulk imports.



### 2.3.10

- Fix: when the front page is set to "Latest posts", publishing, updating, trashing or restoring a blog post now also invalidates the translated homepage cache so the latest-posts list stays in sync.
- Fix issues with Woocommerce (product category and shopping-cart)
- Fix checkbox in admin "keep url slugs in English" 
- Taxonomy archives also included in translation since they are relevant for customers.
- Woocommerce product names issues resolved with accented slugs and old slugs. 
- The plugin is now aware of password protected pages and invalidates cached version.
- CPT-prefix bug fix for woocommerce. Some languages this results in too many redirects for some product pages.



### 2.3.4

- 404 error detectie on older URL redirecting to current URL.
- Support URL title translation for Jetpack related posts.
- More unit tests to improve stability.
- Fix for customa API providers that do not use /models. 
- Support Rank Math sitemap. Adding languages specific sitemap folders.
- Fix for CPT and WooCommerce pages (archives).
- Security fixes SSL verification and ajax vulnerability.
- Wordpress 7.0 compatible, minimal release 6.2 now
- Fix for iframe based page builders (Elementor,Divi,Breakdance)



### 2.2.9

- Fix potential 500 error in clean installations. 
- Improve filtering non text transformer models
- Load cache settings only when cache tab is open.
- Fix CORS issue with multiple domains.
- Reduce placeholder tag restore time.
- Updated Admin translations.



### 2.2.8

- Fix menu issue with elementor theme
- Improve system prompt (role, what and how).
- Improve website context generator (what is the website about).
- Improve admin UX.
- Fix issue with language switcher in some specific themes.
- All enabled and detectable languages added to Wordpress sitemap (/wp-sitemap.xml) 
- Adviced models on top per API provider.
- Code base refactoring. Improve performance and security, thighening code.
- Better detect usable models from OpenAI.  
- Change language switcher url to fixed urls instead of query param.



### 2.2.4

- Added cache warming for pages to admin.
- Admin user language preferred over site language for admin page translation.
- Implement partial caching of extremely large pages timing out on the API limits.
- Support for Wordpress 6.9
- Added NAV menu item for language switcher.
- Issue with language parameter on home page fixed.
- Issue with search not keeping language code fixed.
- Improved validation of models, checking account and provider information.
- Dual caching strategy for object oriented caching implemented.
- Support for multi domain caching.
- Added options for placing the Language switcher button on your site. 
- Implemented stop API calls in admin to avoid cost.
- Improved caching and reduce API calls of UI elements.



### 2.1.7

- Fixed JS issue with speculationrules.
- Removed debug logging.
- Fix browser language detection.
- Fix admin setting selecting default language.
- Set permalink structure on initialization to post-name.
- Fixed issue with existing meta tags in default language.
- Exclude xml files from processing.
- Added 10 languages.



### 2.0.4

- Fix switching back and forth with default language
- Fix race condition causing white pages for spiders/crawlers
- Fixed hreflang tags for default language
- Fix issue SEO engine inject that might mess up already troubled HTML
- More efficient merge of translated output resulting in faster load
- Detect untranslated text in cached pages and translated them
- Reduced url length and system prompt to generate slug
- Placeholder translation improved



### 2.0.1

- Total rework, changing the translation architecture
- Reduced cost of translation (increasing batch)
- Great performance boost
- Better support for third party plugins and themes



### 1.34

- Fix pagination with pretty URL
- Remove hallucinated html tags from ALT image tags
- Fix menu issues with translated URLs
- Implemented translated open graph tags
- Better prompting and reduced placeholder translation issues



### 1.3

- Added translation of (standard wordpress) translation functionality
- Improved translation context and more translation freedom for AI
- Improved caching and translation performance
- Stable translated URLs: slugs only change if original changes
- Added Greek and Romanian
- Fixed 404 redirects to correct language homepage
- Fixed cache clearing by language
- Fixed non-Latin language URL translations
- Better AI prompting for tags/placeholders
- Improved contextual translation for single words/slugs



### 1.2

- Reduced API calls
- Dynamic content support without breaking cache
- Added hreflang tags
- Automatic re-translation when original content changes
- Fixed language code issues for Ukrainian
- Improved API settings UI
- Custom post type support
- Improved non-Latin script URL translation



### 1.1

- Path-based language URLs for SEO
- Transient cache clearing option
- Better widget and link translation
- Homepage meta description option
- API error handling with backoff
- Detectable (auto-detect, no switcher) languages
- Improved cache statistics in admin
- Remembers each visitor's language preference
- Bugfixes and style improvements
- Improved hreflang original URL logic



### 1.0

- Initial release with basic AI translation



## Provided by

🌐 [NetCare](https://netcare.nl)