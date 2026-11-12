<?php

namespace App\Modules\Core\Presentation\Http\Middleware;

use App\Modules\Core\Support\Locales;
use App\Modules\Core\Support\SharedPropsRegistry;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(private readonly SharedPropsRegistry $registry) {}

    public function share(Request $request): array
    {
        $user = $request->user();

        $shared = [
            'app' => [
                'name' => config('app.name'),
                'locale' => app()->getLocale(),
                'timezone' => config('app.timezone'),
            ],
            'locale' => app()->getLocale(),
            'locales' => Locales::SUPPORTED,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'role_label' => __($user->role->label()),
                    'initials' => $user->initials(),
                    'locale' => $user->locale,
                    'permissions' => $user->permissions(),
                ] : null,
            ],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];

        if ($user) {
            foreach ($this->registry->all() as $key => $resolver) {
                $shared[$key] = $resolver;
            }
        }

        return array_merge(parent::share($request), $shared);
    }
}
