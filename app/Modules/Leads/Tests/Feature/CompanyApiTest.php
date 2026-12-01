<?php

namespace App\Modules\Leads\Tests\Feature;

use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\DTOs\CompanyData;
use App\Modules\Leads\Domain\DTOs\SourceData;
use App\Modules\Leads\Domain\DTOs\UpsertResult;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_analyst_creates_company_with_contact_provenance(): void
    {
        $this->actingAsRole(Role::Analyst);

        $response = $this->postJson('/api/v1/companies', [
            'name' => 'Osteria Bella', 'website' => 'osteriabella.example', 'phone' => '06 7654321', 'city' => 'Roma',
            'country' => 'IT', 'email' => 'Info@OsteriaBella.example', 'email_source' => 'Website contact page',
        ])->assertCreated();

        $response->assertJsonPath('data.name', 'Osteria Bella')
            ->assertJsonPath('data.website', 'http://osteriabella.example')
            ->assertJsonPath('data.email', 'info@osteriabella.example')
            ->assertJsonPath('data.commercial_status', 'new')
            ->assertJsonPath('data.contacts.0.source', 'manual')
            ->assertJsonPath('data.contacts.0.source_reference', 'Website contact page');
        $this->assertDatabaseHas('companies', ['website_domain' => 'osteriabella.example', 'phone_normalized' => '+39067654321']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'company.created']);
    }

    public function test_validation_errors(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->postJson('/api/v1/companies', ['website' => 'nope', 'email' => 'x@y.example'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'website', 'email_source']);
    }

    public function test_confirmed_duplicate_is_blocked_unless_forced(): void
    {
        $this->actingAsRole(Role::Analyst);
        Company::factory()->create(['name' => 'Da Mario', 'normalized_name' => 'da mario', 'website' => 'https://damario.example', 'website_domain' => 'damario.example']);

        $this->postJson('/api/v1/companies', ['name' => 'Da Mario', 'website' => 'damario.example'])
            ->assertUnprocessable()->assertJsonPath('code', 'duplicate_company');
        $this->assertSame(1, Company::count());
    }

    public function test_reviewer_cannot_create_or_update(): void
    {
        $this->actingAsRole(Role::Reviewer);
        $company = Company::factory()->create();
        $this->postJson('/api/v1/companies', ['name' => 'X'])->assertForbidden();
        $this->patchJson("/api/v1/companies/{$company->uuid}", ['name' => 'Y'])->assertForbidden();
        $this->getJson('/api/v1/companies')->assertOk();
    }

    public function test_update_and_status_change_records_history(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();

        $this->patchJson("/api/v1/companies/{$company->uuid}", ['name' => 'Renamed Place', 'phone' => '+39 333 1112222'])
            ->assertOk()->assertJsonPath('data.name', 'Renamed Place');
        $this->assertSame('renamed place', $company->fresh()->normalized_name);

        $this->patchJson("/api/v1/companies/{$company->uuid}/status", ['status' => 'interesting', 'reason' => 'Good fit'])->assertOk();
        $this->assertDatabaseHas('company_status_history', ['company_id' => $company->id, 'from_status' => 'new', 'to_status' => 'interesting']);

        $this->patchJson("/api/v1/companies/{$company->uuid}/status", ['status' => 'bogus'])->assertUnprocessable();
    }

    public function test_only_admin_can_archive(): void
    {
        $company = Company::factory()->create();
        $this->actingAsRole(Role::Analyst);
        $this->deleteJson("/api/v1/companies/{$company->uuid}")->assertForbidden();

        $this->actingAsRole(Role::Administrator);
        $this->deleteJson("/api/v1/companies/{$company->uuid}")->assertOk();
        $this->assertSoftDeleted($company);
    }

    public function test_search_filter_sort_and_paginate(): void
    {
        $this->actingAsRole(Role::Analyst);
        Company::factory()->create(['name' => 'Pizzeria Alfa', 'area' => 'Monti', 'opportunity_score' => 80]);
        Company::factory()->create(['name' => 'Trattoria Beta', 'area' => 'Prati', 'opportunity_score' => 30]);
        Company::factory()->create(['name' => 'Bar Gamma', 'area' => 'Monti', 'opportunity_score' => null]);
        Company::factory()->count(30)->create(['area' => 'Testaccio']);

        $this->getJson('/api/v1/companies?search=alfa')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Pizzeria Alfa');
        $this->getJson('/api/v1/companies?area=Monti')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/companies?opportunity=high')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/companies?opportunity=pending&area=Monti')->assertJsonCount(1, 'data');

        $sorted = $this->getJson('/api/v1/companies?sort=opportunity_score&direction=asc&area=Monti')->json('data');
        $this->assertSame('Pizzeria Alfa', $sorted[0]['name']); // nulls last
        $this->assertSame('Bar Gamma', $sorted[1]['name']);

        $page = $this->getJson('/api/v1/companies?per_page=10&page=2')->assertOk();
        $page->assertJsonPath('meta.current_page', 2)->assertJsonPath('meta.total', 33)->assertJsonCount(10, 'data');

        $this->getJson('/api/v1/companies?sort=password')->assertUnprocessable();
    }

    public function test_presets_and_favorites_are_per_user(): void
    {
        $user = $this->actingAsRole(Role::Analyst);
        $a = Company::factory()->create();
        Company::factory()->analyzed()->create();
        Company::factory()->withoutWebsite()->create();

        $this->postJson("/api/v1/companies/{$a->uuid}/favorite")->assertOk()->assertJsonPath('data.is_favorite', true);
        $this->getJson('/api/v1/companies?preset=favorites')->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_favorite', true);
        $this->getJson('/api/v1/companies?preset=analyzed')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/companies?preset=pending')->assertJsonCount(1, 'data');

        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/companies?preset=favorites')->assertJsonCount(0, 'data');
    }

    public function test_bulk_status_change(): void
    {
        $this->actingAsRole(Role::Analyst);
        $companies = Company::factory()->count(3)->create();
        $this->postJson('/api/v1/companies/bulk', ['action' => 'status', 'status' => 'discarded', 'ids' => $companies->pluck('uuid')->all()])
            ->assertOk()->assertJsonPath('data.affected', 3);
        $this->assertSame(3, Company::where('commercial_status', 'discarded')->count());

        $this->postJson('/api/v1/companies/bulk', ['action' => 'archive', 'ids' => $companies->pluck('uuid')->all()])->assertForbidden();
    }

    public function test_notes_contacts_and_history(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();

        $this->postJson("/api/v1/companies/{$company->uuid}/notes", ['body' => 'Called, owner busy'])->assertCreated();
        $this->getJson("/api/v1/companies/{$company->uuid}/notes")->assertJsonPath('data.0.body', 'Called, owner busy');

        $contactId = $this->postJson("/api/v1/companies/{$company->uuid}/contacts", ['type' => 'email', 'value' => 'owner@x.example', 'source' => 'manual', 'source_reference' => 'Business card'])
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/companies/{$company->uuid}/contacts", ['type' => 'email', 'value' => 'OWNER@x.example', 'source' => 'manual'])
            ->assertUnprocessable()->assertJsonPath('code', 'duplicate_contact');
        $this->patchJson("/api/v1/companies/{$company->uuid}/contacts/{$contactId}/verify")->assertOk();
        $this->assertNotNull($company->contacts()->first()->verified_at);
        $this->assertSame('owner@x.example', $company->fresh()->email);

        $history = $this->getJson("/api/v1/companies/{$company->uuid}/history")->assertOk()->json('data.activity');
        $this->assertNotEmpty($history);
    }

    public function test_processes_lists_only_active_work_of_the_company(): void
    {
        $this->actingAsRole(Role::Reviewer);
        $company = Company::factory()->create(['name' => 'Trattoria Uno']);
        $other = Company::factory()->create();
        $tracker = app(ProcessTracker::class);
        $running = $tracker->start('WebsiteAnalysis', 'website_analysis', 'Website analysis: :name', companyId: $company->id, total: 4, labelParams: ['name' => $company->name]);
        $tracker->running($running);
        $tracker->advance($running, 2);
        $tracker->start('AIAnalysis', 'executive_summary', 'AI summary', companyId: $company->id);
        $tracker->complete($tracker->start('Reports', 'report_generation', 'Done report', companyId: $company->id));
        $tracker->start('WebsiteAnalysis', 'website_analysis', 'Other company', companyId: $other->id);

        $this->getJson("/api/v1/companies/{$company->uuid}/processes")->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.label', 'Website analysis: Trattoria Uno')
            ->assertJsonPath('data.0.status', 'running')
            ->assertJsonPath('data.0.progress.percent', 50)
            ->assertJsonPath('data.1.status', 'queued')
            ->assertJsonPath('data.1.progress.percent', null);
    }

    public function test_provider_upsert_rules(): void
    {
        $service = app(CompanyService::class);
        $data = CompanyData::fromArray(['name' => 'Bar Sole', 'google_place_id' => 'gp-1', 'phone' => '06 5555555', 'country' => 'IT', 'rating' => 4.2, 'city' => 'Roma']);
        $first = $service->upsertFromProvider($data, new SourceData('google_places', externalId: 'gp-1', expiresAt: now()->addDays(30)));
        $this->assertSame(UpsertResult::CREATED, $first->action);

        // Same place: confirmed → update cached fields, keep manual edits
        $first->company->update(['name' => 'Bar Sole (edited)']);
        $second = $service->upsertFromProvider(CompanyData::fromArray(['name' => 'Bar Sole', 'google_place_id' => 'gp-1', 'rating' => 4.5, 'website' => 'barsole.example']), new SourceData('google_places', externalId: 'gp-1'));
        $this->assertSame(UpsertResult::UPDATED, $second->action);
        $fresh = $first->company->fresh();
        $this->assertSame('Bar Sole (edited)', $fresh->name);
        $this->assertSame(4.5, $fresh->rating);
        $this->assertSame('barsole.example', $fresh->website_domain);
        $this->assertSame(1, $fresh->sources()->count());

        // Ambiguous: only the phone matches → not persisted, left for review
        $third = $service->upsertFromProvider(CompanyData::fromArray(['name' => 'Gelateria Diversa', 'phone' => '06 5555555', 'country' => 'IT', 'google_place_id' => 'gp-2']), new SourceData('google_places', externalId: 'gp-2'));
        $this->assertSame(UpsertResult::PENDING_REVIEW, $third->action);
        $this->assertSame(1, Company::count());
    }

    public function test_retention_purges_expired_provider_data(): void
    {
        $service = app(CompanyService::class);
        $result = $service->upsertFromProvider(
            CompanyData::fromArray(['name' => 'Bar Luna', 'google_place_id' => 'gp-9', 'rating' => 4.1, 'ratings_count' => 120, 'latitude' => -17.78, 'longitude' => -63.18]),
            new SourceData('google_places', externalId: 'gp-9', payload: ['displayName' => 'Bar Luna'], expiresAt: now()->subDay()),
        );

        $this->artisan('leads:enforce-source-retention')->assertSuccessful();

        $company = $result->company->fresh();
        $this->assertNull($company->rating);
        $this->assertNull($company->ratings_count);
        $this->assertNull($company->latitude);   // D4 (b): Places coordinates expire too
        $this->assertNull($company->longitude);
        $this->assertSame('Bar Luna', $company->name);
        $this->assertSame('gp-9', $company->google_place_id); // place_id may be stored indefinitely
        $source = $company->sources()->first();
        $this->assertNull($source->payload);
        $this->assertNotNull($source->purged_at);
    }

    public function test_pages_render_with_authorization(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();
        $this->get('/leads')->assertOk()->assertInertia(fn ($p) => $p->component('Leads/Index')->where('preset', 'all'));
        $this->get('/leads/pending')->assertOk()->assertInertia(fn ($p) => $p->where('preset', 'pending'));
        $this->get("/leads/{$company->uuid}")->assertOk()->assertInertia(fn ($p) => $p->component('Leads/Show')->where('company.uuid', $company->uuid));
        $this->get('/leads/create')->assertOk();
        $this->get('/leads/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAsRole(Role::Reviewer);
        $this->get('/leads/create')->assertForbidden();
    }
}
