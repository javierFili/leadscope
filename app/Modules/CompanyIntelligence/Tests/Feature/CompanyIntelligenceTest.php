<?php

namespace App\Modules\CompanyIntelligence\Tests\Feature;

use App\Modules\CommercialOpportunity\Application\LeadScoreService;
use App\Modules\CommercialOpportunity\Application\OpportunityAnalysisService;
use App\Modules\CompanyIntelligence\Application\Contributors\PlacesContributor;
use App\Modules\CompanyIntelligence\Application\FactRecorder;
use App\Modules\CompanyIntelligence\Domain\Enums\FactType;
use App\Modules\CompanyIntelligence\Domain\Models\CompanyFact;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Discovery\Application\Services\SectorDirectory;
use App\Modules\Discovery\Database\Seeders\SectorSeeder;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\DTOs\CompanyData;
use App\Modules\Leads\Domain\DTOs\SourceData;
use App\Modules\Leads\Domain\DTOs\UpsertResult;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Scoring\Application\ScoreProfileRepository;
use App\Modules\Scoring\Domain\Models\ScoreResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SectorSeeder::class);
    }

    private function facts(): FactRecorder
    {
        return app(FactRecorder::class);
    }

    public function test_fact_rules_history_and_denormalization(): void
    {
        $company = Company::factory()->create(['country' => 'BO']);

        // AI can only propose inferences; a fact needs a verifiable source.
        $this->assertThrows(fn () => $this->facts()->record($company->id, 'size_band', ['band' => 'large'], FactType::Fact, 0.9, 'ai', 'test'), BusinessRuleException::class);
        $this->assertThrows(fn () => $this->facts()->record($company->id, 'size_band', ['band' => 'large'], FactType::Fact, 0.9, 'news', 'test'), BusinessRuleException::class);
        $this->assertThrows(fn () => $this->facts()->record($company->id, 'favourite_colour', ['value' => 'red'], FactType::Fact, 1, 'manual', 'test'), BusinessRuleException::class);

        $this->facts()->record($company->id, 'sector', ['code' => 'distribution'], FactType::Inference, 0.7, 'places', 'test');
        $this->facts()->record($company->id, 'size_band', ['band' => 'medium'], FactType::Inference, 0.6, 'places', 'test');
        $this->facts()->record($company->id, 'size_band', ['band' => 'large'], FactType::Fact, 0.8, 'provider', 'test');
        $this->facts()->record($company->id, 'size_band', ['band' => 'corporate'], FactType::Inference, 0.4, 'ai', 'test');
        $company->refresh();
        $this->assertSame('distribution', $company->sector_code);
        // Contradictory sources: the LOWEST band with reduced confidence; AI proposals never drive the columns.
        $this->assertSame('medium', $company->size_band);
        $this->assertEqualsWithDelta(0.48, $company->size_confidence, 0.001);

        // Same observation again refreshes; a new value supersedes and keeps history.
        $this->facts()->record($company->id, 'sector', ['code' => 'distribution'], FactType::Inference, 0.75, 'places', 'test');
        $this->assertSame(1, CompanyFact::where(['company_id' => $company->id, 'key' => 'sector'])->count());
        $this->facts()->record($company->id, 'sector', ['code' => 'logistics'], FactType::Inference, 0.7, 'places', 'test');
        $this->assertSame(2, CompanyFact::where(['company_id' => $company->id, 'key' => 'sector'])->count());
        $this->assertSame(1, CompanyFact::where(['company_id' => $company->id, 'key' => 'sector', 'is_current' => true])->count());

        // A person's value always wins.
        $this->facts()->record($company->id, 'size_band', ['band' => 'small'], FactType::Fact, 1.0, 'manual', 'manual', 'call 2026-12-02');
        $this->assertSame('small', $company->fresh()->size_band);
        $this->assertSame(1.0, $company->fresh()->size_confidence);

        // Evidence is bounded.
        $fact = $this->facts()->record($company->id, 'technology', ['name' => 'X'], FactType::Fact, 1, 'assessment', 'test', 'a', ['blob' => str_repeat('x', 9000)], 'X');
        $this->assertTrue($fact->evidence['truncated']);
    }

    public function test_branches_are_locations_not_new_companies_and_fiscal_id_matches(): void
    {
        $service = app(CompanyService::class);
        $source = fn ($id) => new SourceData('google_places', 'provider', $id, null, 'Google Maps', now()->addDays(30));
        $main = $service->upsertFromProvider(new CompanyData('Distribuidora Andina', 'wholesaler', 'https://andina.example', '+591 3 3334444', null, 'Av. Banzer 100', null, 'Santa Cruz de la Sierra', null, 'Santa Cruz', null, 'BO', -17.78, -63.18, 'place-1'), $source('place-1'));
        $this->assertSame(UpsertResult::CREATED, $main->action);

        $branch = $service->upsertFromProvider(new CompanyData('Distribuidora Andina - Sucursal Norte', 'wholesaler', 'https://andina.example/norte', null, null, 'Av. Cristo Redentor 9', null, 'Santa Cruz de la Sierra', null, 'Santa Cruz', null, 'BO', -17.70, -63.17, 'place-2'), $source('place-2'));
        $this->assertSame(UpsertResult::UPDATED, $branch->action);
        $this->assertSame(1, Company::count());
        $company = $main->company->fresh();
        $this->assertSame(2, $company->locations_count);
        $this->assertSame('place-1', $company->google_place_id);
        $this->assertDatabaseHas('company_locations', ['company_id' => $company->id, 'google_place_id' => 'place-2', 'city' => 'Santa Cruz de la Sierra']);

        // Rediscovering the branch place matches the company.
        $again = $service->upsertFromProvider(new CompanyData('Sucursal Norte', null, null, null, null, null, null, null, null, null, null, 'BO', null, null, 'place-2'), $source('place-2'));
        $this->assertSame($company->id, $again->company->id);

        // Fiscal id (with check digit) identifies the company.
        $this->assertTrue($service->recordTaxId($company, '1020703023', 'manual'));
        $byTax = $service->upsertFromProvider(new CompanyData('Andina SRL', country: 'BO', taxId: '1020703023'), new SourceData('registry', 'provider', 'nit-1'));
        $this->assertSame($company->id, $byTax->company->id);
        $this->assertFalse($service->recordTaxId($company->fresh(), '99999999999', 'manual')); // never overwrites

        // Listing facts: sector from the Google type, number of locations, weak size inference.
        app(PlacesContributor::class)->contribute($company->fresh());
        $company->refresh();
        $this->assertSame('distribution', $company->sector_code);
        $this->assertSame('small_signals', $company->size_band);
    }

    public function test_lead_score_is_explainable_reproducible_and_ai_cannot_change_it(): void
    {
        $company = Company::factory()->create(['country' => 'BO', 'business_category' => 'wholesaler', 'email' => null]);
        $this->facts()->record($company->id, 'sector', ['code' => 'distribution'], FactType::Inference, 0.7, 'places', 'test');
        $this->facts()->record($company->id, 'size_band', ['band' => 'medium'], FactType::Inference, 0.6, 'places', 'test');

        $lead = app(LeadScoreService::class);
        $first = $lead->recalculate($company->fresh());
        $this->assertTrue($first->is_latest);
        $this->assertSame('lead@1.0.0', $first->model_version);
        $factors = $first->factors->keyBy('factor');
        $this->assertEqualsWithDelta(70 * 0.6, $factors['capacity']->value, 0.01);
        $this->assertEqualsWithDelta(90 * 1.0, $factors['icp_fit']->value, 0.01);
        $this->assertFalse($factors['need']->available);
        $this->assertSame('No opportunity analysis yet', $factors['need']->missing_reason);
        $this->assertFalse($factors['timing']->available);
        $this->assertSame(['factor' => 'need', 'reason' => 'No opportunity analysis yet'], $first->missing[0]);
        $this->assertSame($first->score, $company->fresh()->lead_score);
        $this->assertNotNull($company->fresh()->lead_category);

        // Same input → same result, not stored again.
        $this->assertTrue($lead->recalculate($company->fresh())->is($first));

        // AI inferences never change the Lead Score.
        $before = app(LeadScoreService::class)->input($company->fresh());
        $this->facts()->record($company->id, 'size_band', ['band' => 'corporate'], FactType::Inference, 0.4, 'ai', 'agent', aiAnalysisId: 1);
        $this->facts()->record($company->id, 'sector', ['code' => 'healthcare'], FactType::Inference, 0.9, 'ai', 'agent', aiAnalysisId: 1);
        $this->assertSame($before, app(LeadScoreService::class)->input($company->fresh()));
        $this->assertSame($first->score, ScoreResult::where(['company_id' => $company->id, 'type' => 'lead', 'is_latest' => true])->first()->score);

        // Editable, versioned weights produce a new version of the score.
        $rows = ScoreResult::where(['company_id' => $company->id, 'type' => 'lead'])->count();
        app(ScoreProfileRepository::class)->updateWeights('lead', ['capacity' => 50, 'icp_fit' => 10, 'need' => 10, 'timing' => 10, 'accessibility' => 10, 'data_quality' => 10]);
        $second = $lead->recalculate($company->fresh());
        $this->assertSame(2, $second->profile_version);
        $this->assertFalse($first->fresh()->is_latest);
        $this->assertSame($rows + 1, ScoreResult::where(['company_id' => $company->id, 'type' => 'lead'])->count());

        // API: dimensions, weights, values, evidence, missing and version.
        $this->actingAsRole(Role::Analyst);
        $this->getJson("/api/v1/companies/{$company->uuid}/lead-score")->assertOk()
            ->assertJsonPath('data.result.model_version', 'lead@1.0.0')->assertJsonPath('data.profile.version', 2)
            ->assertJsonCount(6, 'data.result.factors')->assertJsonPath('data.result.factors.1.evidence.sector', 'distribution');
        $this->getJson("/api/v1/companies/{$company->uuid}/facts")->assertOk()->assertJsonPath('data.facts.0.key', 'sector');
        $this->postJson("/api/v1/companies/{$company->uuid}/facts", ['key' => 'employees_range', 'value' => ['value' => '50-199'], 'source_reference' => 'Phone call with the owner'])->assertCreated()
            ->assertJsonPath('data.fact_type', 'fact')->assertJsonPath('data.source_type', 'manual');
        $this->getJson('/api/v1/companies?sector=distribution')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/companies?sector=healthcare')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/companies?size_band=medium&sort=lead_score')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_business_signals_use_company_facts_with_evidence_type(): void
    {
        $company = Company::factory()->create(['country' => 'BO', 'locations_count' => 4]);
        $analysis = app(OpportunityAnalysisService::class)->recalculate($company);
        $signal = $analysis->signals->firstWhere('code', 'multi_branch_operation');
        $this->assertNotNull($signal);
        $this->assertSame('provider', $signal->evidence_type);
        $this->assertContains('erp_systems', $analysis->services->pluck('code')->all());
        // The Opportunity Score feeds the "need" dimension of the Lead Score (read, never recomputed).
        $this->assertTrue(ScoreResult::where(['company_id' => $company->id, 'type' => 'lead', 'is_latest' => true])->first()->factors->firstWhere('factor', 'need')->available);
    }

    public function test_sector_search_regions_and_taxonomy_permissions(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/sectors')->assertOk()->assertJsonCount(12, 'data')->assertJsonPath('data.0.code', 'distribution');
        $this->patchJson('/api/v1/sectors/distribution', ['icp_fit' => 95])->assertForbidden();
        $this->getJson('/api/v1/discovery/options')->assertOk()->assertJsonCount(12, 'data.sectors');

        $this->actingAsRole(Role::Administrator);
        $this->patchJson('/api/v1/sectors/distribution', ['icp_fit' => 95, 'search_terms' => ['es' => ['distribuidora mayorista']]])->assertOk();
        $this->postJson('/api/v1/sectors', ['code' => 'distribution.cosmetics', 'parent_code' => 'distribution', 'name_es' => 'Cosmética', 'name_en' => 'Cosmetics'])->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['action' => 'discovery.sector_updated']);

        $data = app(SectorDirectory::class)->applyToSearch(['country' => 'BO', 'city' => 'Santa Cruz', 'sector' => 'distribution', 'mode' => 'nearby'], 'es');
        $this->assertSame('distribuidora mayorista', $data['query']);
        $this->assertSame('wholesaler', $data['category'] ?? 'wholesaler');
    }
}
