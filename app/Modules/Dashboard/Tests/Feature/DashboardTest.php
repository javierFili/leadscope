<?php

namespace App\Modules\Dashboard\Tests\Feature;

use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_metrics_are_computed_from_real_data(): void
    {
        $user = $this->actingAsRole(Role::Analyst);
        Company::factory()->count(3)->create(['city' => 'Roma']);
        Company::factory()->analyzed(30, 85)->create(['city' => 'Roma']);
        Company::factory()->analyzed(70, 20)->create(['city' => 'Milano', 'created_at' => now()->subDays(60)]);

        $all = $this->getJson('/api/v1/dashboard?days=30')->assertOk()->json('data');
        $this->assertSame(5, $all['kpis']['total_companies']['value']);
        $this->assertSame(4, $all['kpis']['new_leads']['value']);
        $this->assertSame(1, $all['kpis']['high_opportunities']['value']);
        $this->assertSame(['high' => 1, 'medium' => 0, 'low' => 1, 'pending' => 3], $all['opportunity_distribution']);
        $this->assertSame(1, collect($all['website_score_distribution'])->firstWhere('label', '20–39')['value']);
        $this->assertSame([5, 2], [$all['funnel'][0]['value'], $all['funnel'][1]['value']]);
        $this->assertCount(31, $all['discovery_series']['labels']);
        $this->assertSame(4, array_sum($all['discovery_series']['discovered']));

        $rome = $this->getJson('/api/v1/dashboard?days=30&city=Roma')->json('data');
        $this->assertSame(4, $rome['kpis']['total_companies']['value']);
        $this->getJson('/api/v1/dashboard?days=13')->assertUnprocessable();

        $this->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->component('Dashboard/Index')->has('navCounts'));
    }

    public function test_processes_never_invent_progress(): void
    {
        $this->actingAsRole(Role::Analyst);
        $tracker = app(ProcessTracker::class);
        $measurable = $tracker->start('Discovery', 'discovery_run', 'Measurable', total: 10);
        $tracker->running($measurable);
        $tracker->advance($measurable, 4);
        $tracker->running($tracker->start('AIAnalysis', 'executive_summary', 'Unmeasurable'));

        $processes = collect($this->getJson('/api/v1/processes')->assertOk()->json('data'))->keyBy('label');
        $this->assertSame(40, $processes['Measurable']['progress']['percent']);
        $this->assertNull($processes['Unmeasurable']['progress']['percent']);
    }

    public function test_admin_errors_console(): void
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'emails', 'payload' => json_encode(['displayName' => 'App\\X\\SendEmailJob', 'job' => 'x', 'data' => []]), 'exception' => "RuntimeException: SMTP down\n#0 trace", 'failed_at' => now()]);

        $this->actingAsRole(Role::Analyst);
        $this->get('/system/errors')->assertForbidden();
        $this->get('/activity')->assertOk();

        $this->actingAsRole(Role::Administrator);
        $this->get('/system/errors')->assertOk()->assertInertia(fn ($p) => $p->component('System/Errors')->where('failedJobs.0.exception', 'RuntimeException: SMTP down'));
        $this->deleteJson("/api/v1/system/failed-jobs/{$uuid}")->assertOk();
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
    }
}
