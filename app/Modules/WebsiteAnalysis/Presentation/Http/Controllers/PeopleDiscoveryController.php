<?php

namespace App\Modules\WebsiteAnalysis\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Services\PeopleDiscoveryService;
use Illuminate\Http\JsonResponse;

class PeopleDiscoveryController extends Controller
{
    public function store(Company $company, PeopleDiscoveryService $service): JsonResponse
    {
        $this->authorize('manageContacts', $company);
        $process = $service->request($company);

        return ApiResponse::success(['process' => $process->uuid ?? $process->id], 'Looking for people published on the website…', 202);
    }
}
