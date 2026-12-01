<?php

namespace App\Modules\Leads\Tests\Feature;

use App\Modules\Compliance\Application\ComplianceService;
use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyContact;
use App\Modules\Leads\Domain\Models\CompanyPerson;
use App\Modules\WebsiteAnalysis\Application\Services\PublishedPeopleExtractor;
use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use App\Modules\WebsiteAnalysis\Jobs\DiscoverPublishedPeopleJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContactIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_have_origin_source_dates_and_channels_keep_provenance(): void
    {
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create(['country' => 'BO']);

        $this->postJson("/api/v1/companies/{$company->uuid}/people", ['full_name' => 'Ana Rojas', 'job_title' => 'Gerente General', 'origin' => 'published_official'])
            ->assertUnprocessable(); // published needs the URL where it was found
        $this->postJson("/api/v1/companies/{$company->uuid}/people", ['full_name' => 'Ana Rojas', 'origin' => 'inferred', 'source_reference' => 'x'])->assertUnprocessable();
        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/people", ['full_name' => 'Ana Rojas', 'job_title' => 'Gerente General', 'origin' => 'published_official', 'source_reference' => 'https://andina.example/equipo'])
            ->assertCreated()->assertJsonPath('data.role_code', 'general_manager')->assertJsonPath('data.origin', 'published_official')->json('data.uuid');
        $person = CompanyPerson::where('uuid', $uuid)->first();
        $this->assertNotNull($person->obtained_at);
        $this->assertTrue($person->expires_at->between(now()->addDays(729), now()->addDays(731)));

        $this->postJson("/api/v1/companies/{$company->uuid}/people/{$uuid}/channels", ['type' => 'email', 'value' => 'ana.rojas@andina.example'])->assertCreated()
            ->assertJsonPath('data.origin', 'published_official')->assertJsonPath('data.verification_status', 'unverified')->assertJsonPath('data.subject_type', 'named_professional');
        $this->getJson("/api/v1/companies/{$company->uuid}/people")->assertOk()->assertJsonCount(1, 'data.people')->assertJsonCount(1, 'data.people.0.contacts');

        // Removing a person removes their personal data and channels.
        $this->deleteJson("/api/v1/companies/{$company->uuid}/people/{$uuid}")->assertOk();
        $this->assertSame('[removed]', CompanyPerson::withTrashed()->where('uuid', $uuid)->value('full_name'));
        $this->assertSame(0, CompanyContact::where('value', 'ana.rojas@andina.example')->count());

        $this->actingAsRole(Role::Reviewer);
        $this->postJson("/api/v1/companies/{$company->uuid}/people", ['full_name' => 'X Y', 'origin' => 'manual'])->assertForbidden();
    }

    public function test_no_inferred_email_appears_as_verified(): void
    {
        $company = Company::factory()->create(['country' => 'BO']);
        $service = app(CompanyService::class);
        $contact = $service->addContact($company, ContactType::Email, 'ventas@andina.example', 'inferred pattern');
        $this->assertSame('inferred', $contact->origin);
        $this->assertSame('unverified', $contact->verification_status);
        $this->assertSame('generic_corporate', $contact->subject_type);
        $this->assertNull($contact->verified_at);
        $this->assertTrue($contact->expires_at->isFuture()); // inferred data has a short retention

        $this->assertThrows(fn () => $service->verifyContact($contact, ''), BusinessRuleException::class);
        $service->verifyContact($contact, 'reply_received');
        $this->assertSame('reply_received', $contact->fresh()->verification_method);
        $this->assertSame(0, CompanyContact::where('origin', 'inferred')->where('verification_status', 'verified')->whereNull('verification_method')->count());
    }

    public function test_backfill_and_retention(): void
    {
        $company = Company::factory()->create(['country' => 'BO']);
        $old = $company->contacts()->create(['type' => 'email', 'value' => 'info@andina.example', 'normalized_value' => 'info@andina.example', 'source' => 'website', 'verified_at' => now()]);
        $this->artisan('leads:backfill-contact-provenance')->assertSuccessful();
        $this->assertNull($old->fresh()->origin);
        $this->artisan('leads:backfill-contact-provenance', ['--apply' => true])->assertSuccessful();
        $old->refresh();
        $this->assertSame(['published_official', 'verified', 'manual', 'BO', 'generic_corporate'], [$old->origin, $old->verification_status, $old->verification_method, $old->country_code, $old->subject_type]);

        $person = CompanyPerson::create(['company_id' => $company->id, 'full_name' => 'Luis Paz', 'origin' => 'provider_authorized', 'source' => 'provider', 'obtained_at' => now()->subYears(2), 'expires_at' => now()->subDay()]);
        $this->artisan('leads:enforce-contact-retention', ['--dry-run' => true])->assertSuccessful();
        $this->assertFalse($person->fresh()->trashed());
        $this->artisan('leads:enforce-contact-retention')->assertSuccessful();
        $this->assertTrue(CompanyPerson::withTrashed()->find($person->id)->trashed());
        $this->assertSame('[removed]', CompanyPerson::withTrashed()->find($person->id)->full_name);
    }

    public function test_phone_and_profile_suppression_block_their_channels(): void
    {
        $this->allowContact('BO', channel: 'phone');
        $this->allowContact('BO', channel: 'linkedin_manual');
        $eligibility = app(CommunicationEligibilityInterface::class);
        $check = fn (string $channel, ?string $phone = null, ?string $profile = null) => $eligibility->evaluate(new CommunicationContext(null, null, $channel, contactSource: 'website', countryCode: 'BO', phone: $phone, profileUrl: $profile));

        $this->assertTrue($check('phone', '+591 3 3334444')->eligible());
        app(ComplianceService::class)->suppress(null, null, 'Asked not to be called', 'manual', '+591 3 3334444', null, 'phone', 'BO');
        $this->assertFalse($check('phone', '+591 3 3334444')->eligible());

        $this->assertTrue($check('linkedin_manual', null, 'https://www.linkedin.com/in/ana-rojas/')->eligible());
        app(ComplianceService::class)->suppress(null, null, 'Opted out', 'manual', null, 'https://linkedin.com/in/ana-rojas');
        $this->assertFalse($check('linkedin_manual', null, 'https://www.linkedin.com/in/ana-rojas/')->eligible());
        $this->assertFalse($check('phone')->eligible()); // no recipient
    }

    public function test_matrix_uses_the_recipient_type_and_origin_of_the_contact(): void
    {
        $this->allowContact('BO', recipientType: 'generic_corporate');
        $company = Company::factory()->create(['country' => 'BO']);
        $generic = app(CompanyService::class)->addContact($company, ContactType::Email, 'info@andina.example', 'website');
        $named = app(CompanyService::class)->addContact($company, ContactType::Email, 'ana.rojas@andina.example', 'website');
        $eligibility = app(CommunicationEligibilityInterface::class);
        $ctx = fn (CompanyContact $c) => new CommunicationContext($c->value, $company->id, contactSource: $c->source, countryCode: $c->country_code, recipientType: $c->subject_type, sourceType: $c->origin);
        $this->assertTrue($eligibility->evaluate($ctx($generic))->eligible());
        $this->assertFalse($eligibility->evaluate($ctx($named))->eligible()); // only generic mailboxes are allowed by this rule
    }

    public function test_published_people_extractor_and_discovery_endpoint(): void
    {
        $html = '<html><body><nav>Inicio</nav><h2>Nuestro equipo</h2>'
            .'<div><h3>Ana María Rojas</h3><p>Gerente General</p></div>'
            .'<div><h3>Carlos Pérez</h3><p>Jefe de Sistemas</p></div>'
            .'<p>Luis Gómez - Director Comercial</p><p>Bienvenidos a nuestra empresa líder</p>'
            .'<script type="application/ld+json">{"@type":"Person","name":"Sofía Vargas","jobTitle":"CEO"}</script></body></html>';
        $people = (new PublishedPeopleExtractor)->extract(new FetchedPage('https://andina.example/equipo', 'https://andina.example/equipo', 200, ['content-type' => 'text/html'], $html, [], false));
        $names = array_column($people, 'full_name');
        sort($names);
        $this->assertSame(['Ana María Rojas', 'Carlos Pérez', 'Luis Gómez', 'Sofía Vargas'], $names);

        Queue::fake();
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();
        $this->postJson("/api/v1/companies/{$company->uuid}/people/discover")->assertAccepted();
        Queue::assertPushedOn('analysis', DiscoverPublishedPeopleJob::class);
        $this->assertDatabaseHas('tracked_processes', ['type' => 'people_discovery', 'company_id' => $company->id]);
    }
}
