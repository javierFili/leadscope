<?php

namespace App\Modules\Compliance\Tests\Feature;

use App\Modules\Compliance\Database\Seeders\ContactabilityRuleSeeder;
use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Compliance\Domain\Models\ContactabilityRule;
use App\Modules\Core\Domain\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactabilityRuleTest extends TestCase
{
    use RefreshDatabase;

    private function eligible(string $country, string $email = 'info@empresa.example'): bool
    {
        return app(CommunicationEligibilityInterface::class)->evaluate(new CommunicationContext($email, null, contactSource: 'website', countryCode: $country))->eligible();
    }

    public function test_seeder_reviews_only_bolivia_and_is_idempotent(): void
    {
        $this->seed(ContactabilityRuleSeeder::class);
        $count = ContactabilityRule::count();
        $this->seed(ContactabilityRuleSeeder::class);
        $this->assertSame($count, ContactabilityRule::count());

        $this->assertSame(['BO'], ContactabilityRule::where('status', 'reviewed')->distinct()->pluck('country_code')->all());
        $this->assertTrue($this->eligible('BO'));
        $this->assertTrue($this->eligible('BO', 'maria.lopez@empresa.example'));
        $this->assertFalse($this->eligible('BO', 'maria@gmail.com')); // personal mailbox: review required
        $this->assertFalse($this->eligible('PE'));                    // draft
        $this->assertFalse($this->eligible('IT'));
    }

    public function test_draft_review_and_versioning(): void
    {
        $this->actingAsRole(Role::Administrator);
        $uuid = $this->postJson('/api/v1/compliance/rules', [
            'country_code' => 'pe', 'channel' => 'email', 'recipient_type' => 'generic_corporate', 'source_type' => 'any',
            'rule' => 'allowed_optout', 'requirements' => ['subject_prefix' => 'PUBLICIDAD'], 'legal_reference' => 'Ley 28493',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.country_code', 'PE')->json('data.uuid');
        $this->assertFalse($this->eligible('PE'));

        // A second draft for the same key is refused.
        $this->postJson('/api/v1/compliance/rules', ['country_code' => 'PE', 'channel' => 'email', 'recipient_type' => 'generic_corporate', 'source_type' => 'any', 'rule' => 'blocked'])
            ->assertUnprocessable();

        // Editing a draft changes it in place; the key never changes.
        $this->putJson("/api/v1/compliance/rules/{$uuid}", ['rule' => 'allowed_optout', 'country_code' => 'XX', 'notes' => 'Checked by owner'])
            ->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.country_code', 'PE');

        $this->postJson("/api/v1/compliance/rules/{$uuid}/review")->assertOk()->assertJsonPath('data.status', 'reviewed');
        $this->assertTrue($this->eligible('PE'));
        $this->assertFalse($this->eligible('PE', 'juan.perez@empresa.example')); // other recipient type: no rule

        // Changing a reviewed rule creates draft v2; v1 keeps applying until v2 is reviewed.
        $v2 = $this->putJson("/api/v1/compliance/rules/{$uuid}", ['rule' => 'consent_required'])->assertOk()
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.status', 'draft')->json('data.uuid');
        $this->assertTrue($this->eligible('PE'));
        $this->postJson("/api/v1/compliance/rules/{$v2}/review")->assertOk();
        $this->assertFalse($this->eligible('PE'));
        $this->assertSame('retired', ContactabilityRule::where('uuid', $uuid)->value('status'));
        $this->postJson("/api/v1/compliance/rules/{$uuid}/review")->assertUnprocessable();

        $this->postJson("/api/v1/compliance/rules/{$v2}/retire", ['reason' => 'Market paused'])->assertOk();
        $this->getJson('/api/v1/compliance/rules?country=pe')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/compliance/rules?country=pe&include_retired=1')->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'compliance.rule_reviewed']);
    }

    public function test_only_rule_managers_change_the_matrix(): void
    {
        $rule = $this->allowContact('PE', status: 'draft');
        $payload = ['country_code' => 'CO', 'channel' => 'email', 'recipient_type' => 'any', 'source_type' => 'any', 'rule' => 'allowed_optout'];

        foreach ([Role::Analyst, Role::Reviewer] as $role) {
            $this->actingAsRole($role);
            $this->getJson('/api/v1/compliance/rules')->assertOk()->assertJsonCount(1, 'data');
            $this->postJson('/api/v1/compliance/rules', $payload)->assertForbidden();
            $this->putJson("/api/v1/compliance/rules/{$rule->uuid}", ['rule' => 'blocked'])->assertForbidden();
            $this->postJson("/api/v1/compliance/rules/{$rule->uuid}/review")->assertForbidden();
            $this->postJson("/api/v1/compliance/rules/{$rule->uuid}/retire", ['reason' => 'x'])->assertForbidden();
        }

        $this->actingAsRole(Role::Administrator);
        $this->postJson('/api/v1/compliance/rules', ['rule' => 'nonsense'])->assertUnprocessable()
            ->assertJsonValidationErrors(['country_code', 'channel', 'recipient_type', 'source_type', 'rule']);
    }

    public function test_check_endpoint_uses_country_and_channel(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $this->allowContact('BO');
        $this->actingAsRole(Role::Analyst);
        $this->postJson('/api/v1/compliance/check', ['email' => 'info@empresa.example', 'country' => 'BO'])->assertOk()->assertJsonPath('data.eligible', true);
        $this->postJson('/api/v1/compliance/check', ['email' => 'info@empresa.example', 'country' => 'BO', 'channel' => 'whatsapp'])->assertJsonPath('data.eligible', false);
        $this->postJson('/api/v1/compliance/check', ['email' => 'info@empresa.example'])->assertJsonPath('data.eligible', false);
    }
}
