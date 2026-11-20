<?php

namespace App\Modules\AIAnalysis\Application\Services;

use App\Modules\AIAnalysis\Domain\Contracts\EvidenceContributor;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Services\AnalysisEvidenceBuilder;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;

/** Collects verifiable data from the company file and the technical analysis. */
class EvidencePackageBuilder
{
    public function __construct(private readonly AnalysisEvidenceBuilder $analysisEvidence) {}

    public function build(Company $company, ?WebsiteAnalysis $analysis): EvidencePackage
    {
        $refs = [];
        $unavailable = [];
        $facts = ['company' => array_filter([
            'name' => $company->name,
            'category' => $company->business_category,
            'city' => $company->city,
            'area' => $company->area,
            'country' => $company->country,
            'website' => $company->website,
            'has_phone' => $company->phone_normalized !== null,
            'has_email_on_file' => $company->email !== null,
            'rating' => $company->rating,
            'ratings_count' => $company->ratings_count,
            'website_score' => $company->website_score,
            'website_score_note' => 'Deterministic platform score 0-100, higher is better',
        ], fn ($v) => $v !== null)];

        if ($company->rating === null) {
            $unavailable[] = 'Customer rating';
        }
        if (! $company->website) {
            $unavailable[] = 'Website (the company has no website on record)';
        }

        $untrusted = [];
        if ($analysis) {
            $e = $this->analysisEvidence->build($analysis);
            $strategies = [];
            foreach ($e['strategies'] as $strategy => $data) {
                if (($data['status'] ?? null) !== 'completed') {
                    $unavailable[] = ucfirst($strategy).' PageSpeed results (execution failed)';

                    continue;
                }
                foreach ($data['scores'] as $k => $v) {
                    if ($v !== null) {
                        $refs[] = "{$strategy}.scores.{$k}";
                    }
                }
                foreach (['lab', 'field'] as $source) {
                    foreach ($data[$source] as $k => $_) {
                        $refs[] = "{$strategy}.{$source}.{$k}";
                    }
                }
                foreach ($data['audits'] as $k => $_) {
                    $refs[] = "{$strategy}.audits.{$k}";
                }
                if (! $data['field']) {
                    $unavailable[] = ucfirst($strategy).' field data (real-user Core Web Vitals): not enough CrUX traffic';
                }
                $strategies[$strategy] = [
                    'scores' => $data['scores'],
                    'lab_metrics' => $data['lab'],
                    'field_metrics' => $data['field'],
                    'key_audits_passed' => $data['audits'],
                    'failed_audits' => array_map(fn ($a) => ['category' => $a['category'], 'title' => $a['title'], 'value' => $a['display_value']], $data['failed_audits']),
                ];
            }
            $signals = $e['signals'];
            foreach (['https', 'hsts', 'http_redirects_to_https', 'content_security_policy', 'frame_protection', 'x_content_type_options', 'tel_links', 'mailto_links', 'whatsapp_link', 'forms', 'contact_page_link', 'booking_link', 'viewport_meta'] as $s) {
                if (array_key_exists($s, $signals)) {
                    $refs[] = "signals.{$s}";
                }
            }
            if (isset($signals['title'])) {
                $untrusted['homepage_title'] = (string) $signals['title'];
            }
            if (isset($signals['meta_description'])) {
                $untrusted['homepage_meta_description'] = (string) $signals['meta_description'];
            }
            unset($signals['title'], $signals['meta_description']);

            $findings = $analysis->findings()->where('source', 'rules')->get();
            foreach ($findings as $f) {
                $refs[] = "finding.{$f->code}";
            }
            $facts['website_analysis'] = [
                'analyzed_at' => $e['analysis']['analyzed_at'],
                'url' => $e['analysis']['final_url'] ?? $e['analysis']['requested_url'],
                'strategies' => $strategies,
                'homepage_signals' => $signals,
                'technical_findings' => $findings->map(fn ($f) => [
                    'ref' => "finding.{$f->code}", 'title' => $f->translated('en')['title'], 'category' => $f->category, 'severity' => $f->severity,
                    'evidence' => $f->translated('en')['evidence'], 'source_metric' => $f->source_metric,
                ])->values()->all(),
            ];
        } else {
            $unavailable[] = 'Website technical analysis (not executed)';
        }

        // Verified data contributed by other modules (security/technical assessments, opportunities...).
        $inputReference = ['company_id' => $company->id, 'website_analysis_id' => $analysis?->id, 'company_updated_at' => $company->updated_at?->toIso8601String()];
        foreach (app()->tagged('ai.evidence_contributors') as $contributor) {
            if (! $contributor instanceof EvidenceContributor || ! ($c = $contributor->contribute($company))) {
                continue;
            }
            $facts[$c->key] = $c->facts;
            array_push($refs, ...$c->referenceIds);
            array_push($unavailable, ...$c->unavailable);
            $inputReference += $c->inputReference;
        }

        return new EvidencePackage(
            facts: $facts,
            untrustedText: $untrusted,
            referenceIds: array_values(array_unique($refs)),
            unavailable: array_values(array_unique($unavailable)),
            inputReference: $inputReference,
        );
    }
}
