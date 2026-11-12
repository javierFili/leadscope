<?php

namespace App\Modules\AIAnalysis\Providers;

use App\Modules\AIAnalysis\Console\SyncPromptsCommand;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Listeners\RunAiAfterWebsiteAnalysis;
use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

class AIAnalysisServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'AIAnalysis';
    }

    protected function bootModule(): void
    {
        Route::bind('aiAnalysis', fn (string $v) => AiAnalysis::where('uuid', $v)->firstOrFail());
        Event::listen(WebsiteAnalysisCompleted::class, RunAiAfterWebsiteAnalysis::class);
        if ($this->app->runningInConsole()) {
            $this->commands([SyncPromptsCommand::class]);
        }
    }
}
