<?php

namespace App\Modules\SecurityAssessment\Application\Support;

/** Minimal Content-Security-Policy parser to judge script restrictions. */
final class CspPolicy
{
    /** @var array<string, list<string>> */
    private array $directives = [];

    public function __construct(string $header)
    {
        // Several policies can be sent; the first one is evaluated.
        foreach (explode(';', explode(',', $header)[0]) as $part) {
            $tokens = preg_split('/\s+/', trim($part)) ?: [];
            $name = strtolower(array_shift($tokens) ?? '');
            if ($name !== '' && ! isset($this->directives[$name])) {
                $this->directives[$name] = array_map('strtolower', $tokens);
            }
        }
    }

    public function has(string $directive): bool
    {
        return isset($this->directives[$directive]);
    }

    /** @return list<string> human-readable weaknesses of the script policy */
    public function weaknesses(): array
    {
        $script = $this->directives['script-src'] ?? $this->directives['default-src'] ?? null;
        if ($script === null) {
            return ['no script-src or default-src directive'];
        }
        $out = [];
        $hasNonceOrHash = collect($script)->contains(fn ($s) => str_starts_with($s, "'nonce-") || preg_match("/^'sha(256|384|512)-/", $s));
        if (in_array("'unsafe-inline'", $script, true) && ! $hasNonceOrHash && ! in_array("'strict-dynamic'", $script, true)) {
            $out[] = "'unsafe-inline' scripts";
        }
        if (in_array("'unsafe-eval'", $script, true)) {
            $out[] = "'unsafe-eval'";
        }
        foreach (['*', 'http:', 'https:', 'data:'] as $wild) {
            if (in_array($wild, $script, true)) {
                $out[] = "wildcard source {$wild}";
            }
        }

        return $out;
    }
}
