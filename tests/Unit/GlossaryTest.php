<?php

namespace AITranslate\Tests\Unit;

use AITranslate\Tests\TestCase;

use function AITranslate\glossary_is_only_names;
use function AITranslate\glossary_prompt_hint;
use function AITranslate\glossary_rules;
use function AITranslate\glossary_signature;
use function AITranslate\glossary_simplify;
use function AITranslate\glossary_term_matches;

final class GlossaryTest extends TestCase
{
    public function test_a_plain_name_applies_to_every_language(): void
    {
        $this->assertSame([['NetCare', 'NetCare']], glossary_rules("NetCare\n", 'de', ['Over NetCare']));
        $this->assertSame([['NetCare', 'NetCare']], glossary_rules('NetCare', 'ja', ['Over NetCare']));
    }

    public function test_case_spaces_and_hyphens_do_not_matter(): void
    {
        foreach (['netcare', 'NETCARE', 'bij NetCare.'] as $text) {
            $this->assertTrue(glossary_term_matches($text, 'NetCare'), $text);
        }
        $this->assertTrue(glossary_term_matches('De ai translate plugin', 'AI-Translate'));
        $this->assertFalse(glossary_term_matches('populair en repair', 'AIR'));
        $this->assertTrue(glossary_term_matches('使用AIR的', 'AIR'));
    }

    public function test_a_line_that_repeats_the_name_per_language_becomes_the_name(): void
    {
        $raw = "AI-Translate = en: AI-Translate, de: AI-Translate\r\nAI Translate = en: AI-Translate, de: AI-Translate\nAIR = en: AIR, de: AIR";
        $this->assertSame("AI-Translate\nAIR", glossary_simplify($raw));
        // Also for languages the old line did not list
        $this->assertSame(['AI-Translate', 'AI-Translate'], glossary_rules($raw, 'xx', ['De AI Translate plugin'])[0]);
    }

    public function test_real_translations_per_language_keep_working(): void
    {
        $raw = 'Bike = de: Fahrrad, nl: Fiets';
        $this->assertSame($raw, glossary_simplify($raw));
        $this->assertSame([['Bike', 'Fahrrad']], glossary_rules($raw, 'de', ['Bike']));
        $this->assertSame([], glossary_rules($raw, 'fr', ['Bike']));
        $this->assertStringContainsString("Translate 'Bike' exactly as 'Fahrrad'", glossary_prompt_hint($raw, 'de', ['Bike']));
    }

    public function test_an_equals_sign_in_a_name_is_not_a_language_list(): void
    {
        $this->assertSame([['E=mc2', 'E=mc2']], glossary_rules('E=mc2', 'de', ['Waarom E=mc2 klopt']));
    }

    public function test_the_prompt_only_lists_names_in_the_texts(): void
    {
        $hint = glossary_prompt_hint("NetCare\nMyVox", 'el', ['Welkom bij netcare']);
        $this->assertStringContainsString("'NetCare'", $hint);
        $this->assertStringNotContainsString('MyVox', $hint);
        $this->assertSame('', glossary_prompt_hint('NetCare', 'el', ['Welkom']));
    }

    public function test_the_signature_survives_the_switch_to_the_short_form(): void
    {
        $old = substr(md5('MyVox=MyVox'), 0, 8);
        $this->assertSame($old, glossary_signature('MyVox', 'Over MyVox', 'de'));
        $this->assertSame($old, glossary_signature('MyVox = de: MyVox, fr: MyVox', 'Over MyVox', 'de'));
        $this->assertSame('', glossary_signature('MyVox', 'Over ons', 'de'));
    }

    public function test_text_with_only_names(): void
    {
        $raw = "NetCare\nAIR\nBike = de: Fahrrad";
        $this->assertTrue(glossary_is_only_names($raw, 'NETCARE'));
        $this->assertTrue(glossary_is_only_names($raw, 'NetCare | AIR'));
        $this->assertFalse(glossary_is_only_names($raw, 'Over NetCare'));
        $this->assertFalse(glossary_is_only_names($raw, 'Bike'));
        $this->assertFalse(glossary_is_only_names($raw, '---'));
        $this->assertFalse(glossary_is_only_names('', 'NetCare'));
    }
}
