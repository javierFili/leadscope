<?php

namespace App\Modules\Crm\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\Domain\Enums\ActivityType;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Enums\LostReason;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Settings\Application\SettingsDefinition;
use App\Modules\Users\Domain\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class CrmPageController extends Controller
{
    public function pipeline(): Response
    {
        $this->authorize('viewAny', Deal::class);

        return Inertia::render('Crm/Pipeline', self::options() + ['deal' => request()->query('deal')]);
    }

    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'stages' => DealStage::options(),
            'lostReasons' => LostReason::options(),
            'activityTypes' => ActivityType::values(),
            'currencies' => SettingsDefinition::CURRENCIES,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
