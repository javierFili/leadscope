<?php

use App\Modules\Discovery\Infrastructure\Providers\GooglePlacesAdapter;

return [
    'default_provider' => 'google_places',

    // Provider registry: key => adapter class implementing DiscoveryProviderInterface.
    // Add new providers (OpenStreetMap, TomTom, PagineGialle...) here.
    'providers' => [
        'google_places' => GooglePlacesAdapter::class,
    ],

    'max_results_limit' => 60,
    'default_max_results' => 40,
    'max_radius_meters' => 50000,
    'languages' => ['it' => 'Italiano', 'en' => 'English', 'es' => 'Español'],
    'countries' => ['IT' => 'Italy', 'ES' => 'Spain', 'FR' => 'France', 'DE' => 'Germany', 'PT' => 'Portugal'],
    'categories' => [
        'restaurant' => 'Restaurant',
        'pizza_restaurant' => 'Pizzeria',
        'cafe' => 'Café',
        'bar' => 'Bar',
        'bakery' => 'Bakery',
        'hotel' => 'Hotel',
        'dentist' => 'Dentist',
        'lawyer' => 'Lawyer',
        'beauty_salon' => 'Beauty salon',
        'gym' => 'Gym',
    ],
    // Automatically queue a website analysis for newly created companies.
    'auto_analyze_new_companies' => false,
];
