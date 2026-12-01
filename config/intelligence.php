<?php

/*
| Company Intelligence (LeadScope 2.0, phase 2): catalog of fact keys. Every fact has evidence, source, date,
| confidence and type (fact / inference / unknown). `ttl_days` = default expiry (null = no expiry);
| `multi` = several current values distinguished by subject (e.g. technologies).
*/

return [
    'keys' => [
        'sector' => ['label' => 'Sector', 'ttl_days' => null, 'multi' => false],
        'business_model' => ['label' => 'Business model', 'ttl_days' => 365, 'multi' => false],
        'size_band' => ['label' => 'Company size', 'ttl_days' => 365, 'multi' => false],
        'employees_range' => ['label' => 'Employees', 'ttl_days' => 365, 'multi' => false],
        'locations_count' => ['label' => 'Number of locations', 'ttl_days' => 180, 'multi' => false],
        'technology' => ['label' => 'Technology', 'ttl_days' => 180, 'multi' => true],
        'uses_ecommerce' => ['label' => 'Online store', 'ttl_days' => 180, 'multi' => false],
        'has_customer_portal' => ['label' => 'Customer portal', 'ttl_days' => 180, 'multi' => false],
        'online_booking' => ['label' => 'Online booking', 'ttl_days' => 180, 'multi' => false],
        'einvoicing_obligation' => ['label' => 'E-invoicing obligation', 'ttl_days' => 365, 'multi' => false],
        'hiring_signal' => ['label' => 'Hiring', 'ttl_days' => 180, 'multi' => true],
        'expansion_signal' => ['label' => 'Expansion', 'ttl_days' => 180, 'multi' => true],
        'process_signal' => ['label' => 'Process signal', 'ttl_days' => 180, 'multi' => true],
        'other' => ['label' => 'Other', 'ttl_days' => null, 'multi' => true],
    ],

    // Sources that can back a `fact`; `ai` can only propose inferences.
    'verifiable_sources' => ['website', 'assessment', 'places', 'registry', 'provider', 'manual', 'discovery'],

    // Size bands from smallest to largest (docs/LEAD_SCORING_MODEL.md §3.1) and their capacity value.
    'size_bands' => ['micro' => 10, 'small' => 25, 'small_signals' => 45, 'medium' => 70, 'large' => 85, 'corporate' => 100],

    'evidence_max_bytes' => 4096,
];
