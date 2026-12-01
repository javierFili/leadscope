<?php

namespace App\Modules\Core\Tests\Feature;

use App\Modules\Compliance\Application\ComplianceService;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Outreach\Database\Seeders\EmailTemplateSeeder;
use App\Modules\Settings\Application\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResetLeadDataCommandTest extends TestCase
{
    use RefreshDatabase;

    private function seedData(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('reports/x/r-v1.pdf', '%PDF-1.4');
        $this->seed(EmailTemplateSeeder::class);
        $this->actingAsRole(Role::Reviewer);
        app(SettingsRepository::class)->updateGroup('email', ['sender_name' => 'Giulia']);
        app(ComplianceService::class)->suppress(null, 'blocked.example', 'Asked by owner');
        Company::factory()->count(3)->create();
        DB::table('activity_logs')->insert(['module' => 'Leads', 'action' => 'x', 'description' => 'x', 'level' => 'info', 'created_at' => now()]);
    }

    public function test_dry_run_deletes_nothing(): void
    {
        $this->seedData();
        $this->artisan('app:reset-lead-data', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(3, Company::count());
        Storage::disk('local')->assertExists('reports/x/r-v1.pdf');
    }

    public function test_force_wipes_leads_and_keeps_users_configuration_and_compliance(): void
    {
        $this->seedData();
        $users = DB::table('users')->count();
        $this->artisan('app:reset-lead-data', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, Company::count());
        $this->assertSame(0, DB::table('activity_logs')->count());
        Storage::disk('local')->assertMissing('reports/x/r-v1.pdf');

        $this->assertSame($users, DB::table('users')->count());
        $this->assertSame('Giulia', settings('email.sender_name'));
        $this->assertSame(6, DB::table('email_templates')->count()); // 3 es + 3 it, configuration survives
        $this->assertSame(1, DB::table('suppression_entries')->count());
        $this->assertSame(1, Company::factory()->create()->id); // IDs restart
    }

    public function test_confirmation_can_be_declined(): void
    {
        $this->seedData();
        $this->artisan('app:reset-lead-data')->expectsConfirmation('Delete 4 rows and 1 files permanently? This cannot be undone.', 'no')->assertFailed();
        $this->assertSame(3, Company::count());
    }
}
