<?php

namespace AITranslate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The list of names that are not translated (setting 'glossary'), one per line.
 *
 * A name applies to every language, and upper/lower case, spaces and hyphens do not matter when
 * looking for it: "NetCare" also covers "netcare" and "NETCARE". It is written as in the list.
 *
 * Lines in the older format "Bike = de: Fahrrad, nl: Fiets" keep working. When such a line only
 * repeats the name for every language, it counts as (and is saved as) just the name.
 *
 * No hooks and no settings access: callers pass the raw setting.
 */

/**
 * Comparable form of a name: lowercase, with hyphens and repeated spaces as one space.
 */
function glossary_normalize(string $term): string
{
    return mb_strtolower(trim((string) preg_replace('/[\s\-]+/u', ' ', $term)));
}

/**
 * Parse one line of the list.
 *
 * @return array{term:string,translations:array<string,string>}|null Translations are empty for a
 *                                                                   name that is never translated.
 */
function glossary_parse_line(string $line): ?array
{
    $line = trim($line);
    if ($line === '') {
        return null;
    }
    if (preg_match('/^([^=]+)=\s*([a-z]{2,3}(?:-[a-z]{2,4})?\s*:.*)$/iu', $line, $m) !== 1) {
        return ['term' => $line, 'translations' => []];
    }
    $source = trim($m[1]);
    $translations = [];
    foreach (explode(',', $m[2]) as $pair) {
        [$lang, $term] = array_map('trim', explode(':', $pair, 2)) + [1 => ''];
        $lang = strtolower($lang);
        if ($term !== '' && !isset($translations[$lang])) {
            $translations[$lang] = $term;
        }
    }
    if ($translations === []) {
        return null;
    }
    $distinct = array_values(array_unique($translations));
    if (count($distinct) === 1 && glossary_normalize($distinct[0]) === glossary_normalize($source)) {
        return ['term' => $distinct[0], 'translations' => []];
    }
    return ['term' => $source, 'translations' => $translations];
}

/**
 * All entries of the list. A name that is listed in several spellings counts once: the first.
 *
 * @return array<int,array{term:string,translations:array<string,string>}>
 */
function glossary_entries(string $raw): array
{
    static $parsed = [];
    if (isset($parsed[$raw])) {
        return $parsed[$raw];
    }
    $entries = [];
    $names = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $entry = glossary_parse_line($line);
        if ($entry === null) {
            continue;
        }
        if ($entry['translations'] === []) {
            $name = glossary_normalize($entry['term']);
            if (isset($names[$name])) {
                continue;
            }
            $names[$name] = true;
        }
        $entries[] = $entry;
    }
    return $parsed[$raw] = $entries;
}

/**
 * The list as text in its shortest form, for the settings field and for saving.
 */
function glossary_simplify(string $raw): string
{
    $lines = [];
    foreach (glossary_entries($raw) as $entry) {
        $pairs = [];
        foreach ($entry['translations'] as $lang => $term) {
            $pairs[] = $lang . ': ' . $term;
        }
        $lines[] = $entry['term'] . ($pairs === [] ? '' : ' = ' . implode(', ', $pairs));
    }
    return implode("\n", $lines);
}

/**
 * Rules that apply to a target language, for the terms that occur in the given texts.
 *
 * @param array<string> $texts Source texts.
 * @return array<int,array{0:string,1:string}> List of [term, required spelling or translation].
 */
function glossary_rules(string $raw, string $target_language, array $texts): array
{
    $target = strtolower(trim($target_language));
    $rules = [];
    foreach (glossary_entries($raw) as ['term' => $term, 'translations' => $translations]) {
        $required = $translations === [] ? $term : ($translations[$target] ?? '');
        if ($required === '') {
            continue;
        }
        foreach ($texts as $text) {
            if (glossary_term_matches((string) $text, $term)) {
                $rules[] = [$term, $required];
                break;
            }
        }
    }
    return $rules;
}

/**
 * Section of the translation system prompt for the rules that apply (empty when none do).
 *
 * @param array<string> $texts Source texts of the request.
 */
