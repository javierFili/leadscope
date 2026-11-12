<?php

namespace App\Modules\Core\Presentation\Http\Middleware;

use App\Modules\Core\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Interface language: user preference → session (guests) → Settings › General → config.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $candidates = [
            $request->user()?->locale,
            $request->hasSession() ? $request->session()->get('locale') : null,
            function_exists('settings') ? settings('general.language') : null,
            config('app.locale'),
        ];
        foreach ($candidates as $locale) {
            if (Locales::isSupported($locale)) {
                app()->setLocale($locale);
                break;
            }
        }

        return $next($request);
    }
}
