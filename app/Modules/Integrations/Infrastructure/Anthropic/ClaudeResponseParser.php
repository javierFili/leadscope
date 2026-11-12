<?php

namespace App\Modules\Integrations\Infrastructure\Anthropic;

use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;

/** Extracts the structured JSON answer and usage from a Messages API response. */
class ClaudeResponseParser
{
    /**
     * @param  array<string, mixed>  $body
     * @return array{data: array<string, mixed>, model: string, stop_reason: string, input_tokens: ?int, output_tokens: ?int, id: ?string, fallback: bool}
     */
    public function parse(array $body): array
    {
        $stop = (string) ($body['stop_reason'] ?? '');

        if ($stop === 'refusal') {
            $category = $body['stop_details']['category'] ?? 'unspecified';
            throw ProviderResponseException::invalid(ClaudeClient::PROVIDER, "the model declined the request (category: {$category})");
        }
        if ($stop === 'max_tokens') {
            throw ProviderResponseException::invalid(ClaudeClient::PROVIDER, 'output truncated at max_tokens; increase ANTHROPIC_MAX_TOKENS or lower the effort');
        }

        $text = '';
        foreach ($body['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'text') {
                $text .= $block['text'] ?? '';
            }
        }
        if (trim($text) === '') {
            throw ProviderResponseException::invalid(ClaudeClient::PROVIDER, 'no text content in response');
        }

        $data = json_decode($text, true);
        if (! is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            throw ProviderResponseException::invalid(ClaudeClient::PROVIDER, 'response is not valid JSON');
        }

        $fallback = false;
        foreach ($body['usage']['iterations'] ?? [] as $iteration) {
            if (($iteration['type'] ?? null) === 'fallback_message') {
                $fallback = true;
            }
        }

        return [
            'data' => $data,
            'model' => (string) ($body['model'] ?? ''),
            'stop_reason' => $stop,
            'input_tokens' => isset($body['usage']['input_tokens']) ? (int) $body['usage']['input_tokens'] : null,
            'output_tokens' => isset($body['usage']['output_tokens']) ? (int) $body['usage']['output_tokens'] : null,
            'id' => $body['id'] ?? null,
            'fallback' => $fallback,
        ];
    }
}
