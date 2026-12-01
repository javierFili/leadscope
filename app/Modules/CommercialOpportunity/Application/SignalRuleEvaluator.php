<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\CommercialOpportunity\Domain\DTOs\OpportunityFacts;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;

/**
 * Evaluates the declarative signal rules (see config/commercial_opportunity.php).
 * Three-valued logic: true (evidence found), false (evaluated, no problem),
 * null (data missing) — missing data never fires a signal.
 */
class SignalRuleEvaluator
{
    public const FACTS = [
        'company.has_website', 'company.category', 'company.has_phone', 'company.has_email', 'company.email_verified',
        'company.has_contact_form', 'company.has_social', 'company.business_status', 'company.rating', 'company.ratings_count',
        'company.sector', 'company.size_band', 'company.locations_count', 'company.uses_ecommerce', 'company.online_booking', 'company.has_customer_portal',
    ];

    /** Strength of the evidence of a fact condition (findings are always observed). */
    public const FACT_EVIDENCE = [
        'company.sector' => 'inferred', 'company.size_band' => 'inferred', 'company.locations_count' => 'provider', 'company.uses_ecommerce' => 'observed',
        'company.online_booking' => 'observed', 'company.has_customer_portal' => 'observed', 'company.has_website' => 'provider', 'company.category' => 'provider',
        'company.rating' => 'provider', 'company.ratings_count' => 'provider', 'company.business_status' => 'provider',
    ];

    /** observed > declared > provider > inferred: the strongest evidence among the hits. @param list<array<string, mixed>> $evidence */
    public static function evidenceType(array $evidence): ?string
    {
        $rank = ['observed' => 4, 'declared' => 3, 'provider' => 2, 'inferred' => 1];
        $best = null;
        foreach ($evidence as $e) {
            $type = ($e['type'] ?? null) === 'fact' ? (self::FACT_EVIDENCE[$e['ref'] ?? ''] ?? 'declared') : 'observed';
            if ($best === null || $rank[$type] > $rank[$best]) {
                $best = $type;
            }
        }

        return $best;
    }

    /**
     * @return array{result: ?bool, evidence: list<array<string, mixed>>, confidence: float}
     */
    public function evaluate(array $rule, OpportunityFacts $facts): array
    {
        $outcomes = array_map(fn ($c) => $this->condition($c, $facts), $rule['conditions'] ?? []);
        if (! $outcomes) {
            return ['result' => null, 'evidence' => [], 'confidence' => 0.0];
        }
        $values = array_column($outcomes, 'result');
        $result = ($rule['match'] ?? 'any') === 'all'
            ? (in_array(false, $values, true) ? false : (in_array(null, $values, true) ? null : true))
            : (in_array(true, $values, true) ? true : (in_array(null, $values, true) ? null : false));
        $hits = array_values(array_filter($outcomes, fn ($o) => $o['result'] === true));

        return [
            'result' => $result,
            'evidence' => $result ? array_merge(...array_column($hits, 'evidence')) : [],
            'confidence' => $result ? max(array_column($hits, 'confidence')) : 0.0,
        ];
    }

    /** @return array{result: ?bool, evidence: list<array<string, mixed>>, confidence: float} */
    private function condition(array $c, OpportunityFacts $facts): array
    {
        if (($c['type'] ?? null) === 'fact') {
            $value = $facts->fact((string) $c['fact']);
            if ($value === null) {
                return ['result' => null, 'evidence' => [], 'confidence' => 0.0];
            }
            $ok = match ($c['op'] ?? 'eq') {
                'eq' => $value === $c['value'],
                'neq' => $value !== $c['value'],
                'gte' => is_numeric($value) && $value >= $c['value'],
                'lte' => is_numeric($value) && $value <= $c['value'],
                'in' => in_array($value, (array) $c['value'], true),
                default => false,
            };

            return ['result' => $ok, 'evidence' => $ok ? [['type' => 'fact', 'ref' => (string) $c['fact'], 'value' => $value]] : [], 'confidence' => 1.0];
        }

        $snapshot = $facts->assessment((string) ($c['source'] ?? ''));
        if (! $snapshot) {
            return ['result' => null, 'evidence' => [], 'confidence' => 0.0];
        }
        $minRank = Severity::tryFrom($c['min_severity'] ?? 'low')?->rank() ?? Severity::Low->rank();
        $evidence = [];
        $confidence = 0.0;
        $evaluated = false;
        foreach ((array) ($c['codes'] ?? []) as $code) {
            $status = $snapshot->checkStatus($code);
            $evaluated = $evaluated || in_array($status, ['detected', 'not_detected', 'not_applicable'], true);
            foreach ($snapshot->detected as $f) {
                if ($f['code'] === $code && Severity::from($f['severity'])->rank() <= $minRank) {
                    $evidence[] = ['type' => 'finding', 'ref' => "{$snapshot->type}.{$code}", 'source' => $snapshot->type, 'assessment' => $snapshot->uuid,
                        'code' => $code, 'severity' => $f['severity'], 'confidence' => $f['confidence'], 'title' => $f['title'], 'affected' => $f['affected']];
                    $confidence = max($confidence, (float) $f['confidence']);
                }
            }
        }
        if ($evidence) {
            // Stale assessments still count but with reduced confidence.
            return ['result' => true, 'evidence' => $evidence, 'confidence' => $snapshot->isStale() ? $confidence * 0.8 : $confidence];
        }

        return ['result' => $evaluated ? false : null, 'evidence' => [], 'confidence' => 0.0];
    }

    /** Validates a rule edited from the application. */
    public function validate(mixed $rule): array
    {
        if (! is_array($rule) || ! in_array($rule['match'] ?? null, ['any', 'all'], true) || empty($rule['conditions']) || ! is_array($rule['conditions'])) {
            throw new BusinessRuleException('The rule needs "match" (any|all) and at least one condition.', 'invalid_rule');
        }
        foreach ($rule['conditions'] as $c) {
            $type = $c['type'] ?? null;
            if ($type === 'finding') {
                if (! in_array($c['source'] ?? null, ['security', 'technical'], true) || empty($c['codes']) || ! is_array($c['codes'])
                    || array_filter($c['codes'], fn ($code) => ! is_string($code) || ! preg_match('/^[a-z0-9_]{2,80}$/', $code))
                    || (isset($c['min_severity']) && ! Severity::tryFrom($c['min_severity']))) {
                    throw new BusinessRuleException('Invalid finding condition: source (security|technical), codes and min_severity are required.', 'invalid_rule');
                }
            } elseif ($type === 'fact') {
                if (! in_array($c['fact'] ?? null, self::FACTS, true) || ! in_array($c['op'] ?? 'eq', ['eq', 'neq', 'gte', 'lte', 'in'], true) || ! array_key_exists('value', $c)) {
                    throw new BusinessRuleException('Invalid fact condition: unknown fact or operator.', 'invalid_rule');
                }
            } else {
                throw new BusinessRuleException('Unknown condition type (use "finding" or "fact").', 'invalid_rule');
            }
        }

        return ['match' => $rule['match'], 'conditions' => array_values($rule['conditions'])];
    }
}
