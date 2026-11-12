<?php

namespace App\Modules\SecurityAssessment\Infrastructure;

use App\Modules\SecurityAssessment\Domain\Contracts\TlsInspector;
use App\Modules\SecurityAssessment\Domain\DTOs\TlsProbe;
use App\Modules\WebsiteAnalysis\Domain\DTOs\ValidatedUrl;

/**
 * TLS handshake with PHP streams, pinned to the validated public IP (SNI = host),
 * so DNS rebinding cannot redirect the connection to an internal address.
 * Only the handshake is performed: no HTTP data is sent.
 */
class StreamTlsInspector implements TlsInspector
{
    public function __construct(private readonly int $timeout = 8) {}

    public function inspect(ValidatedUrl $target): TlsProbe
    {
        $ip = $target->ips[0] ?? null;
        if (! $ip) {
            return TlsProbe::failed('no validated address');
        }

        [$stream, $error] = $this->connect($ip, $target->host, true);
        $verified = $stream !== null;
        $verifyError = null;
        if (! $stream) {
            // Retry without verification only to read the certificate and explain the failure.
            $verifyError = $error;
            [$stream, $error] = $this->connect($ip, $target->host, false);
            if (! $stream) {
                return TlsProbe::failed($error ?? $verifyError ?? 'TLS handshake failed');
            }
        }

        $params = stream_context_get_params($stream)['options']['ssl'] ?? [];
        $meta = stream_get_meta_data($stream)['crypto'] ?? [];
        $cert = isset($params['peer_certificate']) ? openssl_x509_parse($params['peer_certificate']) : false;
        fclose($stream);

        return new TlsProbe(
            connected: true,
            verified: $verified,
            verifyError: $verifyError ? mb_substr($verifyError, 0, 300) : null,
            protocol: $meta['protocol'] ?? null,
            cipher: $meta['cipher_name'] ?? null,
            cipherBits: isset($meta['cipher_bits']) ? (int) $meta['cipher_bits'] : null,
            certificate: $cert ? $this->certificate($cert) : null,
            chainLength: count($params['peer_certificate_chain'] ?? []),
        );
    }

    public function acceptsProtocol(ValidatedUrl $target, string $protocol): ?bool
    {
        $method = match ($protocol) {
            'tlsv1.0' => STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT,
            'tlsv1.1' => STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT,
            default => null,
        };
        $ip = $target->ips[0] ?? null;
        if ($method === null || ! $ip) {
            return null;
        }
        [$stream] = $this->connect($ip, $target->host, false, $method, 'DEFAULT@SECLEVEL=0');
        if (! $stream) {
            return false;
        }
        // Positive evidence only: the negotiated protocol must really be the legacy one.
        $negotiated = strtolower((string) (stream_get_meta_data($stream)['crypto']['protocol'] ?? ''));
        fclose($stream);
        $expected = ['tlsv1.0' => ['tlsv1', 'tlsv1.0'], 'tlsv1.1' => ['tlsv1.1']][$protocol];

        return $negotiated === '' ? null : in_array($negotiated, $expected, true);
    }

    /** @return array{0: resource|null, 1: ?string} */
    private function connect(string $ip, string $host, bool $verify, ?int $method = null, ?string $ciphers = null): array
    {
        $ssl = [
            'peer_name' => $host, 'SNI_enabled' => true, 'verify_peer' => $verify, 'verify_peer_name' => $verify,
            'allow_self_signed' => false, 'capture_peer_cert' => true, 'capture_peer_cert_chain' => true,
        ];
        if ($method !== null) {
            $ssl['crypto_method'] = $method;
        }
        if ($ciphers !== null) {
            $ssl['ciphers'] = $ciphers;
        }
        $address = 'ssl://'.(str_contains($ip, ':') ? "[{$ip}]" : $ip).':443';
        $warning = null;
        set_error_handler(function ($no, $msg) use (&$warning) {
            $warning = $msg;

            return true;
        });
        try {
            $stream = stream_socket_client($address, $code, $message, $this->timeout, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => $ssl]));
        } finally {
            restore_error_handler();
        }

        return $stream ? [$stream, null] : [null, trim(($warning ? preg_replace('/^stream_socket_client\(\):\s*/', '', $warning) : '').' '.($message ?? '')) ?: 'TLS handshake failed'];
    }

    private function certificate(array $c): array
    {
        $san = [];
        foreach (explode(',', (string) ($c['extensions']['subjectAltName'] ?? '')) as $entry) {
            $entry = trim($entry);
            if (str_starts_with($entry, 'DNS:')) {
                $san[] = strtolower(substr($entry, 4));
            }
        }
        $subject = $c['subject']['CN'] ?? null;
        $issuer = $c['issuer']['CN'] ?? null;

        return [
            'subject_cn' => is_array($subject) ? ($subject[0] ?? null) : $subject,
            'san' => array_slice($san, 0, 50),
            'issuer' => is_array($issuer) ? ($issuer[0] ?? null) : $issuer,
            'issuer_org' => is_array($c['issuer']['O'] ?? null) ? ($c['issuer']['O'][0] ?? null) : ($c['issuer']['O'] ?? null),
            'valid_from' => $c['validFrom_time_t'] ?? null,
            'valid_to' => $c['validTo_time_t'] ?? null,
            'self_signed' => ($c['subject'] ?? null) == ($c['issuer'] ?? null),
            'signature' => $c['signatureTypeSN'] ?? null,
        ];
    }
}
