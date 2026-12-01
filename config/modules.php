<?php

use App\Modules\AIAnalysis\Providers\AIAnalysisServiceProvider;
use App\Modules\Assessments\Providers\AssessmentsServiceProvider;
use App\Modules\CommercialOpportunity\Providers\CommercialOpportunityServiceProvider;
use App\Modules\CompanyIntelligence\Providers\CompanyIntelligenceServiceProvider;
use App\Modules\Compliance\Providers\ComplianceServiceProvider;
use App\Modules\Core\Providers\CoreServiceProvider;
use App\Modules\Crm\Providers\CrmServiceProvider;
use App\Modules\Dashboard\Providers\DashboardServiceProvider;
use App\Modules\Discovery\Providers\DiscoveryServiceProvider;
use App\Modules\Integrations\Providers\IntegrationsServiceProvider;
use App\Modules\Leads\Providers\LeadsServiceProvider;
use App\Modules\Outreach\Providers\OutreachServiceProvider;
use App\Modules\Reports\Providers\ReportsServiceProvider;
use App\Modules\Scoring\Providers\ScoringServiceProvider;
use App\Modules\SecurityAssessment\Providers\SecurityAssessmentServiceProvider;
use App\Modules\Settings\Providers\SettingsServiceProvider;
use App\Modules\TechnicalAssessment\Providers\TechnicalAssessmentServiceProvider;
use App\Modules\Users\Providers\UsersServiceProvider;
use App\Modules\WebsiteAnalysis\Providers\WebsiteAnalysisServiceProvider;

/*
|--------------------------------------------------------------------------
| Module registry
|--------------------------------------------------------------------------
|
| Every functional module lives in app/Modules/<Name> and exposes a single
| service provider extending App\Modules\Core\Providers\ModuleServiceProvider.
| Registering a new module only requires adding its provider here: the base
| provider discovers the module's migrations, routes, views and translations.
|
| Order matters only for readability: dependencies are resolved through the
| container, never through provider order.
|
*/

return [
    'providers' => [
        CoreServiceProvider::class,
        UsersServiceProvider::class,
        SettingsServiceProvider::class,
        IntegrationsServiceProvider::class,
        LeadsServiceProvider::class,
        DiscoveryServiceProvider::class,
        WebsiteAnalysisServiceProvider::class,
        AIAnalysisServiceProvider::class,
        ScoringServiceProvider::class,
        AssessmentsServiceProvider::class,
        SecurityAssessmentServiceProvider::class,
        TechnicalAssessmentServiceProvider::class,
        CompanyIntelligenceServiceProvider::class,
        CommercialOpportunityServiceProvider::class,
        ReportsServiceProvider::class,
        ComplianceServiceProvider::class,
        OutreachServiceProvider::class,
        CrmServiceProvider::class,
        DashboardServiceProvider::class,
    ],
];
