<?php

namespace App\Modules\Crm\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Crm\Domain\Models\Communication;
use App\Modules\Crm\Domain\Models\CrmActivity;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Leads\Domain\Enums\CommercialStatus;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Events\EmailApproved;
use App\Modules\Outreach\Events\EmailDeliveryEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrmPipelineTest extends TestCase
{
    use RefreshDatabase;

    private function newDeal(Company $company, array $extra = []): string
    {
        return $this->postJson('/api/v1/deals', ['company' => $company->uuid] + $extra)->assertCreated()->json('data.uuid');
    }

    public function test_deal_goes_from_discovery_to_won_with_history_and_account_sync(): void
    {
        $user = $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create(['commercial_status' => 'new']);
        $uuid = $this->newDeal($company, ['estimated_amount' => 1500, 'currency' => 'BOB', 'source' => 'discovery']);
        $this->assertDatabaseHas('deals', ['uuid' => $uuid, 'stage' => 'discovered', 'owner_id' => $user->id, 'title' => $company->name, 'currency' => 'BOB']);

        foreach (['investigated' => 'in_review', 'qualified' => 'interesting', 'contacted' => 'contacted', 'replied' => 'follow_up', 'negotiation' => 'follow_up'] as $stage => $status) {
            $this->postJson("/api/v1/deals/{$uuid}/stage", ['stage' => $stage])->assertOk()->assertJsonPath('data.stage', $stage);
            $this->assertSame($status, $company->fresh()->commercial_status->value);
        }

        // Won needs the real amount (0 is valid); the estimate is never used as revenue.
        $this->postJson("/api/v1/deals/{$uuid}/stage", ['stage' => 'won'])->assertUnprocessable()->assertJsonValidationErrors('won_amount');
        $this->postJson("/api/v1/deals/{$uuid}/stage", ['stage' => 'won', 'won_amount' => 1200])->assertOk()
            ->assertJsonPath('data.won_amount', 1200)->assertJsonPath('data.open', false)->assertJsonCount(7, 'data.history');
        $this->assertSame(CommercialStatus::Converted, $company->fresh()->commercial_status);
        $this->assertDatabaseHas('company_status_history', ['company_id' => $company->id, 'to_status' => 'converted']);

        // Reopening clears the outcome.
        $this->postJson("/api/v1/deals/{$uuid}/stage", ['stage' => 'negotiation', 'reason' => 'Client came back'])->assertOk()->assertJsonPath('data.won_amount', null);
        $this->assertDatabaseHas('deal_stage_history', ['to_stage' => 'negotiation', 'from_stage' => 'won', 'reason' => 'Client came back', 'user_id' => $user->id, 'automatic' => false]);
    }

    public function test_lost_needs_a_reason_and_only_discards_the_account_without_other_open_deals(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();
        $a = $this->newDeal($company, ['stage' => 'qualified']);
        $b = $this->newDeal($company, ['title' => 'Second project']);

        $this->postJson("/api/v1/deals/{$a}/stage", ['stage' => 'lost'])->assertUnprocessable()->assertJsonValidationErrors('lost_reason');
        $this->postJson("/api/v1/deals/{$a}/stage", ['stage' => 'lost', 'lost_reason' => 'no_budget', 'lost_notes' => 'Next year'])->assertOk()
            ->assertJsonPath('data.lost_reason', 'no_budget');
        $this->assertNotSame(CommercialStatus::Discarded, $company->fresh()->commercial_status); // deal B is still open

        $this->postJson("/api/v1/deals/{$b}/stage", ['stage' => 'lost', 'lost_reason' => 'no_response'])->assertOk();
        $this->assertSame(CommercialStatus::Discarded, $company->fresh()->commercial_status);
        $this->postJson('/api/v1/deals', ['company' => $company->uuid, 'stage' => 'won'])->assertUnprocessable();
    }

    public function test_sent_email_creates_communication_activity_and_moves_the_deal_once(): void
    {
        $user = $this->actingAsRole(Role::Administrator);
        $company = Company::factory()->create();
        $draft = EmailDraft::create(['company_id' => $company->id, 'to_email' => 'info@empresa.example', 'subject' => 'Hola', 'body_html' => '<p>Hola</p>', 'status' => EmailStatus::Approved, 'current_version' => 2, 'approved_version' => 2]);

        // No deal yet: approval does not invent one.
        EmailApproved::dispatch($draft, $user->id);
        $this->assertSame(0, Deal::count());

        $uuid = $this->newDeal($company, ['stage' => 'qualified']);
        EmailApproved::dispatch($draft, $user->id);
        $this->getJson("/api/v1/deals/{$uuid}")->assertJsonPath('data.suggested_stage', 'approved')->assertJsonPath('data.stage', 'qualified');
        $this->postJson("/api/v1/deals/{$uuid}/suggestion/accept")->assertOk()->assertJsonPath('data.stage', 'approved')->assertJsonPath('data.suggested_stage', null);

        $delivery = EmailDelivery::create(['email_draft_id' => $draft->id, 'version' => 2, 'to_email' => 'info@empresa.example', 'subject' => 'Hola', 'status' => 'sent', 'idempotency_key' => Str::random(64), 'queued_by' => $user->id, 'sent_at' => now()]);
        EmailDeliveryEvent::dispatch($delivery, 'queued');
        $this->assertSame(0, Communication::count());
        EmailDeliveryEvent::dispatch($delivery, 'sent');
        EmailDeliveryEvent::dispatch($delivery, 'sent'); // idempotent

        $this->assertSame(1, Communication::where('email_delivery_id', $delivery->id)->count());
        $this->assertDatabaseHas('communications', ['company_id' => $company->id, 'channel' => 'email', 'approval_reference' => "email_draft:{$draft->uuid}@v2"]);
        $this->assertSame(1, CrmActivity::where(['related_type' => 'email_delivery', 'related_id' => $delivery->id])->count());
        $this->assertDatabaseHas('deal_stage_history', ['to_stage' => 'contacted', 'automatic' => true, 'triggered_by' => 'email.sent', 'user_id' => null]);
        $this->assertSame('contacted', Deal::where('uuid', $uuid)->first()->stage->value);
        $this->assertSame(CommercialStatus::Contacted, $company->fresh()->commercial_status);
    }

    public function test_email_sent_to_a_company_without_deal_opens_one(): void
    {
        $user = $this->actingAsRole(Role::Administrator);
        $company = Company::factory()->create();
        $draft = EmailDraft::create(['company_id' => $company->id, 'to_email' => 'info@empresa.example', 'subject' => 'Hola', 'body_html' => '<p>x</p>', 'status' => EmailStatus::Sent]);
        $delivery = EmailDelivery::create(['email_draft_id' => $draft->id, 'version' => 1, 'to_email' => 'info@empresa.example', 'subject' => 'Hola', 'status' => 'sent', 'idempotency_key' => Str::random(64), 'queued_by' => $user->id]);
        EmailDeliveryEvent::dispatch($delivery, 'sent');

        $deal = Deal::sole();
        $this->assertSame('contacted', $deal->stage->value);
        $this->assertSame('outreach', $deal->source);
        $this->assertSame($user->id, $deal->owner_id);
    }

    public function test_activities_meetings_and_proposals(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();
        $uuid = $this->newDeal($company, ['stage' => 'replied']);

        $this->postJson('/api/v1/crm/activities', ['company' => $company->uuid, 'deal' => $uuid, 'type' => 'call', 'subject' => 'Call back', 'due_at' => now()->addDays(2)->toIso8601String()])->assertCreated()->assertJsonPath('data.done_at', null);
        $note = $this->postJson('/api/v1/crm/activities', ['company' => $company->uuid, 'type' => 'note', 'subject' => 'Interested in ERP'])->assertCreated()->json('data');
        $this->assertNotNull($note['done_at']);
        $this->assertSame('internal', $note['direction']);
        $this->assertEqualsWithDelta(now()->addDays(2)->timestamp, Deal::where('uuid', $uuid)->first()->next_activity_at->timestamp, 5);

        $this->postJson("/api/v1/deals/{$uuid}/meetings", ['scheduled_at' => now()->addDay()->toIso8601String(), 'channel' => 'video'])->assertCreated();
        $deal = Deal::where('uuid', $uuid)->first();
        $this->assertSame('meeting_scheduled', $deal->stage->value);
        $this->assertEqualsWithDelta(now()->addDay()->timestamp, $deal->next_activity_at->timestamp, 5);

        $p1 = $this->postJson("/api/v1/deals/{$uuid}/proposals", ['title' => 'Web', 'amount' => 900, 'body_html' => '<p>Plan</p><script>alert(1)</script>'])->assertCreated()->assertJsonPath('data.version', 1)->json('data');
        $this->assertStringNotContainsString('script', $p1['body_html']);
        $this->postJson("/api/v1/deals/{$uuid}/proposals", ['title' => 'Web v2', 'body_html' => '<p>Plan 2</p>'])->assertJsonPath('data.version', 2);
        $this->postJson("/api/v1/proposals/{$p1['uuid']}/status", ['status' => 'accepted'])->assertUnprocessable();
        $this->postJson("/api/v1/proposals/{$p1['uuid']}/status", ['status' => 'sent'])->assertOk();
        $this->patchJson("/api/v1/proposals/{$p1['uuid']}", ['title' => 'Changed'])->assertUnprocessable();
        $this->assertSame('proposal_sent', Deal::where('uuid', $uuid)->first()->stage->value);
        $this->get("/api/v1/proposals/{$p1['uuid']}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->getJson("/api/v1/companies/{$company->uuid}/crm")->assertOk()->assertJsonCount(1, 'data.deals')->assertJsonPath('data.deals.0.stage', 'proposal_sent');
        $this->getJson('/api/v1/deals?status=open')->assertOk()->assertJsonCount(1, 'data.deals')->assertJsonPath('data.stages.8.count', 1);
        $this->getJson('/api/v1/crm/activities/pending')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_permissions(): void
    {
        $company = Company::factory()->create();
        $this->actingAsRole(Role::Analyst);
        $uuid = $this->newDeal($company);

        $this->actingAsRole(Role::Reviewer);
        $this->getJson('/api/v1/deals')->assertOk();
        $this->getJson("/api/v1/deals/{$uuid}")->assertOk();
        $this->postJson('/api/v1/deals', ['company' => $company->uuid])->assertForbidden();
        $this->postJson("/api/v1/deals/{$uuid}/stage", ['stage' => 'qualified'])->assertForbidden();
        $this->patchJson("/api/v1/deals/{$uuid}", ['title' => 'x'])->assertForbidden();
        $this->postJson('/api/v1/crm/activities', ['company' => $company->uuid, 'type' => 'note', 'subject' => 'x'])->assertForbidden();
        $this->postJson("/api/v1/deals/{$uuid}/meetings", ['scheduled_at' => now()->toIso8601String()])->assertForbidden();
        $this->deleteJson("/api/v1/deals/{$uuid}")->assertForbidden();

        $this->get('/crm')->assertOk()->assertInertia(fn ($p) => $p->component('Crm/Pipeline')->has('stages', 12));
        $this->get("/leads/{$company->uuid}")->assertOk()->assertInertia(fn ($p) => $p->has('crmOptions.stages', 12));
    }

    public function test_backfill_is_a_dry_run_by_default_and_idempotent(): void
    {
        $contacted = Company::factory()->create(['commercial_status' => 'contacted']);
        $converted = Company::factory()->create(['commercial_status' => 'converted']);
        Company::factory()->create(['commercial_status' => 'new']);

        $this->artisan('crm:backfill-deals')->assertSuccessful();
        $this->assertSame(0, Deal::count());

        $this->artisan('crm:backfill-deals', ['--apply' => true])->assertSuccessful();
        $this->artisan('crm:backfill-deals', ['--apply' => true])->assertSuccessful();
        $this->assertSame(2, Deal::count());
        $this->assertSame('contacted', Deal::where('company_id', $contacted->id)->first()->stage->value);
        $won = Deal::where('company_id', $converted->id)->first();
        $this->assertSame('won', $won->stage->value);
        $this->assertNull($won->won_amount);
        $this->assertTrue($won->created_by_backfill);
        $this->assertSame(CommercialStatus::Converted, $converted->fresh()->commercial_status);
    }
}
