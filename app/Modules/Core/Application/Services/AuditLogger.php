<?php

namespace App\Modules\Core\Application\Services;

use App\Modules\Core\Domain\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/** Security/compliance audit trail for sensitive changes. */
class AuditLogger
{
    private const REDACTED = ['password', 'remember_token', 'api_key', 'token', 'secret'];

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function record(string $action, string $auditableType, ?int $auditableId, array $old = [], array $new = []): AuditLog
    {
        return AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $this->redact($old) ?: null,
            'new_values' => $this->redact($new) ?: null,
            'ip_address' => app()->runningInConsole() ? null : Request::ip(),
            'user_agent' => app()->runningInConsole() ? null : mb_substr((string) Request::userAgent(), 0, 255),
        ]);
    }

    /** @param array<string, mixed> $values */
    private function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED, true)) {
                $values[$key] = '[redacted]';
            }
        }

        return $values;
    }
}
