<?php

namespace App\Modules\Assessments\Tests;

use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\SecurityAssessment\Domain\Contracts\DnsLookup;
use App\Modules\SecurityAssessment\Domain\Contracts\DnssecValidator;
use App\Modules\SecurityAssessment\Domain\Contracts\ReputationProvider;
use App\Modules\SecurityAssessment\Domain\Contracts\TlsInspector;
use App\Modules\SecurityAssessment\Domain\DTOs\DnsAnswer;
use App\Modules\SecurityAssessment\Domain\DTOs\DnssecStatus;
use App\Modules\SecurityAssessment\Domain\DTOs\ReputationVerdict;
use App\Modules\SecurityAssessment\Domain\DTOs\TlsProbe;
use App\Modules\WebsiteAnalysis\Domain\Contracts\DnsResolver;
use App\Modules\WebsiteAnalysis\Domain\DTOs\ValidatedUrl;

/**
 * Synthetic network for assessment tests: no real DNS query, TLS handshake or
 * HTTP request is ever made (HTTP is faked with Http::fake()).
 */
trait AssessmentFixtures
{
    public object $tlsFake;

    public object $dnsFake;

    /** Resolver used by the SSRF validator (public IP unless mapped). */
    protected function fakeResolver(array $map = []): void
    {
        $this->app->instance(DnsResolver::class, new class($map) implements DnsResolver
        {
            public function __construct(private array $map) {}

            public function resolve(string $host): array
            {
                return $this->map[$host] ?? ['93.184.216.34'];
            }
        });
    }

    /** @param array<string, DnsAnswer> $records "TYPE name" => answer; anything else → not found */
    protected function fakeDnsRecords(array $records = []): void
    {
        $this->dnsFake = new class($records) implements DnsLookup
        {
            public array $queries = [];

            public function __construct(public array $records) {}

            public function query(string $name, string $type): DnsAnswer
            {
                $this->queries[] = "{$type} {$name}";

                return $this->records["{$type} {$name}"] ?? DnsAnswer::notFound();
            }
        };
        $this->app->instance(DnsLookup::class, $this->dnsFake);
    }

    protected function goodDns(string $domain = 'trattoria.example'): array
    {
        return [
            "A {$domain}" => DnsAnswer::found([['ip' => '93.184.216.34']]),
            "MX {$domain}" => DnsAnswer::found([['target' => "mx.{$domain}", 'pri' => 10]]),
            "TXT {$domain}" => DnsAnswer::found([['txt' => 'v=spf1 include:_spf.example -all'], ['txt' => 'google-site-verification=x']]),
            "TXT _dmarc.{$domain}" => DnsAnswer::found([['txt' => 'v=DMARC1; p=reject; rua=mailto:d@'.$domain]]),
            "TXT default._domainkey.{$domain}" => DnsAnswer::found([['txt' => 'v=DKIM1; k=rsa; p=MIIB']]),
            "CAA {$domain}" => DnsAnswer::found([['flags' => 0, 'tag' => 'issue', 'value' => 'letsencrypt.org']]),
        ];
    }

    protected function fakeTls(?TlsProbe $probe = null, array $legacy = []): void
    {
        $probe ??= self::validProbe();
        $this->tlsFake = new class($probe, $legacy) implements TlsInspector
        {
            public array $targets = [];

            public function __construct(public TlsProbe $probe, public array $legacy) {}

            public function inspect(ValidatedUrl $target): TlsProbe
            {
                $this->targets[] = $target->ips;

                return $this->probe;
            }

            public function acceptsProtocol(ValidatedUrl $target, string $protocol): ?bool
            {
                return $this->legacy[$protocol] ?? false;
            }
        };
        $this->app->instance(TlsInspector::class, $this->tlsFake);
    }

    public static function validProbe(string $host = 'www.trattoria.example', int $daysLeft = 80): TlsProbe
    {
        return new TlsProbe(true, true, null, 'TLSv1.3', 'TLS_AES_256_GCM_SHA384', 256, [
            'subject_cn' => $host, 'san' => [$host, preg_replace('/^www\./', '', $host)], 'issuer' => 'R11', 'issuer_org' => "Let's Encrypt",
            'valid_from' => time() - 10 * 86400, 'valid_to' => time() + $daysLeft * 86400, 'self_signed' => false, 'signature' => 'RSA-SHA256',
        ], 2);
    }

    protected function fakeDnssec(?bool $signed, bool $configured = true): void
    {
        $this->app->instance(DnssecValidator::class, new class($signed, $configured) implements DnssecValidator
        {
            public function __construct(private ?bool $signed, private bool $configured) {}

            public function isConfigured(): bool
            {
                return $this->configured;
            }

            public function check(string $domain): DnssecStatus
            {
                return new DnssecStatus($this->signed, $this->signed, $this->signed === null ? 'SERVFAIL' : null);
            }
        });
    }

