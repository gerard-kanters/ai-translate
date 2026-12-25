<?php

namespace AITranslate;

if (!defined('ABSPATH')) {
    exit;
}

/** The provider gave no usable model list. */
final class Model_List_Exception extends \Exception
{
    /**
     * @param string $detail What went wrong: the answer of the provider or the connection error, not escaped.
     * @param int    $status HTTP error status, 0 when the problem is something else.
     */
    public function __construct(public string $detail, public int $status = 0)
    {
        parent::__construct(esc_html($status === 0 ? $detail : 'HTTP ' . $status . ' ' . $detail));
    }
}

/**
 * The models a provider offers, as the rows of its /models response. The only place that asks for them.
 *
 * @param string $base    Base URL of the API.
 * @param array  $headers Request headers, see AI_Translate_Core::build_api_headers().
 * @param string $model   With the WordPress AI Client: ask only the connector of this model ('': all of them).
 * @return array Rows (or plain IDs), not filtered.
 * @throws Model_List_Exception
 */
function fetch_model_rows(string $provider, string $base, array $headers, string $model = ''): array
{
    if ($provider === WP_AI_PROVIDER) {
        $rows = wp_ai_model_rows(wp_ai_split_model($model)[0]);
        if ($rows === []) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the constructor escapes the message
            throw new Model_List_Exception(__('Connect an AI provider under Settings > Connectors first.', 'ai-translate'));
        }
        return $rows;
    }
    $resp = wp_remote_get(rtrim($base, '/') . '/models', ['headers' => $headers, 'timeout' => 20, 'sslverify' => true]);
    if (is_wp_error($resp)) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the constructor escapes the message
        throw new Model_List_Exception($resp->get_error_message());
    }
    $body = (string) wp_remote_retrieve_body($resp);
    $status = (int) wp_remote_retrieve_response_code($resp);
    if ($status !== 200) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the constructor escapes the message
        throw new Model_List_Exception($body, $status);
    }
    $data = json_decode($body, true);
    if (!is_array($data) || !isset($data['data']) || !is_array($data['data'])) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the constructor escapes the message
        throw new Model_List_Exception(__('Invalid response from API', 'ai-translate'));
    }
    return $data['data'];
}
