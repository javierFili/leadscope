<?php

namespace App\Modules\CompanyIntelligence\Application\Contributors;

use App\Modules\CompanyIntelligence\Application\FactRecorder;
use App\Modules\CompanyIntelligence\Domain\Enums\FactType;
use App\Modules\Discovery\Application\Services\SectorDirectory;
use App\Modules\Leads\Domain\Models\Company;

/**
 * Facts derivable from the directory listing: sector (from the Google place type, an inference),
 * number of locations (main place + branches with the same domain) and, from 2 locations on, a weak size inference.
 */
class PlacesContributor
{
    public const VERSION = 'places_contributor@1';

    public function __construct(private readonly FactRecorder $facts, private readonly SectorDirectory $sectors) {}

    public function contribute(Company $company): void
    {
        $sector = $this->sectors->forGoogleType($company->business_category);
        if ($sector) {
            $this->facts->record($company->id, 'sector', ['code' => $sector->code, 'name' => $sector->name_es], FactType::Inference, 0.7, 'places', self::VERSION,
                'google_type:'.$company->business_category, ['google_type' => $company->business_category, 'rule' => 'sectors.google_types'], notify: false);
        }

        $count = 1 + $company->locations()->count();
        if ($company->google_place_id || $count > 1) {
            $this->facts->record($company->id, 'locations_count', ['count' => $count], FactType::Fact, 0.9, 'places', self::VERSION,
                $company->google_place_id ? 'place_id:'.$company->google_place_id : null, ['main_place' => (bool) $company->google_place_id, 'branches' => $count - 1], notify: false);
        }
        $band = match (true) {
            $count >= 10 => 'large',
            $count >= 3 => 'medium',
            $count === 2 => 'small_signals',
            default => null,
        };
        if ($band) {
            $this->facts->record($company->id, 'size_band', ['band' => $band], FactType::Inference, 0.6, 'places', self::VERSION, null,
                ['rule' => 'locations_count', 'locations' => $count], notify: false);
        }
        $this->facts->changed($company->id);
    }
}
