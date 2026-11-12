<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\RateLimitedException;
use App\Modules\Integrations\Domain\Models\IntegrationLog;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Single entry point for outbound HTTP to providers:
 * timeouts, local rate limiting, controlled retries with exponential backoff,
 * sanitized technical logging (DB + "integrations" log channel).
 */
class IntegrationHttpClient
{
    public function __construct(
        private readonly SensitiveDataMasker $masker,
        private readonly CorrelationContext $correlation,
    ) {}

    /**
     * @param  Closure(PendingRequest): Response  $send  performs the actual request
     * @param  array{timeout?: int, rate_limit_per_minute?: int, retries?: int, method?: string, url?: string}  $options
     */
    public function send(string $provider, string $operation, Closure $send, array $options = []): SentRequest
    {
        $this->throttle($provider, (int) ($options['rate_limit_per_minute'] ?? 60));

        $maxAttempts = max(1, (int) ($options['retries'] ?? config('integrations.retry.times', 3)));
        $timeout = (int) ($options['timeout'] ?? 30);
        $attempt = 0;

        while (true) {
            $attempt++;
            $started = hrtime(true);
            $request = Http::timeout($timeout)->connectTimeout(min(10, $timeout))->acceptJson()->withUserAgent('BusinessLeadsIntelligence/1.0');

            try {
                $response = $send($request);
                $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);
                $url = (string) ($response->effectiveUri() ?? ($options['url'] ?? ''));
                $log = $this->log($provider, $operation, $options['method'] ?? 'POST', $url, $response->status(), $response->successful(), $attempt, $durationMs, $response->successful() ? null : $this->classify($response), $response->successful() ? null : $response->body());

                if ($response->successful()) {
                    return new SentRequest($response, $log, $attempt, $durationMs);
                }

                $exception = $this->exceptionFor($provider, $response);
            } catch (ConnectionException $e) {
                $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);
                $type = str_contains(strtolower($e->getMessage()), 'timed out') ? 'timeout' : 'connection_error';
                $this->log($provider, $operation, $options['method'] ?? 'POST', (string) ($options['url'] ?? ''), null, false, $attempt, $durationMs, $type, $e->getMessage());
                $exception = new IntegrationException("Could not reach [$provider]: ".($type === 'timeout' ? 'request timed out' : 'connection error'), $provider, true, null, $type, $e);
            }

            if (! $exception->retryable || $attempt >= $maxAttempts) {
                throw $exception;
            }

            Sleep::for($this->backoffMs($attempt, $exception))->milliseconds();
        }
    }

    private function throttle(string $provider, int $perMinute): void
    {
        if ($perMinute <= 0) {
            return;
        }
        $key = "integration:{$provider}";
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            throw new RateLimitedException($provider, RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 60);
    }

    private function exceptionFor(string $provider, Response $response): IntegrationException
    {
        $status = $response->status();
        if ($status === 429) {
            return new RateLimitedException($provider, min(120, (int) ($response->header('Retry-After') ?: 30)), 429);
        }
        $retryable = $status >= 500 || in_array($status, [408, 409], true) || $status === 529;
        $detail = $this->masker->text((string) ($response->json('error.message') ?? $response->json('message') ?? ''), 300);

        return new IntegrationException(
            "[$provider] request failed with HTTP $status".($detail ? ": $detail" : ''),
            $provider,
            $retryable,
            $status,
            $this->classify($response),
        );
    }

    private function classify(Response $response): string
    {
        return match (true) {
            $response->status() === 429 => 'rate_limited',
            in_array($response->status(), [401, 403], true) => 'authentication',
            $response->status() >= 500 => 'server_error',
            default => 'client_error',
        };
    }

    private function backoffMs(int $attempt, IntegrationException $e): int
    {
        if ($e instanceof RateLimitedException && $e->retryAfterSeconds > 0) {
            return min((int) config('integrations.retry.max_delay_ms', 8000), $e->retryAfterSeconds * 1000);
        }
        $base = (int) config('integrations.retry.base_delay_ms', 500);

        return (int) min(config('integrations.retry.max_delay_ms', 8000), $base * (2 ** ($attempt - 1)) + random_int(0, 250));
    }

    private function log(string $provider, string $operation, string $method, string $url, ?int $status, bool $success, int $attempt, int $durationMs, ?string $errorType, ?string $error): IntegrationLog
    {
        $entry = IntegrationLog::create([
            'provider' => $provider,
            'operation' => $operation,
            'method' => strtoupper($method),
            'endpoint' => $this->masker->endpoint($url),
            'status_code' => $status,
            'success' => $success,
            'attempt' => $attempt,
            'duration_ms' => $durationMs,
            'error_type' => $errorType,
            'error_message' => $this->masker->text($error, (int) config('integrations.max_logged_error_length', 1000)),
            'correlation_id' => $this->correlation->get(),
        ]);

        try {
            Log::channel('integrations')->log($success ? 'info' : 'warning', "{$provider}.{$operation}", [
                'status' => $status, 'attempt' => $attempt, 'duration_ms' => $durationMs, 'error_type' => $errorType,
            ]);
        } catch (Throwable) {
            // Logging must never break the integration call.
        }

        return $entry;
    }
}
