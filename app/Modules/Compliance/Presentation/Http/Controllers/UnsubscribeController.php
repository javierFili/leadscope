<?php

namespace App\Modules\Compliance\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Compliance\Application\ComplianceService;
use App\Modules\Compliance\Application\UnsubscribeLinks;
use App\Modules\Compliance\Domain\Models\OptOutRecord;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public, signed opt-out endpoint included in every outreach email. */
class UnsubscribeController extends Controller
{
    public function show(Request $request, UnsubscribeLinks $links): View
    {
        $data = $links->decode((string) $request->query('t')) ?? abort(404);

        return view('compliance::unsubscribe', [
            'email' => $this->mask($data['e']),
            'done' => OptOutRecord::where('email', $data['e'])->exists(),
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, UnsubscribeLinks $links, ComplianceService $service): View
    {
        $data = $links->decode((string) $request->query('t')) ?? abort(404);
        if (! OptOutRecord::where('email', $data['e'])->exists()) {
            $service->recordOptOut($data['e'], 'unsubscribe_link', $data['c'] ?? null, null, $request->ip());
        }

        return view('compliance::unsubscribe', ['email' => $this->mask($data['e']), 'done' => true, 'action' => null]);
    }

    private function mask(string $email): string
    {
        [$user, $domain] = explode('@', $email) + [1 => ''];

        return mb_substr($user, 0, 2).str_repeat('•', max(1, mb_strlen($user) - 2)).'@'.$domain;
    }
}
