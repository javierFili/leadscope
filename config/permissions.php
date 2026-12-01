<?php

/*
| Role → permission map. Authorization is ALWAYS enforced in the backend
| through Gates/Policies built from this map; the frontend only uses it to
| hide controls.
*/

return [
    'roles' => [
        'administrator' => ['*'],
        'analyst' => [
            'leads.view', 'leads.create', 'leads.update', 'leads.favorite', 'leads.notes',
            'discovery.run', 'discovery.view',
            'analysis.run', 'analysis.view', 'ai.run',
            'reports.view', 'reports.generate',
            'emails.view', 'emails.create', 'emails.update', 'emails.submit',
            'templates.view',
            'compliance.view',
            'crm.view', 'crm.manage',
            'activity.view',
        ],
        'reviewer' => [
            'leads.view', 'discovery.view', 'analysis.view', 'reports.view',
            'emails.view', 'emails.review',
            'templates.view',
            'compliance.view', 'compliance.manage',
            'crm.view',
            'activity.view',
        ],
    ],

    'all' => [
        'leads.view', 'leads.create', 'leads.update', 'leads.delete', 'leads.favorite', 'leads.notes', 'leads.merge',
        'discovery.run', 'discovery.view',
        'analysis.run', 'analysis.view', 'ai.run',
        'reports.view', 'reports.generate',
        'emails.view', 'emails.create', 'emails.update', 'emails.submit', 'emails.review', 'emails.send',
        'templates.view', 'templates.manage',
        'compliance.view', 'compliance.manage', 'compliance.rules.manage',
        'crm.view', 'crm.manage',
        'activity.view', 'audit.view',
        'settings.manage', 'integrations.manage', 'costs.manage', 'users.manage', 'system.errors',
    ],
];
