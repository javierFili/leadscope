<?php

namespace App\Modules\Leads\Console;

use App\Modules\Leads\Application\Services\ContactClassifier;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\CompanyContact;
use Illuminate\Console\Command;

/** Fills origin, verification status, date obtained, country and recipient type of existing contacts. Only empty values; dry run by default. */
class BackfillContactProvenanceCommand extends Command
{
    protected $signature = 'leads:backfill-contact-provenance {--apply : Write the values (without it, only counts)}';

    protected $description = 'Fill the provenance columns of existing company contacts';

    public function handle(): int
    {
        $query = CompanyContact::query()->with('company:id,country')->whereNull('origin');
        $total = (clone $query)->count();
        if (! $this->option('apply')) {
            $this->warn("Dry run: {$total} contact(s) without provenance. Re-run with --apply.");

            return self::SUCCESS;
        }
        $query->chunkById(500, function ($contacts) {
            foreach ($contacts as $c) {
                $origin = ContactClassifier::origin($c->source);
                $subject = $c->type === ContactType::Email ? ContactClassifier::emailSubjectType($c->normalized_value) : null;
                $c->forceFill([
                    'origin' => in_array($origin, ContactClassifier::ORIGINS, true) ? $origin : 'manual',
                    'verification_status' => $c->verification_status ?? ($c->verified_at ? 'verified' : 'unverified'),
                    'verification_method' => $c->verification_method ?? ($c->verified_at ? 'manual' : null),
                    'obtained_at' => $c->obtained_at ?? $c->created_at,
                    'country_code' => $c->country_code ?? $c->company?->country,
                    'subject_type' => $c->subject_type ?? ($subject === 'generic_corporate' ? $subject : null), // others are reviewed by a person
                ])->save();
            }
        });
        $this->info("{$total} contact(s) updated.");

        return self::SUCCESS;
    }
}
