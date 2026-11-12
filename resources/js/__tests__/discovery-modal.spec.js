import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick } from 'vue';

const post = vi.fn();
vi.mock('@/utils/http', () => ({
    http: {
        get: vi.fn(async () => ({ data: { data: {
            countries: { IT: 'Italy' }, categories: { restaurant: 'Restaurant' }, languages: { it: 'Italiano' }, max_results_limit: 60, max_radius_meters: 50000,
            providers: [{ name: 'google_places', available: true, capabilities: { label: 'Google Places API (New)', max_results: 60 }, policy: { retention_days: 30, attribution: 'Data © Google' } }],
            active_provider: 'google_places', defaults: { country: 'IT', city: 'Roma', category: 'restaurant', language: 'it', max_results: 40 }, usage: { month_requests: 1900, monthly_limit: 2000 },
        } } })),
        post: (...a) => post(...a),
    },
    errorMessage: (e) => e?.response?.data?.message ?? 'error',
}));

import DiscoverySearchModal from '@/Components/DiscoverySearchModal.vue';
import { router } from '@inertiajs/vue3';

describe('DiscoverySearchModal', () => {
    beforeEach(() => { post.mockReset(); document.body.innerHTML = ''; });

    async function open() {
        const w = mount(DiscoverySearchModal, { props: { open: false }, attachTo: document.body });
        await w.setProps({ open: true });
        await flushPromises();
        return w;
    }

    it('loads defaults, provider policy and usage warning', async () => {
        const w = await open();
        expect(w.vm.form.city).toBe('Roma');
        expect(document.body.textContent).toContain('data kept 30 days');
        expect(document.body.textContent).toContain('1900 of 2000 monthly requests used');
        w.unmount();
    });

    it('validates required fields client side', async () => {
        const w = await open();
        Object.assign(w.vm.form, { city: '', query: '', category: '', max_results: 500, mode: 'nearby', latitude: '' });
        expect(w.vm.clientValidate()).toBe(false);
        expect(Object.keys(w.vm.errors)).toEqual(expect.arrayContaining(['city', 'query', 'max_results', 'latitude']));
        w.unmount();
    });

    it('submits the search and opens the run', async () => {
        post.mockResolvedValue({ data: { message: 'queued', data: { uuid: 'run-1', label: 'x' } } });
        const w = await open();
        Object.assign(w.vm.form, { query: 'Ristorante', area: 'Prenestina' });
        document.querySelector('#discovery-form').dispatchEvent(new Event('submit'));
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/discovery-runs', expect.objectContaining({ city: 'Roma', area: 'Prenestina', query: 'Ristorante', latitude: null }));
        expect(router.visit).toHaveBeenCalledWith('/discovery/run-1');
        expect(w.emitted('close')).toBeTruthy();
        w.unmount();
    });

    it('shows server validation errors', async () => {
        post.mockRejectedValue({ response: { data: { message: 'Invalid', errors: { city: ['The city field is required.'] } } } });
        const w = await open();
        Object.assign(w.vm.form, { query: 'Bar' });
        document.querySelector('#discovery-form').dispatchEvent(new Event('submit'));
        await flushPromises();
        await nextTick();
        expect(document.body.textContent).toContain('The city field is required.');
        w.unmount();
    });
});
