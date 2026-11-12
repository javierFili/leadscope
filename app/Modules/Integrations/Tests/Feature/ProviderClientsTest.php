<?php

namespace App\Modules\Integrations\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationNotConfiguredException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;
use App\Modules\Integrations\Infrastructure\Anthropic\ClaudeClient;
use App\Modules\Integrations\Infrastructure\GooglePlaces\GooglePlacesClient;
use App\Modules\Integrations\Infrastructure\PageSpeed\PageSpeedClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ProviderClientsTest extends TestCase
{
    use RefreshDatabase;

    private array $schema = [
        'type' => 'object',
        'required' => ['summary', 'confidence'],
        'properties' => ['summary' => ['type' => 'string'], 'confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    private function claudeResponse(array $json, string $stop = 'end_turn', array $extra = []): array
    {
        return array_merge([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($json)]],
            'stop_reason' => $stop, 'usage' => ['input_tokens' => 1200, 'output_tokens' => 300],
        ], $extra);
    }

    public function test_google_places_sends_field_mask_and_records_usage(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [['id' => 'abc']]])]);

        $result = app(GooglePlacesClient::class)->textSearch(['textQuery' => 'ristorante roma']);

        $this->assertSame('abc', $result['places'][0]['id']);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://places.googleapis.com/v1/places:searchText'
            && $r->hasHeader('X-Goog-Api-Key', 'test-places-key')
            && str_contains($r->header('X-Goog-FieldMask')[0], 'places.websiteUri')
            && $r['textQuery'] === 'ristorante roma');
        $this->assertSame(1, ProviderUsageLog::where('provider', 'google_places')->count());
    }

    public function test_google_places_requires_api_key(): void
    {
        config(['google_places.api_key' => null]);
        $this->expectException(IntegrationNotConfiguredException::class);
        app(GooglePlacesClient::class)->textSearch(['textQuery' => 'x']);
    }

    public function test_pagespeed_uses_repeated_category_parameters(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response(['lighthouseResult' => ['categories' => []]])]);
        app(PageSpeedClient::class)->run('https://example.org', 'mobile', ['PERFORMANCE', 'SEO']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'category=PERFORMANCE&category=SEO') && str_contains($r->url(), 'strategy=mobile'));
    }

    public function test_pagespeed_incomplete_response_is_rejected(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response(['error' => 'nope'])]);
        $this->expectException(ProviderResponseException::class);
        app(PageSpeedClient::class)->run('https://example.org', 'desktop', ['SEO']);
    }

    public function test_pagespeed_in_request_attempts_fit_in_the_job_time_limit(): void
    {
        // Real case (Madrid run): 2 attempts x 90 s + backoff exceeded the job timeout (175 s) and the worker was killed.
        Sleep::fake();
        Http::fake(['www.googleapis.com/*' => Http::response('overloaded', 503)]);
        try {
            app(PageSpeedClient::class)->run('https://example.org', 'mobile', ['PERFORMANCE'], timeout: 90);
            $this->fail('expected an IntegrationException');
        } catch (IntegrationException $e) {
            $this->assertTrue($e->retryable); // the queued job retries later instead
        }
        Http::assertSentCount(1);

        Http::fake(['www.googleapis.com/*' => Http::response('overloaded', 503)]);
        try {
            app(PageSpeedClient::class)->run('https://example.org', 'mobile', ['PERFORMANCE'], timeout: 40);
        } catch (IntegrationException) {
        }
        Http::assertSentCount(2); // 2 attempts of 40 s (+ backoff) still fit
    }

    public function test_refusal_fallback_is_only_sent_to_models_that_support_it(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeResponse(['summary' => 'ok', 'confidence' => 0.8]))]);
        config(['anthropic.model' => 'claude-haiku-5-5']);
        app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
        Http::assertSent(fn (Request $r) => $r['model'] === 'claude-haiku-5-5' && ! isset($r['fallbacks']) && ! $r->hasHeader('anthropic-beta'));

        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeResponse(['summary' => 'ok', 'confidence' => 0.8]))]);
        config(['anthropic.model' => 'claude-sonnet-5-5']);
        app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
        Http::assertSent(fn (Request $r) => $r['model'] === 'claude-sonnet-5-5' && $r['fallbacks'] === 'default');
    }

    public function test_claude_structured_output_request_and_parsing(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeResponse(['summary' => 'ok', 'confidence' => 0.8]))]);

        $result = app(ClaudeClient::class)->generate(new StructuredGenerationRequest('system', 'prompt', $this->schema, 'test_op'));

        $this->assertSame(['summary' => 'ok', 'confidence' => 0.8], $result->data);
        $this->assertSame(1200, $result->inputTokens);
        Http::assertSent(function (Request $r) {
            return $r->hasHeader('x-api-key', 'test-anthropic-key')
                && $r->hasHeader('anthropic-version', '2026-10-21')
                && $r['model'] === 'claude-opus-5-5'
                && $r['output_config']['format']['type'] === 'json_schema'
                && ! isset($r['output_config']['format']['schema']['properties']['confidence']['maximum'])
                && $r['output_config']['format']['schema']['additionalProperties'] === false
                && ! isset($r['temperature']);
        });
        $this->assertSame(2, ProviderUsageLog::where('provider', 'anthropic')->count());
    }

    public function test_claude_local_validation_enforces_stripped_constraints(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeResponse(['summary' => 'ok', 'confidence' => 7]))]);
        $this->expectException(ProviderResponseException::class);
        $this->expectExceptionMessage('schema validation failed');
        app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
    }

    public function test_claude_refusal_and_truncation_are_errors(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claudeResponse([], 'refusal', ['stop_details' => ['type' => 'refusal', 'category' => 'cyber']]))
            ->push($this->claudeResponse([], 'max_tokens'))]);

        try {
            app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
            $this->fail();
        } catch (ProviderResponseException $e) {
            $this->assertStringContainsString('declined', $e->getMessage());
        }
        $this->expectExceptionMessage('max_tokens');
        app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
    }

    public function test_claude_out_of_credit_is_explained(): void
    {
        // Real case (Madrid run): HTTP 400 "credit balance is too low" was reported as a model/schema problem.
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Your credit balance is too low to access the Anthropic API.']], 400)]);
        try {
            app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
            $this->fail();
        } catch (IntegrationException $e) {
            $this->assertStringContainsString('no credit left', $e->getMessage());
            $this->assertFalse($e->retryable);
        }
    }

    public function test_claude_authentication_error_is_explained_without_secret(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401)]);
        try {
            app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
            $this->fail();
        } catch (IntegrationException $e) {
            $this->assertStringContainsString('ANTHROPIC_API_KEY is invalid', $e->getMessage());
            $this->assertStringNotContainsString('test-anthropic-key', $e->getMessage());
            $this->assertFalse($e->retryable);
        }
    }

    public function test_claude_invalid_json_is_rejected(): void
    {
        $body = $this->claudeResponse([]);
        $body['content'] = [['type' => 'text', 'text' => 'not json']];
        Http::fake(['api.anthropic.com/*' => Http::response($body)]);
        $this->expectException(ProviderResponseException::class);
        app(ClaudeClient::class)->generate(new StructuredGenerationRequest('s', 'p', $this->schema));
    }

    public function test_integrations_page_never_exposes_secrets(): void
    {
        $this->actingAsRole(Role::Administrator);
        $response = $this->get('/integrations')->assertOk();
        $content = $response->getContent();
        $this->assertStringNotContainsString('test-anthropic-key', $content);
        $this->assertStringNotContainsString('test-places-key', $content);
        $response->assertInertia(fn ($p) => $p->component('Integrations/Index')->where('integrations.0.env.0.set', true));

        $this->actingAsRole(Role::Analyst);
        $this->get('/integrations')->assertForbidden();
        $this->postJson('/api/v1/integrations/smtp/test')->assertForbidden();
    }

    public function test_smtp_test_reports_missing_configuration(): void
    {
        $this->actingAsRole(Role::Administrator);
        config(['mail.default' => 'array']);
        $this->postJson('/api/v1/integrations/smtp/test')->assertUnprocessable()->assertJsonPath('code', 'integration_test_failed');
    }
}
