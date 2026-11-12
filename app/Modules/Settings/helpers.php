<?php

use App\Modules\Settings\Application\SettingsRepository;

if (! function_exists('settings')) {
    function settings(string $key, mixed $default = null): mixed
    {
        return app(SettingsRepository::class)->get($key, $default);
    }
}
