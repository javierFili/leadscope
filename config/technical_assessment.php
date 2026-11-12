<?php

use App\Modules\TechnicalAssessment\Application\Analyzers\AccessibilityAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\ContentQualityAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\ConversionAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\MobileAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\PerformanceAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\SeoAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\TechnologyStackAnalyzer;

/*
|--------------------------------------------------------------------------
| Technical Assessment (extends WebsiteAnalysis; never calls PageSpeed itself)
|--------------------------------------------------------------------------
*/

return [
    'analyzers' => [
        PerformanceAnalyzer::class,
        SeoAnalyzer::class,
        MobileAnalyzer::class,
        AccessibilityAnalyzer::class,
        ContentQualityAnalyzer::class,
        TechnologyStackAnalyzer::class,
        ConversionAnalyzer::class,
    ],

    'categories' => [
        'performance' => 'Performance',
        'seo' => 'Technical SEO',
        'mobile' => 'Mobile & responsive',
        'accessibility' => 'Accessibility',
        'content' => 'Content & website quality',
        'technology' => 'Technology stack',
        'conversion' => 'Conversion & booking',
    ],

    'validity_days' => (int) env('TECHNICAL_ASSESSMENT_VALIDITY_DAYS', 30),

    // PageSpeed results older than this lower the confidence of performance findings.
    'pagespeed_max_age_days' => 30,

    // Run a technical assessment automatically after every completed Website Analysis.
    'auto_after_website_analysis' => (bool) env('TECHNICAL_ASSESSMENT_AUTO', true),

    'seo' => ['max_link_checks' => 4],

    // Which checks are relevant for which business categories (config/discovery.php keys).
    // Companies without a category get every check, with lower confidence.
    'relevance' => [
        'local' => ['restaurant', 'pizza_restaurant', 'cafe', 'bar', 'bakery', 'hotel', 'dentist', 'lawyer', 'beauty_salon', 'gym'],
        'booking' => ['restaurant', 'pizza_restaurant', 'hotel', 'dentist', 'beauty_salon', 'gym'],
        'ordering' => ['restaurant', 'pizza_restaurant', 'bakery', 'cafe'],
        'menu' => ['restaurant', 'pizza_restaurant', 'cafe', 'bar', 'bakery'],
        'prices' => ['restaurant', 'pizza_restaurant', 'cafe', 'bar', 'bakery', 'beauty_salon', 'gym', 'hotel'],
        'multilingual' => ['restaurant', 'pizza_restaurant', 'hotel', 'cafe', 'bar'],
    ],
    'local_business_categories' => ['restaurant', 'pizza_restaurant', 'cafe', 'bar', 'bakery', 'hotel', 'dentist', 'lawyer', 'beauty_salon', 'gym'],
    'local_business_schema_types' => ['LocalBusiness', 'Restaurant', 'FoodEstablishment', 'CafeOrCoffeeShop', 'BarOrPub', 'Bakery', 'Hotel', 'LodgingBusiness', 'Dentist', 'LegalService', 'Attorney', 'BeautySalon', 'HealthAndBeautyBusiness', 'ExerciseGym', 'SportsActivityLocation', 'Store', 'ProfessionalService', 'MedicalBusiness'],
    'site_builders' => ['Wix', 'Squarespace', 'Jimdo', 'Webflow'],

    // Multilingual (it/en/es) keyword patterns used on the homepage text and links.
    'patterns' => [
        'contact' => '/contatt|contact|contacto|kontakt|dove-siamo|dove siamo|where-we-are/',
        'booking' => '/prenot|booking|book-a-table|book a table|book now|reserv|riserv/',
        'booking_platforms' => '#thefork\.|lafourchette|opentable\.|quandoo\.|sevenrooms\.com|resy\.com|covermanager|zenchef|bookatable|booking\.com|calendly\.com|plateform\.app#',
        'ordering' => '/ordina|order online|order-online|asporto|takeaway|take-away|delivery|consegna a domicilio|domicilio|justeat|just-eat|deliveroo|glovo|ubereats/',
        'menu' => '/men[uù]|\bcarta\b|listino|our-menu|il-nostro-menu/u',
        'menu_content' => '/\b(antipasti|primi piatti|secondi piatti|contorni|dolci|le nostre pizze|starters|main courses|desserts)\b/u',
        'cta' => '/prenota|book|chiama|call|contatta|contact|ordina|order|richiedi|request|reserve|preventivo|quote|scrivici|write to us/',
        'hours' => '/\b(orari|orario|opening hours|hours|lun(?:edì)?|mar(?:tedì)?|mon(?:day)?|tue(?:sday)?)\b.{0,40}\d{1,2}[:.]\d{2}/u',
        'services' => '/\b(servizi|services|cucina|specialit|menu|trattamenti|prodotti|products|offriamo|we offer|chi siamo|about us)\b/u',
    ],
];
