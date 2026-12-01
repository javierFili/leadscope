<?php

namespace Database\Seeders;

use App\Modules\AIAnalysis\Application\Services\DefinitionRegistry;
use App\Modules\Compliance\Database\Seeders\ContactabilityRuleSeeder;
use App\Modules\Discovery\Database\Seeders\DiscoveryCitySeeder;
use App\Modules\Integrations\Database\Seeders\CostControlSeeder;
use App\Modules\Outreach\Database\Seeders\EmailTemplateSeeder;
use App\Modules\Scoring\Application\ScoreProfileRepository;
use Illuminate\Database\Seeder;

/**
 * Seeds REFERENCE DATA only (templates, scoring profiles, prompt versions).
 * No fictitious companies are created: leads come from real providers.
 * Create the first administrator with: php artisan users:create-admin you@example.com
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(EmailTemplateSeeder::class);
        $this->call(DiscoveryCitySeeder::class);
        $this->call(CostControlSeeder::class);
        $this->call(ContactabilityRuleSeeder::class);

        $profiles = app(ScoreProfileRepository::class);
        $profiles->get('website');
        $profiles->get('opportunity');

        $registry = app(DefinitionRegistry::class);
        foreach ($registry->all() as $definition) {
            $registry->register($definition);
        }
    }
}
