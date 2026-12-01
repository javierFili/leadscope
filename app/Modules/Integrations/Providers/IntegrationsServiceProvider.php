<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Integrations\Application\BudgetGuard;
use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Application\LlmGateway;
use App\Modules\Integrations\Application\PriceBook;
use App\Modules\Integrations\Application\SensitiveDataMasker;
use App\Modules\Integrations\Application\UsageContext;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Console\IntegrationsSmokeCommand;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;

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
        $this->app->singleton(PriceBook::class);
        $this->app->singleton(BudgetGuard::class);
        // Singleton like CorrelationContext; UsageContext::within() always restores the previous attribution.
        $this->app->singleton(UsageContext::class);
        // The gateway delegates to the LLM provider chosen in Settings › AI (DeepSeek or Anthropic Claude).
        $this->app->bind(StructuredGeneratorInterface::class, LlmGateway::class);

        if ($this->app->runningInConsole()) {
            $this->commands([IntegrationsSmokeCommand::class]);
        }
    }
}
