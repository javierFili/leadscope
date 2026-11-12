<?php

namespace App\Modules\Reports\Application;

use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Reports\Domain\Models\Report;
use App\Modules\Reports\Domain\Models\ReportVersion;
use App\Modules\Reports\Jobs\GenerateReportJob;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ReportService
{
    public function __construct(
        private readonly ReportDataBuilder $data,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
        private readonly CorrelationContext $correlation,
    ) {}

    public function request(Company $company, string $type, ?string $language = null): Report
    {
        if (! array_key_exists($type, Report::TYPES)) {
            throw new BusinessRuleException('Unknown report type.');
        }
        $language = in_array($language, ['it', 'en', 'es'], true) ? $language : (string) settings('ai.output_language', 'it');
        if ($type === 'consolidated' ? ! $this->hasAnyAssessment($company) : ! $this->latestAnalysis($company)) {
            throw new BusinessRuleException($type === 'consolidated' ? 'The consolidated report needs at least one completed analysis (website, security, technical or opportunity).' : 'Reports need a completed website analysis. Run an analysis first.', 'analysis_required');
        }

        return DB::transaction(function () use ($company, $type, $language) {
            $report = Report::query()->lockForUpdate()->firstOrNew(['company_id' => $company->id, 'type' => $type, 'language' => $language]);
            if ($report->exists && in_array($report->status, ['queued', 'generating'], true)) {
                throw new BusinessRuleException('This report is already being generated.', 'report_in_progress');
            }
            $report->fill([
                'title' => Report::TYPES[$type].' — '.$company->name, 'status' => 'queued', 'requested_by' => Auth::id(),
                'error_message' => null, 'correlation_id' => $this->correlation->get(),
            ])->save();
            $process = $this->tracker->start('Reports', 'report_generation', 'Report: :type — :name', 'report', $report->id, $company->id, labelParams: ['type' => ['t' => Report::TYPES[$report->type]], 'name' => $company->name]);
            $report->update(['tracked_process_id' => $process->id]);

            $job = new GenerateReportJob($report->id);
            $job->processId = $process->id;
            $job->correlationId = $this->correlation->get();
            dispatch($job);

            return $report;
        });
    }

    /** Executed by the queue worker. */
    public function generate(Report $report, ?TrackedProcess $process): ReportVersion
    {
        $report->update(['status' => 'generating']);
        $this->tracker->running($process);
        $company = $report->company;
        $analysis = $this->latestAnalysis($company);
        $snapshot = $this->data->build($company, $report->type, $report->language, $analysis);
        $version = $report->current_version + 1;
        $snapshot['meta']['version'] = $version;

        $pdf = Pdf::loadView('reports::pdf.report', ['d' => $snapshot, 't' => ReportTranslations::for($report->language)])
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $binary = $pdf->output();
        $path = "reports/{$company->uuid}/{$report->uuid}-v{$version}.pdf";
        Storage::disk('local')->put($path, $binary);

        $reportVersion = DB::transaction(function () use ($report, $version, $snapshot, $path, $binary, $analysis) {
            $v = $report->versions()->create([
                'version' => $version, 'data_snapshot' => $snapshot, 'file_path' => $path, 'file_size' => strlen($binary),
                'checksum' => hash('sha256', $binary), 'website_analysis_id' => $analysis?->id, 'generated_by' => $report->requested_by, 'generated_at' => now(),
            ]);
            $report->update(['status' => 'ready', 'current_version' => $version, 'error_message' => null]);

            return $v;
        });

        $this->tracker->complete($process, 'Version :version ready', ['version' => $version]);
        $this->activity->log('Reports', 'report.generated', ':type — :name generated (v:version)', 'report', $report->id, $company->id, userId: $report->requested_by, replace: ['type' => ['t' => Report::TYPES[$report->type]], 'name' => $company->name, 'version' => $version]);
        Log::channel('reports')->info('report.generated', ['report' => $report->uuid, 'version' => $version, 'bytes' => strlen($binary)]);

        return $reportVersion;
    }

    public function fail(Report $report, ?TrackedProcess $process, string $error): void
    {
        $report->update(['status' => $report->current_version > 0 ? 'ready' : 'failed', 'error_message' => mb_substr($error, 0, 1000)]);
        $this->tracker->fail($process ?? TrackedProcess::find($report->tracked_process_id), $error);
        $this->activity->log('Reports', 'report.failed', 'Report generation failed: :error', 'report', $report->id, $report->company_id, userId: $report->requested_by, level: 'error', replace: ['error' => mb_substr($error, 0, 200)]);
    }

    private function hasAnyAssessment(Company $company): bool
    {
        return $this->latestAnalysis($company) !== null
            || Assessment::query()->where('company_id', $company->id)->usable()->exists()
            || OpportunityAnalysis::query()->where('company_id', $company->id)->exists();
    }

    public function latestAnalysis(Company $company): ?WebsiteAnalysis
    {
        return WebsiteAnalysis::query()->where('company_id', $company->id)->whereIn('status', ['completed', 'partial'])->latest('id')->first();
    }
}
