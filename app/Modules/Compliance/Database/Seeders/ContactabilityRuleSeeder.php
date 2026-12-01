<?php

namespace App\Modules\Compliance\Database\Seeders;

use App\Modules\Compliance\Domain\Models\ContactabilityRule;
use Illuminate\Database\Seeder;

/**
 * Initial contactability matrix (research of 2026-11-30, docs/COMPLIANCE_AND_OUTREACH.md;
 * NOT legal advice). Bolivia is "reviewed" (owner decision 2026-11-30); every other row is a
 * "draft" and therefore blocks contact until someone reviews it in Compliance › Matrix.
 * Idempotent: a row is created only when no version exists for its key (edits are never overwritten).
 *
 *   php artisan db:seed --class='App\Modules\Compliance\Database\Seeders\ContactabilityRuleSeeder' --force
 */
class ContactabilityRuleSeeder extends Seeder
{
    private const NOTICE = ['identify_sender' => true, 'source_notice' => true, 'unsubscribe' => true];

    public function run(): void
    {
        foreach ($this->rows() as $row) {
            $exists = ContactabilityRule::query()->where('country_code', $row['country_code'])->where('channel', $row['channel'])
                ->where('recipient_type', $row['recipient_type'])->where('source_type', $row['source_type'])->exists();
            if (! $exists) {
                ContactabilityRule::create($row + ['version' => 1]);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        $reviewed = ['status' => 'reviewed', 'reviewed_at' => '2026-11-30 00:00:00', 'notes' => 'Owner decision 2026-11-30 (pilot market). No general data protection law in Bolivia; identify the sender, state the source and honour opt-outs.'];
        $draft = ['status' => 'draft'];
        $r = fn (string $country, string $channel, string $recipient, string $rule, array $extra = [], array $requirements = self::NOTICE, string $reference = '') => [
            'country_code' => $country, 'channel' => $channel, 'recipient_type' => $recipient, 'source_type' => 'any', 'rule' => $rule,
            'requirements' => $requirements, 'legal_reference' => $reference ?: null,
        ] + $extra;

        $rows = [
            // Bolivia — reviewed.
            $r('BO', 'email', 'generic_corporate', 'allowed_optout', $reviewed, self::NOTICE, 'CPE arts. 21, 130-131; Ley 164 / DS 1793 (identification and opt-out)'),
            $r('BO', 'email', 'named_professional', 'allowed_optout', $reviewed, self::NOTICE, 'CPE arts. 21, 130-131; Ley 164 / DS 1793 (identification and opt-out)'),
            $r('BO', 'phone', 'any', 'allowed_optout', $reviewed, ['identify_sender' => true, 'record_call' => true], 'CPE art. 21'),
            $r('BO', 'linkedin_manual', 'named_professional', 'allowed_optout', $reviewed, ['manual_only' => true], 'LinkedIn User Agreement §8.2: no automation'),
            $r('BO', 'whatsapp', 'any', 'consent_required', $reviewed, ['approved_template' => true], 'WhatsApp Business Messaging Policy: prior opt-in'),
            $r('BO', 'email', 'personal', 'review_required', $reviewed, self::NOTICE, 'Personal mailbox of a natural person'),
            // Drafts (blocked until reviewed).
            $r('PE', 'email', 'generic_corporate', 'allowed_optout', $draft, self::NOTICE + ['subject_prefix' => 'PUBLICIDAD'], 'Ley 28493; Ley 29733; DS 016-2024-JUS'),
            $r('PE', 'email', 'named_professional', 'review_required', $draft, self::NOTICE, 'Ley 29733; Ley 32323'),
            $r('CO', 'email', 'generic_corporate', 'allowed_optout', $draft, self::NOTICE + ['business_hours' => 'Mo-Fr 07-19, Sa 08-15', 'max_per_week' => 1], 'Ley 2300 de 2023'),
            $r('CO', 'email', 'named_professional', 'consent_required', $draft, self::NOTICE, 'Ley 1581 de 2012'),
            $r('CL', 'email', 'any', 'review_required', $draft, self::NOTICE, 'Ley 19.628; Ley 19.496 art. 28 B; Ley 21.719 (effective date to confirm)'),
            $r('AR', 'email', 'any', 'allowed_optout', $draft, self::NOTICE, 'Ley 25.326 art. 27'),
            $r('UY', 'email', 'any', 'allowed_optout', $draft, self::NOTICE, 'Ley 18.331 art. 21'),
            $r('BR', 'email', 'generic_corporate', 'allowed_optout', $draft, self::NOTICE, 'LGPD'),
            $r('BR', 'email', 'named_professional', 'legitimate_interest', $draft, self::NOTICE, 'LGPD art. 7 IX, art. 10; ANPD guide 2024'),
            $r('EC', 'email', 'generic_corporate', 'allowed_optout', $draft, self::NOTICE, 'LOPDP'),
            $r('EC', 'email', 'named_professional', 'legitimate_interest', $draft, self::NOTICE, 'LOPDP art. 7'),
            $r('PY', 'email', 'any', 'allowed_optout', $draft, self::NOTICE, 'Ley 4868/2013; Ley 7593/2025 from 11/2027'),
            $r('VE', 'email', 'any', 'allowed_optout', $draft, self::NOTICE, 'No specific law; check sanctions lists'),
            $r('MX', 'email', 'generic_corporate', 'allowed_optout', $draft, self::NOTICE, 'LFPDPPP 2025'),
            $r('MX', 'email', 'named_professional', 'allowed_optout', $draft, self::NOTICE + ['privacy_notice' => true], 'LFPDPPP 2025 (privacy notice on first contact)'),
            $r('ES', 'email', 'any', 'consent_required', $draft, self::NOTICE, 'LSSI art. 21; LOPDGDD'),
            $r('DE', 'email', 'any', 'consent_required', $draft, self::NOTICE, 'UWG §7'),
            $r('IT', 'email', 'any', 'consent_required', $draft, self::NOTICE, 'Codice Privacy art. 130'),
        ];
        foreach (['PE', 'CO', 'CL', 'AR', 'UY', 'BR', 'EC', 'PY', 'VE', 'MX', 'ES', 'DE', 'IT'] as $country) {
            $rows[] = $r($country, 'whatsapp', 'any', 'consent_required', $draft, ['approved_template' => true], 'WhatsApp Business Messaging Policy: prior opt-in');
        }

        return $rows;
    }
}
