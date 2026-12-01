<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CompanyIntelligence\Domain\Contracts\CompanyFactReader;
use App\Modules\CompanyIntelligence\Domain\DTOs\FactView;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Discovery\Application\Services\SectorDirectory;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Scoring\Application\ScoreProfileRepository;
use App\Modules\Scoring\Domain\Models\ScoreResult;
use Illuminate\Support\Facades\DB;

/**
 * Computes, versions and stores the Lead Score (score_results type "lead"). Recalculated on events (facts changed,
 * opportunity analysis finished, contacts changed); an unchanged input (same hash and profile version) is not stored again.
 */
class LeadScoreService
{
    private const FREE_MAIL = '/@(gmail|googlemail|hotmail|outlook|live|yahoo|ymail|icloud|me|aol|gmx|protonmail|proton)\./i';

    public function __construct(
        private readonly LeadScoreCalculator $calculator,
        private readonly CompanyFactReader $facts,
        private readonly SectorDirectory $sectors,
        private readonly OpportunityAnalysisService $opportunities,
        private readonly ScoreProfileRepository $profiles,
        private readonly CompanyService $companies,
        private readonly ActivityLogger $activity,
    ) {}

    public function recalculate(Company $company, bool $force = false): ScoreResult
    {
        $profile = $this->profiles->get('lead');
        $input = $this->input($company);
        $hash = hash('sha256', json_encode([$input, $profile->version, config('scoring.lead.model_version')]));
        $latest = ScoreResult::query()->where('company_id', $company->id)->where('type', 'lead')->where('is_latest', true)->first();
        if (! $force && $latest && $latest->input_hash === $hash) {
            return $latest;
        }

        ['breakdown' => $b, 'details' => $details] = $this->calculator->calculate($input, $profile->weights());
        $category = $this->calculator->category($b->score, $b->coverage, $input['opportunity']['score'] ?? null, $input['size'], (bool) ($input['channels']['email_verified'] || $input['channels']['decision_maker']));
        $confidences = array_filter(array_map(fn ($d) => $d['confidence'], $details), fn ($c) => $c !== null);
        $missing = array_values(array_filter(array_map(fn ($k, $d) => $d['missing_reason'] ? ['factor' => $k, 'reason' => $d['missing_reason']] : null, array_keys($details), $details)));

        return DB::transaction(function () use ($company, $profile, $hash, $b, $details, $category, $confidences, $missing) {
            ScoreResult::query()->where('company_id', $company->id)->where('type', 'lead')->where('is_latest', true)->update(['is_latest' => false]);
            $result = ScoreResult::create([
                'company_id' => $company->id, 'score_profile_id' => $profile->id, 'profile_version' => $profile->version, 'type' => 'lead',
                'score' => $b->score, 'coverage' => $b->coverage, 'reasons' => ['category' => $category], 'calculated_at' => now(),
                'model_version' => config('scoring.lead.model_version'), 'input_hash' => $hash, 'is_latest' => true, 'missing' => $missing ?: null,
                'confidence' => $confidences ? round(array_sum($confidences) / count($confidences), 2) : null,
            ]);
            $result->factors()->createMany(array_map(fn ($f) => $f + [
                'evidence' => $details[$f['factor']]['evidence'] ?: null, 'confidence' => $details[$f['factor']]['confidence'], 'missing_reason' => $details[$f['factor']]['missing_reason'],
            ], $b->factors));
            $this->companies->recordIntelligence($company, ['lead_score' => $b->score, 'lead_category' => $category]);
            $this->activity->log('Scoring', 'score.lead', 'Lead score calculated: :score/100 (coverage :coverage%)', 'score_result', $result->id, $company->id, userId: null,
                replace: ['score' => $b->score ?? 'n/a', 'coverage' => $b->coverage]);

            return $result;
        });
    }

    /** Everything the score depends on (also hashed). Facts proposed by AI are excluded: AI cannot change the Lead Score. */
    public function input(Company $company): array
    {
        $company->loadMissing(['contacts', 'sources']);
        $facts = array_values(array_filter($this->facts->current($company->id), fn (FactView $f) => ! $f->isAi() && $f->factType !== 'unknown'));

        $sectorFact = collect($facts)->where('key', 'sector')->sortByDesc(fn (FactView $f) => [$f->sourceType === 'manual' ? 1 : 0, $f->confidence])->first();
        $sectorModel = $sectorFact ? $this->sectors->find($sectorFact->value['code'] ?? null) : null;
        $opportunity = $this->opportunities->latest($company);
        $timing = collect($facts)->filter(fn (FactView $f) => in_array($f->key, ['hiring_signal', 'expansion_signal', 'process_signal'], true) && $f->observedAt->gte(now()->subDays(180)))
            ->map(fn (FactView $f) => ['key' => $f->key, 'subject' => $f->subject, 'observed_at' => $f->observedAt->toDateString()])->values()->all();
        $newLocations = $company->locations()->where('created_at', '>=', now()->subDays(180))->where('created_at', '>', $company->created_at->copy()->addDay())->count();
        if ($newLocations > 0) {
            $timing[] = ['key' => 'new_location', 'subject' => (string) $newLocations, 'observed_at' => now()->toDateString()];
        }
        $emails = $company->contacts->where('type', ContactType::Email);
        $corporate = $emails->filter(fn ($c) => ! preg_match(self::FREE_MAIL, $c->normalized_value));
        $completeness = collect([$company->name, $company->website, $company->phone, $company->formatted_address, $company->city, $company->sector_code, $company->email, $company->tax_id])
            ->filter(fn ($v) => $v !== null && $v !== '')->count() / 8;
        $updated = $company->last_enriched_at ?? $company->created_at;

        return [
            'size' => LeadScoreCalculator::size($facts),
            'sector' => $sectorModel ? ['code' => $sectorModel->parent?->code ?? $sectorModel->code, 'icp_fit' => $sectorModel->icp_fit, 'source' => $sectorFact->sourceType, 'confidence' => $sectorFact->confidence] : null,
            'country' => $company->country,
            'opportunity' => $opportunity ? ['score' => $opportunity->score, 'signals' => (int) $opportunity->signals_count, 'uuid' => $opportunity->uuid] : null,
            'timing' => $timing,
            'timing_sources' => false, // no news/job-board source is connected yet (phase 5)
            'channels' => [
                'decision_maker' => $company->people()->whereNotNull('role_code')->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('contact_restriction')->orWhere('contact_restriction', 'none'))->exists(),
                'email_verified' => $corporate->filter(fn ($c) => $c->verified_at !== null)->isNotEmpty(),
                'email' => $corporate->isNotEmpty(),
                'phone' => $company->phone_normalized !== null || $company->contacts->where('type', ContactType::Phone)->isNotEmpty(),
                'contact_form' => $company->contacts->where('type', ContactType::ContactForm)->isNotEmpty(),
            ],
            'quality' => [
                'completeness' => round($completeness, 2),
                'days_since_update' => $updated ? (int) $updated->diffInDays(now()) : null,
                'sources' => $company->sources->pluck('provider')->merge(collect($facts)->pluck('sourceType'))->filter(fn ($s) => $s !== 'ai')->unique()->count(),
            ],
        ];
    }
}
