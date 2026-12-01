<?php

namespace App\Modules\Integrations\Database\Seeders;

use App\Modules\Integrations\Domain\Models\ProviderBudget;
use App\Modules\Integrations\Domain\Models\ProviderPrice;
use Illuminate\Database\Seeder;

/**
 * Reference prices (checked 2026-11-30 on the official pages below) and the owner's
 * monthly budgets (2026-11-30: DeepSeek 20 USD, Google Places 10 USD, ~30 USD in total).
 * Idempotent: prices are keyed by (provider, sku, effective_from); budgets are only
 * created when missing, so edits made in the application are never overwritten.
 *
 *   php artisan db:seed --class='App\Modules\Integrations\Database\Seeders\CostControlSeeder' --force
 */
class CostControlSeeder extends Seeder
{
    private const EFFECTIVE_FROM = '2026-11-30';

    private const PLACES_URL = 'https://developers.google.com/maps/billing-and-pricing/pricing';

    private const DEEPSEEK_URL = 'https://api-docs.deepseek.com/quick_start/pricing';

    private const ANTHROPIC_URL = 'https://platform.claude.com/docs/en/about-claude/pricing';

    public function run(): void
    {
        foreach ($this->prices() as [$provider, $sku, $unit, $cost, $free, $url, $notes]) {
            ProviderPrice::query()->updateOrCreate(
                ['provider' => $provider, 'sku' => $sku, 'effective_from' => self::EFFECTIVE_FROM],
                ['unit' => $unit, 'unit_cost_usd' => $cost, 'free_units_per_month' => $free, 'source_url' => $url, 'verified_at' => self::EFFECTIVE_FROM, 'notes' => $notes],
            );
        }

        foreach ([
            ['global', 30, 70],
            ['deepseek', 20, 70],
            ['google_places', 10, 70],
        ] as [$scope, $limit, $alert]) {
            ProviderBudget::query()->firstOrCreate(['scope' => $scope], ['monthly_limit_usd' => $limit, 'alert_threshold_pct' => $alert, 'active' => true]);
        }
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: float, 4: ?int, 5: ?string, 6: ?string}> */
    private function prices(): array
    {
        $mtok = fn (float $usdPerMillion) => $usdPerMillion / 1_000_000;
        $k = fn (float $usdPerThousand) => $usdPerThousand / 1000;

        return [
            // Google Places API (New): USD per 1,000 calls, 0–100k tier, monthly free calls per SKU.
            ['google_places', 'text_search_essentials', 'request', 0.0, null, self::PLACES_URL, 'IDs Only: free and unlimited'],
            ['google_places', 'text_search_pro', 'request', $k(32), 5000, self::PLACES_URL, null],
            ['google_places', 'text_search_enterprise', 'request', $k(35), 1000, self::PLACES_URL, null],
            ['google_places', 'nearby_search_pro', 'request', $k(32), 5000, self::PLACES_URL, null],
            ['google_places', 'nearby_search_enterprise', 'request', $k(35), 1000, self::PLACES_URL, null],
            ['google_places', 'place_details_essentials', 'request', $k(5), 10000, self::PLACES_URL, null],
            ['google_places', 'place_details_pro', 'request', $k(17), 5000, self::PLACES_URL, null],
            ['google_places', 'place_details_enterprise', 'request', $k(20), 1000, self::PLACES_URL, null],
            // PageSpeed Insights: no direct charge (quota-limited).
            ['pagespeed', 'pagespeed_run', 'request', 0.0, null, 'https://developers.google.com/speed/docs/insights/v5/get-started', 'Free API (daily quota)'],
            // DeepSeek: PEAK prices (off-peak is half) — conservative.
            ['deepseek', 'deepseek-flash:input', 'input_tokens', $mtok(0.30), null, self::DEEPSEEK_URL, 'Cache miss, peak'],
            ['deepseek', 'deepseek-flash:input_cache_hit', 'cache_read_tokens', $mtok(0.006), null, self::DEEPSEEK_URL, 'Cache hit, peak'],
            ['deepseek', 'deepseek-flash:output', 'output_tokens', $mtok(1.20), null, self::DEEPSEEK_URL, 'Peak'],
            ['deepseek', 'deepseek-v4-pro:input', 'input_tokens', $mtok(1.32), null, self::DEEPSEEK_URL, 'Cache miss, peak'],
            ['deepseek', 'deepseek-v4-pro:input_cache_hit', 'cache_read_tokens', $mtok(0.044), null, self::DEEPSEEK_URL, 'Cache hit, peak'],
            ['deepseek', 'deepseek-v4-pro:output', 'output_tokens', $mtok(3.96), null, self::DEEPSEEK_URL, 'Peak'],
            // Anthropic Claude (first-party API).
            ['anthropic', 'claude-haiku-5-5:input', 'input_tokens', $mtok(0.10), null, self::ANTHROPIC_URL, 'Prompts up to 100K tokens'],
            ['anthropic', 'claude-haiku-5-5:output', 'output_tokens', $mtok(0.50), null, self::ANTHROPIC_URL, 'Prompts up to 100K tokens'],
            ['anthropic', 'claude-sonnet-5-5:input', 'input_tokens', $mtok(2.0), null, self::ANTHROPIC_URL, null],
            ['anthropic', 'claude-sonnet-5-5:output', 'output_tokens', $mtok(10.0), null, self::ANTHROPIC_URL, null],
            ['anthropic', 'claude-opus-5-5:input', 'input_tokens', $mtok(4.0), null, self::ANTHROPIC_URL, null],
            ['anthropic', 'claude-opus-5-5:output', 'output_tokens', $mtok(20.0), null, self::ANTHROPIC_URL, null],
            ['anthropic', 'claude-fable-5-2:input', 'input_tokens', $mtok(8.0), null, self::ANTHROPIC_URL, null],
            ['anthropic', 'claude-fable-5-2:output', 'output_tokens', $mtok(40.0), null, self::ANTHROPIC_URL, null],
        ];
    }
}
