<?php

namespace AITranslate\Tests\Unit;

use AITranslate\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function AITranslate\address_form_from_context;
use function AITranslate\address_form_from_texts;
use function AITranslate\address_form_prompt_line;

final class AddressFormTest extends TestCase
{
    #[DataProvider('texts')]
    public function test_the_texts_of_the_site_decide(string $lang, string $text, string $expected): void
    {
        $this->assertSame($expected, address_form_from_texts($lang, [$text]));
    }

    public static function texts(): array
    {
        return [
            'nl formal' => ['nl', 'Neem contact op. Wij helpen u met uw vraag.', 'formal'],
            'nl informal' => ['nl', 'Laat je muziekreis groeien, met jouw viool.', 'informal'],
            'nl without address' => ['nl', 'Ons team bouwt unieke software.', ''],
            'de formal' => ['de', 'Kontaktieren Sie uns, wir beraten Sie zu Ihrem Projekt.', 'formal'],
            'de she is not formal' => ['de', 'Die Lehrerin spielt Geige. Sie wohnt hier und ihre Schüler lernen, weil sie gut erklärt.', ''],
            'de informal' => ['de', 'Wir helfen dir bei deinem Projekt.', 'informal'],
            'fr formal' => ['fr', 'Nous vous aidons avec votre projet.', 'formal'],
            'es formal' => ['es', 'Le ayudamos a usted.', 'formal'],
            'es informal' => ['es', 'Te ayudamos con tu proyecto.', 'informal'],
            'pl formal' => ['pl', 'Pomagamy Państwu w projekcie.', 'formal'],
            'ru informal' => ['ru', 'Мы поможем тебе с твоим проектом.', 'informal'],
            'en has one form' => ['en', 'We help you with your project.', ''],
        ];
    }

    public function test_a_long_legal_page_has_one_vote(): void
    {
        $texts = ['Wij helpen je graag.', str_repeat('U hebt recht op uw gegevens. ', 50), 'Bekijk jouw lessen.'];

        $this->assertSame('informal', address_form_from_texts('nl', $texts));
    }

    public function test_the_first_text_decides_a_tie(): void
    {
        $this->assertSame('formal', address_form_from_texts('nl', ['Geen aanspreekvorm.', 'Wij helpen u.', 'Wij helpen je.']));
        $this->assertSame('informal', address_form_from_texts('nl', ['Wij helpen je.', 'Wij helpen u.']));
    }

    public function test_the_website_context_shows_the_tone(): void
    {
        $this->assertSame('informal', address_form_from_context('A lighthearted blog with a playful tone.'));
        $this->assertSame('formal', address_form_from_context('The overall tone is professional and advisory.'));
        $this->assertSame('informal', address_form_from_context('Professional services for corporate clients. Use informal address.'));
        $this->assertSame('', address_form_from_context('A webshop for bicycles in Utrecht.'));
        $this->assertSame('', address_form_from_context(''));
    }

    public function test_the_prompt_names_one_form(): void
    {
        $this->assertStringContainsString('German "du"', address_form_prompt_line('informal'));
        $this->assertStringContainsString('German "Sie"', address_form_prompt_line('formal'));
        $this->assertStringNotContainsString('"du"', address_form_prompt_line('formal'));
    }
}
