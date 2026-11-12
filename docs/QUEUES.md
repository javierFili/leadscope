# Queues

Driver: **database** (`QUEUE_CONNECTION=database`, tables `jobs`, `job_batches`, `failed_jobs`). No Redis, no Horizon.
`config/queue.php`: `after_commit = true` (jobs are pushed only after the DB transaction that created them commits), `retry_after = 300` (> longest job timeout).

| Queue | Jobs | Tries / backoff / timeout |
|---|---|---|
| `emails` | `SendEmailJob`, `RetryFailedEmailJob` (hourly) | 3 / 60, 300, 900 s / 120 s |
| `ai` | `RunAiAnalysisJob` | 3 / 60, 300 s / 175 s |
| `analysis` | `PrepareWebsiteAnalysisJob` → `RunPageSpeedStrategyJob` ×2 → `FinalizeWebsiteAnalysisJob` (chain) | 2–3 / 60, 180 s / 60–175 s |
| `discovery` | `RunDiscoveryJob` (unique per run) | 3 / 30, 120 s / 170 s |
| `reports` | `GenerateReportJob` | 2 / 30 s / 170 s |
| `analysis` | `RunAssessmentJob` (security / technical, unique per assessment), `RecalculateOpportunityJob` (DB-only) | 2 / 60 s / 170 s · 2 / – / 60 s |

The new jobs use the **existing** `analysis` queue: the worker command does not change. Analyzer failures are isolated inside the job
(an assessment ends `partially_completed`); a re-delivered job resumes and skips analyzers already finished; cancelled assessments are no-ops.

## Running workers

```bash
php artisan queue:work database --queue=emails,ai,analysis,discovery,reports,default --tries=3 --timeout=180
```

Run 1+ workers (e.g. with systemd or Supervisor in production). Restart them after deploying code: `php artisan queue:restart`.
The scheduler (retention purges, failed email retries) needs: `* * * * * php /path/artisan schedule:run` (or `php artisan schedule:work` locally).

## Behaviour

- **Idempotency**: discovery results are upserted by `(run, external_id)`; finished runs/analyses/AI analyses are no-ops when re-run;
  email deliveries have a unique `idempotency_key` (draft + version + recipient) and the worker locks the delivery row (`SELECT … FOR UPDATE`)
  and only sends `queued`/`failed` deliveries — a delivery is never sent twice.
- **Retries**: provider rate limits release the job with the provider's `Retry-After`; transient errors are retried; configuration/auth errors fail immediately.
- **Definitive failures** (`failed()`): the business record (run, analysis, AI analysis, report, delivery) and its `tracked_processes` row are marked failed with the error.
- **Progress**: `tracked_processes.progress_current/total` (dashboard, notifications). Unmeasurable work has `progress_total = null` and the UI shows an indeterminate bar.
- **Failed jobs**: visible and retryable/deletable in *System › Errors & Failed Jobs*, or `php artisan queue:failed`, `queue:retry <uuid>`.
- Every job carries the correlation id of the request that dispatched it; logs: `storage/logs/queue-*.log` plus per-context channels.
