<?php

namespace App\Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Maintenance: wipes every lead and everything generated from leads (discovery, analyses, AI, scores,
 * opportunities, reports, emails, activity) to start from zero. Works on table names only so Core does
 * not depend on the business modules. Users, settings, templates, catalogs, scoring profiles, prompt
 * versions, provider usage logs and (by default) compliance records are kept.
 */
class ResetLeadDataCommand extends Command
{
    protected $signature = 'app:reset-lead-data
        {--dry-run : Only show what would be deleted}
        {--with-compliance : Also delete consents, legal reviews, opt-outs and suppressions (NOT recommended)}
        {--force : Skip the confirmation (required in production)}';

    protected $description = 'Delete all leads, analyses, reports, emails and activity, keeping users and configuration';

    /** Tables wiped, grouped for the summary. Order is irrelevant (FK checks are disabled while truncating). */
    public const TABLES = [
        'Leads' => ['companies', 'company_contacts', 'company_favorites', 'company_notes', 'company_sources', 'company_status_history', 'company_locations', 'company_groups'],
        'Company intelligence' => ['company_facts'],
        'Discovery' => ['discovery_runs', 'discovery_queries', 'discovery_results'],
        'Website analysis' => ['website_analyses', 'website_analysis_runs', 'website_audits', 'website_findings', 'website_metrics'],
        'Technical assessment' => ['assessments', 'assessment_analyzer_runs', 'assessment_findings'],
        'AI analysis' => ['ai_analyses', 'ai_analysis_results'],
        'Commercial opportunities' => ['opportunity_analyses', 'opportunity_services', 'opportunity_signals'],
        'Scoring' => ['score_results', 'score_factors'],
        'Reports' => ['reports', 'report_versions'],
        'Emails' => ['email_drafts', 'email_draft_versions', 'email_approvals', 'email_attachments', 'email_deliveries', 'email_delivery_events'],
        'CRM' => ['deals', 'deal_stage_history', 'crm_activities', 'meetings', 'proposals', 'communications'],
        'Activity & processes' => ['activity_logs', 'tracked_processes', 'jobs', 'failed_jobs', 'job_batches'],
    ];

    public const COMPLIANCE_TABLES = ['consent_records', 'legal_reviews', 'opt_out_records', 'suppression_entries'];

    public const STORAGE_DIRECTORIES = ['reports'];

    public function handle(): int
    {
        $groups = self::TABLES;
        if ($this->option('with-compliance')) {
            $groups['Compliance'] = self::COMPLIANCE_TABLES;
        }

        $rows = [];
        $total = 0;
        foreach ($groups as $group => $tables) {
            foreach ($tables as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $count = DB::table($table)->count();
                $total += $count;
                $rows[] = [$group, $table, $count];
            }
        }
        $files = collect(self::STORAGE_DIRECTORIES)->sum(fn ($dir) => count(Storage::disk('local')->allFiles($dir)));

        $this->table(['Group', 'Table', 'Rows'], $rows);
        $this->line('Files in storage ('.implode(', ', self::STORAGE_DIRECTORIES)."): {$files}");
        $this->newLine();
        $this->info('Kept: users, settings, email templates, service/signal catalogs, scoring profiles & rules, AI prompt versions, provider usage logs'
            .($this->option('with-compliance') ? '.' : ', compliance records (opt-outs, suppressions, consents, legal reviews).'));

        if ($this->option('dry-run')) {
            $this->warn("Dry run: nothing deleted ({$total} rows, {$files} files would be removed).");

            return self::SUCCESS;
        }

        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Production environment: re-run with --force to confirm.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm("Delete {$total} rows and {$files} files permanently? This cannot be undone.")) {
            $this->line('Cancelled.');

            return self::FAILURE;
        }

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($rows as [, $table]) {
                DB::table($table)->truncate(); // also resets AUTO_INCREMENT: IDs start again from 1
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        foreach (self::STORAGE_DIRECTORIES as $dir) {
            Storage::disk('local')->deleteDirectory($dir);
        }
        Cache::flush(); // navigation counters, dashboard aggregates, settings cache

        $this->info("Done: {$total} rows and {$files} files deleted. Restart the workers: php artisan queue:restart");

        return self::SUCCESS;
    }
}
