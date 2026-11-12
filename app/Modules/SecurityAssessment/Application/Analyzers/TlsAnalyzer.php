<?php

namespace App\Modules\SecurityAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\DTOs\FindingData;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\SecurityAssessment\Domain\Contracts\TlsInspector;
use App\Modules\SecurityAssessment\Domain\DTOs\TlsProbe;
use App\Modules\WebsiteAnalysis\Application\Security\UrlSafetyValidator;
use App\Modules\WebsiteAnalysis\Domain\Exceptions\UnsafeUrlException;

/**
 * HTTPS availability, HTTP→HTTPS redirect, certificate (validity, expiry,
 * hostname, issuer, chain) and the negotiated protocol/cipher. A valid
 * certificate is NOT reported as a fully secure TLS configuration.
 */
class TlsAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'tls';

    protected const CATEGORY = 'tls';

    protected const VERSION = '1.0';

    private const WEAK_CIPHERS = ['RC4', 'DES', '3DES', 'NULL', 'EXPORT', 'MD5', 'anon'];

    public function __construct(private readonly TlsInspector $tls, private readonly UrlSafetyValidator $validator) {}

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $host = $context->host();
        $findings = [];
        $data = ['host' => $host, 'note' => 'A valid certificate does not imply a fully secure TLS configuration.'];

        try {
            $target = $this->validator->validate("https://{$host}/");
        } catch (UnsafeUrlException $e) {
            return AnalyzerResult::error($e->getMessage());
        }
        $probe = $this->tls->inspect($target);
        $https = $context->fetch("https://{$host}/");
        $http = $context->fetch("http://{$host}/");
        $data['https_reachable'] = $https->ok();
        $data['http_final_url'] = $http->page?->finalUrl;
        $data['http_redirect_statuses'] = $http->page?->redirectStatuses;

        // --- HTTPS availability and redirect ------------------------------------
        if (! $probe->connected && ! $https->ok()) {
            if ($http->ok()) {
                $findings[] = $this->issue('tls_no_https', Severity::High, 'Website not available over HTTPS',
                    'The site answers over plain HTTP but no HTTPS connection could be established on port 443 (:error).',
                    'Install a valid TLS certificate (e.g. Let\'s Encrypt) and serve the whole site over HTTPS.',
                    ['tls_error' => $probe->error, 'http_status' => $http->page->status], 0.9, "https://{$host}/", null, ['error' => (string) $probe->error]);
                $data['tls'] = ['connected' => false, 'error' => $probe->error];

                return AnalyzerResult::completed($findings, $data);
            }

            return AnalyzerResult::error(__('Neither HTTPS nor HTTP could be reached: :error', ['error' => (string) ($probe->error ?? $https->error)]));
        }
        $findings[] = $this->ok('tls_no_https', 'Website available over HTTPS', ['tls_connected' => $probe->connected]);

        if ($http->ok()) {
            $redirects = str_starts_with(strtolower($http->page->finalUrl), 'https://');
            $findings[] = $redirects
                ? $this->ok('tls_http_not_redirected', 'HTTP redirects to HTTPS', ['final_url' => $http->page->finalUrl, 'statuses' => $http->page->redirectStatuses])
                : $this->issue('tls_http_not_redirected', Severity::Medium, 'HTTP is not redirected to HTTPS',
                    'The plain HTTP version of the site is served without redirecting to HTTPS (final URL :url), so visitors can browse unencrypted.',
                    'Redirect every HTTP request to HTTPS with a permanent (301/308) redirect and then enable HSTS.',
                    ['final_url' => $http->page->finalUrl, 'status' => $http->page->status], 1.0, "http://{$host}/", null, ['url' => $http->page->finalUrl]);
        } else {
            $findings[] = $this->unavailable('tls_http_not_redirected', 'HTTP to HTTPS redirect', 'The HTTP version could not be checked: :error', [], ['error' => (string) $http->error]);
        }

        if (! $probe->connected) {
            $findings[] = $this->unavailable('tls_certificate', 'TLS certificate', 'The TLS handshake could not be inspected: :error', [], ['error' => (string) $probe->error]);
            $data['tls'] = ['connected' => false, 'error' => $probe->error];

            return AnalyzerResult::completed($findings, $data);
        }

        // --- Certificate ------------------------------------------------------------
        array_push($findings, ...$this->certificateFindings($probe, $host));

        // --- Protocol / cipher (observable from the default handshake) -----------------
        $protocol = (string) $probe->protocol;
        $legacyNegotiated = in_array(strtoupper($protocol), ['TLSV1', 'TLSV1.0', 'TLSV1.1', 'SSLV3'], true);
        $findings[] = $legacyNegotiated
            ? $this->issue('tls_old_protocol_negotiated', Severity::Medium, 'Obsolete TLS protocol negotiated',
                'The server negotiated :protocol with a modern client; TLS 1.0/1.1 are deprecated (RFC 8996).',
                'Enable TLS 1.2 and TLS 1.3 and disable SSLv3, TLS 1.0 and TLS 1.1.', ['protocol' => $protocol], 1.0, $host, 'https://www.rfc-editor.org/rfc/rfc8996', ['protocol' => $protocol])
            : $this->ok('tls_old_protocol_negotiated', 'Modern TLS protocol negotiated', ['protocol' => $protocol ?: null]);

        $weak = collect(self::WEAK_CIPHERS)->first(fn ($w) => stripos((string) $probe->cipher, $w) !== false);
        $findings[] = ($weak || ($probe->cipherBits !== null && $probe->cipherBits < 128))
            ? $this->issue('tls_weak_cipher', Severity::Medium, 'Weak cipher negotiated', 'The negotiated cipher :cipher (:bits bits) is considered weak.',
                'Restrict the server to modern AEAD cipher suites (AES-GCM, ChaCha20-Poly1305).', ['cipher' => $probe->cipher, 'bits' => $probe->cipherBits], 1.0, $host, null, ['cipher' => (string) $probe->cipher, 'bits' => (string) $probe->cipherBits])
            : $this->ok('tls_weak_cipher', 'Negotiated cipher is not weak', ['cipher' => $probe->cipher, 'bits' => $probe->cipherBits]);

        // --- Legacy protocol acceptance (one normal handshake per protocol) ---------------
        if (config('security_assessment.tls.probe_legacy_protocols', true)) {
            $accepted = [];
            $unknown = false;
            foreach (['tlsv1.0', 'tlsv1.1'] as $p) {
                $r = $this->tls->acceptsProtocol($target, $p);
                $unknown = $unknown || $r === null;
                if ($r === true) {
                    $accepted[] = $p;
                }
            }
            $data['legacy_protocols_accepted'] = $accepted;
            if ($accepted) {
                $findings[] = $this->issue('tls_legacy_protocols', Severity::Medium, 'Deprecated TLS versions accepted',
                    'The server still completes handshakes using :protocols, deprecated by RFC 8996.', 'Disable TLS 1.0 and TLS 1.1 in the web server or CDN configuration.',
                    ['accepted' => $accepted], 1.0, $host, 'https://www.rfc-editor.org/rfc/rfc8996', ['protocols' => implode(', ', $accepted)]);
            } elseif ($unknown) {
                $findings[] = $this->unavailable('tls_legacy_protocols', 'Deprecated TLS versions', 'Legacy protocol support could not be determined.');
            } else {
                // A refused handshake can also come from the local TLS library: lower confidence.
                $findings[] = $this->ok('tls_legacy_protocols', 'TLS 1.0/1.1 handshakes not accepted', ['tested' => ['tlsv1.0', 'tlsv1.1']], 0.6);
            }
        }

        $data['tls'] = [
            'connected' => true, 'verified' => $probe->verified, 'verify_error' => $probe->verifyError, 'protocol' => $probe->protocol,
            'cipher' => $probe->cipher, 'cipher_bits' => $probe->cipherBits, 'chain_length' => $probe->chainLength,
            'certificate' => $probe->certificate ? array_merge($probe->certificate, [
                'valid_to' => $probe->certificate['valid_to'] ? date('c', $probe->certificate['valid_to']) : null,
                'valid_from' => $probe->certificate['valid_from'] ? date('c', $probe->certificate['valid_from']) : null,
                'san' => array_slice($probe->certificate['san'], 0, 10),
            ]) : null,
        ];

        return AnalyzerResult::completed($findings, $data);
    }

    /** @return list<FindingData> */
    private function certificateFindings(TlsProbe $probe, string $host): array
    {
        $c = $probe->certificate;
        if (! $c) {
            return [$this->unavailable('tls_certificate', 'TLS certificate', 'The certificate could not be read.')];
        }
        $out = [];
        $now = time();
        $days = $c['valid_to'] ? (int) floor(($c['valid_to'] - $now) / 86400) : null;
        $evidence = ['issuer' => $c['issuer'], 'issuer_org' => $c['issuer_org'], 'subject' => $c['subject_cn'], 'valid_to' => $c['valid_to'] ? date('Y-m-d', $c['valid_to']) : null, 'days_left' => $days, 'chain_length' => $probe->chainLength];

        if ($days !== null && $days < 0) {
            $out[] = $this->issue('tls_cert_expired', Severity::Critical, 'TLS certificate expired', 'The certificate expired on :date; browsers show a full-page security error.',
                'Renew the certificate immediately and automate renewals.', $evidence, 1.0, $host, null, ['date' => date('Y-m-d', $c['valid_to'])]);
        } else {
            $out[] = $this->ok('tls_cert_expired', 'TLS certificate not expired', $evidence);
            $warn = (int) config('security_assessment.tls.expiry_warning_days', 21);
            $out[] = ($days !== null && $days <= $warn)
                ? $this->issue('tls_cert_expiring_soon', Severity::Medium, 'TLS certificate expiring soon', 'The certificate expires in :days day(s) (:date).',
                    'Renew the certificate and enable automatic renewal.', $evidence, 1.0, $host, null, ['days' => $days, 'date' => date('Y-m-d', $c['valid_to'])])
                : $this->ok('tls_cert_expiring_soon', 'TLS certificate not close to expiry', $evidence);
        }

        $names = array_unique(array_filter(array_merge($c['san'], [$c['subject_cn'] ? strtolower($c['subject_cn']) : null])));
        $matches = collect($names)->contains(fn ($n) => $n === $host || (str_starts_with($n, '*.') && str_ends_with($host, substr($n, 1)) && substr_count($host, '.') === substr_count($n, '.')));
        $out[] = $matches
            ? $this->ok('tls_cert_hostname_mismatch', 'Certificate covers the domain', ['host' => $host, 'names' => array_slice(array_values($names), 0, 10)])
            : $this->issue('tls_cert_hostname_mismatch', Severity::High, 'Certificate does not cover the domain', 'The certificate is issued for :names, not for :host.',
                'Issue a certificate whose Subject Alternative Names include every hostname of the site (with and without www).',
                ['host' => $host, 'names' => array_slice(array_values($names), 0, 10)], 1.0, $host, null, ['names' => implode(', ', array_slice(array_values($names), 0, 5)), 'host' => $host]);

        if ($c['self_signed']) {
            $out[] = $this->issue('tls_cert_untrusted', Severity::High, 'Self-signed certificate', 'The certificate is self-signed, so browsers do not trust it.',
                'Use a certificate issued by a publicly trusted authority.', $evidence, 1.0, $host);
        } elseif ($probe->verified === false && $matches && ($days === null || $days >= 0)) {
            $out[] = $this->issue('tls_cert_untrusted', Severity::High, 'Certificate chain not trusted', 'The certificate could not be validated against public trust stores (:error).',
                'Install the full certificate chain (intermediate certificates) issued by a trusted authority.', $evidence + ['verify_error' => $probe->verifyError], 0.8, $host, null, ['error' => (string) $probe->verifyError]);
        } else {
            $out[] = $this->ok('tls_cert_untrusted', 'Certificate chain validated', $evidence, $probe->verified ? 1.0 : 0.7);
        }

        return $out;
    }
}
