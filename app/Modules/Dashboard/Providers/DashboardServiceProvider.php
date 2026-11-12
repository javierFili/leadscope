<?php

namespace App\Modules\Dashboard\Providers;

use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Core\Support\SharedPropsRegistry;
use Illuminate\Support\Facades\Auth;

class DashboardServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Dashboard';
    }

    protected function bootModule(): void
    {
        // Topbar notifications: the user's recently finished background processes.
        $this->app->make(SharedPropsRegistry::class)->add('notifications', fn () => TrackedProcess::query()
            ->where('user_id', Auth::id())->whereIn('status', ['completed', 'failed'])->where('finished_at', '>=', now()->subDays(3))
            ->latest('finished_at')->limit(8)->get()
            ->map(fn (TrackedProcess $p) => [
                'id' => $p->uuid, 'label' => $p->displayLabel(), 'status' => $p->status->value, 'finished_at' => $p->finished_at?->toIso8601String(),
                'unread' => $p->finished_at?->gt(now()->subHours(6)) ?? false,
            ])->all());
    }
}
