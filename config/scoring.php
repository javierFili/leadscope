<?php

/*
| Default scoring profiles. Weights are seeded into score_profiles/score_rules
| and can then be edited from Settings > Scoring. See docs/MODULES.md#scoring.
*/

return [
    'website' => [
        'performance' => 25,
        'seo' => 20,
        'mobile' => 20,
        'security' => 15,
        'contactability' => 10,
        'best_practices_ux' => 10,
    ],

    'opportunity' => [
        'website_weakness' => 30,
        'technical_issues' => 20,
        'evidenced_opportunities' => 15,
        'website_presence' => 10,
        'contactability' => 10,
        'data_confidence' => 10,
        'category_fit' => 5,
    ],

    /*
    | Additional score profiles registered by other modules (weights editable in
    | Settings › Scoring, must sum 100, every change bumps the profile version).
    */
    'profiles' => [
        'security' => [
            'name' => 'Security Score',
            'weights' => ['tls' => 25, 'http_headers' => 15, 'cookies' => 10, 'dns_email' => 20, 'exposure' => 10, 'mixed_content' => 10, 'reputation' => 10],
            'labels' => ['tls' => 'HTTPS & TLS', 'http_headers' => 'HTTP security headers', 'cookies' => 'Cookies', 'dns_email' => 'DNS & e-mail security', 'exposure' => 'Information exposure', 'mixed_content' => 'Mixed content & third parties', 'reputation' => 'Reputation'],
        ],
        'technical' => [
            'name' => 'Technical Score',
            'weights' => ['performance' => 20, 'seo' => 20, 'mobile' => 15, 'accessibility' => 10, 'content' => 10, 'technology' => 5, 'conversion' => 20],
            'labels' => ['performance' => 'Performance', 'seo' => 'Technical SEO', 'mobile' => 'Mobile & responsive', 'accessibility' => 'Accessibility', 'content' => 'Content & website quality', 'technology' => 'Technology stack', 'conversion' => 'Conversion & booking'],
        ],
        // LeadScope 2.0 Lead Score: how attractive the ACCOUNT is for Astra Nexus (docs/LEAD_SCORING_MODEL.md §3).
        'lead' => [
            'name' => 'Lead Score',
            'weights' => ['capacity' => 20, 'icp_fit' => 25, 'need' => 20, 'timing' => 15, 'accessibility' => 10, 'data_quality' => 10],
            'labels' => ['capacity' => 'Estimated capacity', 'icp_fit' => 'ICP fit', 'need' => 'Observable technology need', 'timing' => 'Timing / growth', 'accessibility' => 'Commercial accessibility', 'data_quality' => 'Data quality and freshness'],
        ],
        'business_opportunity' => [
            'name' => 'Business Opportunity Score',
            'weights' => ['business_fit' => 20, 'technical_needs' => 30, 'commercial_potential' => 25, 'contactability' => 15, 'data_confidence' => 10],
            'labels' => ['business_fit' => 'Business Fit', 'technical_needs' => 'Technical Needs', 'commercial_potential' => 'Commercial Potential', 'contactability' => 'Contactability', 'data_confidence' => 'Data Confidence'],
        ],
    ],

    // Lead Score: country priority applied to the sector ICP fit, and category thresholds (§5).
    'lead' => [
        'model_version' => 'lead@1.0.0',
        'country_factor' => ['BO' => 1.0, 'PE' => 0.9, 'PY' => 0.9, 'CL' => 0.9, 'AR' => 0.9, 'UY' => 0.9, 'CO' => 0.9, 'EC' => 0.9, 'BR' => 0.9, 'VE' => 0.9,
            'MX' => 0.8, 'GT' => 0.8, 'HN' => 0.8, 'SV' => 0.8, 'NI' => 0.8, 'CR' => 0.8, 'PA' => 0.8, 'BZ' => 0.8, 'ES' => 0.8, 'default' => 0.7],
        'categories' => ['strategic' => ['lead' => 75, 'opportunity' => 55], 'high' => ['lead' => 60, 'opportunity' => 45], 'medium' => ['lead' => 45, 'opportunity_alt' => 60, 'lead_alt' => 35]],
        'min_coverage' => 50,
    ],

    // Opportunity-level thresholds used by filters, dashboard and badges.
    'levels' => ['high' => 70, 'medium' => 40],

    // Category fit (0-100) for business categories; unknown categories get `default`.
    'category_fit' => [
        'default' => 50,
        'restaurant' => 90,
        'pizza_restaurant' => 90,
        'cafe' => 70,
        'bar' => 70,
        'bakery' => 70,
        'hotel' => 80,
    ],
];
