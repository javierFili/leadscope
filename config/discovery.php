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
    'languages' => ['es' => 'Español', 'pt' => 'Português', 'en' => 'English', 'it' => 'Italiano'],
    // Countries with seeded cities (DiscoveryCitySeeder, GeoNames cities500): Latin America, IT and ES.
    // FR, DE and PT use a free-text city.
    'countries' => [
        'BO' => 'Bolivia', 'AR' => 'Argentina', 'BR' => 'Brazil', 'CL' => 'Chile', 'CO' => 'Colombia', 'EC' => 'Ecuador',
        'MX' => 'Mexico', 'PY' => 'Paraguay', 'PE' => 'Peru', 'UY' => 'Uruguay', 'VE' => 'Venezuela',
        'BZ' => 'Belize', 'CR' => 'Costa Rica', 'SV' => 'El Salvador', 'GT' => 'Guatemala', 'HN' => 'Honduras', 'NI' => 'Nicaragua', 'PA' => 'Panama',
        'ES' => 'Spain', 'IT' => 'Italy', 'FR' => 'France', 'DE' => 'Germany', 'PT' => 'Portugal',
    ],
    // Language of the results (Places languageCode) derived from the country when none is chosen; default "es".
    'country_languages' => ['BR' => 'pt', 'PT' => 'pt', 'IT' => 'it', 'BZ' => 'en', 'FR' => 'en', 'DE' => 'en'],
    // Default search radius (m) when a city is chosen, by population.
    'default_radius_meters' => ['large' => 8000, 'medium' => 5000, 'small' => 3000],
    // Keys are Google Places (New) "Table A" types (sent as includedType). Any other business can be
    // searched by typing free text in the modal (sent as textQuery).
    'categories' => [
        'restaurant' => 'Restaurant',
        'pizza_restaurant' => 'Pizzeria',
        'cafe' => 'Café',
        'bar' => 'Bar',
        'bakery' => 'Bakery',
        'ice_cream_shop' => 'Ice cream shop',
        'hotel' => 'Hotel',
        'bed_and_breakfast' => 'Bed & breakfast',
        'dentist' => 'Dentist',
        'doctor' => 'Doctor',
        'physiotherapist' => 'Physiotherapist',
        'pharmacy' => 'Pharmacy',
        'veterinary_care' => 'Veterinarian',
        'lawyer' => 'Lawyer',
        'accounting' => 'Accountant',
        'insurance_agency' => 'Insurance agency',
        'real_estate_agency' => 'Real estate agency',
        'travel_agency' => 'Travel agency',
        'beauty_salon' => 'Beauty salon',
        'hair_salon' => 'Hair salon',
        'spa' => 'Spa',
        'gym' => 'Gym',
        'car_repair' => 'Car repair',
        'car_dealer' => 'Car dealer',
        'car_wash' => 'Car wash',
        'plumber' => 'Plumber',
        'electrician' => 'Electrician',
        'florist' => 'Florist',
        'clothing_store' => 'Clothing store',
        'shoe_store' => 'Shoe store',
        'jewelry_store' => 'Jewelry store',
        'furniture_store' => 'Furniture store',
        'hardware_store' => 'Hardware store',
        'electronics_store' => 'Electronics store',
        'book_store' => 'Bookshop',
        'pet_store' => 'Pet shop',
        'supermarket' => 'Supermarket',
    ],
    // Automatically queue a website analysis for newly created companies.
    'auto_analyze_new_companies' => false,
];
