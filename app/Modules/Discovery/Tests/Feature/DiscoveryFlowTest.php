<?php

namespace App\Modules\Discovery\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Discovery\Application\Services\DiscoveryRunner;
use App\Modules\Discovery\Database\Seeders\DiscoveryCitySeeder;
use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\Models\DiscoveryCity;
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

    public function test_language_and_region_follow_the_country_of_the_search(): void
    {
        Http::fake(['places.googleapis.com/v1/places:searchText' => Http::response(['places' => []])]);
        $criteria = $this->criteria(['country' => 'PE', 'city' => 'Arequipa', 'area' => null, 'query' => 'Ferretería']);
        unset($criteria['language']);
        app(GooglePlacesAdapter::class)->search(DiscoveryCriteria::fromArray($criteria));
        Http::assertSent(fn (Request $r) => $r['languageCode'] === 'es' && $r['regionCode'] === 'PE' && $r['textQuery'] === 'Ferretería Arequipa Peru');

        $this->assertSame('pt', DiscoveryCriteria::fromArray(['country' => 'br', 'city' => 'Recife'])->language);
        $this->assertSame('es', DiscoveryCriteria::fromArray(['country' => 'BO', 'city' => 'La Paz'])->language);

        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/discovery/options')->assertOk()->assertJsonPath('data.country_languages.BR', 'pt')->assertJsonPath('data.countries.PE', 'Peru');
    }

    public function test_map_circle_restricts_the_text_search_and_drops_places_outside_the_radius(): void
    {
        Http::fake(['places.googleapis.com/v1/places:searchText' => Http::response(['places' => [
            self::place('near', 'Vicino', ['location' => ['latitude' => 41.8920, 'longitude' => 12.5115]]),   // ~30 m
            self::place('far', 'Lontano', ['location' => ['latitude' => 41.9150, 'longitude' => 12.5115]]),   // ~2.5 km
        ]])]);

        $result = app(GooglePlacesAdapter::class)->search(DiscoveryCriteria::fromArray($this->criteria([
            'query' => null, 'area' => null, 'latitude' => 41.89193, 'longitude' => 12.51133, 'radius_meters' => 1500,
        ])));

        $this->assertSame(['near'], array_map(fn ($p) => $p->externalId, $result->places));
        $this->assertSame('Outside the search radius', $result->filteredOut[0]['reason']);
        Http::assertSent(function (Request $r) {
            $box = $r['locationRestriction']['rectangle'] ?? null;

            return $r['textQuery'] === 'Restaurant' && ! isset($r['locationBias']) && $box
                && $box['low']['latitude'] < 41.89193 && $box['high']['latitude'] > 41.89193
                && abs(($box['high']['latitude'] - $box['low']['latitude']) / 2 - 1500 / 111320) < 1e-6;
        });
    }

    public function test_all_types_uses_nearby_search_and_splits_a_busy_circle(): void
    {
        $centre = ['latitude' => 41.89193, 'longitude' => 12.51133];
        $page = fn (string $prefix, int $n) => ['places' => array_map(fn ($i) => self::place("{$prefix}{$i}", "Negozio {$prefix}{$i}", ['location' => $centre]), range(1, $n))];
        Http::fake(['places.googleapis.com/v1/places:searchNearby' => Http::sequence()
            ->push($page('a', 20))                                   // centre: full page -> split
            ->push(['places' => array_merge($page('a', 5)['places'], $page('b', 15)['places'])]) // 5 duplicates
            ->push($page('c', 20))]);

        $criteria = DiscoveryCriteria::fromArray($this->criteria(['category' => 'all', 'query' => null, 'area' => null, 'max_results' => 50] + $centre + ['radius_meters' => 2000]));
        $adapter = app(GooglePlacesAdapter::class);
        $this->assertSame(7, $adapter->estimatedRequests(50, $criteria));
        $this->assertSame(1, $adapter->estimatedRequests(20, $criteria));

        $result = $adapter->search($criteria);

        $this->assertCount(50, $result->places);      // 20 + 15 new + 15 of the third area
        Http::assertSentCount(3);                      // stops as soon as max_results is reached
        Http::assertSent(fn (Request $r) => count($r['includedTypes']) === count(config('discovery.categories'))
            && $r['locationRestriction']['circle']['radius'] === 2000.0 && $r['maxResultCount'] === 20);
        Http::assertSent(fn (Request $r) => abs($r['locationRestriction']['circle']['radius'] - 1240.0) < 0.01); // sub-areas
        $this->assertSame('All types of business in Roma, IT', $criteria->label());
    }

    public function test_all_types_in_a_quiet_area_needs_a_single_request_and_a_map_point(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [self::place('only', 'Unico', ['location' => ['latitude' => 41.89193, 'longitude' => 12.51133]])]])]);
        $result = app(GooglePlacesAdapter::class)->search(DiscoveryCriteria::fromArray($this->criteria(['category' => 'all', 'query' => null, 'latitude' => 41.89193, 'longitude' => 12.51133, 'radius_meters' => 1000])));
        $this->assertCount(1, $result->places);
        Http::assertSentCount(1);

        $this->actingAsRole(Role::Analyst);
        $this->postJson('/api/v1/discovery-runs', $this->criteria(['category' => 'all', 'query' => null]))->assertJsonValidationErrors(['latitude']);
    }

    public function test_any_business_can_be_searched_as_free_text(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [self::place('g1', 'Gelateria')]])]);
        app(GooglePlacesAdapter::class)->search(DiscoveryCriteria::fromArray($this->criteria(['category' => null, 'query' => 'gelateria artigianale', 'area' => null])));
        Http::assertSent(fn (Request $r) => $r['textQuery'] === 'gelateria artigianale Roma Italy' && ! isset($r['includedType']));
    }

    public function test_cities_are_seeded_and_searchable(): void
    {
        $this->seed(DiscoveryCitySeeder::class);
        $this->actingAsRole(Role::Analyst);

        $this->assertGreaterThan(10000, DiscoveryCity::where('country_code', 'IT')->count());
        $this->assertGreaterThan(5000, DiscoveryCity::where('country_code', 'ES')->count());
        $this->assertGreaterThan(150, DiscoveryCity::where('country_code', 'BO')->count());

        $this->getJson('/api/v1/discovery/cities?country=IT&q=rom')->assertOk()->assertJsonPath('data.0.name', 'Roma')->assertJsonPath('data.0.region', 'Lazio');
        $this->getJson('/api/v1/discovery/cities?country=ES&q=cordoba')->assertOk()->assertJsonPath('data.0.name', 'Córdoba');
        $this->getJson('/api/v1/discovery/cities?country=BO')->assertOk()->assertJsonPath('data.0.name', 'La Paz');
        // Latin America (GeoNames cities500): every configured LatAm country has seeded cities.
        foreach (['PE', 'CL', 'AR', 'BR', 'PY', 'UY', 'CO', 'EC', 'VE', 'MX', 'GT', 'SV', 'HN', 'NI', 'CR', 'PA', 'BZ'] as $country) {
            $this->assertGreaterThan(50, DiscoveryCity::where('country_code', $country)->count(), $country);
        }
        $this->getJson('/api/v1/discovery/cities?country=PE&q=arequipa')->assertOk()->assertJsonPath('data.0.name', 'Arequipa');
        $this->getJson('/api/v1/discovery/cities?country=BO&q=santa cruz')->assertOk()->assertJsonPath('data.0.region', 'Santa Cruz');
        $this->getJson('/api/v1/discovery/cities?country=IT&q=%25')->assertOk()->assertJsonCount(0, 'data'); // LIKE wildcards escaped

        $options = $this->getJson('/api/v1/discovery/options')->assertOk();
        $this->assertSame(['AR', 'BO', 'BR', 'BZ', 'CL', 'CO', 'CR', 'EC', 'ES', 'GT', 'HN', 'IT', 'MX', 'NI', 'PA', 'PE', 'PY', 'SV', 'UY', 'VE'], collect($options->json('data.countries_with_cities'))->sort()->values()->all());
        $this->assertArrayHasKey('BO', $options->json('data.countries'));

        $this->seed(DiscoveryCitySeeder::class); // idempotent
        $this->assertSame(1, DiscoveryCity::where('name', 'Roma')->where('country_code', 'IT')->count());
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

    public function test_places_name_and_address_are_purged_after_the_retention_period(): void
    {
        $run = DiscoveryRun::create(['provider' => 'google_places', 'status' => 'completed', 'criteria' => $this->criteria(), 'label' => 'x', 'max_results' => 5]);
        $old = $run->results()->create(['external_id' => 'old', 'name' => 'Bar Viejo', 'address' => 'Calle 1', 'match_classification' => 'new', 'action' => 'created']);
        $old->forceFill(['created_at' => now()->subDays(31)])->save();
        $recent = $run->results()->create(['external_id' => 'new', 'name' => 'Bar Nuevo', 'address' => 'Calle 2', 'match_classification' => 'new', 'action' => 'created']);

        $this->artisan('discovery:purge-expired-candidates --dry-run')->expectsOutputToContain('name/address of 1')->assertSuccessful();
        $this->assertSame('Bar Viejo', $old->fresh()->name);

        $this->artisan('discovery:purge-expired-candidates')->assertSuccessful();
        $this->assertSame('', $old->fresh()->name);
        $this->assertNull($old->fresh()->address);
        $this->assertNotNull($old->fresh()->data_purged_at);
        $this->assertSame('old', $old->fresh()->external_id); // place_id kept
        $this->assertSame('Bar Nuevo', $recent->fresh()->name);
    }

    public function test_options_and_pages(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/discovery/options')->assertOk()->assertJsonPath('data.providers.0.name', 'google_places')->assertJsonPath('data.providers.0.policy.retention_days', 30);
        $this->get('/discovery')->assertOk();
        $this->get('/benchmark')->assertOk();
    }

    public function test_progress_tells_the_user_each_stage_and_warns_when_the_worker_is_stopped(): void
    {
        Queue::fake();
        $this->actingAsRole(Role::Analyst);
        app(SettingsRepository::class)->updateGroup('discovery', ['auto_analyze_new_companies' => true]);
        $uuid = $this->postJson('/api/v1/discovery-runs', $this->criteria())->assertStatus(202)->json('data.uuid');
        $run = DiscoveryRun::where('uuid', $uuid)->first();
        $stage = fn () => $this->getJson("/api/v1/discovery-runs/{$uuid}")->assertOk()->json('data.pipeline');

        $this->assertSame(['queued', false], [$stage()['stage'], $stage()['stalled']]);
        $this->travel(60)->seconds();
        $this->assertTrue($stage()['stalled'], 'queued for a minute: no worker is taking jobs');

        $run->update(['status' => 'running', 'started_at' => now()]);
        $this->assertSame('searching', $stage()['stage']);
        TrackedProcess::find($run->tracked_process_id)->update(['progress_total' => 3, 'progress_current' => 1]);
        $this->assertSame('saving', $stage()['stage']);

        // Search finished: 2 new companies with website + 1 without; their analyses run in other modules.
        $a = Company::factory()->create(['website' => 'https://a.example']);
        $b = Company::factory()->create(['website' => 'https://b.example']);
        $c = Company::factory()->create(['website' => null, 'website_domain' => null]);
        foreach ([$a, $b, $c] as $i => $company) {
            $run->results()->create(['external_id' => "x{$i}", 'name' => $company->name, 'action' => 'created', 'company_id' => $company->id, 'match_classification' => 'new']);
        }
        $run->update(['status' => 'completed', 'finished_at' => now(), 'companies_created' => 3]);
        $proc = fn (Company $company, string $module, string $status, array $extra = []) => TrackedProcess::create($extra + ['module' => $module, 'type' => strtolower($module), 'label' => 'x', 'status' => $status, 'company_id' => $company->id]);
        $proc($a, 'WebsiteAnalysis', 'completed', ['started_at' => now(), 'finished_at' => now()->addSeconds(50)]);
        $proc($a, 'AIAnalysis', 'running', ['started_at' => now()]);
        $proc($b, 'WebsiteAnalysis', 'queued');
        $proc($b, 'AIAnalysis', 'queued', ['type' => 'email_generation']); // user action: not part of the pipeline

        $p = $stage();
        $this->assertSame('analyzing', $p['stage']);
        $this->assertSame([3, 2, 1, 0, 0], [$p['analysis']['new_companies'], $p['analysis']['total'], $p['analysis']['without_website'], $p['analysis']['ready'], $p['analysis']['failed']]);

        TrackedProcess::where('company_id', $a->id)->where('module', 'AIAnalysis')->update(['status' => 'completed', 'finished_at' => now()]);
        $this->travel(60)->seconds();
        $p = $stage();
        $this->assertSame([1, 2], [$p['analysis']['ready'], $p['analysis']['total']]);
        $this->assertNotNull($p['analysis']['eta_seconds'], 'ETA from the observed throughput');
        $this->assertFalse($p['stalled']);

        $this->travel(5)->minutes();
        $this->assertTrue($stage()['stalled'], 'work queued for minutes with nothing running');

        TrackedProcess::where('company_id', $b->id)->where('module', 'WebsiteAnalysis')->update(['status' => 'failed', 'finished_at' => now()]);
        $p = $stage();
        $this->assertSame('done', $p['stage']);
        $this->assertSame([2, 1], [$p['analysis']['ready'], $p['analysis']['failed']]);
    }

    public function test_top_bar_lists_searches_in_progress_on_every_page(): void
    {
        Queue::fake();
        $this->actingAsRole(Role::Analyst);
        $this->getJson('/api/v1/discovery-runs/active')->assertOk()->assertJsonCount(0, 'data');

        $uuid = $this->postJson('/api/v1/discovery-runs', $this->criteria())->assertStatus(202)->json('data.uuid');
        $this->getJson('/api/v1/discovery-runs/active')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $uuid)->assertJsonPath('data.0.pipeline.stage', 'queued')
            ->assertJsonPath('data.0.label', 'Ristorante in Prenestina, Roma, IT');
        // Initial state shared with every page (the browser then polls only while something runs).
        $this->get('/discovery')->assertInertia(fn ($p) => $p->has('activeDiscoveries', 1)->where('activeDiscoveries.0.uuid', $uuid));

        // Finished without new companies: nothing left to wait for.
        DiscoveryRun::where('uuid', $uuid)->update(['status' => 'completed', 'finished_at' => now()]);
        $this->getJson('/api/v1/discovery-runs/active')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/discovery')->assertInertia(fn ($p) => $p->has('activeDiscoveries', 0));
    }
}
