import { afterEach, describe, expect, it, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { http, apiCall, errorMessage } from '@/utils/http';
import { toastState, dismiss } from '@/composables/useToast';
import { usePolling } from '@/composables/usePolling';
import { useLeadActions } from '@/composables/useLeadActions';
import { confirmState, settleConfirm } from '@/composables/useConfirm';
import { router } from '@inertiajs/vue3';

afterEach(() => { vi.restoreAllMocks(); vi.useRealTimers(); toastState.items.splice(0); });

describe('http helpers', () => {
    it('extracts readable error messages', () => {
        expect(errorMessage({ response: { data: { errors: { city: ['City required'] } } } })).toBe('City required');
        expect(errorMessage({ response: { data: { message: 'Blocked by compliance' } } })).toBe('Blocked by compliance');
        expect(errorMessage({ response: { status: 403, data: {} } })).toContain('permission');
        expect(errorMessage({ response: { status: 419, data: {} } })).toContain('session');
        expect(errorMessage({ code: 'ECONNABORTED' })).toBe('The request timed out.');
        expect(errorMessage({})).toBe('Unexpected error');
    });
    it('apiCall shows success and error toasts', async () => {
        const ok = await apiCall(async () => ({ data: { message: 'done', data: 1 } }), { success: (d) => d.message });
        expect(ok.data).toBe(1);
        expect(toastState.items.at(-1)).toMatchObject({ type: 'success', title: 'done' });
        const fail = await apiCall(async () => { throw { response: { data: { message: 'nope' } } }; }, { errorTitle: 'Failed' });
        expect(fail).toBeNull();
        expect(toastState.items.at(-1)).toMatchObject({ type: 'error', title: 'Failed', message: 'nope' });
        dismiss(toastState.items[0].id);
        expect(toastState.items).toHaveLength(1);
    });
    it('uses the versioned API base URL with XSRF protection', () => {
        expect(http.defaults.baseURL).toBe('/api/v1');
        expect(http.defaults.xsrfHeaderName).toBe('X-XSRF-TOKEN');
    });
});

describe('usePolling', () => {
    it('polls while the condition holds and stops on unmount', async () => {
        vi.useFakeTimers();
        const fn = vi.fn();
        let keep = true;
        const C = defineComponent({ setup() { const p = usePolling(fn, { interval: 1000, shouldContinue: () => keep }); p.start(); return () => h('div'); } });
        const w = mount(C);
        await vi.advanceTimersByTimeAsync(1000);
        await vi.advanceTimersByTimeAsync(1000);
        expect(fn).toHaveBeenCalledTimes(2);
        keep = false;
        await vi.advanceTimersByTimeAsync(3000);
        expect(fn).toHaveBeenCalledTimes(3);
        w.unmount();
    });
});

describe('useLeadActions', () => {
    const company = { uuid: 'c1', name: 'Bar', website: 'https://bar.example', is_favorite: false };
    it('queues analysis, reports and toggles favorites through the API', async () => {
        const post = vi.spyOn(http, 'post').mockImplementation(async (url) => ({ data: url.endsWith('favorite') ? { message: 'Added', data: { is_favorite: true } } : { message: 'queued' } }));
        const a = useLeadActions();
        await a.analyze(company);
        await a.generateReport(company, 'executive_summary');
        await a.toggleFavorite(company);
        expect(post.mock.calls.map((c) => c[0])).toEqual(['/companies/c1/website-analyses', '/companies/c1/reports', '/companies/c1/favorite']);
        expect(post.mock.calls[1][1]).toEqual({ type: 'executive_summary' });
        expect(company.is_favorite).toBe(true);
    });
    it('refuses to analyze without website and archives only after confirmation', async () => {
        const del = vi.spyOn(http, 'delete').mockResolvedValue({ data: {} });
        const a = useLeadActions();
        expect(await a.analyze({ ...company, website: null })).toBeNull();
        const done = vi.fn();
        const pending = a.archive(company, done);
        expect(confirmState.open).toBe(true);
        settleConfirm(true);
        await pending;
        await flushPromises();
        expect(del).toHaveBeenCalledWith('/companies/c1');
        expect(done).toHaveBeenCalled();
        a.prepareEmail(company);
        expect(router.visit).toHaveBeenCalledWith('/emails/compose/c1');
    });
});