    /** @param list<string>|null $threats null = provider not configured; 'error' = provider failure */
    protected function fakeReputation(array|string|null $threats): void
    {
        $this->app->instance(ReputationProvider::class, new class($threats) implements ReputationProvider
        {
            public function __construct(private array|string|null $threats) {}

            public function name(): string
            {
                return 'Fake Web Risk';
            }

            public function isConfigured(): bool
            {
                return $this->threats !== null;
            }

            public function check(string $url): ReputationVerdict
            {
                if ($this->threats === 'error') {
                    throw new IntegrationException('[webrisk] request failed with HTTP 500', 'webrisk', true, 500);
                }

                return new ReputationVerdict($this->threats !== [], (array) $this->threats, 'Fake Web Risk');
            }
        });
    }

    /** Complete, well configured network for www.trattoria.example. */
    protected function fakeSecureNetwork(): void
    {
        $this->fakeResolver();
        $this->fakeDnsRecords($this->goodDns());
        $this->fakeTls();
        $this->fakeDnssec(true);
        $this->fakeReputation([]);
    }

    public static function secureHeaders(array $extra = []): array
    {
        return $extra + [
            'Content-Type' => 'text/html; charset=utf-8',
            'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'nonce-abc'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=()',
        ];
    }

    /** Rich, well-built restaurant homepage (synthetic). */
    public static function goodHtml(): string
    {
        $words = str_repeat('Cucina romana tradizionale con ingredienti freschi del mercato e pasta fatta in casa ogni giorno. ', 20);

        return '<!doctype html><html lang="it"><head><title>Trattoria Esempio — Cucina romana a Trastevere</title>'
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="description" content="Trattoria romana a Trastevere dal 1960: cucina tradizionale, pasta fresca e vini laziali. Prenota il tuo tavolo online.">'
            .'<link rel="canonical" href="https://www.trattoria.example/"><link rel="alternate" hreflang="en" href="https://www.trattoria.example/en/">'
            .'<meta property="og:title" content="Trattoria Esempio"><meta property="og:description" content="Cucina romana"><meta property="og:image" content="https://www.trattoria.example/og.jpg">'
            .'<script type="application/ld+json">{"@context":"https://schema.org","@type":"Restaurant","name":"Trattoria Esempio","address":{"@type":"PostalAddress","streetAddress":"Via della Lungaretta 1"},"openingHours":"Mo-Su 12:00-23:00"}</script>'
            .'<script src="https://www.googletagmanager.com/gtag/js?id=G-XYZ"></script></head>'
            .'<body><header><nav><a href="/menu">Il nostro menù</a> <a href="/prenota">Prenota</a> <a href="/contatti">Contatti</a></nav></header>'
            .'<main><h1>Trattoria Esempio</h1><h2>La nostra cucina</h2><p>'.$words.'</p><p>Carbonara € 14,00</p>'
            .'<img src="/sala.jpg" alt="La sala"><a class="btn" href="tel:+39061234567">Chiama 06 1234567</a> <a href="https://wa.me/39061234567">WhatsApp</a>'
            .'<a href="mailto:info@trattoria.example">info@trattoria.example</a> <a href="https://www.google.com/maps/place/x">Indicazioni</a> <a href="/ordina">Ordina online</a>'
            .'<p>Via della Lungaretta 1, Roma. Orari: lunedì 12:00 - 23:00</p>'
            .'<form action="/contatti"><label for="n">Nome</label><input id="n" name="name"><label for="e">Email</label><input id="e" type="email" name="email"><label for="m">Messaggio</label><textarea id="m" name="message"></textarea><button>Invia</button></form>'
            .'</main><footer><a href="https://www.instagram.com/trattoria">Instagram</a></footer></body></html>';
    }

    /** Poor homepage: no meta, no H1, images without alt, no contact paths, mixed content. */
    public static function poorHtml(): string
    {
        return '<html><head><title>Home</title><meta name="generator" content="WordPress 6.1.1">'
            .'<script src="http://cdn.example.net/app.js"></script><script src="https://code.jquery.com/jquery-1.12.4.min.js"></script></head>'
            .'<body><div style="width:1200px"><img src="http://www.trattoria.example/a.jpg"><img src="b.jpg"><img src="c.jpg"><img src="d.jpg"><img src="e.jpg">'
            .'<h3>Benvenuti</h3><p>Benvenuti.</p><a href="/wp-content/uploads/menu.pdf">Menu</a><a href="#"><i class="icon"></i></a>'
            .'<form action="http://www.trattoria.example/login"><input type="text" name="user"><input type="password" name="pass"></form>'
            .'<b>Warning</b>:  include(/var/www/html/wp-config.php): failed to open stream in <b>/var/www/html/index.php</b> on line <b>12</b>'
            .'</div></body></html>';
    }
}
