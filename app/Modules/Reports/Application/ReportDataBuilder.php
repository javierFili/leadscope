<?php

namespace App\Modules\Reports\Application;

use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\Assessments\Application\Services\AssessmentReportData;
use App\Modules\CommercialOpportunity\Application\OpportunityReportData;
use App\Modules\Core\Support\Translatable;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Scoring\Domain\Models\ScoreResult;
use App\Modules\WebsiteAnalysis\Application\Services\AnalysisEvidenceBuilder;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteFinding;

/** Builds the self-contained snapshot a report version is rendered from. */
class ReportDataBuilder
{
    public function __construct(
        private readonly AnalysisEvidenceBuilder $evidence,
        private readonly AiAnalysisService $ai,
        private readonly AssessmentReportData $assessments,
        private readonly OpportunityReportData $opportunities,
    ) {}

    /** @return array<string, mixed> */
    public function build(Company $company, string $type, string $language, ?WebsiteAnalysis $analysis): array
    {
        $score = fn (string $t) => ScoreResult::query()->where('company_id', $company->id)->where('type', $t)->with('factors')->latest('id')->first();
        $website = $score('website');
        $opportunity = $score('opportunity');
        $aiPayload = function (AiAnalysisType $t) use ($company) {
            $a = $this->ai->latestResult($company, $t);

            return $a && $a->result ? ['result' => $a->result->result, 'model' => $a->model, 'language' => $a->language, 'created_at' => $a->created_at?->toIso8601String()] : null;
        };

        $sources = ['Google PageSpeed Insights API (Lighthouse lab data and Chrome UX Report field data when available)', 'Direct HTTP check of the public homepage (headers and HTML signals)'];
        if ($company->sources()->where('provider', 'google_places')->exists()) {
            $sources[] = (string) config('google_places.attribution');
        }

        $e = $analysis ? $this->evidence->build($analysis) : null;
        $findings = $analysis ? $analysis->findings()->get()
            ->sortBy(fn ($f) => [WebsiteFinding::SEVERITY_ORDER[$f->severity] ?? 9, $f->source === 'rules' ? 0 : 1])
            ->values()->map(fn ($f) => $f->translated($language) + $f->only(['category', 'severity', 'source', 'confidence', 'source_metric']))->all() : [];

        $ai = [
            'executive_summary' => $aiPayload(AiAnalysisType::ExecutiveSummary),
            'opportunities' => $aiPayload(AiAnalysisType::BusinessOpportunities),
            'commercial_report' => $type === 'business_opportunity' ? $aiPayload(AiAnalysisType::CommercialReport) : null,
        ];
        if ($ai['executive_summary'] || $ai['opportunities'] || $ai['commercial_report']) {
            $sources[] = 'AI interpretation: '.collect($ai)->filter()->pluck('model')->unique()->implode(', ').' (Anthropic Claude), validated against the evidence';
        }

        $consolidated = null;
        if ($type === 'consolidated') {
            $consolidated = [
                'security' => $this->assessments->section($company->id, 'security', $language),
                'technical' => $this->assessments->section($company->id, 'technical', $language),
                'opportunity' => $this->opportunities->section($company, $language),
                'commercial_ai' => $aiPayload(AiAnalysisType::CommercialOpportunity),
            ];
            if ($consolidated['security'] || $consolidated['technical']) {
                $sources[] = 'Passive external checks of the public website (HTTP headers, TLS handshake, public DNS records, public HTML). Not a penetration test.';
            }
            if ($consolidated['commercial_ai']) {
                $sources[] = 'AI commercial summary: '.$consolidated['commercial_ai']['model'].' (Anthropic Claude), generated only from the structured analysis and validated against it';
            }
            if (! $e) {
                $sources = array_values(array_filter($sources, fn ($s) => ! str_starts_with($s, 'Google PageSpeed') && ! str_starts_with($s, 'Direct HTTP check')));
            }
        }

        return [
            'consolidated' => $consolidated,
            'meta' => [
                'type' => $type, 'language' => $language, 'generated_at' => now()->toIso8601String(),
                'sender_company' => settings('email.sender_company') ?: config('app.name'),
            ],
            'company' => [
                'name' => $company->name, 'category' => __(config("discovery.categories.{$company->business_category}") ?? (string) $company->business_category, [], $language),
                'address' => $company->formatted_address, 'city' => $company->city, 'website' => $company->website,
                'rating' => $company->rating, 'ratings_count' => $company->ratings_count,
            ],
            'scores' => [
                'website' => $website ? ['score' => $website->score, 'coverage' => $website->coverage, 'factors' => $website->factors->map(fn ($f) => ['label' => __($f->label, [], $language)] + $f->only(['value', 'weight', 'available']))->all()] : null,
                'opportunity' => $opportunity ? ['score' => $opportunity->score, 'coverage' => $opportunity->coverage, 'reasons' => Translatable::render($opportunity->reasons ?? [], $language), 'factors' => $opportunity->factors->map(fn ($f) => ['label' => __($f->label, [], $language)] + $f->only(['value', 'weight', 'available']))->all()] : null,
            ],
            'analysis' => $e ? [
                'uuid' => $e['analysis']['uuid'], 'url' => $e['analysis']['final_url'] ?? $e['analysis']['requested_url'], 'analyzed_at' => $e['analysis']['analyzed_at'],
                'strategies' => collect($e['strategies'])->map(fn ($s) => ['status' => $s['status'], 'scores' => $s['scores'], 'lab' => $s['lab'], 'field' => $s['field'], 'lighthouse_version' => $s['lighthouse_version']])->all(),
                'signals' => array_intersect_key($e['signals'], array_flip(['https', 'hsts', 'tel_links', 'mailto_links', 'forms', 'viewport_meta', 'booking_link'])),
            ] : null,
            'findings' => $findings,
            'ai' => $ai,
            'sources' => $sources,
        ];
    }
}
