<?php

use App\Modules\TechnicalAssessment\Application\Analyzers\AccessibilityAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\ContentQualityAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\ConversionAnalyzer;
use App\Modules\TechnicalAssessment\Application\Analyzers\GdprAnalyzer;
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
        GdprAnalyzer::class,
    ],

    'categories' => [
        'performance' => 'Performance',
        'seo' => 'Technical SEO',
        'mobile' => 'Mobile & responsive',
        'accessibility' => 'Accessibility',
        'content' => 'Content & website quality',
        'technology' => 'Technology stack',
        'conversion' => 'Conversion & booking',
        // Not weighted in the Technical Score profile (informative; used by the AI email).
        'privacy' => 'Privacy & GDPR',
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

    // Passive GDPR / cookie-law indicators (GdprAnalyzer). Regexes run on the raw HTML source or lower-cased texts.
    'gdpr' => [
        'privacy_link' => '/privacy|informativa|riservatezza|datenschutz|privacidad|protecci[oó]n de datos|data protection|iubenda\.com\/privacy-policy/u',
        'cookie_link' => '/cookie[\s_-]*policy|informativa[\s_-]*cookie|cookie-policy|pol[ií]tica de cookies|cookies?\b.*(policy|informativa)|iubenda\.com\/privacy-policy\/\d+\/cookie-policy/u',
        'banner_text' => '/(accett[ao]|accept|aceptar?)\s+(tutti\s+i\s+|all\s+|todas\s+las\s+)?cookie|questo sito (web )?(utilizza|usa) (i )?cookie|this (web)?site uses cookies|este sitio (web )?(utiliza|usa) cookies|gestisci (le )?preferenze|cookie settings|impostazioni (dei )?cookie/u',
        'form_notice' => '/privacy|informativa|gdpr|rgpd|trattamento dei dati|consenso|protezione dei dati|data protection|consent|protecci[oó]n de datos|acepto|accetto|checkbox/u',
        'gdpr_reference' => '/2016\/679|gdpr|rgpd|regolamento (ue|europeo)|reglamento (ue|general)|general data protection/u',
        // "Websites" that are pages of third-party platforms: not audited (the platform is responsible).
        'third_party_hosts' => '/(^|\.)(facebook\.com|instagram\.com|tiktok\.com|linktr\.ee|tripadvisor\.[a-z.]+|thefork\.[a-z.]+|google\.[a-z.]+|business\.site|g\.page|wa\.me|youtube\.com|linkedin\.com)$/i',
        // Privacy-policy generators considered up to date (the page is not downloaded).
        'policy_providers' => '#iubenda\.com|termly\.io|cookiebot\.com|privacypolicies\.com|termsfeed\.com|complianz\.io#i',
        'consent_tools' => [
            'iubenda' => '#cdn\.iubenda\.com/cs|_iub\.csConfiguration|iubenda_cs#i',
            'Cookiebot' => '#consent\.cookiebot\.(com|eu)|Cookiebot#',
            'OneTrust' => '#cdn\.cookielaw\.org|otSDKStub|optanon#i',
            'CookieYes' => '#cdn-cookieyes\.com|cookieyes#i',
            'Complianz' => '#cmplz|complianz#i',
            'CookieLawInfo' => '#cookie-law-info|cli_settings|cookielawinfo#i',
            'Cookie Notice' => '#cookie-notice|cn-notice#i',
            'Usercentrics' => '#usercentrics\.eu|usercentrics#i',
            'Didomi' => '#privacy-center\.org|didomi#i',
            'Quantcast Choice' => '#quantcast\.mgr\.consensu\.org|cmp\.quantcast\.com|consensu\.org#i',
            'TrustArc' => '#trustarc\.com|truste\.com#i',
            'Borlabs' => '#borlabs-cookie|BorlabsCookie#i',
            'CookieHub / Cookie-Script / CookieFirst' => '#cookiehub\.(net|eu)|cookie-script\.com|consent\.cookiefirst\.com#i',
            'consentmanager' => '#consentmanager\.net|cmp\.consentmanager#i',
            'Klaro / tarteaucitron / Osano / Axeptio / Termly' => '#klaro|tarteaucitron|osano\.com|cookieconsent\.min\.js|axept\.io|app\.termly\.io#i',
            'GDPR Cookie Compliance (WordPress)' => '#moove_gdpr|gdpr-cookie-compliance|cookie-consent-banner|real-cookie-banner#i',
            'Wix / Squarespace consent' => '#consentPolicy|cookieBannerEnabled|"cookieBanner"#',
            'Custom cookie banner' => '#id=["\']?(cookie[-_]?(banner|bar|notice|consent|law)|gdpr[-_]?(banner|consent))|class=["\'][^"\']*\b(cookie[-_]?(banner|bar|notice|consent)|cc-window|gdpr-banner)#i',
        ],
        'trackers' => [
            'Google Analytics' => '#googletagmanager\.com/gtag/js|google-analytics\.com/(analytics|ga)\.js|gtag\(\s*[\'"]config#i',
            'Google Tag Manager' => '#googletagmanager\.com/gtm\.js|GTM-[A-Z0-9]{4,}#',
            'Meta Pixel' => '#connect\.facebook\.net/[^"\']*/fbevents\.js|fbq\(\s*[\'"]init#i',
            'Google Ads' => '#googleadservices\.com|doubleclick\.net|AW-\d{6,}#',
            'Hotjar' => '#static\.hotjar\.com#i',
            'Microsoft Clarity' => '#clarity\.ms/tag#i',
            'TikTok Pixel' => '#analytics\.tiktok\.com#i',
            'LinkedIn Insight' => '#snap\.licdn\.com#i',
            'YouTube embed' => '#youtube\.com/embed/#i',
        ],
        'tracking_cookies' => '/^(_ga|_gid|_gat|_gcl_|_fbp|_fbc|_hj|_clck|_clsk|_ttp|_uetsid|_uetvid|IDE$|NID$|fr$)/',
    ],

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
