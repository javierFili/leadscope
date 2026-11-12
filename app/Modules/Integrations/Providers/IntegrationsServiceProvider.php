<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Application\SensitiveDataMasker;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\Integrations\Infrastructure\Anthropic\ClaudeClient;

class IntegrationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Integrations';
    }

    protected function registerModule(): void
    {
        $this->app->singleton(SensitiveDataMasker::class);
        $this->app->singleton(IntegrationHttpClient::class);
        $this->app->singleton(UsageRecorder::class);
        // Swap this binding to use another LLM provider.
        $this->app->bind(StructuredGeneratorInterface::class, ClaudeClient::class);
    }
}
