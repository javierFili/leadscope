import { t } from '@/i18n';

/** Stages of a discovery run in which the user still has to wait (DiscoveryProgressService::ACTIVE_STAGES). */
export const ACTIVE_DISCOVERY_STAGES = ['queued', 'searching', 'saving', 'analyzing'];

/** Short plain-language step of a run (list of runs, top-bar indicator). */
export function discoveryStageText(run) {
    const p = run.pipeline;
    if (!p) return null;
    if (p.stalled) return t('Waiting for the background processor');
    return {
        queued: t('Waiting to start…'),
        searching: t('Searching Google Maps…'),
        saving: run.progress?.total ? t('Saving :current/:total', { current: run.progress.current, total: run.progress.total }) : t('Saving results…'),
        analyzing: t('Analyzing websites :ready/:total', { ready: p.analysis?.ready ?? 0, total: p.analysis?.total ?? 0 }),
    }[p.stage] ?? null;
}

/** 0-100 progress of the current step, or null when it cannot be measured. */
export function discoveryStagePercent(run) {
    const p = run.pipeline;
    if (p?.stage === 'saving' && run.progress?.total) return Math.round((run.progress.current / run.progress.total) * 100);
    if (p?.stage === 'analyzing' && p.analysis?.total) return Math.round((p.analysis.ready / p.analysis.total) * 100);
    return null;
}
