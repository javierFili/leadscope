<?php

namespace App\Modules\Leads\Console;

use App\Modules\Leads\Application\Services\PeopleService;
use App\Modules\Leads\Domain\Models\CompanyContact;
use App\Modules\Leads\Domain\Models\CompanyPerson;
use Illuminate\Console\Command;

/** Removes personal data past its retention (people and their channels, expired inferred/provider contacts). */
class EnforceContactRetentionCommand extends Command
{
    protected $signature = 'leads:enforce-contact-retention {--dry-run : Only count}';

    protected $description = 'Remove people and contacts whose retention period has ended';

    public function handle(PeopleService $people): int
    {
        $expiredPeople = CompanyPerson::query()->whereNotNull('expires_at')->where('expires_at', '<=', now());
        $expiredContacts = CompanyContact::query()->whereNull('company_person_id')->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->whereIn('origin', ['inferred', 'provider_authorized']);
        $this->line('People: '.(clone $expiredPeople)->count().' · contacts: '.(clone $expiredContacts)->count());
        if ($this->option('dry-run')) {
            $this->warn('Dry run: nothing removed.');

            return self::SUCCESS;
        }
        $expiredPeople->get()->each(fn (CompanyPerson $p) => $people->remove($p, 'retention'));
        $expiredContacts->delete();
        $this->info('Retention enforced.');

        return self::SUCCESS;
    }
}
