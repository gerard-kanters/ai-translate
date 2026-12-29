<?php

namespace AITranslate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * How translations address the visitor: formal (u, Sie, vous) or informal (je, du, tu).
 *
 * Left to the model, the choice differs per request and one page mixes both. There is no setting:
 * the site's own texts in the default language decide, then the tone in the Website Context, and
 * without either the formal form is used.
 */

const ADDRESS_FORMAL = 'formal';
const ADDRESS_INFORMAL = 'informal';
const ADDRESS_FORM_TRANSIENT = 'ai_translate_address_form';

/**
 * Words that show the form of address, per language that marks it: [formal, informal]. Capitals count
 * in German, Italian and Polish: "Sie" in mid-sentence is formal, "sie" is she or they.
 *
 * @return array<string,array{0:string,1:string}>
 */
function address_form_patterns(): array
{
    return [
        'nl' => ['/\b(?:u|uw|uzelf)\b/iu', '/\b(?:je|jij|jou|jouw|jezelf)\b/iu'],
        'de' => ['/(?<=[\p{Ll},]\s)(?:Sie|Ihnen|Ihre?[mnrs]?)\b/u', '/\b(?:du|dich|dir|deine?[mnrs]?)\b/iu'],
        'fr' => ['/\b(?:vous|votre|vos)\b/iu', '/\b(?:tu|te|toi|ton|ta|tes)\b/iu'],
        'es' => ['/\busted(?:es)?\b/iu', '/\b(?:tú|tu|tus|te|ti|contigo)\b/iu'],
        'it' => ['/(?<=[\p{Ll},]\s)Lei\b/u', '/\b(?:tu|te|ti|tuo|tua|tuoi|tue)\b/iu'],
        'pl' => ['/\b(?:Państw[aou]|Państwem|Pan|Pana|Panu|Pani|Panią)\b/u', '/\b(?:ty|ciebie|tobie|cię|twój|twoja|twoje|twojego|twojej|twoim)\b/iu'],
        'ru' => ['/\b(?:вы|вас|вам|вами|ваш\p{L}{0,3})\b/iu', '/\b(?:ты|тебя|тебе|тобой|тво[йяеёи]\p{L}{0,2})\b/iu'],
        'uk' => ['/\b(?:ви|вас|вам|вами|ваш\p{L}{0,3})\b/iu', '/\b(?:ти|тебе|тобі|тобою|тв[ії]й|тво[яєї]\p{L}{0,2})\b/iu'],
    ];
}

/**
 * Formal, informal or '' for the higher of two counts; '' when they are equal.
 */
function address_form_majority(int $formal, int $informal): string
{
    if ($formal === $informal) {
        return '';
    }
    return $formal > $informal ? ADDRESS_FORMAL : ADDRESS_INFORMAL;
}

/**
 * The form of address used in the site's own texts, or '' when they do not show one (English, for
 * example, has one form). Every text has one vote, so a long privacy statement does not outvote the
 * other pages. The first text that shows a form decides a tie.
 *
 * @param string[] $texts Plain texts in $lang, the most important one first.
 */
function address_form_from_texts(string $lang, array $texts): string
{
    $patterns = address_form_patterns()[strtolower(substr($lang, 0, 2))] ?? null;
    if ($patterns === null) {
        return '';
    }
    $votes = [];
    foreach ($texts as $text) {
        $votes[] = address_form_majority(
            (int) preg_match_all($patterns[0], (string) $text),
            (int) preg_match_all($patterns[1], (string) $text)
        );
    }
    $votes = array_values(array_filter($votes));
    $count = array_count_values($votes) + [ADDRESS_FORMAL => 0, ADDRESS_INFORMAL => 0];
    $winner = address_form_majority($count[ADDRESS_FORMAL], $count[ADDRESS_INFORMAL]);
    return $winner !== '' ? $winner : ($votes[0] ?? '');
}

/**
 * The form of address that fits the tone in the Website Context, or '' when it says nothing about it.
 * An explicit "formal" or "informal" goes before words that only describe a tone.
 */
function address_form_from_context(string $context): string
{
    $words = [
        ['/\b(?:formal|formeel|formele|formell|formel)\b/iu', '/\b(?:informal|informeel|informele|informell|informel|tutoyer\p{L}*)\b/iu'],
        [
            '/\b(?:professional|businesslike|corporate|serious|professioneel|professionele|zakelijke?|serieuze?)\b/iu',
            '/\b(?:friendly|casual|playful|humou?r(?:ous)?|humorvol|fun|lighthearted|vriendelijke?|speelse?|luchtige?|losse|grappige?)\b/iu',
        ],
    ];
    foreach ($words as [$formal, $informal]) {
        $form = address_form_majority((int) preg_match_all($formal, $context), (int) preg_match_all($informal, $context));
        if ($form !== '') {
            return $form;
        }
    }
    return '';
}

/**
 * Line for the translation system prompt.
 */
function address_form_prompt_line(string $form): string
{
    if ($form === ADDRESS_INFORMAL) {
        return 'Address the visitor informally in every segment, also in short labels, buttons and form messages: Dutch "je", German "du", French "tu", Spanish "tú", Italian "tu", Russian "ты", and the equivalent in other languages. NEVER use the formal form. Only in languages where informal address is impolite on a public website, such as Japanese and Korean, use the standard polite form.';
    }
    return 'Address the visitor formally in every segment, also in short labels, buttons and form messages: Dutch "u", German "Sie", French "vous", Spanish "usted", Italian "Lei", Russian "вы", and the equivalent in other languages. NEVER use the informal form.';
}

/**
 * Plain text of the front page and the most recently changed pages and posts, front page first.
 *
 * @return string[]
 */
function address_form_site_texts(): array
{
    // get_post(0) would return the post that is being shown.
    $front_page = (int) get_option('page_on_front');
    $posts = $front_page > 0 ? array_filter([get_post($front_page)]) : [];
    foreach (['page', 'post'] as $type) {
        $posts = array_merge($posts, get_posts([
            'post_type' => $type,
            'post_status' => 'publish',
            'posts_per_page' => 20,
            'orderby' => 'modified',
            'order' => 'DESC',
        ]));
    }
    $texts = [];
    foreach ($posts as $post) {
        $texts[$post->ID] = $texts[$post->ID] ?? wp_strip_all_tags(strip_shortcodes((string) $post->post_content));
    }
    return array_values($texts);
}

/**
 * The form of address for all translations of this site. What the texts show is kept for a month, so
 * one edited page does not change the form between two requests.
 */
function site_address_form(): string
{
    $lang = AI_Translate_Core::default_language();
    $stored = get_transient(ADDRESS_FORM_TRANSIENT);
    if (!is_array($stored) || ($stored['lang'] ?? null) !== $lang) {
        $stored = ['lang' => $lang, 'form' => address_form_from_texts($lang, address_form_site_texts())];
        set_transient(ADDRESS_FORM_TRANSIENT, $stored, 30 * DAY_IN_SECONDS);
    }
    return ($stored['form'] ?? '') ?: (address_form_from_context(AI_Translate_Core::get_website_context()) ?: ADDRESS_FORMAL);
}
