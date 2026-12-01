<?php

return [
    'enabled' => (bool) env('GOOGLE_PLACES_ENABLED', true),
    'api_key' => env('GOOGLE_PLACES_API_KEY'),
    'base_url' => 'https://places.googleapis.com/v1',
    // Defaults only: every search sends the language and country chosen in the search modal.
    'language' => env('GOOGLE_PLACES_LANGUAGE', 'es'),
    'region' => env('GOOGLE_PLACES_REGION', 'BO'),
    'timeout' => (int) env('GOOGLE_PLACES_TIMEOUT', 20),
    'rate_limit_per_minute' => (int) env('GOOGLE_PLACES_RATE_LIMIT_PER_MINUTE', 60),
    // Hard stop for cost control: requests per calendar month (0 = unlimited).
    'monthly_request_limit' => (int) env('GOOGLE_PLACES_MONTHLY_REQUEST_LIMIT', 2000),

    // Text Search returns at most 20 places per page and 60 per query.
    'page_size' => 20,
    'max_results_per_query' => 60,

    /*
     | Field masks: request ONLY the fields the platform needs.
     | (Places API (New) bills by the most expensive field requested.)
     */
    'field_masks' => [
        'search' => [
            'places.id', 'places.displayName', 'places.formattedAddress', 'places.addressComponents',
            'places.location', 'places.types', 'places.primaryType', 'places.businessStatus',
            'places.nationalPhoneNumber', 'places.internationalPhoneNumber', 'places.websiteUri',
            'places.googleMapsUri', 'places.rating', 'places.userRatingCount', 'nextPageToken',
        ],
        'details' => [
            'id', 'displayName', 'formattedAddress', 'addressComponents', 'location', 'types',
            'primaryType', 'businessStatus', 'nationalPhoneNumber', 'internationalPhoneNumber',
            'websiteUri', 'googleMapsUri', 'rating', 'userRatingCount',
        ],
    ],

    /*
     | Billing SKU implied by a field mask (the most expensive field wins), per
     | https://developers.google.com/maps/documentation/places/web-service/data-fields
     | (checked 2026-11-30). Fields not listed are Essentials. Used only to record
     | the cost of each request (UsageRecorder + provider_prices).
     */
    'sku_fields' => [
        'enterprise' => ['websiteUri', 'nationalPhoneNumber', 'internationalPhoneNumber', 'rating', 'userRatingCount', 'regularOpeningHours', 'currentOpeningHours', 'priceLevel'],
        'pro' => ['displayName', 'formattedAddress', 'shortFormattedAddress', 'types', 'primaryType', 'businessStatus', 'googleMapsUri', 'location', 'addressComponents'],
    ],

    /*
     | Persistence policy (see docs/INTEGRATIONS.md):
     | - place_id may be stored indefinitely.
     | - Any other Places content is cached at most `retention_days` and then either
     |   refreshed through Place Details (by place_id) or purged.
     */
    'retention_days' => (int) env('GOOGLE_PLACES_RETENTION_DAYS', 30),
    'refresh_on_expiry' => false,
    // Google Maps Platform attribution text (policies: "Google Maps", untranslated).
    'attribution' => 'Google Maps',
];
