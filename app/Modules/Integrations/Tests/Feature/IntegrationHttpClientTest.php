<?php

namespace App\Modules\Integrations\Tests\Feature;

use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\RateLimitedException;
use App\Modules\Integrations\Domain\Models\IntegrationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class IntegrationHttpClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    private function sendThing(string $url = 'https://api.example.test/v1/thing?key=SECRET123'): mixed
    {
        return app(IntegrationHttpClient::class)->send('test_provider', 'op', fn ($r) => $r->get($url), ['url' => $url, 'method' => 'GET', 'retries' => 3]);
    }

    public function test_retries_server_errors_with_backoff_then_succeeds(): void
    {
        Http::fake(['api.example.test/*' => Http::sequence()->push('boom', 503)->push('boom', 500)->push(['ok' => true], 200)]);

        $sent = $this->sendThing();

        $this->assertSame(3, $sent->attempts);
        $this->assertSame(['ok' => true], $sent->response->json());
        $this->assertSame(3, IntegrationLog::count());
        $this->assertSame(1, IntegrationLog::where('success', true)->count());
        Sleep::assertSleptTimes(2);
    }

    public function test_client_errors_are_not_retried(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['error' => ['message' => 'bad input']], 400)]);

        try {
            $this->sendThing();
            $this->fail('Expected exception');
        } catch (IntegrationException $e) {
            $this->assertFalse($e->retryable);
            $this->assertSame(400, $e->statusCode);
            $this->assertStringContainsString('bad input', $e->getMessage());
        }
        $this->assertSame(1, IntegrationLog::count());
    }

    public function test_provider_rate_limit_respects_retry_after_and_gives_up(): void
    {
        Http::fake(['api.example.test/*' => Http::response('slow down', 429, ['Retry-After' => '2'])]);

        $this->expectException(RateLimitedException::class);
        try {
            $this->sendThing();
        } finally {
            $this->assertSame(3, IntegrationLog::where('error_type', 'rate_limited')->count());
        }
    }

    public function test_timeouts_are_logged_and_retryable(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        try {
            $this->sendThing();
            $this->fail('Expected exception');
        } catch (IntegrationException $e) {
            $this->assertTrue($e->retryable);
            $this->assertSame('timeout', $e->errorType);
        }
        $this->assertSame(3, IntegrationLog::where('error_type', 'timeout')->count());
    }

    public function test_local_rate_limiter_blocks_before_calling_the_provider(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['ok' => true])]);
        $client = app(IntegrationHttpClient::class);
        $client->send('limited', 'op', fn ($r) => $r->get('https://api.example.test/a'), ['rate_limit_per_minute' => 1]);

        $this->expectException(RateLimitedException::class);
        $client->send('limited', 'op', fn ($r) => $r->get('https://api.example.test/a'), ['rate_limit_per_minute' => 1]);
    }

    public function test_logs_never_contain_query_string_secrets(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['ok' => true])]);
        $this->sendThing();
        $log = IntegrationLog::first();
        $this->assertSame('https://api.example.test/v1/thing', $log->endpoint);
        $this->assertStringNotContainsString('SECRET123', json_encode($log->toArray()));
    }
}
