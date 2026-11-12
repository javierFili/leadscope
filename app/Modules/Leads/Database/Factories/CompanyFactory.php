<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Application\Services\CompanyNormalizer;
use App\Modules\Leads\Domain\Enums\CommercialStatus;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Test-only factory. Uses reserved .example domains. */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        $n = app(CompanyNormalizer::class);
        $name = 'Trattoria '.fake()->unique()->lastName();
        $slug = strtolower(preg_replace('/\W+/', '', $name));
        $phone = '06 '.fake()->numerify('#######');

        return [
            'name' => $name,
            'normalized_name' => $n->normalizeName($name),
            'business_category' => 'restaurant',
            'website' => "https://www.{$slug}.example",
            'website_domain' => "{$slug}.example",
            'phone' => $phone,
            'phone_normalized' => $n->normalizePhone($phone, 'IT'),
            'formatted_address' => fake()->streetAddress().', 00100 Roma RM, Italia',
            'city' => 'Roma',
            'area' => fake()->randomElement(['Trastevere', 'Monti', 'Prenestina', 'Prati', 'Testaccio']),
            'country' => 'IT',
            'latitude' => 41.89 + fake()->randomFloat(4, -0.03, 0.03),
            'longitude' => 12.49 + fake()->randomFloat(4, -0.03, 0.03),
            'commercial_status' => CommercialStatus::New,
        ];
    }

    public function withoutWebsite(): static
    {
        return $this->state(['website' => null, 'website_domain' => null]);
    }

    public function analyzed(int $websiteScore = 50, ?int $opportunity = 60): static
    {
        return $this->state(['website_score' => $websiteScore, 'opportunity_score' => $opportunity, 'last_analyzed_at' => now()]);
    }
}