function glossary_prompt_hint(string $raw, string $target_language, array $texts): string
{
    $names = [];
    $forced = [];
    foreach (glossary_rules($raw, $target_language, $texts) as [$term, $required]) {
        if ($term === $required) {
            $names[] = "'" . $term . "'";
        } else {
            $forced[] = sprintf("Translate '%s' exactly as '%s'", $term, $required);
        }
    }
    $hint = '';
    if ($names !== []) {
        $hint .= "\n\nNAMES (mandatory, overrides the requirement to translate every word):\n"
            . '- Never translate or transliterate these names, also not into another script. However they are capitalized or hyphenated in the source, write them exactly as listed: '
            . implode(', ', $names)
            . "\n- Leave URLs, e-mail addresses and file names that contain such a name unchanged.";
    }
    if ($forced !== []) {
        $hint .= "\n\nTERMINOLOGY (mandatory, override your own choice for these terms):\n- " . implode("\n- ", $forced);
    }
    return $hint;
}

/**
 * Short signature of the rules that apply to a text in a target language.
 * Empty when no rule matches, so segments without listed terms keep their cache key.
 * It becomes part of the stored segment's hash: changing a rule invalidates only the
 * segments that contain its term.
 *
 * @return string 8 hex characters, or '' when no rule applies.
 */
function glossary_signature(string $raw, string $text, string $target_language): string
{
    $matched = array_map(
        static fn(array $rule): string => $rule[0] . '=' . $rule[1],
        glossary_rules($raw, $target_language, [$text])
    );
    return $matched === [] ? '' : substr(md5(implode("\n", $matched)), 0, 8);
}

/**
 * Regular expression that finds a term as a whole word, in any case, with spaces and hyphens
 * interchangeable.
 *
 * A term edge that is a letter or digit must not touch another letter or digit, so "AIR"
 * does not match "populair" or "repair". Scripts written without spaces between words
 * (Chinese, Japanese, Thai, Lao, Khmer, Myanmar) have no word boundaries: when the term's
 * edge or the neighbouring character belongs to such a script, plain substring matching
 * applies.
 */
function glossary_term_pattern(string $term): string
{
    static $patterns = [];
    if (!isset($patterns[$term])) {
        $word = '[\p{L}\p{N}\p{M}]';
        $noSpace = '[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}\x{3005}\x{30FC}]';
        // Boundary checks only for an edge that is a letter/digit outside the no-space scripts
        $wordEdge = '(?!' . $noSpace . ')' . $word;
        $left = preg_match('/^' . $wordEdge . '/u', $term) === 1 ? '(?:(?<!' . $word . ')|(?<=' . $noSpace . '))' : '';
        $right = preg_match('/' . $wordEdge . '\p{M}*$/u', $term) === 1 ? '(?:(?!' . $word . ')|(?=' . $noSpace . '))' : '';
        $parts = preg_split('/[\s\-]+/u', $term) ?: [$term];
        $body = implode('[\s\-]+', array_map(static fn(string $part): string => preg_quote($part, '/'), $parts));
        $patterns[$term] = '/' . $left . $body . $right . '/iu';
    }
    return $patterns[$term];
}

/**
 * Whether a term occurs in a text (see glossary_term_pattern()).
 */
function glossary_term_matches(string $text, string $term): bool
{
    if ($term === '' || $text === '') {
        return false;
    }
    $result = @preg_match(glossary_term_pattern($term), $text);
    if ($result === false) {
        // Invalid UTF-8 in text or term: fall back to the plain substring check.
        return mb_stripos($text, $term) !== false;
    }
    return $result === 1;
}

/**
 * Whether a text consists of nothing but listed names ("MyVox", "NetCare | AIR"), so there is
 * nothing in it to translate.
 */
function glossary_is_only_names(string $raw, string $text): bool
{
    $rest = $text;
    foreach (glossary_entries($raw) as ['term' => $term, 'translations' => $translations]) {
        if ($translations === []) {
            $rest = (string) @preg_replace(glossary_term_pattern($term), ' ', $rest);
        }
    }
    return $rest !== $text && $rest !== '' && preg_match('/[\p{L}\p{N}]/u', $rest) === 0;
}
