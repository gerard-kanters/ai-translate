<?php
/**
 * The WordPress functions the API code uses, on top of FakeWp.
 */

use AITranslate\Tests\Api\Stubs\FakeWp;

class WP_Error
{
    public function __construct(private string $code = '', private string $message = '', private $data = '')
    {
    }

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_data()
    {
        return $this->data;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }
}

function is_wp_error($thing): bool
{
    return $thing instanceof WP_Error;
}

function get_option($name, $default = false)
{
    return FakeWp::$options[$name] ?? $default;
}

function update_option($name, $value, $autoload = null): bool
{
    FakeWp::$options[$name] = $value;
    return true;
}

function add_option($name, $value = '', $deprecated = '', $autoload = null): bool
{
    if (array_key_exists($name, FakeWp::$options)) {
        return false;
    }
    FakeWp::$options[$name] = $value;
    return true;
}

function delete_option($name): bool
{
    unset(FakeWp::$options[$name]);
    return true;
}

function get_transient($name)
{
    return FakeWp::$transients[$name] ?? false;
}

function set_transient($name, $value, $expiration = 0): bool
{
    FakeWp::$transients[$name] = $value;
    return true;
}

function delete_transient($name): bool
{
    unset(FakeWp::$transients[$name]);
    return true;
}

function wp_remote_post($url, $args)
{
    $answer = FakeWp::send('single', $url, $args['headers'], (string) $args['body']);
    if ($answer instanceof Throwable) {
        return new WP_Error('http_request_failed', $answer->getMessage());
    }
    return ['response' => ['code' => $answer[0]], 'body' => $answer[1], 'headers' => $answer[2] ?? []];
}

function wp_remote_get($url, $args)
{
    return ['response' => ['code' => 200], 'body' => json_encode(['data' => [['id' => 'gpt-4.1-mini']]])];
}

function wp_remote_retrieve_response_code($response)
{
    return is_wp_error($response) ? '' : $response['response']['code'] ?? '';
}

function wp_remote_retrieve_body($response)
{
    return is_wp_error($response) ? '' : $response['body'] ?? '';
}

function wp_remote_retrieve_header($response, $name)
{
    return $response['headers'][$name] ?? '';
}

function wp_json_encode($value)
{
    return json_encode($value);
}

function wp_parse_url($url, $component = -1)
{
    return parse_url($url, $component);
}

function wp_unslash($value)
{
    return $value;
}

function sanitize_text_field($value): string
{
    return trim((string) $value);
}

function sanitize_key($value): string
{
    return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value));
}

function apply_filters($hook, $value)
{
    return $value;
}

function __($text, $domain = 'default')
{
    return $text;
}

function esc_html($text): string
{
    return (string) $text;
}

function esc_html__($text, $domain = 'default'): string
{
    return $text;
}

function get_bloginfo($show = ''): string
{
    return ['name' => 'MyVox', 'description' => 'Laat je stem horen'][$show] ?? '';
}

function home_url($path = ''): string
{
    return 'https://example.test' . $path;
}

function get_posts($args = []): array
{
    return [];
}

function get_post($id = null)
{
    return null;
}

function strip_shortcodes($text): string
{
    return (string) $text;
}

function wp_strip_all_tags($text): string
{
    return trim(strip_tags((string) $text));
}
