<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Fills companies.last_email_sent_at from deliveries already sent before the column existed. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE companies c
            JOIN (
                SELECT e.company_id, MAX(d.sent_at) AS last_sent
                FROM email_deliveries d
                JOIN email_drafts e ON e.id = d.email_draft_id
                WHERE d.status = 'sent' AND d.sent_at IS NOT NULL
                GROUP BY e.company_id
            ) s ON s.company_id = c.id
            SET c.last_email_sent_at = s.last_sent
        SQL);
    }

    public function down(): void
    {
        // Column is dropped by the Leads migration rollback.
    }
};
