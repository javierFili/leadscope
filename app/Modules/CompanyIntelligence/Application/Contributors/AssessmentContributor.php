<?php

namespace App\Modules\CompanyIntelligence\Application\Contributors;

use App\Modules\Assessments\Domain\Contracts\AssessmentReader;
use App\Modules\CompanyIntelligence\Application\FactRecorder;
use App\Modules\CompanyIntelligence\Domain\Enums\FactType;

/**
 * Technologies observed on the company's website (technical assessment): confirmed detections are facts,
 * probable ones inferences. An online store or booking path is a fact when its technology was detected.
 */
class AssessmentContributor
{
    public const VERSION = 'assessment_contributor@1';

    public function __construct(private readonly FactRecorder $facts, private readonly AssessmentReader $assessments) {}

    public function contribute(int $companyId): bool
    {
        $snapshot = $this->assessments->latest($companyId, 'technical');
        if (! $snapshot) {
            return false;
        }
        $reference = 'assessment:'.$snapshot->uuid;
        $technologies = (array) ($snapshot->observations['technology']['technologies'] ?? []);
        foreach ($technologies as $t) {
            if (empty($t['name'])) {
                continue;
            }
            $confirmed = ($t['confidence'] ?? null) === 'confirmed';
            $this->facts->record($companyId, 'technology', ['name' => $t['name'], 'category' => $t['category'] ?? null, 'version' => $t['version'] ?? null],
                $confirmed ? FactType::Fact : FactType::Inference, $confirmed ? 1.0 : 0.7, 'assessment', self::VERSION, $reference,
                ['detection' => $t['confidence'] ?? null, 'evidence' => mb_substr((string) ($t['evidence'] ?? ''), 0, 300)], $t['name'], $snapshot->finishedAt, notify: false);
        }
        $categories = array_column($technologies, 'category');
        if ($technologies !== []) {
            $ecommerce = in_array('ecommerce', $categories, true) || in_array('ordering', $categories, true);
            $this->facts->record($companyId, 'uses_ecommerce', ['value' => $ecommerce], $ecommerce ? FactType::Fact : FactType::Inference, $ecommerce ? 0.9 : 0.5, 'assessment', self::VERSION, $reference,
                ['technologies' => array_values(array_column(array_filter($technologies, fn ($t) => in_array($t['category'] ?? null, ['ecommerce', 'ordering'], true)), 'name'))], observedAt: $snapshot->finishedAt, notify: false);
        }
        $booking = $snapshot->checkStatus('conv_no_online_booking');
        if (in_array($booking, ['detected', 'not_detected'], true)) {
            // conv_no_online_booking "detected" = the problem was found = no booking path.
            $this->facts->record($companyId, 'online_booking', ['value' => $booking === 'not_detected'], FactType::Fact, 0.8, 'assessment', self::VERSION, $reference,
                ['check' => 'conv_no_online_booking', 'status' => $booking], observedAt: $snapshot->finishedAt, notify: false);
        }
        $this->facts->changed($companyId);

        return true;
    }
}
