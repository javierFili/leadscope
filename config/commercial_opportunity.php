<?php

/*
|--------------------------------------------------------------------------
| Commercial Opportunity Analysis
|--------------------------------------------------------------------------
| Default catalog (services + signals). They are SEEDED into the database
| once (php artisan opportunities:sync-catalog, or automatically when the
| catalog is empty) and then edited from the application (Opportunities ›
| Catalog). Editing this file never overwrites records already in the DB.
|
| Signal rule DSL (stored as JSON in opportunity_signal_definitions.rule):
|   {"match": "any"|"all", "conditions": [
|      {"type": "finding", "source": "security"|"technical", "codes": [...], "min_severity": "low"},
|      {"type": "fact", "fact": "company.has_website", "op": "eq"|"neq"|"gte"|"lte"|"in", "value": ...}
|   ]}
| A condition is TRUE with evidence, FALSE when evaluated without the problem,
| UNKNOWN when its data is missing. Only TRUE fires a signal: missing data
| never creates an opportunity.
*/

$local = ['restaurant', 'pizza_restaurant', 'cafe', 'bar', 'bakery', 'hotel', 'dentist', 'lawyer', 'beauty_salon', 'gym'];
$food = ['restaurant', 'pizza_restaurant', 'cafe', 'bar', 'bakery'];
$f = fn (string $source, array $codes, string $min = 'low') => ['type' => 'finding', 'source' => $source, 'codes' => $codes, 'min_severity' => $min];

