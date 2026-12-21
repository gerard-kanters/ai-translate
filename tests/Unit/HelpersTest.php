<?php

namespace AITranslate\Tests\Unit;

use AITranslate\AI_Lang;
use AITranslate\Tests\TestCase;
use Brain\Monkey\Functions;

use function AITranslate\path_is_inside;
use function AITranslate\rate_limit_hit;
use function AITranslate\lang_is_offered;
use function AITranslate\ajax_guard;
use function AITranslate\locale_fallbacks;
use function AITranslate\per_domain_text;
use function AITranslate\language_columns;

#[\PHPUnit\Framework\Attributes\CoversFunction('AITranslate\ajax_guard')]
#[\PHPUnit\Framework\Attributes\CoversFunction('AITranslate\locale_fallbacks')]
#[\PHPUnit\Framework\Attributes\CoversFunction('AITranslate\path_is_inside')]
#[\PHPUnit\Framework\Attributes\CoversFunction('AITranslate\rate_limit_hit')]
#[\PHPUnit\Framework\Attributes\CoversFunction('AITranslate\lang_is_offered')]
final class HelpersTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('wp_normalize_path')->alias(static fn($p) => str_replace('\\', '/', (string) $p));
        $this->root = sys_get_temp_dir() . '/ai-translate-helpers-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/cache/sv', 0777, true);
        mkdir($this->root . '/cache2', 0777, true);
        file_put_contents($this->root . '/cache/sv/page.html', 'x');
        file_put_contents($this->root . '/outside.txt', 'x');
        file_put_contents($this->root . '/cache2/other.html', 'x');
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isLink() || $f->isFile() ? unlink($f->getPathname()) : rmdir($f->getPathname());
        }
        rmdir($this->root);
        parent::tearDown();
    }

    // ---------------------------------------------------------------
    //  path_is_inside()
    // ---------------------------------------------------------------

    public function test_a_file_inside_the_base_is_accepted(): void
    {
        $this->assertTrue(path_is_inside($this->root . '/cache/sv/page.html', $this->root . '/cache/'));
    }

    public function test_parent_directory_segments_cannot_escape_the_base(): void
    {
        // The string starts with the base path, but resolves to a file outside it.
        $this->assertTrue(file_exists($this->root . '/cache/../outside.txt'));
        $this->assertFalse(path_is_inside($this->root . '/cache/../outside.txt', $this->root . '/cache/'));
    }

    public function test_a_sibling_directory_with_the_same_prefix_is_rejected(): void
    {
        $this->assertFalse(path_is_inside($this->root . '/cache2/other.html', $this->root . '/cache'));
    }

    public function test_a_missing_file_is_rejected(): void
    {
        $this->assertFalse(path_is_inside($this->root . '/cache/sv/missing.html', $this->root . '/cache/'));
    }

    public function test_a_symlink_that_points_outside_is_rejected(): void
    {
        if (!@symlink($this->root . '/outside.txt', $this->root . '/cache/sv/link.html')) {
            $this->markTestSkipped('Symlinks are not available here.');
        }
        $this->assertFalse(path_is_inside($this->root . '/cache/sv/link.html', $this->root . '/cache/'));
    }

    // ---------------------------------------------------------------
    //  rate_limit_hit()
    // ---------------------------------------------------------------

    public function test_the_counter_in_the_object_cache_stops_at_the_limit(): void
    {
        $store = [];
        Functions\when('wp_using_ext_object_cache')->justReturn(true);
        // Mimics a drop-in whose add() overwrites an existing key.
        Functions\when('wp_cache_add')->alias(static function ($key, $value) use (&$store) {
            $store[$key] = $value;
            return true;
        });
        Functions\when('wp_cache_incr')->alias(static function ($key, $amount) use (&$store) {
            if (!isset($store[$key])) {
                return false;
            }
            $store[$key] += $amount;
            return $store[$key];
        });

        $this->assertTrue(rate_limit_hit('b', 2, 60));
        $this->assertTrue(rate_limit_hit('b', 2, 60));
        $this->assertFalse(rate_limit_hit('b', 2, 60));
    }

    public function test_an_amount_larger_than_the_room_left_is_refused(): void
    {
        $store = [];
        Functions\when('wp_using_ext_object_cache')->justReturn(true);
        Functions\when('wp_cache_add')->alias(static function ($key, $value) use (&$store) {
            $store[$key] = $value;
            return true;
        });
        Functions\when('wp_cache_incr')->alias(static function ($key, $amount) use (&$store) {
            if (!isset($store[$key])) {
                return false;
            }
            $store[$key] += $amount;
            return $store[$key];
        });

        $this->assertTrue(rate_limit_hit('budget', 10, 3600, 8));
        $this->assertFalse(rate_limit_hit('budget', 10, 3600, 5));
    }

    public function test_without_an_object_cache_a_transient_is_used(): void
    {
        $store = [];
        Functions\when('wp_using_ext_object_cache')->justReturn(false);
        Functions\when('get_transient')->alias(static function ($key) use (&$store) {
            return $store[$key] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($key, $value) use (&$store) {
            $store[$key] = $value;
            return true;
        });

        $this->assertTrue(rate_limit_hit('ip', 2, 60));
        $this->assertTrue(rate_limit_hit('ip', 2, 60));
        $this->assertFalse(rate_limit_hit('ip', 2, 60));
        $this->assertTrue(rate_limit_hit('other-ip', 2, 60), 'each bucket counts on its own');
    }

    /**
     * A database whose options table is an array. A counter is raised by one INSERT ... ON DUPLICATE KEY
     * UPDATE statement, as MySQL does it: nothing is read and written back in PHP.
     */
    private function optionsDatabase(): object
    {
        $db = new class {
            public string $options = 'wp_options';
            /** @var array<string,int> */
            public array $rows = [];
            public function prepare($sql, ...$args)
            {
                $args = is_array($args[0] ?? null) ? $args[0] : $args;
                $i = 0;
                return preg_replace_callback('/%[sd]/', static function ($m) use (&$i, $args) {
                    $v = $args[$i++];
                    return $m[0] === '%d' ? (string) (int) $v : "'" . $v . "'";
                }, $sql);
            }
            public function esc_like($text)
            {
                return addcslashes((string) $text, '_%\\');
            }
            public function query($sql)
            {
                if (preg_match("/^INSERT INTO wp_options .*VALUES \('([^']+)', (\d+), 'no'\) ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID\(option_value \+ (\d+)\)/s", $sql, $m)) {
                    $new = !isset($this->rows[$m[1]]);
                    $this->rows[$m[1]] = ($this->rows[$m[1]] ?? 0) + (int) $m[3];
                    $this->lastInsertId = $this->rows[$m[1]];
                    return $new ? 1 : 2; // MySQL: 1 for an inserted row, 2 for an updated one
                }
                if (preg_match("/^DELETE FROM wp_options .*< (\d+)/s", $sql, $m)) {
                    $gone = 0;
                    foreach (array_keys($this->rows) as $name) {
                        if (strncmp($name, 'ai_translate_rl_', 16) === 0 && (int) substr($name, (int) strrpos($name, '_') + 1) < (int) $m[1]) {
                            unset($this->rows[$name]);
                            $gone++;
                        }
                    }
                    return $gone;
                }
                return false;
            }
            public int $lastInsertId = 0;
            public function get_var($sql)
            {
                if ($sql === 'SELECT LAST_INSERT_ID()') {
                    return (string) $this->lastInsertId;
                }
                if (preg_match("/option_name = '([^']+)'/", $sql, $m)) {
                    return isset($this->rows[$m[1]]) ? (string) $this->rows[$m[1]] : null;
                }
                return null;
            }
        };
        $GLOBALS['wpdb'] = $db;
        return $db;
    }

    public function test_simultaneous_requests_are_all_counted_without_an_object_cache(): void
    {
        // Two requests that read the counter before either has written it both see the old value.
        // Simulated with a transient that never changes: the count must come from somewhere atomic.
        $this->optionsDatabase();
        Functions\when('wp_using_ext_object_cache')->justReturn(false);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);

        $this->assertTrue(rate_limit_hit('ip', 2, 60));
        $this->assertTrue(rate_limit_hit('ip', 2, 60));
        $this->assertFalse(rate_limit_hit('ip', 2, 60), 'the third request is over the limit although the transient never changed');
    }

    public function test_the_database_counter_adds_the_amount_in_one_statement(): void
    {
        $db = $this->optionsDatabase();
        Functions\when('wp_using_ext_object_cache')->justReturn(false);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);

        $this->assertTrue(rate_limit_hit('budget', 10, 3600, 8));
        $this->assertFalse(rate_limit_hit('budget', 10, 3600, 5));
        $this->assertSame(13, array_sum($db->rows), 'the refused request is counted too');
    }

    public function test_buckets_and_windows_have_their_own_row(): void
    {
        $db = $this->optionsDatabase();
        Functions\when('wp_using_ext_object_cache')->justReturn(false);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);

        rate_limit_hit('a', 5, 60);
        rate_limit_hit('b', 5, 60);
        rate_limit_hit('a', 5, 3600);

        $this->assertCount(3, $db->rows);
        foreach (array_keys($db->rows) as $name) {
            $this->assertMatchesRegularExpression('/^ai_translate_rl_[0-9a-f]{32}_\d{10}$/', $name, 'bucket hash and the time the window ends');
        }
    }

    public function test_rows_of_finished_windows_are_removed(): void
    {
        $db = $this->optionsDatabase();
        $db->rows['ai_translate_rl_' . md5('old') . '_1000000000'] = 3;
        Functions\when('wp_using_ext_object_cache')->justReturn(false);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);

        rate_limit_hit('ip', 5, 60);

        $this->assertArrayNotHasKey('ai_translate_rl_' . md5('old') . '_1000000000', $db->rows);
        $this->assertCount(1, $db->rows);
    }

    public function test_without_a_usable_database_the_transient_still_counts(): void
    {
        unset($GLOBALS['wpdb']);
        $store = [];
        Functions\when('wp_using_ext_object_cache')->justReturn(false);
        Functions\when('get_transient')->alias(static function ($key) use (&$store) {
            return $store[$key] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($key, $value) use (&$store) {
            $store[$key] = $value;
            return true;
        });

        $this->assertTrue(rate_limit_hit('ip', 1, 60));
        $this->assertFalse(rate_limit_hit('ip', 1, 60));
    }

    // ---------------------------------------------------------------
    //  lang_is_offered()
    // ---------------------------------------------------------------

    public function test_only_offered_languages_are_allowed(): void
    {
        AI_Lang::_setDefault('nl');
        AI_Lang::_setEnabled(['en', 'de']);
        AI_Lang::_setDetectable(['fr']);

        foreach (['nl', 'NL', 'en', ' de ', 'fr'] as $ok) {
            $this->assertTrue(lang_is_offered($ok), "'$ok' should be allowed");
        }
        foreach (['zz', 'es', '', '../x', 'nl-be'] as $bad) {
            $this->assertFalse(lang_is_offered($bad), "'$bad' should be refused");
        }
    }

    // ---------------------------------------------------------------
    //  ajax_guard()
    // ---------------------------------------------------------------

    /**
     * Runs ajax_guard() with the given capability, nonce check and posted fields, and returns its
     * result together with the messages it sent as JSON errors.
     *
     * @param array<string,mixed>       $posted Other POST fields.
     * @param array<int|string,string>  $fields Fields asked from ajax_guard().
     * @return array{0:array<string,mixed>|null,1:array<int,string>}
     */
    private function guard(bool $can_manage, ?string $posted_nonce, bool $nonce_valid, array $posted = [], array $fields = []): array
    {
        $sent = [];
        $checked = [];
        Functions\when('__')->returnArg();
        Functions\when('wp_unslash')->returnArg();
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim(preg_replace('/\s+/', ' ', (string) $v)));
        Functions\when('sanitize_textarea_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('current_user_can')->alias(static fn($cap) => $cap === 'manage_options' && $can_manage);
        Functions\when('wp_verify_nonce')->alias(function ($nonce, $action) use (&$checked, $nonce_valid) {
            $checked[] = [$nonce, $action];
            return $nonce_valid ? 1 : false;
        });
        Functions\when('wp_send_json_error')->alias(function ($data) use (&$sent) {
            $sent[] = $data['message'];
        });

        $saved = $_POST;
        $_POST = $posted;
        if ($posted_nonce !== null) {
            $_POST['nonce'] = $posted_nonce;
        }
        try {
            $result = ajax_guard('my_action', $fields);
        } finally {
            $_POST = $saved;
        }
        if ($checked !== []) {
            $this->assertSame([[(string) $posted_nonce, 'my_action']], $checked, 'the nonce is checked for the given action');
        }
        return [$result, $sent];
    }

    public function test_a_user_who_may_manage_options_with_a_valid_nonce_passes(): void
    {
        [$result, $sent] = $this->guard(true, 'abc123', true);
        $this->assertSame([], $result);
        $this->assertSame([], $sent);
    }

    public function test_a_user_without_the_capability_gets_the_permissions_error(): void
    {
        [$result, $sent] = $this->guard(false, 'abc123', true, ['lang_code' => 'de'], ['lang_code']);
        $this->assertNull($result);
        $this->assertSame(['Insufficient permissions to perform this action.'], $sent);
    }

    public function test_a_missing_or_invalid_nonce_gets_the_nonce_error(): void
    {
        $nonce_error = ['Security check failed (nonce). Refresh the page and try again.'];
        foreach ([[null, true], ['', true], ['wrong', false]] as [$nonce, $valid]) {
            [$result, $sent] = $this->guard(true, $nonce, $valid, ['lang_code' => 'de'], ['lang_code']);
            $this->assertNull($result, 'nonce ' . var_export($nonce, true));
            $this->assertSame($nonce_error, $sent, 'nonce ' . var_export($nonce, true));
        }
    }

    public function test_the_guard_returns_the_asked_fields_sanitized(): void
    {
        $posted = [
            'lang_code' => ' de ',
            'languages' => ['nl', ' fr '],
            'context' => "Line one\nLine two",
            'title' => "Line one\nLine two",
            'other' => 'not asked',
        ];
        [$result, $sent] = $this->guard(true, 'abc123', true, $posted, [
            'lang_code',
            'languages',
            'context' => 'textarea',
            'title',
            'missing',
        ]);
        $this->assertSame([], $sent);
        $this->assertSame([
            'lang_code' => 'de',
            'languages' => ['nl', 'fr'],
            'context' => "Line one\nLine two",
            'title' => 'Line one Line two',
            'missing' => null,
        ], $result);
    }

    public function test_locale_fallbacks_go_from_specific_to_language(): void
    {
        $this->assertSame(['nl_NL_formal', 'nl_NL', 'nl'], locale_fallbacks('nl_NL_formal'));
        $this->assertSame(['de_DE', 'de'], locale_fallbacks('de_DE'));
        $this->assertSame(['ja'], locale_fallbacks('ja'));
    }

    public function test_per_domain_text_uses_the_shared_value_without_multi_domain(): void
    {
        $settings = ['website_context' => ' Shared ', 'website_context_per_domain' => ['a.com' => 'A']];
        $this->assertSame('Shared', per_domain_text($settings, 'website_context', 'a.com'));
        $this->assertSame('', per_domain_text([], 'website_context', 'a.com'));
    }

    public function test_per_domain_text_prefers_the_domain_value_with_multi_domain(): void
    {
        $settings = [
            'multi_domain_caching' => true,
            'homepage_meta_description' => 'Shared',
            'homepage_meta_description_per_domain' => ['a.com' => ' A ', 'b.com' => '  '],
        ];
        $this->assertSame('A', per_domain_text($settings, 'homepage_meta_description', 'a.com'));
        $this->assertSame('Shared', per_domain_text($settings, 'homepage_meta_description', 'b.com'), 'blank falls back');
        $this->assertSame('Shared', per_domain_text($settings, 'homepage_meta_description', 'c.com'), 'missing falls back');
        $this->assertSame('', per_domain_text($settings, 'homepage_meta_description', 'c.com', false), 'the admin field shows only the domain value');
        $this->assertSame('Shared', per_domain_text(['multi_domain_caching' => true, 'homepage_meta_description' => 'Shared', 'homepage_meta_description_per_domain' => 'broken'], 'homepage_meta_description', 'a.com'));
    }

    public function test_language_columns_always_gives_three_columns(): void
    {
        $this->assertSame([['nl' => 'Dutch'], [], []], language_columns(['nl' => 'Dutch']));
        $this->assertSame([[], [], []], language_columns([]));
    }

    public function test_language_columns_puts_the_overflow_in_the_last_column(): void
    {
        $languages = ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E', 'f' => 'F', 'g' => 'G'];
        $this->assertSame(
            [['a' => 'A', 'b' => 'B'], ['c' => 'C', 'd' => 'D'], ['e' => 'E', 'f' => 'F', 'g' => 'G']],
            language_columns($languages, 2)
        );
    }

    public function test_a_post_update_counts_when_a_field_on_the_page_changed(): void
    {
        $before = (object) ['post_content' => 'a', 'post_title' => 'b', 'post_excerpt' => 'c', 'post_password' => ''];
        $this->assertFalse(\AITranslate\post_page_fields_changed($before, clone $before));
        foreach (['post_content', 'post_title', 'post_excerpt', 'post_password'] as $field) {
            $after = clone $before;
            $after->$field = 'new';
            $this->assertTrue(\AITranslate\post_page_fields_changed($before, $after), $field);
        }
    }

    public function test_product_counters_do_not_affect_listings(): void
    {
        $this->assertFalse(\AITranslate\product_props_affect_listings([]));
        $this->assertFalse(\AITranslate\product_props_affect_listings(['stock_quantity', 'total_sales']));
        $this->assertTrue(\AITranslate\product_props_affect_listings(['stock_quantity', 'stock_status']));
        $this->assertTrue(\AITranslate\product_props_affect_listings(['price']));
    }
}
