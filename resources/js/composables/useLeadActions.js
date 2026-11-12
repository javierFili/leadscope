import { router } from '@inertiajs/vue3';
import { apiCall } from '@/utils/http';
import { confirm } from '@/composables/useConfirm';
import { t } from '@/i18n';

/** Actions available on a company from any screen (list, profile, dashboard). */
export function useLeadActions() {
    async function analyze(company) {
        if (!company.website) {
            return apiCall(() => Promise.reject({ message: t('This company has no website to analyze.') }), { errorTitle: t('Cannot analyze') });
        }
        return apiCall((http) => http.post(`/companies/${company.uuid}/website-analyses`), {
            success: t('Website analysis queued'),
            errorTitle: t('Analysis not started'),
        });
    }

    async function generateReport(company, type = 'website_analysis') {
        return apiCall((http) => http.post(`/companies/${company.uuid}/reports`, { type }), {
            success: t('Report generation queued'),
            errorTitle: t('Report not generated'),
        });
    }

    async function toggleFavorite(company) {
        const data = await apiCall((http) => http.post(`/companies/${company.uuid}/favorite`), { success: (d) => d.message });
        if (data) company.is_favorite = data.data.is_favorite;
        return data;
    }

    async function archive(company, onDone) {
        const ok = await confirm({ title: t('Archive this company?'), text: t('“:name” will be hidden from lists. Analyses and history are kept.', { name: company.name }), confirmLabel: t('Archive'), tone: 'danger' });
        if (!ok) return null;
        const data = await apiCall((http) => http.delete(`/companies/${company.uuid}`), { success: t('Company archived') });
        if (data && onDone) onDone();
        return data;
    }

    function prepareEmail(company) {
        router.visit(`/emails/compose/${company.uuid}`);
    }

    return { analyze, generateReport, toggleFavorite, archive, prepareEmail };
}