return [
    'scoring_version' => '1.0',

    // Recalculate automatically whenever a security/technical assessment finishes.
    'auto_recalculate' => (bool) env('OPPORTUNITY_AUTO_RECALCULATE', true),

    // Business Opportunity Score classification (score >= threshold).
    'classification' => ['high' => 80, 'medium' => 60, 'low' => 40],

    // Points per detected signal (× confidence × relevance), capped at 100 → Technical Needs.
    'priority_points' => ['high' => 35, 'medium' => 20, 'low' => 10],

    // Contactability points (verifiable business channels; NOT a legal authorization).
    'contactability_points' => ['email_found' => 25, 'email_verified' => 15, 'phone_found' => 25, 'contact_form' => 20, 'social' => 15],

    // Relevance of a signal/service by business category.
    'relevance' => ['listed' => 1.0, 'unknown_category' => 0.6, 'other_category' => 0.25, 'min' => 0.3],

    // Data freshness → Data Confidence component.
    'freshness' => [30 => 100, 90 => 60, 365 => 30],

    'services' => [
        'web_development' => ['name' => 'Website development', 'category' => 'presence', 'value' => 70, 'description' => 'New website for businesses without one.'],
        'web_redesign' => ['name' => 'Website redesign', 'category' => 'presence', 'value' => 50, 'description' => 'Responsive redesign, content structure and calls to action.'],
        'web_application' => ['name' => 'Web application development', 'category' => 'software', 'value' => 60, 'description' => 'Custom web applications.'],
        'booking_system' => ['name' => 'Online booking system', 'category' => 'automation', 'value' => 45, 'description' => 'Table/appointment booking integrated in the website.', 'categories' => ['restaurant', 'pizza_restaurant', 'hotel', 'dentist', 'beauty_salon', 'gym']],
        'ordering_system' => ['name' => 'Online ordering system', 'category' => 'automation', 'value' => 45, 'description' => 'Takeaway/delivery ordering.', 'categories' => ['restaurant', 'pizza_restaurant', 'bakery', 'cafe']],
        'qr_menu' => ['name' => 'Digital QR menu', 'category' => 'digitalization', 'value' => 20, 'description' => 'Mobile menu web page with QR codes.', 'categories' => $food],
        'seo_optimization' => ['name' => 'SEO optimization', 'category' => 'marketing', 'value' => 35, 'description' => 'Technical and on-page SEO.'],
        'local_seo' => ['name' => 'Local SEO', 'category' => 'marketing', 'value' => 35, 'description' => 'Local search visibility (structured data, listings, NAP consistency).', 'categories' => $local],
        'performance_optimization' => ['name' => 'Web performance optimization', 'category' => 'technical', 'value' => 30, 'description' => 'Core Web Vitals and loading speed.'],
        'web_maintenance' => ['name' => 'Website maintenance', 'category' => 'technical', 'value' => 25, 'description' => 'Updates, backups and monitoring.'],
        'technology_migration' => ['name' => 'Technology migration', 'category' => 'technical', 'value' => 45, 'description' => 'Upgrade or migration of unsupported platforms.'],
        'web_security' => ['name' => 'Web security hardening', 'category' => 'security', 'value' => 30, 'description' => 'TLS, headers, cookies and hardening (not a penetration test).'],
        'domain_email_setup' => ['name' => 'Domain & e-mail configuration', 'category' => 'security', 'value' => 20, 'description' => 'SPF, DKIM, DMARC and DNS configuration.'],
        'accessibility' => ['name' => 'Web accessibility', 'category' => 'ux', 'value' => 30, 'description' => 'Accessibility improvements and manual review.'],
        'integrations_automation' => ['name' => 'Integrations & automation', 'category' => 'software', 'value' => 40, 'description' => 'Contact, WhatsApp, booking and tool integrations.'],
        'crm_development' => ['name' => 'CRM development', 'category' => 'software', 'value' => 60, 'description' => 'Customer management tools.'],
        'custom_platform' => ['name' => 'Custom business platform', 'category' => 'software', 'value' => 70, 'description' => 'Tailor-made business platforms.'],
        // Astra Nexus service lines (owner brief 2026-11-30): B2B software, not only web presence.
        'custom_software' => ['name' => 'Custom software development', 'category' => 'software', 'value' => 80, 'description' => 'Tailor-made business software.'],
        'erp_systems' => ['name' => 'ERP and business systems', 'category' => 'software', 'value' => 85, 'description' => 'Inventory, sales, purchasing and multi-branch management.'],
        'process_automation' => ['name' => 'Process automation', 'category' => 'automation', 'value' => 70, 'description' => 'Orders, approvals, reconciliations and repetitive tasks.'],
        'api_integrations' => ['name' => 'Integrations and APIs', 'category' => 'software', 'value' => 70, 'description' => 'E-invoicing, payment gateways, banks and existing systems.'],
        'applied_ai' => ['name' => 'Applied AI for companies', 'category' => 'software', 'value' => 60, 'description' => 'Document classification, internal assistants, customer service (only for an observed need).'],
        'systems_modernization' => ['name' => 'Systems maintenance and modernization', 'category' => 'technical', 'value' => 65, 'description' => 'Legacy systems, unsupported versions, evolutive maintenance.'],
        'tech_consulting' => ['name' => 'Technology consulting and software architecture', 'category' => 'consulting', 'value' => 55, 'description' => 'Diagnosis, architecture and roadmap.'],
        'b2b_ecommerce' => ['name' => 'B2B ordering platform', 'category' => 'software', 'value' => 70, 'description' => 'Catalog and ordering portal for business customers.'],
        'customer_portal' => ['name' => 'Customer / supplier portal', 'category' => 'software', 'value' => 65, 'description' => 'Self-service portal for customers or suppliers.'],
        'multilingual_website' => ['name' => 'Multilingual website', 'category' => 'presence', 'value' => 30, 'description' => 'Translated content for foreign customers.', 'categories' => ['restaurant', 'pizza_restaurant', 'hotel', 'cafe', 'bar']],
    ],

    'signals' => [
        'no_website' => ['name' => 'No website', 'category' => 'presence', 'need' => 'Digital presence', 'priority' => 'high', 'confidence' => 0.9,
            'rule' => ['match' => 'all', 'conditions' => [['type' => 'fact', 'fact' => 'company.has_website', 'op' => 'eq', 'value' => false]]],
            'services' => ['web_development'], 'description' => 'The company has no website on record.'],
        'slow_website' => ['name' => 'Slow website', 'category' => 'performance', 'need' => 'Performance', 'priority' => 'medium', 'confidence' => 0.9,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['perf_mobile_slow', 'perf_lcp_slow', 'perf_ttfb_slow', 'perf_inp_slow'], 'medium')]],
            'services' => ['performance_optimization'], 'description' => 'Measured loading/response times are poor.'],
        'poor_mobile_experience' => ['name' => 'Poor mobile experience', 'category' => 'mobile', 'need' => 'Usability', 'priority' => 'high', 'confidence' => 0.85,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['mobile_viewport_missing', 'mobile_zoom_disabled', 'mobile_tap_targets'], 'medium')]],
            'services' => ['web_redesign'], 'description' => 'The site is not adapted to phones.'],
        'no_online_booking' => ['name' => 'No online booking', 'category' => 'conversion', 'need' => 'Automation', 'priority' => 'high', 'confidence' => 0.8,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['conv_no_online_booking'])]], 'categories' => ['restaurant', 'pizza_restaurant', 'hotel', 'dentist', 'beauty_salon', 'gym'],
            'services' => ['booking_system'], 'description' => 'No booking path is visible on the website.'],
        'no_digital_menu' => ['name' => 'No digital menu', 'category' => 'conversion', 'need' => 'Digitalization', 'priority' => 'medium', 'confidence' => 0.8,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['conv_no_digital_menu'])]], 'categories' => $food,
            'services' => ['qr_menu'], 'description' => 'No mobile-friendly menu is published.'],
        'no_online_ordering' => ['name' => 'No online ordering', 'category' => 'conversion', 'need' => 'Commercial digitalization', 'priority' => 'medium', 'confidence' => 0.7,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['conv_no_online_ordering'])]], 'categories' => ['restaurant', 'pizza_restaurant', 'bakery', 'cafe'],
            'services' => ['ordering_system'], 'description' => 'No online ordering or delivery path.'],
        'weak_local_seo' => ['name' => 'Weak local SEO', 'category' => 'seo', 'need' => 'Visibility', 'priority' => 'medium', 'confidence' => 0.75,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['seo_local_business_schema_missing', 'content_no_address', 'conv_no_opening_hours', 'conv_no_location'])]], 'categories' => $local,
            'services' => ['local_seo'], 'description' => 'Local business information is missing or not structured.'],
        'technical_seo_issues' => ['name' => 'Technical SEO issues', 'category' => 'seo', 'need' => 'Visibility', 'priority' => 'medium', 'confidence' => 0.85,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['seo_title_missing', 'seo_meta_description_missing', 'seo_h1_missing', 'seo_noindex', 'seo_robots_blocks_all', 'seo_broken_links', 'seo_canonical_missing', 'seo_http_error'], 'medium')]],
            'services' => ['seo_optimization'], 'description' => 'Basic on-page SEO elements are missing or wrong.'],
        'tls_issues' => ['name' => 'HTTPS/TLS problems', 'category' => 'security', 'need' => 'Security', 'priority' => 'high', 'confidence' => 0.9,
            'rule' => ['match' => 'any', 'conditions' => [$f('security', ['tls_no_https', 'tls_http_not_redirected', 'tls_cert_expired', 'tls_cert_expiring_soon', 'tls_cert_hostname_mismatch', 'tls_cert_untrusted', 'tls_legacy_protocols', 'tls_old_protocol_negotiated', 'tls_weak_cipher', 'mixed_active_content', 'mixed_password_over_http'], 'medium')]],
            'services' => ['web_security'], 'description' => 'HTTPS is missing or misconfigured.'],
        'security_hardening' => ['name' => 'Security hardening needed', 'category' => 'security', 'need' => 'Security', 'priority' => 'low', 'confidence' => 0.8,
            'rule' => ['match' => 'any', 'conditions' => [$f('security', ['hdr_hsts_missing', 'hdr_csp_missing', 'hdr_xcto_missing', 'hdr_frame_protection_missing', 'cookie_no_secure', 'cookie_no_httponly', 'exposure_version_headers', 'exposure_error_messages', 'mixed_form_insecure_action'])]],
            'services' => ['web_security', 'web_maintenance'], 'description' => 'Security headers, cookies or information exposure can be improved.'],
        'email_domain_unprotected' => ['name' => 'E-mail domain not protected', 'category' => 'dns_email', 'need' => 'Domain protection', 'priority' => 'medium', 'confidence' => 0.9,
            'rule' => ['match' => 'any', 'conditions' => [$f('security', ['dns_spf_missing', 'dns_spf_permissive', 'dns_spf_multiple', 'dns_dmarc_missing', 'dns_dmarc_policy_none'])]],
            'services' => ['domain_email_setup'], 'description' => 'SPF/DMARC are missing or not enforced.'],
        'outdated_technology' => ['name' => 'Outdated technology (confirmed version)', 'category' => 'technology', 'need' => 'Maintenance', 'priority' => 'medium', 'confidence' => 0.85,
            'rule' => ['match' => 'any', 'conditions' => [$f('security', ['exposure_outdated_version']), $f('technical', ['tech_outdated_version'])]],
            'services' => ['technology_migration', 'web_maintenance'], 'description' => 'An exposed version matches a sourced end-of-life/vulnerability rule.'],
        'accessibility_issues' => ['name' => 'Accessibility problems', 'category' => 'accessibility', 'need' => 'Accessibility', 'priority' => 'low', 'confidence' => 0.75,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['a11y_form_labels', 'a11y_images_alt', 'a11y_lang_missing', 'a11y_unnamed_controls', 'a11y_contrast'], 'medium')]],
            'services' => ['accessibility'], 'description' => 'Automated checks found accessibility barriers.'],
        'single_language' => ['name' => 'Single-language website', 'category' => 'content', 'need' => 'International expansion', 'priority' => 'low', 'confidence' => 0.6,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['content_single_language'])]], 'categories' => ['restaurant', 'pizza_restaurant', 'hotel', 'cafe', 'bar'],
            'services' => ['multilingual_website'], 'description' => 'No alternate language versions.'],
        'weak_content' => ['name' => 'Disorganized or thin content', 'category' => 'content', 'need' => 'Commercial presentation', 'priority' => 'medium', 'confidence' => 0.75,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['content_thin', 'content_no_contact_info', 'conv_no_cta', 'content_no_description'], 'medium')]],
            'services' => ['web_redesign'], 'description' => 'Thin content, no contact information or no call to action.'],
        'weak_conversion_paths' => ['name' => 'Weak contact paths', 'category' => 'conversion', 'need' => 'Lead capture', 'priority' => 'low', 'confidence' => 0.75,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['conv_no_click_to_call', 'conv_no_contact_form'])]],
            'services' => ['integrations_automation'], 'description' => 'No click-to-call or contact form.'],
        'site_builder_limits' => ['name' => 'Hosted site builder', 'category' => 'technology', 'need' => 'Scalability', 'priority' => 'low', 'confidence' => 0.6,
            'rule' => ['match' => 'any', 'conditions' => [$f('technical', ['tech_site_builder'], 'info')]],
            'services' => ['custom_platform'], 'description' => 'A hosted builder may limit integrations.'],
        // Business signals v2 (company facts). Missing facts never fire a signal.
        'multi_branch_operation' => ['name' => 'Multi-branch operation', 'category' => 'operations', 'need' => 'Centralized management', 'priority' => 'high', 'confidence' => 0.8,
            'rule' => ['match' => 'all', 'conditions' => [['type' => 'fact', 'fact' => 'company.locations_count', 'op' => 'gte', 'value' => 3]]],
            'services' => ['erp_systems', 'process_automation', 'customer_portal'], 'description' => 'Three or more locations: stock, sales and reporting usually need a shared system.'],
        'distribution_without_online_ordering' => ['name' => 'Distributor without online ordering', 'category' => 'operations', 'need' => 'Order management', 'priority' => 'medium', 'confidence' => 0.7,
            'rule' => ['match' => 'all', 'conditions' => [['type' => 'fact', 'fact' => 'company.sector', 'op' => 'in', 'value' => ['distribution', 'agroindustry', 'manufacturing']], ['type' => 'fact', 'fact' => 'company.uses_ecommerce', 'op' => 'eq', 'value' => false]]],
            'services' => ['b2b_ecommerce', 'api_integrations'], 'description' => 'B2B supplier whose website shows no ordering or store technology.'],
        'regulated_sector_processes' => ['name' => 'Sector with heavy administrative processes', 'category' => 'operations', 'need' => 'Process automation', 'priority' => 'medium', 'confidence' => 0.6,
            'rule' => ['match' => 'all', 'conditions' => [['type' => 'fact', 'fact' => 'company.sector', 'op' => 'in', 'value' => ['healthcare', 'education', 'finance', 'logistics']], ['type' => 'fact', 'fact' => 'company.has_website', 'op' => 'eq', 'value' => true]]],
            'services' => ['process_automation', 'customer_portal', 'api_integrations'], 'description' => 'Appointments, admissions, claims or shipments usually involve manual steps (to confirm in a meeting, never to assert in a message).'],
        'growing_company' => ['name' => 'Growing company', 'category' => 'operations', 'need' => 'Scalable systems', 'priority' => 'medium', 'confidence' => 0.6,
            'rule' => ['match' => 'any', 'conditions' => [['type' => 'fact', 'fact' => 'company.size_band', 'op' => 'in', 'value' => ['medium', 'large', 'corporate']]]],
            'services' => ['custom_software', 'tech_consulting'], 'description' => 'Medium or larger size estimated from its locations or sources.'],
        'dangerous_reputation' => ['name' => 'Site flagged as dangerous', 'category' => 'security', 'need' => 'Security incident', 'priority' => 'high', 'confidence' => 1.0,
            'rule' => ['match' => 'any', 'conditions' => [$f('security', ['reputation_listed'])]],
            'services' => ['web_security', 'web_maintenance'], 'description' => 'A reputation provider lists the site.'],
    ],
];
