<?php

namespace App\Modules\Leads\Application\Services;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyContact;
use App\Modules\Leads\Domain\Models\CompanyPerson;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * People of a company (decision makers), always with origin, source, date obtained and expiry.
 * Only people published by the company itself, provided by an authorized provider, entered by a person
 * or inbound are stored; personal data expires according to config/contact_intelligence.php.
 */
class PeopleService
{
    public const FIELDS = ['first_name', 'last_name', 'full_name', 'job_title', 'role_code', 'department', 'seniority', 'profile_url', 'contact_restriction'];

    public function __construct(private readonly CompanyService $companies, private readonly ActivityLogger $activity) {}

    /** @param array<string, mixed> $data */
    public function create(Company $company, array $data): CompanyPerson
    {
        $origin = $data['origin'] ?? 'manual';
        if (! in_array($origin, ContactClassifier::ORIGINS, true)) {
            throw new BusinessRuleException('Unknown origin.', 'invalid_origin');
        }
        if ($origin !== 'manual' && blank($data['source_reference'] ?? null)) {
            throw new BusinessRuleException('Record where this person was found (URL or reference).', 'source_reference_required');
        }
        $fullName = trim((string) ($data['full_name'] ?? trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''))));
        if ($fullName === '') {
            throw new BusinessRuleException('The name of the person is required.', 'name_required');
        }
        $existing = $company->people()->whereRaw('LOWER(full_name) = ?', [mb_strtolower($fullName)])->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($company, $data, $origin, $fullName) {
            $days = config("contact_intelligence.retention_days.{$origin}");
            $person = $company->people()->create(array_intersect_key($data, array_flip(self::FIELDS)) + [
                'full_name' => mb_substr($fullName, 0, 160),
                'role_code' => $data['role_code'] ?? $this->roleFromTitle($data['job_title'] ?? null),
                'origin' => $origin, 'source' => $data['source'] ?? $origin, 'source_reference' => isset($data['source_reference']) ? mb_substr($data['source_reference'], 0, 500) : null,
                'obtained_at' => now(), 'expires_at' => $days ? now()->addDays((int) $days) : null,
                'contact_restriction' => $data['contact_restriction'] ?? ($origin === 'inferred' ? 'pending_review' : 'none'),
                'profile_url_hash' => isset($data['profile_url']) ? self::hashUrl($data['profile_url']) : null,
                'created_by' => Auth::id(),
            ]);
            $this->activity->log('Leads', 'company.person_added', 'Person added to “:name” (:origin)', 'company', $company->id, $company->id, replace: ['name' => $company->name, 'origin' => ['t' => str_replace('_', ' ', $origin)]]);

            return $person;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(CompanyPerson $person, array $data): CompanyPerson
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));
        if (array_key_exists('profile_url', $data)) {
            $data['profile_url_hash'] = $data['profile_url'] ? self::hashUrl($data['profile_url']) : null;
        }
        $person->update($data);

        return $person;
    }

    /** A channel (email/phone) of the person, with the same provenance rules as any company contact. */
    public function addChannel(CompanyPerson $person, ContactType $type, string $value, ?string $sourceReference = null): CompanyContact
    {
        return $this->companies->addContact($person->company, $type, $value, $person->source, $sourceReference ?? $person->source_reference, $person->full_name, false, $person, $person->origin);
    }

    /** Removes the person and their personal data (channels of the person are deleted too). */
    public function remove(CompanyPerson $person, string $reason = 'manual'): void
    {
        DB::transaction(function () use ($person, $reason) {
            $person->contacts()->delete();
            $person->forceFill(['first_name' => null, 'last_name' => null, 'full_name' => '[removed]', 'job_title' => null, 'profile_url' => null, 'source_reference' => null])->save();
            $person->delete();
            $this->activity->log('Leads', 'company.person_removed', 'Person removed (:reason)', 'company', $person->company_id, $person->company_id, replace: ['reason' => $reason]);
        });
    }

    public function roleFromTitle(?string $title): ?string
    {
        $title = mb_strtolower((string) $title);
        if ($title === '') {
            return null;
        }
        foreach ((array) config('contact_intelligence.roles') as $code => $role) {
            foreach ($role['keywords'] as $k) {
                if (preg_match('/(^|\W)'.preg_quote($k, '/').'($|\W)/u', $title)) {
                    return $code;
                }
            }
        }

        return 'other';
    }

    public static function hashUrl(string $url): string
    {
        return hash('sha256', rtrim(strtolower(trim(preg_replace('#^https?://(www\.)?#i', '', $url) ?? $url)), '/'));
    }
}
