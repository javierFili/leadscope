<?php

namespace App\Modules\Leads\Tests\Feature;

use App\Modules\Leads\Application\Services\DuplicateDetector;
use App\Modules\Leads\Domain\DTOs\CompanyData;
use App\Modules\Leads\Domain\DTOs\DuplicateMatch;
use App\Modules\Leads\Domain\Enums\MatchClassification;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuplicateDetectorTest extends TestCase
{
    use RefreshDatabase;

    private function existing(): Company
    {
        return Company::factory()->create([
            'name' => 'Trattoria Da Mario', 'normalized_name' => 'trattoria da mario',
            'website' => 'https://www.damario.example', 'website_domain' => 'damario.example',
            'phone' => '06 1234567', 'phone_normalized' => '+39061234567',
            'google_place_id' => 'place-123', 'latitude' => 41.9000, 'longitude' => 12.5000,
            'formatted_address' => 'Via Roma 1, 00100 Roma', 'city' => 'Roma',
        ]);
    }

    private function detect(array $data): DuplicateMatch
    {
        return app(DuplicateDetector::class)->find(CompanyData::fromArray($data));
    }

    public function test_same_place_id_is_confirmed(): void
    {
        $company = $this->existing();
        $match = $this->detect(['name' => 'Totally different', 'google_place_id' => 'place-123']);
        $this->assertSame(MatchClassification::ConfirmedMatch, $match->classification);
        $this->assertTrue($match->company->is($company));
    }

    public function test_domain_plus_similar_name_is_confirmed(): void
    {
        $this->existing();
        $match = $this->detect(['name' => 'Da Mario Trattoria', 'website' => 'http://damario.example/menu', 'city' => 'Roma']);
        $this->assertSame(MatchClassification::ConfirmedMatch, $match->classification);
    }

    public function test_phone_plus_similar_name_is_confirmed(): void
    {
        $this->existing();
        $match = $this->detect(['name' => 'Trattoria da Mario', 'phone' => '+39 06 1234567', 'country' => 'IT']);
        $this->assertSame(MatchClassification::ConfirmedMatch, $match->classification);
    }

    public function test_only_phone_match_is_possible_not_confirmed(): void
    {
        $this->existing();
        $match = $this->detect(['name' => 'Gelateria Luna', 'phone' => '06 1234567', 'country' => 'IT']);
        $this->assertSame(MatchClassification::PossibleMatch, $match->classification);
    }

    public function test_similar_name_nearby_without_identifiers_is_possible(): void
    {
        $this->existing();
        $match = $this->detect(['name' => 'Trattoria Mario', 'latitude' => 41.9007, 'longitude' => 12.5, 'city' => 'Roma']);
        $this->assertSame(MatchClassification::PossibleMatch, $match->classification);
        $this->assertNotEmpty($match->reasons);
    }

    public function test_shared_social_domain_is_not_a_signal(): void
    {
        Company::factory()->create(['website' => 'https://facebook.com/x', 'website_domain' => 'facebook.com', 'name' => 'Bar Uno', 'normalized_name' => 'bar uno']);
        $match = $this->detect(['name' => 'Pizzeria Due', 'website' => 'https://facebook.com/y']);
        $this->assertSame(MatchClassification::DifferentCompany, $match->classification);
    }

    public function test_unrelated_company_is_different(): void
    {
        $this->existing();
        $match = $this->detect(['name' => 'Sushi Zen', 'phone' => '06 9999999', 'website' => 'https://sushizen.example', 'latitude' => 41.95, 'longitude' => 12.45]);
        $this->assertSame(MatchClassification::DifferentCompany, $match->classification);
        $this->assertNull($match->company);
    }
}
