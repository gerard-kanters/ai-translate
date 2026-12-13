<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_CLI;
use AITranslate\AI_Segment_Store;
use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;
use Mockery;

/**
 * Texts that stay identical after the strict retry are not stored permanently: they are used
 * provisionally for a day, and only after PROMOTE_AFTER identical answers on separate occasions
 * are they confirmed.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\AITranslate\AI_Segment_Store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\AITranslate\AI_CLI::class)]
final class AI_SegmentStoreProvisionalTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $options = [];
    private object $wpdb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->options = [];
        $this->wpdb = Mockery::mock('wpdb');
        $this->wpdb->prefix = 'wp_';
        $GLOBALS['wpdb'] = $this->wpdb;
        Functions\when('get_option')->alias(function ($name, $default = false) {
            return $this->options[$name] ?? $default;
        });
        Functions\when('update_option')->alias(function ($name, $value) {
            $this->options[$name] = $value;
            return true;
        });
        Functions\when('delete_option')->alias(function ($name) {
            unset($this->options[$name]);
            return true;
        });
    }

    private function expire(string $lang, string $hash): void
    {
        $this->options['ai_translate_seg_provisional'][$lang][$hash]['u'] = time() - 1;
    }

    public function test_identical_result_is_provisional_and_not_written_to_the_table(): void
    {
        $this->wpdb->shouldNotReceive('query');

        $confirmed = AI_Segment_Store::record_provisional('en', ['h1' => ['text' => 'Pakketten', 'type' => 'node']], 14 * DAY_IN_SECONDS);

        $this->assertSame([], $confirmed);
        $this->assertSame(['h1' => ['text' => 'Pakketten', 'confirmed' => false]], AI_Segment_Store::get_provisional('en', ['h1', 'h2']));
        $this->assertSame([], AI_Segment_Store::get_provisional('id', ['h1']), 'per language');
    }

    public function test_provisional_entry_expires_after_a_day(): void
    {
        AI_Segment_Store::record_provisional('en', ['h1' => ['text' => 'Pakketten']]);
        $entry = $this->options['ai_translate_seg_provisional']['en']['h1'];
        $this->assertEqualsWithDelta(time() + DAY_IN_SECONDS, $entry['u'], 5);

        $this->expire('en', 'h1');
        $this->assertSame([], AI_Segment_Store::get_provisional('en', ['h1']), 'expired: translate again');
    }

    public function test_confirmed_after_repeated_identical_answers(): void
    {
        $row = ['h1' => ['text' => 'Basis', 'type' => 'node']];
        for ($i = 1; $i < AI_Segment_Store::PROMOTE_AFTER; $i++) {
            $this->assertSame([], AI_Segment_Store::record_provisional('de', $row, 14 * DAY_IN_SECONDS));
            $this->expire('de', 'h1');
        }
        $this->assertSame(['h1'], AI_Segment_Store::record_provisional('de', $row, 14 * DAY_IN_SECONDS));
        $this->assertSame(['h1' => ['text' => 'Basis', 'confirmed' => true]], AI_Segment_Store::get_provisional('de', ['h1']));
    }

    public function test_delete_provisional_for_one_language_or_all(): void
    {
        AI_Segment_Store::record_provisional('en', ['h1' => ['text' => 'A']]);
        AI_Segment_Store::record_provisional('id', ['h1' => ['text' => 'A']]);

        AI_Segment_Store::delete_provisional('en');
        $this->assertSame([], AI_Segment_Store::get_provisional('en', ['h1']));
        $this->assertNotSame([], AI_Segment_Store::get_provisional('id', ['h1']));

        AI_Segment_Store::delete_provisional(null);
        $this->assertSame([], AI_Segment_Store::get_provisional('id', ['h1']));
    }

    public function test_cli_scan_finds_only_suspect_identical_rows(): void
    {
        $segments = [
            ['text' => 'Pakketten', 'type' => 'node'],
            ['text' => 'Notulen', 'type' => 'menu'],
            ['text' => 'Tijdlijn', 'type' => 'node'],
            ['text' => 'MyVox', 'type' => 'node'],
            ['text' => 'Rulselaan 7', 'type' => 'node'],
            ['text' => 'Read more', 'type' => 'attr'],
            ['text' => 'x', 'type' => 'node'],
        ];
        $table = [];
        foreach (['en', 'id'] as $lang) {
            $table[$lang] = [
                AI_Segment_Store::hash('node', 'Pakketten', $lang) => 'Pakketten',
                AI_Segment_Store::hash('menu', 'Notulen', $lang) => 'Notulen',
                AI_Segment_Store::hash('node', 'Tijdlijn', $lang) => $lang === 'en' ? 'Timeline' : 'Linimasa',
                AI_Segment_Store::hash('node', 'MyVox', $lang) => 'MyVox',
                AI_Segment_Store::hash('node', 'Rulselaan 7', $lang) => 'Rulselaan 7',
                AI_Segment_Store::hash('attr', 'Read more', $lang) => 'Read more',
            ];
        }
        $lookup = static function (string $lang, array $hashes) use ($table): array {
            return array_intersect_key($table[$lang], array_flip($hashes));
        };

        $rows = AI_CLI::collect_suspects($segments, ['en', 'id'], 'nl', ['myvox'], $lookup);

        $found = array_map(static fn ($r) => $r['lang'] . ':' . $r['text'], $rows);
        sort($found);
        // "Read more" is fine on an English page but not on an Indonesian one.
        $this->assertSame(['en:Notulen', 'en:Pakketten', 'id:Notulen', 'id:Pakketten', 'id:Read more'], $found);
        $this->assertSame(AI_Segment_Store::hash('node', 'Pakketten', 'en'), $rows[0]['hash']);
    }
}
