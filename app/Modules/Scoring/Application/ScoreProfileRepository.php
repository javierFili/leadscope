<?php

namespace App\Modules\Scoring\Application;

use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Scoring\Domain\Models\ScoreProfile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ScoreProfileRepository
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Score types with an editable profile. `website` and `opportunity` are built in;
     * other modules register theirs in config/scoring.php → `profiles` (weights + labels).
     *
     * @return list<string>
     */
    public static function types(): array
    {
        return array_values(array_unique(array_merge(['website', 'opportunity'], array_keys((array) config('scoring.profiles', [])))));
    }

    /** @return array<string, int> default weights of a profile type */
    public static function defaultWeights(string $type): array
    {
        return (array) (config("scoring.profiles.{$type}.weights") ?? config("scoring.{$type}", []));
    }

    /** Profile for a registered type, created from config/scoring.php when missing. */
    public function get(string $type): ScoreProfile
    {
        if (! in_array($type, self::types(), true)) {
            throw new BusinessRuleException('Unknown score profile.');
        }
        $profile = ScoreProfile::with('rules')->where('type', $type)->first();
        if ($profile) {
            return $profile;
        }

        return DB::transaction(function () use ($type) {
            $profile = ScoreProfile::firstOrCreate(['type' => $type], ['name' => (string) config("scoring.profiles.{$type}.name", ucfirst($type).' score (default)'), 'version' => 1]);
            $labels = match ($type) {
                'website' => WebsiteScoreCalculator::LABELS,
                'opportunity' => OpportunityScoreCalculator::LABELS,
                default => (array) config("scoring.profiles.{$type}.labels", []),
            };
            foreach (self::defaultWeights($type) as $factor => $weight) {
                $profile->rules()->firstOrCreate(['factor' => $factor], ['label' => $labels[$factor] ?? $factor, 'weight' => $weight]);
            }

            return $profile->load('rules');
        });
    }

    /** @param array<string, int> $weights */
    public function updateWeights(string $type, array $weights): ScoreProfile
    {
        $profile = $this->get($type);
        if (array_diff(array_keys($weights), $profile->rules->pluck('factor')->all())) {
            throw new BusinessRuleException('Unknown scoring factor.');
        }
        if (array_sum($weights) !== 100) {
            throw new BusinessRuleException('Weights must add up to 100 (currently :sum).', 'invalid_weights', [], ['sum' => array_sum($weights)]);
        }
        $old = $profile->weights();

        DB::transaction(function () use ($profile, $weights) {
            foreach ($weights as $factor => $weight) {
                $profile->rules()->where('factor', $factor)->update(['weight' => $weight]);
            }
            $profile->update(['version' => $profile->version + 1, 'updated_by' => Auth::id()]);
        });
        $this->audit->record('scoring.weights_updated', 'score_profile', $profile->id, $old, $weights);

        return $profile->fresh('rules');
    }
}
