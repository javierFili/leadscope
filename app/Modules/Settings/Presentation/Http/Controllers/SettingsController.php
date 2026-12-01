<?php

namespace App\Modules\Settings\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Application\SettingsDefinition;
use App\Modules\Settings\Application\SettingsRepository;
use App\Modules\Settings\Presentation\Http\Requests\UpdateSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(SettingsRepository $settings): Response
    {
        Gate::authorize('settings.manage');

        return Inertia::render('Settings/Index', [
            'values' => collect(array_keys(SettingsDefinition::all()))->mapWithKeys(fn ($g) => [$g => $settings->group($g)]),
            'options' => [
                'providers' => array_keys(config('discovery.providers')),
                'models' => config('anthropic.available_models'),
                'llm_providers' => config('llm.providers'),
                'llm_tiers' => config('llm.tiers'),
                'currencies' => SettingsDefinition::CURRENCIES,
                'categories' => array_map(fn ($l) => __($l), config('discovery.categories')),
                'countries' => array_map(fn ($l) => __($l), config('discovery.countries')),
                'languages' => array_map(fn ($l) => __($l), config('discovery.languages')),
                'psi_categories' => ['PERFORMANCE', 'ACCESSIBILITY', 'BEST_PRACTICES', 'SEO'],
                'timezones' => ['America/La_Paz', 'America/Lima', 'America/Bogota', 'America/Santiago', 'America/Argentina/Buenos_Aires', 'America/Sao_Paulo', 'America/Asuncion', 'America/Montevideo', 'America/Guayaquil', 'America/Caracas', 'America/Mexico_City', 'Europe/Madrid', 'Europe/Rome', 'UTC'],
            ],
            // Only whether secrets are set — never their values.
            'secrets' => [
                'GOOGLE_PLACES_API_KEY' => filled(config('google_places.api_key')),
                'PAGESPEED_API_KEY' => filled(config('pagespeed.api_key')),
                'ANTHROPIC_API_KEY' => filled(config('anthropic.api_key')),
                'DEEPSEEK_API_KEY' => filled(config('deepseek.api_key')),
                'MAIL_PASSWORD' => filled(config('mail.mailers.smtp.password')),
            ],
            'mail' => ['mailer' => config('mail.default'), 'host' => config('mail.mailers.smtp.host'), 'port' => config('mail.mailers.smtp.port'), 'from' => config('mail.from.address')],
        ]);
    }

    public function update(UpdateSettingsRequest $request, string $group, SettingsRepository $settings): RedirectResponse
    {
        $settings->updateGroup($group, $request->validated());

        return back()->with('success', __('Settings saved.'));
    }
}
