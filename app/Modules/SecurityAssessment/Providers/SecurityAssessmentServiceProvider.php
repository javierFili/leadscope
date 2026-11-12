<?php

namespace App\Modules\SecurityAssessment\Providers;

use App\Modules\Assessments\Application\Services\AssessmentTypeRegistry;
use App\Modules\Assessments\Domain\DTOs\AssessmentTypeDefinition;
use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\SecurityAssessment\Domain\Contracts\DnsLookup;
use App\Modules\SecurityAssessment\Domain\Contracts\DnssecValidator;
use App\Modules\SecurityAssessment\Domain\Contracts\ReputationProvider;
use App\Modules\SecurityAssessment\Domain\Contracts\TlsInspector;
use App\Modules\SecurityAssessment\Infrastructure\DohDnssecValidator;
use App\Modules\SecurityAssessment\Infrastructure\PhpDnsLookup;
use App\Modules\SecurityAssessment\Infrastructure\StreamTlsInspector;
use App\Modules\SecurityAssessment\Infrastructure\WebRiskReputationProvider;

/** Passive external security posture assessment (runs on the shared Assessments engine). */
class SecurityAssessmentServiceProvider extends ModuleServiceProvider
{
    public const TYPE = 'security';

    protected function moduleName(): string
    {
        return 'SecurityAssessment';
    }

    protected function registerModule(): void
    {
        $this->app->bind(DnsLookup::class, PhpDnsLookup::class);
        $this->app->bind(TlsInspector::class, fn () => new StreamTlsInspector((int) config('assessments.http.timeout', 10)));
        $this->app->bind(DnssecValidator::class, DohDnssecValidator::class);
        $this->app->bind(ReputationProvider::class, WebRiskReputationProvider::class);
    }

    protected function bootModule(): void
    {
        $this->app->make(AssessmentTypeRegistry::class)->register(new AssessmentTypeDefinition(
            type: self::TYPE,
            label: 'Security Assessment',
            module: 'SecurityAssessment',
            analyzers: (array) config('security_assessment.analyzers'),
            categories: (array) config('security_assessment.categories'),
            scoreProfile: 'security',
            validityDays: (int) config('security_assessment.validity_days', 30),
        ));
    }
}
