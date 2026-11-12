<?php

namespace App\Modules\Assessments\Database\Factories;

use App\Modules\Assessments\Domain\Enums\AssessmentStatus;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Test-only factory. */
class AssessmentFactory extends Factory
{
    protected $model = Assessment::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'type' => 'security',
            'status' => AssessmentStatus::Completed,
            'target_url' => 'https://www.example.org',
            'target_host' => 'www.example.org',
            'engine_version' => Assessment::ENGINE_VERSION,
            'score' => 70,
            'coverage' => 100,
            'confidence' => 0.9,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'expires_at' => now()->addDays(30),
        ];
    }
}
