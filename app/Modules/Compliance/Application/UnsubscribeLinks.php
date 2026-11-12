<?php

namespace App\Modules\Compliance\Application;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;

/** Signed, expiring opt-out links (no login needed, email not exposed in clear). */
class UnsubscribeLinks
{
    public function for(string $email, ?int $companyId = null): string
    {
        return URL::temporarySignedRoute('compliance.unsubscribe', now()->addDays((int) config('outreach.unsubscribe_link_days', 365)), [
            't' => Crypt::encryptString(json_encode(['e' => strtolower($email), 'c' => $companyId])),
        ]);
    }

    /** @return array{e: string, c: ?int}|null */
    public function decode(string $token): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true);

            return is_array($data) && isset($data['e']) ? $data : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
