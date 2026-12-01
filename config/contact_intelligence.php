<?php

/*
| Contact Intelligence (LeadScope 2.0, phase 3). Finding a person or a channel never implies permission to contact
| them: every contact still passes the contactability matrix and human approval.
*/

return [
    // Target roles (role_code => label) and the job-title keywords that map to them (es/pt/en/it).
    'roles' => [
        'owner' => ['label' => 'Owner', 'keywords' => ['propietario', 'dueño', 'owner', 'titolare', 'proprietário']],
        'founder' => ['label' => 'Founder', 'keywords' => ['fundador', 'founder', 'cofundador', 'co-founder', 'fondatore']],
        'ceo' => ['label' => 'CEO', 'keywords' => ['ceo', 'director ejecutivo', 'presidente ejecutivo', 'chief executive', 'amministratore delegato']],
        'general_manager' => ['label' => 'General manager', 'keywords' => ['gerente general', 'director general', 'general manager', 'diretor geral', 'direttore generale']],
        'cto' => ['label' => 'CTO', 'keywords' => ['cto', 'director de tecnología', 'chief technology']],
        'it_manager' => ['label' => 'IT manager', 'keywords' => ['jefe de sistemas', 'gerente de sistemas', 'gerente de ti', 'jefe de ti', 'it manager', 'responsable de sistemas', 'gerente de tecnología']],
        'technology_lead' => ['label' => 'Technology lead', 'keywords' => ['líder técnico', 'tech lead', 'arquitecto de software']],
        'operations_manager' => ['label' => 'Operations manager', 'keywords' => ['gerente de operaciones', 'director de operaciones', 'jefe de operaciones', 'coo', 'operations manager']],
        'finance_manager' => ['label' => 'Finance manager', 'keywords' => ['gerente financiero', 'director financiero', 'cfo', 'gerente administrativo', 'contador general']],
        'sales_manager' => ['label' => 'Sales manager', 'keywords' => ['gerente comercial', 'director comercial', 'gerente de ventas', 'jefe de ventas', 'sales manager']],
        'other' => ['label' => 'Other', 'keywords' => []],
    ],

    'seniorities' => ['owner', 'c_level', 'director', 'manager', 'staff'],

    // Retention of personal data per origin (days; null = until a person removes it). Enforced daily by leads:enforce-contact-retention.
    'retention_days' => [
        'published_official' => 730,
        'provider_authorized' => 365,
        'manual' => null,
        'inbound' => null,
        'inferred' => 180,
    ],

    // Team pages read on the company's own website (at most 2, no login, SSRF-safe fetcher).
    'team_pages' => [
        'max_pages' => 2,
        'link_pattern' => '/equipo|nuestro-equipo|nosotros|quienes-somos|quien-somos|directorio|staff|team|about|gerencia|autoridades|liderazgo|leadership|management|chi-siamo|sobre/i',
    ],
];
