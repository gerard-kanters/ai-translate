<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_Identical;
use AITranslate\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An identical "translation" of a short text used to be accepted and stored for good
 * ("Pakketten", "Tijdlijn", "Notulen", "Projecten" stayed Dutch on English pages). Now only
 * legitimate cases are accepted at once; the rest is retried (see AI_Batch::needsTranslationRetry,
 * which, like the cache check and cacheTranslations(), uses AI_Identical::is_suspect()).
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\AITranslate\AI_Identical::class)]
final class AI_IdenticalTest extends TestCase
{
    private const WHITELIST = ['myvox', 'netcare', 'wordpress'];

    public static function untranslatedDutch(): array
    {
        return [
            ['Pakketten', 'en'],
            ['Tijdlijn', 'en'],
            ['Notulen', 'en'],
            ['Projecten', 'en'],
            ['Notulen', 'id'],
            ['Over ons', 'en'],
            ['Neem contact op', 'en'],
            ['PAKKETTEN', 'en'],
            ['Lees meer', 'de'],
            // Longer texts: the old "contains de/het/een" rule let these through.
            ['Dit is de tekst van het nieuwsbericht', 'en'],
        ];
    }

    #[DataProvider('untranslatedDutch')]
    public function test_short_identical_dutch_text_is_suspect(string $text, string $lang): void
    {
        $this->assertTrue(AI_Identical::is_suspect($text, $text, $lang, self::WHITELIST, 'nl'), $text . ' → ' . $lang);
    }

    public function test_comparison_ignores_case_and_whitespace(): void
    {
        $this->assertTrue(AI_Identical::is_suspect('Pakketten', '  pakketten ', 'en', self::WHITELIST, 'nl'));
    }

    public function test_a_real_translation_is_never_suspect(): void
    {
        $this->assertFalse(AI_Identical::is_suspect('Pakketten', 'Packages', 'en', self::WHITELIST, 'nl'));
        $this->assertFalse(AI_Identical::is_suspect('Tijdlijn', 'Timeline', 'en', self::WHITELIST, 'nl'));
    }

    public static function legitimatelyIdentical(): array
    {
        return [
            // Brand names / whitelist
            'brand' => ['MyVox', 'en'],
            'brand other lang' => ['NetCare', 'id'],
            'brand in phrase' => ['MyVox Pro', 'en'],
            'wordpress' => ['WordPress', 'de'],
            // Addresses, postcodes, numbers, codes
            'street' => ['Rulselaan 7', 'en'],
            'street suffix' => ['Hoofdstraat 12a', 'de'],
            'postcode city' => ['5591 CA Heeze', 'en'],
            'postcode' => ['5591CA', 'en'],
            'german postcode' => ['10115 Berlin', 'en'],
            'number' => ['2026', 'en'],
            'price' => ['€ 49,95', 'en'],
            'phone' => ['040-1234567', 'en'],
            'code' => ['ISO-9001', 'en'],
            'version' => ['v2.4.5', 'en'],
            'email address' => ['info@example.com', 'en'],
            'url' => ['https://example.com/', 'en'],
            // Already in the target language
            'read more' => ['Read more', 'en'],
            'workflows' => ['Workflows', 'en'],
            'email' => ['Email', 'en'],
            'email any lang' => ['E-mail', 'de'],
            'look-and-feel' => ['Look-and-feel', 'fr'],
            'english phrase' => ['Learn more about us', 'en'],
            'en variant' => ['Contact', 'en-gb'],
            // Names
            'person' => ['Jan de Vries', 'en'],
            'attribution' => ['- Anna van der Berg', 'en'],
        ];
    }

    #[DataProvider('legitimatelyIdentical')]
    public function test_legitimate_identical_text_is_accepted(string $text, string $lang): void
    {
        $this->assertFalse(AI_Identical::is_suspect($text, $text, $lang, self::WHITELIST, 'nl'), $text . ' → ' . $lang);
    }

    public function test_same_source_and_target_language_is_always_accepted(): void
    {
        $this->assertFalse(AI_Identical::is_suspect('Pakketten', 'Pakketten', 'nl', self::WHITELIST, 'nl'));
    }

    public function test_whitelist_matches_whole_words_only(): void
    {
        $this->assertTrue(AI_Identical::matches_whitelist('Over MyVox', self::WHITELIST));
        $this->assertFalse(AI_Identical::matches_whitelist('MyVoxen', self::WHITELIST));
        $this->assertFalse(AI_Identical::matches_whitelist('Projecten', ['ject']));
    }

    public function test_english_word_list_does_not_accept_dutch_false_friends(): void
    {
        foreach (['Over', 'Door', 'Brief', 'Kind'] as $word) {
            $this->assertFalse(AI_Identical::looks_like_target_language($word, 'en'), $word);
        }
        $this->assertFalse(AI_Identical::looks_like_target_language('Read more', 'de'), 'English list only for English targets');
    }

    public function test_filter_can_override_the_decision(): void
    {
        \Brain\Monkey\Filters\expectApplied('ai_translate_identical_is_legitimate')->once()->andReturn(true);
        $this->assertFalse(AI_Identical::is_suspect('Basis', 'Basis', 'de', self::WHITELIST, 'nl'));
    }
}
