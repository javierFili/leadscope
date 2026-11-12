<?php

namespace App\Modules\Discovery\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Discovery\Application\Services\DiscoveryRunner;
use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\Models\DiscoveryResultItem;
use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use App\Modules\Discovery\Events\DiscoveryCompleted;
use App\Modules\Discovery\Infrastructure\Providers\GooglePlacesAdapter;
use App\Modules\Discovery\Jobs\RunDiscoveryJob;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Settings\Application\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class DiscoveryFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    public static function place(string $id, string $name, array $extra = []): array
    {
        return array_merge([
            'id' => $id,
            'displayName' => ['text' => $name, 'languageCode' => 'it'],
            'formattedAddress' => "Via Prenestina {$id}, 00176 Roma RM, Italia",
            'addressComponents' => [
                ['longText' => $id, 'shortText' => $id, 'types' => ['street_number']],
                ['longText' => 'Via Prenestina', 'shortText' => 'Via Prenestina', 'types' => ['route']],
                ['longText' => 'Pigneto', 'shortText' => 'Pigneto', 'types' => ['sublocality_level_1', 'sublocality']],
                ['longText' => 'Roma', 'shortText' => 'Roma', 'types' => ['locality']],
                ['longText' => 'Lazio', 'shortText' => 'Lazio', 'types' => ['administrative_area_level_1']],
                ['longText' => 'Italia', 'shortText' => 'IT', 'types' => ['country']],
                ['longText' => '00176', 'shortText' => '00176', 'types' => ['postal_code']],
            ],
            'location' => ['latitude' => 41.89 + ((int) crc32($id) % 100) / 10000, 'longitude' => 12.53],
            'primaryType' => 'restaurant',
            'businessStatus' => 'OPERATIONAL',
            'nationalPhoneNumber' => '06 '.str_pad((string) (crc32($id) % 10000000), 7, '1'),
            'websiteUri' => 'https://www.'.strtolower(preg_replace('/\W/', '', $name)).'.example/',
            'rating' => 4.3,
            'userRatingCount' => 210,
        ], $extra);
    }

    private function criteria(array $over = []): array
    {
        return array_merge(['country' => 'IT', 'city' => 'Roma', 'area' => 'Prenestina', 'category' => 'restaurant', 'query' => 'Ristorante', 'max_results' => 30, 'language' => 'it'], $over);
    }

    public function test_adapter_paginates_maps_and_filters(): void
    {
        Http::fake(['places.googleapis.com/v1/places:searchText' => Http::sequence()
            ->push(['places' => array_merge(
                array_map(fn ($i) => self::place("p{$i}", "Osteria {$i}"), range(1, 19)),
                [self::place('closed1', 'Chiuso', ['businessStatus' => 'CLOSED_PERMANENTLY'])],
            ), 'nextPageToken' => 'TOKEN2'])
            ->push(['places' => array_map(fn ($i) => self::place("q{$i}", "Trattoria {$i}"), range(1, 20))])]);

        $result = app(GooglePlacesAdapter::class)->search(DiscoveryCriteria::fromArray($this->criteria()));

        $this->assertCount(30, $result->places);
        $this->assertCount(2, $result->queries);
        $this->assertSame([['external_id' => 'closed1', 'name' => 'Chiuso', 'reason' => 'Permanently closed']], $result->filteredOut);
        $first = $result->places[0]->company;
        $this->assertSame('Osteria 1', $first->name);
        $this->assertSame('Pigneto', $first->area);
        $this->assertSame('Roma', $first->city);
        $this->assertSame('IT', $first->country);
        $this->assertSame('Via Prenestina p1', $first->street);
        $this->assertSame('p1', $first->googlePlaceId);
        $this->assertArrayNotHasKey('nationalPhoneNumber', $result->places[0]->snapshot); // minimal snapshot only

        Http::assertSent(fn (Request $r) => $r['textQuery'] === 'Ristorante Prenestina Roma Italy' && $r['includedType'] === 'restaurant' && $r['regionCode'] === 'IT' && $r['pageSize'] === 20 && ! isset($r['pageToken']));
        Http::assertSent(fn (Request $r) => ($r['pageToken'] ?? null) === 'TOKEN2' && $r['pageSize'] === 11);
    }

    public function test_incomplete_provider_records_are_skipped(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [['id' => 'x1'], self::place('ok1', 'Bar Ok')]])]);
        $result = app(GooglePlacesAdapter::class)->search(DiscoveryCriteria::fromArray($this->criteria(['max_results' => 5])));
        $this->assertCount(1, $result->places);
        $this->assertSame('Incomplete provider record (missing id or name)', $result->filteredOut[0]['reason']);
    }

    public function test_start_queues_job_and_tracks_process(): void
    {
        Queue::fake();
        $this->actingAsRole(Role::Analyst);

        $this->postJson('/api/v1/discovery-runs', $this->criteria())->assertStatus(202)->assertJsonPath('data.label', 'Ristorante in Prenestina, Roma, IT');

        $run = DiscoveryRun::first();
        $this->assertSame('queued', $run->status->value);
        Queue::assertPushedOn('discovery', RunDiscoveryJob::class, fn ($job) => $job->runId === $run->id && $job->processId !== null);
        $this->assertDatabaseHas('tracked_processes', ['module' => 'Discovery', 'status' => 'queued']);
    }

    public function test_validation_and_permissions(): void
    {
        $this->actingAsRole(Role::Reviewer);
        $this->postJson('/api/v1/discovery-runs', $this->criteria())->assertForbidden();

        $this->actingAsRole(Role::Analyst);
        $this->postJson('/api/v1/discovery-runs', ['country' => 'XX', 'city' => '', 'max_results' => 500, 'language' => 'zz'])
            ->assertUnprocessable()->assertJsonValidationErrors(['country', 'city', 'max_results', 'language', 'query']);
        $this->postJson('/api/v1/discovery-runs', $this->criteria(['mode' => 'nearby']))->assertJsonValidationErrors(['latitude', 'radius_meters']);
    }

    public function test_missing_api_key_blocks_start(): void
    {
        config(['google_places.api_key' => null]);
        $this->actingAsRole(Role::Analyst);
        $this->postJson('/api/v1/discovery-runs', $this->criteria())->assertUnprocessable()->assertJsonPath('code', 'provider_not_configured');
    }

    public function test_monthly_usage_limit_blocks_start(): void
    {
        $this->actingAsRole(Role::Analyst);
        app(SettingsRepository::class)->updateGroup('discovery', ['monthly_request_limit' => 2]);
        $this->postJson('/api/v1/discovery-runs', $this->criteria(['max_results' => 60]))
            ->assertUnprocessable()->assertJsonPath('code', 'usage_limit');
        $this->assertSame(0, DiscoveryRun::count());
        Http::assertNothingSent();
    }

    public function test_full_run_creates_updates_and_flags_possible_duplicates(): void
    {
        Event::fake([DiscoveryCompleted::class]);
        $this->actingAsRole(Role::Analyst);
        $existing = Company::factory()->create(['google_place_id' => 'p2', 'name' => 'Old name']);
        $ambiguous = Company::factory()->create(['name' => 'Gelateria Altro', 'normalized_name' => 'gelateria altro', 'phone' => '06 5551234', 'phone_normalized' => '+39065551234', 'website' => null, 'website_domain' => null, 'latitude' => 45.0, 'longitude' => 9.0]);

        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [
            self::place('p1', 'Osteria Uno'),
            self::place('p2', 'Osteria Due', ['rating' => 4.8]),
            self::place('p3', 'Osteria Tre', ['nationalPhoneNumber' => '06 5551234', 'websiteUri' => null]),
        ]])]);

        // QUEUE_CONNECTION=sync in tests: the job runs right after commit.
        $uuid = $this->postJson('/api/v1/discovery-runs', $this->criteria(['max_results' => 10]))->assertStatus(202)->json('data.uuid');

        $run = DiscoveryRun::where('uuid', $uuid)->first();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame([3, 1, 1, 1], [$run->results_found, $run->companies_created, $run->companies_updated, $run->pending_review]);
        $this->assertSame(4.8, $existing->fresh()->rating);
        $this->assertSame('Old name', $existing->fresh()->name);
        $this->assertSame(3, Company::count()); // p3 not persisted: needs review
        $this->assertSame('completed', TrackedProcess::find($run->tracked_process_id)->status->value);
        $this->assertSame(1, $run->queries()->count());
        $created = Company::where('google_place_id', 'p1')->first();
        $this->assertSame('google_places', $created->sources()->first()->provider);
        $this->assertNotNull($created->sources()->first()->expires_at);
        Event::assertDispatched(DiscoveryCompleted::class, fn ($e) => $e->createdCompanyIds === [$created->id]);

        $pending = DiscoveryResultItem::where('action', 'pending_review')->first();
        $this->assertSame($ambiguous->id, $pending->matched_company_id);

        $details = $this->getJson("/api/v1/discovery-runs/{$uuid}")->assertOk();
        $details->assertJsonPath('data.results.0.action', 'pending_review');

        // Human resolution: different business → create it
        $this->postJson("/api/v1/discovery-results/{$pending->id}/resolve", ['decision' => 'create'])->assertOk()->assertJsonPath('data.action', 'created');
        $this->assertSame(4, Company::count());
        $this->assertSame(0, $run->fresh()->pending_review);
        $this->postJson("/api/v1/discovery-results/{$pending->id}/resolve", ['decision' => 'ignore'])->assertUnprocessable()->assertJsonPath('code', 'already_resolved');
    }

    public function test_link_resolution_merges_into_existing_company(): void
    {
        $this->actingAsRole(Role::Analyst);
        $target = Company::factory()->create(['name' => 'Gelateria Altro', 'normalized_name' => 'gelateria altro', 'phone_normalized' => '+39065551234', 'website' => null, 'website_domain' => null, 'latitude' => 45.0, 'longitude' => 9.0]);
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [self::place('p9', 'Osteria Nove', ['nationalPhoneNumber' => '06 5551234'])]])]);
        $uuid = $this->postJson('/api/v1/discovery-runs', $this->criteria(['max_results' => 5]))->json('data.uuid');
        $item = DiscoveryRun::where('uuid', $uuid)->first()->results()->first();

        $this->postJson("/api/v1/discovery-results/{$item->id}/resolve", ['decision' => 'link'])->assertOk()->assertJsonPath('data.action', 'linked');
        $this->assertSame('p9', $target->fresh()->google_place_id);
        $this->assertSame(1, Company::count());
    }

    public function test_authentication_error_fails_run_without_retry(): void
    {
        $this->actingAsRole(Role::Analyst);
        Http::fake(['places.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 403)]);

        $uuid = $this->postJson('/api/v1/discovery-runs', $this->criteria())->json('data.uuid');

        $run = DiscoveryRun::where('uuid', $uuid)->first();
        $this->assertSame('failed', $run->status->value);
        $this->assertStringContainsString('HTTP 403', $run->error_message);
        $this->assertSame('failed', TrackedProcess::find($run->tracked_process_id)->status->value);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('activity_logs', ['action' => 'discovery.failed', 'level' => 'error']);
    }

    public function test_second_page_failure_produces_partial_run(): void
    {
        $this->actingAsRole(Role::Analyst);
        Http::fake(['places.googleapis.com/*' => Http::sequence()
            ->push(['places' => [self::place('a1', 'Bar Uno')], 'nextPageToken' => 'T2'])
            ->push('bad', 400)]);
        $uuid = $this->postJson('/api/v1/discovery-runs', $this->criteria(['max_results' => 40]))->json('data.uuid');
        $run = DiscoveryRun::where('uuid', $uuid)->first();
        $this->assertSame('partial', $run->status->value);
        $this->assertSame(1, $run->companies_created);
        $this->assertSame(1, $run->queries()->where('success', false)->count());
    }

    public function test_job_is_idempotent(): void
    {
        $this->actingAsRole(Role::Analyst);
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [self::place('i1', 'Bar Idem')]])]);
        $uuid = $this->postJson('/api/v1/discovery-runs', $this->criteria(['max_results' => 5]))->json('data.uuid');
        $run = DiscoveryRun::where('uuid', $uuid)->first();

        (new RunDiscoveryJob($run->id))->handle(app(DiscoveryRunner::class));

        Http::assertSentCount(1); // finished runs are not executed again
        $this->assertSame(1, Company::count());
        $this->assertSame(1, $run->results()->count());
    }

    public function test_purge_expired_candidates(): void
    {
        $run = DiscoveryRun::create(['provider' => 'google_places', 'status' => 'completed', 'criteria' => $this->criteria(), 'label' => 'x', 'max_results' => 5]);
        $item = $run->results()->create(['external_id' => 'e1', 'name' => 'X', 'candidate' => ['name' => 'X'], 'candidate_expires_at' => now()->subDay(), 'match_classification' => 'possible_match', 'action' => 'pending_review']);
        $this->artisan('discovery:purge-expired-candidates')->assertSuccessful();
        $this->assertNull($item->fresh()->candidate);

        $this->actingAsRole(Role::Analyst);
        $this->postJson("/api/v1/discovery-results/{$item->id}/resolve", ['decision' => 'create'])->assertUnprocessable()->assertJsonPath('code', 'candidate_expired');
    }

    public function test_options_and_pages(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/discovery/options')->assertOk()->assertJsonPath('data.providers.0.name', 'google_places')->assertJsonPath('data.providers.0.policy.retention_days', 30);
        $this->get('/discovery')->assertOk();
        $this->get('/benchmark')->assertOk();
    }
}
