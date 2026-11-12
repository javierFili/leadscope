<?php

namespace App\Modules\Assessments\Tests;

use App\Modules\Assessments\Application\Services\AssessmentService;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Domain\Models\AssessmentFinding;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Collection;

trait RunsAssessments
{
    protected function company(array $attrs = []): Company
    {
        return Company::factory()->create($attrs + ['website' => 'https://www.trattoria.example', 'website_domain' => 'trattoria.example', 'business_category' => 'restaurant']);
    }

    /** Runs an assessment synchronously (sync queue) and returns it fresh. */
    protected function runAssessment(Company $company, string $type): Assessment
    {
        return app(AssessmentService::class)->request($company, $type)->fresh(['runs', 'findings']);
    }

    /** @return Collection<string, AssessmentFinding> code => finding (first per code) */
    protected function byCode(Assessment $a): Collection
    {
        return $a->findings->sortBy(fn ($f) => $f->status->value === 'detected' ? 0 : 1)->unique('code')->keyBy('code');
    }

    protected function assertDetected(Assessment $a, string $code, ?string $severity = null): void
    {
        $f = $this->byCode($a)->get($code);
        $this->assertNotNull($f, "Finding {$code} missing");
        $this->assertSame('detected', $f->status->value, "Finding {$code} is {$f->status->value}");
        if ($severity) {
            $this->assertSame($severity, $f->severity->value, "Severity of {$code}");
        }
    }

    protected function assertStatus(Assessment $a, string $code, string $status): void
    {
        $f = $this->byCode($a)->get($code);
        $this->assertNotNull($f, "Finding {$code} missing");
        $this->assertSame($status, $f->status->value, "Status of {$code}");
    }
}
