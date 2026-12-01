<?php

namespace App\Modules\Compliance\Application;

use App\Modules\Compliance\Domain\Models\ContactabilityRule;
use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Maintains the contactability matrix. Rules are versioned per key
 * (country × channel × recipient type × source): a draft can be edited in place; changing a
 * reviewed rule creates a new draft version, and the reviewed version keeps applying until the
 * new one is reviewed (which retires every older version of the key). Every change is audited.
 */
class ContactabilityRuleService
{
    private const KEY = ['country_code', 'channel', 'recipient_type', 'source_type'];

    private const CONTENT = ['rule', 'requirements', 'platform_restrictions', 'retention_days', 'legal_reference', 'notes'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): ContactabilityRule
    {
        $data['country_code'] = strtoupper($data['country_code']);
        $key = array_intersect_key($data, array_flip(self::KEY));
        if ($this->versions($key)->where('status', 'draft')->exists()) {
            throw new BusinessRuleException('There is already a draft for this country, channel, recipient and source: edit or review it.');
        }

        $rule = ContactabilityRule::create($key + array_intersect_key($data, array_flip(self::CONTENT)) + [
            'status' => 'draft', 'version' => $this->nextVersion($key), 'created_by' => Auth::id(),
        ]);
        $this->audit->record('compliance.rule_created', 'contactability_rule', $rule->id, [], $rule->only([...self::KEY, 'rule', 'version']));

        return $rule;
    }

    /** @param array<string, mixed> $data Only the content fields; the key of a rule never changes. */
    public function update(ContactabilityRule $rule, array $data): ContactabilityRule
    {
        $content = array_intersect_key($data, array_flip(self::CONTENT));
        if ($rule->status === 'retired') {
            throw new BusinessRuleException('A retired rule cannot be changed.');
        }
        if ($rule->status === 'draft') {
            $before = $rule->only(self::CONTENT);
            $rule->update($content);
            $this->audit->record('compliance.rule_updated', 'contactability_rule', $rule->id, $before, $rule->only(self::CONTENT));

            return $rule;
        }

        // Reviewed: the change is a new draft version; the reviewed one keeps applying meanwhile.
        return $this->create($rule->only(self::KEY) + $content + $rule->only(self::CONTENT));
    }

    public function review(ContactabilityRule $rule): ContactabilityRule
    {
        if ($rule->status !== 'draft') {
            throw new BusinessRuleException('Only a draft can be reviewed.');
        }

        return DB::transaction(function () use ($rule) {
            $retired = $this->versions($rule->only(self::KEY))->whereKeyNot($rule->id)->where('status', '!=', 'retired')->pluck('id');
            ContactabilityRule::whereIn('id', $retired)->update(['status' => 'retired']);
            $rule->update(['status' => 'reviewed', 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
            $this->audit->record('compliance.rule_reviewed', 'contactability_rule', $rule->id, [], $rule->only([...self::KEY, 'rule', 'version']) + ['retired_ids' => $retired->all()]);

            return $rule;
        });
    }

    public function retire(ContactabilityRule $rule, string $reason): ContactabilityRule
    {
        if ($rule->status === 'retired') {
            throw new BusinessRuleException('The rule is already retired.');
        }
        $rule->update(['status' => 'retired', 'notes' => trim(($rule->notes ? $rule->notes."\n" : '').'Retired: '.$reason)]);
        $this->audit->record('compliance.rule_retired', 'contactability_rule', $rule->id, [], ['reason' => $reason]);

        return $rule;
    }

    /** @param array<string, string> $key */
    private function versions(array $key)
    {
        return ContactabilityRule::query()->where($key);
    }

    /** @param array<string, string> $key */
    private function nextVersion(array $key): int
    {
        return (int) $this->versions($key)->max('version') + 1;
    }
}
