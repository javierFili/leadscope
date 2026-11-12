<?php

namespace App\Modules\SecurityAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\DTOs\FindingData;
use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\SecurityAssessment\Domain\Contracts\DnsLookup;
use App\Modules\SecurityAssessment\Domain\Contracts\DnssecValidator;
use App\Modules\SecurityAssessment\Domain\DTOs\DnsAnswer;

/**
 * Public DNS and e-mail authentication of the domain: A/AAAA, MX, SPF, DMARC,
 * DNSSEC, CAA and DKIM (well-known selectors only).
 *  - "record not found" ≠ "query failed" ≠ "inconclusive";
 *  - DKIM is NEVER reported as missing (selectors are not discoverable);
 *  - a permissive SPF is a configuration weakness, not evidence of compromise.
 */
class DnsSecurityAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'dns_email';

    protected const CATEGORY = 'dns_email';

    protected const VERSION = '1.0';

    public function __construct(private readonly DnsLookup $dns, private readonly DnssecValidator $dnssec) {}

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $domain = $context->domain();
        $f = [];
        $data = ['domain' => $domain];

        $a = $this->dns->query($domain, 'A');
        $aaaa = $this->dns->query($domain, 'AAAA');
        $mx = $this->dns->query($domain, 'MX');
        $txt = $this->dns->query($domain, 'TXT');
        $dmarc = $this->dns->query("_dmarc.{$domain}", 'TXT');
        $data['a'] = $this->summary($a, 'ip');
        $data['aaaa'] = $this->summary($aaaa, 'ipv6');
        $data['mx'] = $this->summary($mx, 'target');
        if ($a->failed() && $mx->failed() && $txt->failed()) {
            return AnalyzerResult::error(__('DNS queries for :domain failed.', ['domain' => $domain]), [], $data);
        }
        // A "null MX" (RFC 7505: single MX with target ".") explicitly declares that the domain accepts no mail.
        $nullMx = $mx->status === DnsAnswer::FOUND && collect($mx->records)->every(fn ($r) => in_array(trim((string) ($r['target'] ?? '')), ['', '.'], true));
        $receivesMail = $mx->status === DnsAnswer::FOUND && ! $nullMx;
        $data['receives_mail'] = $mx->failed() ? null : $receivesMail;
        $data['null_mx'] = $nullMx;

        // --- SPF ------------------------------------------------------------------------
        if ($txt->failed()) {
            $f[] = $this->unavailable('dns_spf_missing', 'SPF record', 'The TXT query failed; SPF could not be evaluated.');
        } else {
            $spf = array_values(array_filter($txt->txt(), fn ($t) => preg_match('/^v=spf1(\s|$)/i', trim($t))));
            $data['spf'] = $spf;
            if (! $spf) {
                $f[] = $this->issue('dns_spf_missing', $receivesMail ? Severity::Medium : Severity::Low, 'No SPF record',
                    $receivesMail ? 'The domain receives e-mail but publishes no SPF record, making it easier to spoof its addresses.' : 'The domain publishes no SPF record. Even domains that send no e-mail should publish "v=spf1 -all" to prevent spoofing.',
                    'Publish an SPF record listing the authorized senders and ending in "~all" or "-all".', ['spf' => null, 'mx' => $data['mx']['values']], 1.0, $domain, 'https://www.rfc-editor.org/rfc/rfc7208');
            } elseif (count($spf) > 1) {
                $f[] = $this->issue('dns_spf_multiple', Severity::Medium, 'Multiple SPF records', 'The domain publishes :count SPF records; SPF evaluation then returns a permanent error.',
                    'Merge them into a single SPF record.', ['spf' => $spf], 1.0, $domain, 'https://www.rfc-editor.org/rfc/rfc7208#section-3.2', ['count' => count($spf)]);
            } else {
                $f[] = $this->ok('dns_spf_missing', 'SPF record published', ['spf' => $spf[0]]);
                $all = preg_match('/([+?~-]?)all\b/i', $spf[0], $m) ? ($m[1] ?: '+') : null;
                if ($all === null && preg_match('/\bredirect=/i', $spf[0])) {
                    $f[] = $this->ok('dns_spf_permissive', 'SPF delegated with redirect=', ['spf' => $spf[0]], 0.6);
                } elseif ($all === '+') {
                    $f[] = $this->issue('dns_spf_permissive', Severity::Medium, 'SPF allows any sender', 'The SPF record ends in "+all", authorizing every server to send mail for the domain. This is a configuration weakness, not evidence of compromise.',
                        'Replace "+all" with "~all" or "-all".', ['spf' => $spf[0]], 1.0, $domain);
                } elseif ($all === '?' || $all === null) {
                    $f[] = $this->issue('dns_spf_permissive', Severity::Low, 'SPF policy is neutral', 'The SPF record does not ask receivers to reject or flag unauthorized senders ("?all" or no "all" mechanism).',
                        'End the SPF record with "~all" or "-all".', ['spf' => $spf[0]], 1.0, $domain);
                } else {
                    $f[] = $this->ok('dns_spf_permissive', 'SPF policy restricts senders', ['spf' => $spf[0]]);
                }
            }
        }

        // --- DMARC -------------------------------------------------------------------------
        if ($dmarc->failed()) {
            $f[] = $this->unavailable('dns_dmarc_missing', 'DMARC record', 'The DMARC query failed; DMARC could not be evaluated.');
        } else {
            $record = collect($dmarc->txt())->first(fn ($t) => preg_match('/^v=DMARC1/i', trim($t)));
            $data['dmarc'] = $record;
            if (! $record) {
                $f[] = $this->issue('dns_dmarc_missing', $receivesMail ? Severity::Medium : Severity::Low, 'No DMARC policy',
                    'No DMARC record is published at _dmarc.:domain, so receivers get no instruction for messages that fail SPF/DKIM and the owner gets no reports.',
                    'Publish a DMARC record (start with p=none and reporting, then move to quarantine/reject).', ['dmarc' => null], 1.0, $domain, 'https://www.rfc-editor.org/rfc/rfc7489', ['domain' => $domain]);
            } else {
                $f[] = $this->ok('dns_dmarc_missing', 'DMARC record published', ['dmarc' => $record]);
                preg_match('/(?:^|;)\s*p\s*=\s*(\w+)/i', $record, $p);
                $policy = strtolower($p[1] ?? '');
                $data['dmarc_policy'] = $policy ?: null;
                $f[] = in_array($policy, ['quarantine', 'reject'], true)
                    ? $this->ok('dns_dmarc_policy_none', 'DMARC policy enforced', ['policy' => $policy])
                    : $this->issue('dns_dmarc_policy_none', Severity::Low, 'DMARC policy not enforced', 'The DMARC policy is ":policy": spoofed messages are only monitored, not quarantined or rejected.',
                        'After reviewing the DMARC reports, move the policy to p=quarantine and then p=reject.', ['dmarc' => $record, 'policy' => $policy ?: null], 1.0, $domain, null, ['policy' => $policy ?: 'missing']);
            }
        }

        // --- DKIM (well-known selectors only: absence is inconclusive) -----------------------
        $selectors = (array) config('security_assessment.dns.dkim_selectors', []);
        $found = [];
        $failed = 0;
        foreach ($selectors as $sel) {
            $r = $this->dns->query("{$sel}._domainkey.{$domain}", 'TXT');
            $failed += $r->failed() ? 1 : 0;
            if (collect($r->txt())->contains(fn ($t) => stripos($t, 'p=') !== false)) {
                $found[] = $sel;
            }
        }
        $data['dkim_selectors_found'] = $found;
        $f[] = $found
            ? $this->ok('dns_dkim', 'DKIM key found', ['selectors' => $found])
            : $this->unavailable('dns_dkim', 'DKIM', 'No DKIM key was found for the common selectors checked (:selectors). DKIM may still be configured with another selector: this is inconclusive.', ['selectors_checked' => $selectors, 'failed_queries' => $failed], ['selectors' => implode(', ', $selectors)]);

        // --- CAA --------------------------------------------------------------------------------
        $caa = $this->dns->query($domain, 'CAA');
        if ($caa->failed()) {
            $f[] = $this->unavailable('dns_caa_missing', 'CAA record', 'The CAA query failed.');
        } elseif ($caa->status === DnsAnswer::NOT_FOUND) {
            $f[] = $this->issue('dns_caa_missing', Severity::Info, 'No CAA record', 'No CAA record restricts which certificate authorities may issue certificates for the domain.',
                'Publish CAA records for the certificate authorities you use.', ['caa' => null], 1.0, $domain, 'https://www.rfc-editor.org/rfc/rfc8659');
        } else {
            $data['caa'] = array_map(fn ($r) => "{$r['tag']} {$r['value']}", $caa->records);
            $f[] = $this->ok('dns_caa_missing', 'CAA record published', ['caa' => $data['caa']]);
        }

        // --- DNSSEC (needs a validating resolver: optional provider) -----------------------------
        if (! $this->dnssec->isConfigured()) {
            $f[] = new FindingData('dns_dnssec', self::CATEGORY, CheckStatus::NotConfigured, Severity::Info, 'DNSSEC', 'DNSSEC cannot be checked without a validating DNS-over-HTTPS resolver (DNS_OVER_HTTPS_ENABLED).', '', [], 0.0);
        } else {
            $st = $this->dnssec->check($domain);
            $data['dnssec'] = ['signed' => $st->signed, 'validated' => $st->validated];
            $f[] = match (true) {
                $st->signed === null => $this->unavailable('dns_dnssec', 'DNSSEC', 'The DNSSEC status could not be determined: :error', [], ['error' => (string) $st->error]),
                $st->signed === false => $this->issue('dns_dnssec', Severity::Low, 'DNSSEC not enabled', 'No DS record is published for the domain, so DNS answers are not signed.',
                    'Enable DNSSEC at the DNS provider and publish the DS record at the registrar.', ['ds' => false], 1.0, $domain),
                default => $this->ok('dns_dnssec', 'DNSSEC enabled', ['ds' => true, 'validated' => $st->validated]),
            };
        }

        return AnalyzerResult::completed($f, $data);
    }

    /** @return array{status: string, values: list<string>} */
    private function summary(DnsAnswer $a, string $field): array
    {
        return ['status' => $a->status, 'values' => array_slice(array_values(array_filter(array_map(fn ($r) => $r[$field] ?? null, $a->records))), 0, 10)];
    }
}
