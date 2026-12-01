<?php

namespace App\Modules\Integrations\Tests\Feature;

use App\Modules\AIAnalysis\Application\Services\AiAnalysisRunner;
use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Jobs\RunAiAnalysisJob;
use App\Modules\AIAnalysis\Tests\ClaudeFixtures;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Integrations\Application\BudgetGuard;
use App\Modules\Integrations\Application\LlmGateway;
use App\Modules\Integrations\Application\PriceBook;
use App\Modules\Integrations\Application\UsageContext;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Database\Seeders\CostControlSeeder;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\Exceptions\BudgetExceededException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use App\Modules\Integrations\Domain\Models\ProviderBudget;
use App\Modules\Integrations\Domain\Models\ProviderPrice;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;
use App\Modules\Integrations\Infrastructure\DeepSeek\DeepSeekClient;
use App\Modules\Integrations\Infrastructure\GooglePlaces\GooglePlacesClient;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Settings\Application\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Phase 0.7 (prices, budgets, usage attribution) and 0.8 (providers and analysis tiers). */
class CostControlTest extends TestCase
{
    use ClaudeFixtures, RefreshDatabase;

    private array $schema = ['type' => 'object', 'required' => ['summary'], 'properties' => ['summary' => ['type' => 'string']]];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        $this->seed(CostControlSeeder::class);
    }

    private function budget(string $scope, float $limit, int $alert = 70, bool $active = true): void
    {
        ProviderBudget::query()->updateOrCreate(['scope' => $scope], ['monthly_limit_usd' => $limit, 'alert_threshold_pct' => $alert, 'active' => $active]);
    }

    private function spend(string $provider, float $usd): void
    {
        ProviderUsageLog::create(['provider' => $provider, 'operation' => 'test', 'unit' => 'request', 'quantity' => 1, 'estimated_cost_usd' => $usd]);
    }

    private function deepseekBody(array|string $json, string $finish = 'stop', array $usage = ['prompt_tokens' => 1000, 'prompt_cache_hit_tokens' => 200, 'prompt_cache_miss_tokens' => 800, 'completion_tokens' => 300]): array
    {
        return ['id' => 'ds-1', 'model' => 'deepseek-v4-pro', 'choices' => [['finish_reason' => $finish, 'message' => ['role' => 'assistant', 'content' => is_string($json) ? $json : json_encode($json)]]], 'usage' => $usage];
    }

    private function useProvider(string $provider): void
    {
        app(SettingsRepository::class)->updateGroup('ai', ['provider' => $provider]);
    }

    public function test_price_book_applies_free_units_and_unknown_price_stays_null(): void
    {
        $prices = app(PriceBook::class);
        // text_search_pro: 32 USD / 1000 with 5000 free calls per month.
        $this->assertSame(0.0, $prices->cost('google_places', 'text_search_pro', 1, 0));
        $this->assertSame(0.032, $prices->cost('google_places', 'text_search_pro', 2, 4999)); // 1 free + 1 billable
        $this->assertNull($prices->cost('google_places', 'unknown_sku', 1));

        // The newest effective price applies; a future price does not.
        ProviderPrice::create(['provider' => 'deepseek', 'sku' => 'deepseek-flash:output', 'unit' => 'output_tokens', 'unit_cost_usd' => 9.0, 'effective_from' => now()->addMonth()->toDateString()]);
        $this->assertEqualsWithDelta(1.20 / 1_000_000, $prices->unitCost('deepseek', 'deepseek-flash:output'), 1e-12);
    }

    public function test_usage_recorder_prices_skus_and_attributes_cost(): void
    {
        $company = Company::factory()->create();
        app(UsageContext::class)->within($company->id, null, 'deep', function () {
            app(UsageRecorder::class)->record('deepseek', 'x', 'output_tokens', 1_000_000, sku: 'deepseek-v4-pro:output');
            app(UsageRecorder::class)->record('deepseek', 'x', 'input_tokens', 10, sku: 'not-priced:input');
        });
        app(UsageRecorder::class)->record('deepseek', 'y', 'request', 1, 0.5);

        $priced = ProviderUsageLog::where('sku', 'deepseek-v4-pro:output')->first();
        $this->assertEqualsWithDelta(3.96, $priced->estimated_cost_usd, 1e-6);
        $this->assertSame($company->id, $priced->company_id);
        $this->assertSame('deep', $priced->tier);
        $this->assertNull(ProviderUsageLog::where('sku', 'not-priced:input')->value('estimated_cost_usd')); // unknown, never zero
        $this->assertNull(ProviderUsageLog::where('operation', 'y')->value('company_id'));                 // context restored
    }

    public function test_budget_guard_blocks_provider_and_global_limits_and_alerts_once(): void
    {
        $guard = app(BudgetGuard::class);
        $this->budget('deepseek', 1.0);
        $this->budget(ProviderBudget::GLOBAL, 2.0);

        $this->spend('deepseek', 0.8);
        $this->assertTrue($guard->canSpend('deepseek', 0.1));
        $this->assertDatabaseHas('activity_logs', ['action' => 'budget.threshold']);
        $this->assertFalse($guard->canSpend('deepseek', 0.3));

        $this->spend('google_places', 1.1);                      // global: 1.9 of 2.0
        $this->assertFalse($guard->canSpend('anthropic', 0.2));  // no provider budget, but the global one applies
        $this->budget(ProviderBudget::GLOBAL, 2.0, active: false);
        $this->assertTrue($guard->canSpend('anthropic', 0.2));

        // One alert per scope and month: repeated refusals do not flood the activity log.
        $alerts = fn () => \DB::table('activity_logs')->where('action', 'budget.exceeded')->count();
        $this->assertGreaterThan(0, $alerts());
        $before = $alerts();
        $this->spend('deepseek', 5);
        $this->assertFalse($guard->canSpend('deepseek'));
        $this->assertFalse($guard->canSpend('deepseek'));
        $this->assertSame($before, $alerts());

        // Spending of previous months does not count.
        ProviderUsageLog::query()->update(['created_at' => now()->subMonths(2)]);
        $this->assertTrue($guard->canSpend('deepseek', 0.5));
    }

    public function test_exhausted_budget_blocks_the_llm_call_before_any_http_request(): void
    {
        Http::fake();
        $this->useProvider('deepseek');
        $this->budget('deepseek', 0.01);
        $this->spend('deepseek', 0.01);

        try {
            app(LlmGateway::class)->generate(new StructuredGenerationRequest('sys', 'prompt', $this->schema, 'executive_summary'));
            $this->fail('Budget not enforced');
        } catch (BudgetExceededException $e) {
            $this->assertFalse($e->retryable);
            $this->assertStringContainsString('Monthly budget reached', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_exhausted_budget_fails_the_ai_analysis_without_calling_the_api_and_the_crm_keeps_working(): void
    {
        Queue::fake();
        Http::fake();
        $this->useProvider('anthropic');
        $this->budget('anthropic', 1.0);
        $this->spend('anthropic', 1.0);
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();

        $uuid = $this->postJson("/api/v1/companies/{$company->uuid}/ai-analyses", ['type' => 'executive_summary'])->assertStatus(202)->json('data.uuid');
        $ai = AiAnalysis::where('uuid', $uuid)->first();
        (new RunAiAnalysisJob($ai->id))->withFakeQueueInteractions()->handle(app(AiAnalysisRunner::class));

        $this->assertSame('failed', $ai->fresh()->status->value);
        $this->assertStringContainsString('Monthly budget reached', $ai->fresh()->error_message);
        Http::assertNothingSent();
        $this->get("/leads/{$company->uuid}")->assertOk();
        $this->patchJson("/api/v1/companies/{$company->uuid}", ['name' => 'Renamed SRL'])->assertOk();
    }

    public function test_tiers_resolve_model_effort_and_max_tokens_per_provider(): void
    {
        $gateway = app(LlmGateway::class);
        $req = new StructuredGenerationRequest('s', 'p', $this->schema, 'op');

        $basic = $gateway->resolve($req->with(['tier' => 'basic']), 'deepseek');
        $this->assertSame(['deepseek-flash', 4000, false], [$basic->model, $basic->maxTokens, $basic->thinking]);
        $deep = $gateway->resolve($req->with(['tier' => 'deep']), 'deepseek');
        $this->assertSame(['deepseek-v4-pro', 32000, true, 'high'], [$deep->model, $deep->maxTokens, $deep->thinking, $deep->effort]);

        $this->assertSame('claude-haiku-5-5', $gateway->resolve($req->with(['tier' => 'basic']), 'anthropic')->model);
        $this->assertNotNull($gateway->resolve($req, 'anthropic')->model); // standard → Settings › AI model
        $this->assertSame('standard', $gateway->resolve($req, 'deepseek')->tier);

        // Explicit request values win over the tier.
        $this->assertSame(123, $gateway->resolve($req->with(['tier' => 'deep', 'maxTokens' => 123]), 'deepseek')->maxTokens);

        // Worst-case estimate: input chars / 4 + max output tokens.
        $estimate = $gateway->estimateCost('deepseek', $deep);
        $this->assertGreaterThan(32000 * 3.96 / 1_000_000, $estimate);
    }

    public function test_invalid_tier_is_refused_and_tier_is_stored(): void
    {
        Queue::fake();
        $this->actingAsRole(Role::Analyst);
        $company = Company::factory()->create();
        $this->assertSame('standard', AiAnalysis::where('uuid', $this->postJson("/api/v1/companies/{$company->uuid}/ai-analyses", ['type' => 'executive_summary'])->assertStatus(202)->json('data.uuid'))->value('tier'));

        $this->expectException(BusinessRuleException::class);
        app(AiAnalysisService::class)->request(AiAnalysisType::ExecutiveSummary, $company, null, ['tier' => 'ultra']);
    }

    public function test_deepseek_sends_json_mode_with_schema_and_records_priced_usage(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response($this->deepseekBody(['summary' => 'Ok']))]);
        $this->useProvider('deepseek');

        $result = app(LlmGateway::class)->generate(new StructuredGenerationRequest('sys', 'prompt', $this->schema, 'executive_summary', tier: 'deep'));

        $this->assertSame(['summary' => 'Ok'], $result->data);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.deepseek.com/chat/completions'
            && $r->hasHeader('Authorization', 'Bearer test-deepseek-key')
            && $r['response_format'] === ['type' => 'json_object']
            && $r['model'] === 'deepseek-v4-pro' && $r['thinking'] === ['type' => 'enabled'] && $r['reasoning_effort'] === 'high'
            && str_contains($r['messages'][0]['content'], '<json_schema>'));

        $logs = ProviderUsageLog::where('provider', 'deepseek')->get()->keyBy('sku');
        $this->assertSame(800, $logs['deepseek-v4-pro:input']->quantity);
        $this->assertSame(200, $logs['deepseek-v4-pro:input_cache_hit']->quantity);
        $this->assertEqualsWithDelta(300 * 3.96 / 1_000_000, $logs['deepseek-v4-pro:output']->estimated_cost_usd, 1e-9);
    }

    public function test_deepseek_rejects_invalid_truncated_or_empty_answers(): void
    {
        $client = app(DeepSeekClient::class);
        $req = new StructuredGenerationRequest('sys', 'prompt', $this->schema, 'op', model: 'deepseek-flash');
        $cases = [
            [$this->deepseekBody(['other' => 1]), 'schema validation failed', false],
            [$this->deepseekBody(['summary' => 'x'], 'length'), 'truncated', false],
            [$this->deepseekBody(''), 'empty answer', true],
            [$this->deepseekBody("```json\n{\"summary\": 3}\n```"), 'schema validation failed', false],
        ];
        // Http::fake keeps the first matching fake, so one sequence drives every case.
        $sequence = Http::sequence();
        foreach ($cases as [$body]) {
            $sequence->push($body);
        }
        $sequence->push($this->deepseekBody("```json\n{\"summary\": \"ok\"}\n```")); // code fences around a valid object are tolerated
        Http::fake(['api.deepseek.com/*' => $sequence]);

        foreach ($cases as [, $message, $retryable]) {
            try {
                $client->generate($req);
                $this->fail("Accepted: {$message}");
            } catch (ProviderResponseException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
                $this->assertSame($retryable, $e->retryable);
            }
        }
        $this->assertSame('ok', $client->generate($req)->data['summary']);
    }

    public function test_deepseek_without_balance_explains_the_problem(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response(['error' => ['message' => 'Insufficient Balance']], 402)]);
        $this->expectExceptionMessage('no balance left');
        app(DeepSeekClient::class)->generate(new StructuredGenerationRequest('sys', 'prompt', $this->schema, 'op'));
    }

    public function test_google_places_records_the_sku_implied_by_the_field_mask(): void
    {
        $this->assertSame('text_search_essentials', GooglePlacesClient::sku('text_search', ['places.id']));
        $this->assertSame('text_search_pro', GooglePlacesClient::sku('text_search', ['places.id', 'places.displayName']));
        $this->assertSame('place_details_enterprise', GooglePlacesClient::sku('place_details', ['displayName', 'websiteUri']));

        Http::fake(['places.googleapis.com/*' => Http::response(['places' => []])]);
        app(GooglePlacesClient::class)->textSearch(['textQuery' => 'ferretería santa cruz']);
        $log = ProviderUsageLog::where('provider', 'google_places')->firstOrFail();
        $this->assertStringStartsWith('text_search_', $log->sku);
        $this->assertNotNull($log->unit_cost_usd);

        $this->budget('google_places', 0.0);
        $this->spend('google_places', 0.01);
        Http::fake();
        $this->expectException(BudgetExceededException::class);
        app(GooglePlacesClient::class)->textSearch(['textQuery' => 'x']);
    }

    public function test_budget_api_permissions_validation_and_audit(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->putJson('/api/v1/integrations/budgets/deepseek', ['monthly_limit_usd' => 5, 'alert_threshold_pct' => 80, 'active' => true])->assertForbidden();

        $this->actingAsRole(Role::Administrator);
        $this->putJson('/api/v1/integrations/budgets/unknown', ['monthly_limit_usd' => 5, 'alert_threshold_pct' => 80, 'active' => true])->assertNotFound();
        $this->putJson('/api/v1/integrations/budgets/deepseek', ['monthly_limit_usd' => -1, 'alert_threshold_pct' => 0, 'active' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['monthly_limit_usd', 'alert_threshold_pct']);
        $this->putJson('/api/v1/integrations/budgets/deepseek', ['monthly_limit_usd' => 5, 'alert_threshold_pct' => 80, 'active' => true])->assertOk();
        $this->assertSame(5.0, (float) ProviderBudget::where('scope', 'deepseek')->value('monthly_limit_usd'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'integration.budget_saved']);
        $this->get('/integrations')->assertOk();
    }
}
