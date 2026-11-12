<?php

namespace App\Modules\Scoring\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoringApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_weights_are_configurable_by_admin_only_and_must_sum_100(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/scoring/profiles')->assertForbidden();

        $this->actingAsRole(Role::Administrator);
        $this->getJson('/api/v1/scoring/profiles')->assertOk()->assertJsonPath('data.website.rules.0.factor', 'performance')->assertJsonPath('data.website.rules.0.weight', 25);

        $weights = ['performance' => 30, 'seo' => 20, 'mobile' => 20, 'security' => 10, 'contactability' => 10, 'best_practices_ux' => 10];
        $this->putJson('/api/v1/scoring/profiles/website', ['weights' => $weights])->assertOk()->assertJsonPath('data.version', 2);
        $this->putJson('/api/v1/scoring/profiles/website', ['weights' => ['performance' => 90] + $weights])->assertUnprocessable()->assertJsonPath('code', 'invalid_weights');
        $this->putJson('/api/v1/scoring/profiles/website', ['weights' => ['magic' => 100]])->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['action' => 'scoring.weights_updated']);
    }

    public function test_opportunity_recalculation_without_analysis(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->withoutWebsite()->create(['business_category' => 'restaurant']);

        $this->postJson("/api/v1/companies/{$company->uuid}/scores/recalculate")->assertOk()->assertJsonPath('data.factors.3.factor', 'website_presence');
        $this->assertNotNull($company->fresh()->opportunity_score);
        $this->getJson("/api/v1/companies/{$company->uuid}/scores")->assertOk()->assertJsonPath('data.website', null);
    }
}
