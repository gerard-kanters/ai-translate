<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_OB;
use AITranslate\Tests\TestCase;

class AI_OBLooksUntranslatedTest extends TestCase
{
    private const EN = 'Servers, storage, networking, power and cooling sourced from the leading manufacturers and '
        . 'delivered to enterprise departments, government agencies and data center operators across five '
        . 'continents. Rack servers, tower servers, blade systems and compute nodes for every workload, from '
        . 'edge deployments to hyperscale clusters. We manage the full hardware procurement cycle so your team '
        . 'can focus on deployment and support.';

    private const FR = 'Serveurs, stockage, réseau, alimentation et refroidissement provenant des principaux fabricants '
        . 'et livrés aux services informatiques, aux agences gouvernementales et aux opérateurs de centres de '
        . 'données sur cinq continents. Serveurs rack, serveurs tour, systèmes lames et nœuds de calcul pour '
        . 'chaque charge de travail. Nous gérons tout le cycle d\'achat du matériel afin que votre équipe puisse '
        . 'se concentrer sur le déploiement et le support.';

    private function page(string $body, string $lang = 'en'): string
    {
        return '<!DOCTYPE html><html lang="' . $lang . '"><head><title>Qunetix</title>'
            . '<script>var a = "' . self::EN . '";</script></head><body>'
            . '<nav><a href="/">Qunetix</a> <a href="/contact/">DELL HPE LENOVO</a></nav>'
            . '<main><h1>Qunetix</h1><p>' . $body . '</p></main>'
            . '<script>var copy = "' . self::EN . '";</script></body></html>';
    }

    public function test_source_text_under_a_language_url_is_untranslated(): void
    {
        $this->assertTrue(AI_OB::looks_untranslated($this->page(self::EN, 'fr-FR'), $this->page(self::EN)));
    }

    public function test_real_translation_is_not_untranslated(): void
    {
        $this->assertFalse(AI_OB::looks_untranslated($this->page(self::FR, 'fr-FR'), $this->page(self::EN)));
    }

    public function test_a_few_translated_texts_do_not_make_a_translated_page(): void
    {
        $mostlyEnglish = str_replace('Servers, storage, networking', 'Serveurs, stockage, réseau', self::EN);

        $this->assertTrue(AI_OB::looks_untranslated($this->page($mostlyEnglish, 'fr-FR'), $this->page(self::EN)));
    }

    public function test_short_pages_are_never_judged(): void
    {
        $this->assertFalse(AI_OB::looks_untranslated($this->page('Contact Qunetix'), $this->page('Contact Qunetix')));
    }

    public function test_code_blocks_and_scripts_do_not_count(): void
    {
        $code = '<pre><code>' . self::EN . ' ' . self::EN . '</code></pre>';

        $this->assertFalse(AI_OB::looks_untranslated(
            $this->page(self::FR . $code, 'fr-FR'),
            $this->page(self::EN . $code)
        ));
    }

    public function test_html_entities_in_the_translation_are_decoded(): void
    {
        $encoded = htmlentities(self::EN, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertTrue(AI_OB::looks_untranslated($this->page($encoded, 'fr-FR'), $this->page(self::EN)));
    }
}
