import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick } from 'vue';

const post = vi.fn();
const get = vi.fn(async (url) => {
    if (url === '/discovery/cities') {
        return { data: { data: [
            { name: 'Roma', region: 'Lazio', latitude: 41.89193, longitude: 12.51133, population: 2318895 },
            { name: 'Romano di Lombardia', region: 'Lombardia', latitude: 45.52, longitude: 9.75, population: 20000 },
        ] } };
    }
    return { data: { data: {
        countries: { IT: 'Italy', ES: 'Spain', FR: 'France' }, countries_with_cities: ['IT', 'ES'],
        categories: { restaurant: 'Restaurant', dentist: 'Dentist' }, languages: { it: 'Italiano' }, max_results_limit: 60, max_radius_meters: 50000,
        default_radius_meters: { large: 8000, medium: 5000, small: 3000 },
        providers: [{ name: 'google_places', available: true, capabilities: { label: 'Google Places API (New)', max_results: 60 }, policy: { retention_days: 30, attribution: 'Data © Google' } }],
        active_provider: 'google_places', defaults: { country: 'IT', city: 'Roma', category: 'restaurant', language: 'it', max_results: 40 }, usage: { month_requests: 1900, monthly_limit: 2000 },
    } } };
});
vi.mock('@/utils/http', () => ({
    http: { get: (...a) => get(...a), post: (...a) => post(...a) },
    errorMessage: (e) => e?.response?.data?.message ?? 'error',
}));
// Leaflet needs a real browser: replace the map with a stub.
vi.mock('@/Components/LocationPicker.vue', () => ({ default: { name: 'LocationPicker', props: ['latitude', 'longitude', 'radius', 'height'], template: '<div class="map-stub" />', methods: { fit() {}, setView() {} } } }));

import DiscoverySearchModal from '@/Components/DiscoverySearchModal.vue';
import SearchSelect from '@/Components/SearchSelect.vue';
import { router } from '@inertiajs/vue3';

describe('DiscoverySearchModal', () => {
    beforeEach(() => { post.mockReset(); document.body.innerHTML = ''; });

    async function open() {
        const w = mount(DiscoverySearchModal, { props: { open: false }, attachTo: document.body });
        await w.setProps({ open: true });
        await flushPromises();
        return w;
    }

    it('loads defaults with the city coordinates, provider policy and usage warning', async () => {
        const w = await open();
        expect(w.vm.form.city).toBe('Roma');
        expect(w.vm.form.latitude).toBe(41.89193);
        expect(w.vm.form.radius_meters).toBe(8000); // large city
        expect(w.vm.form.business).toBe('restaurant');
        expect(document.body.textContent).toContain('data kept 30 days');
        expect(document.body.textContent).toContain('1900 of 2000 monthly requests used');
        expect(document.body.textContent).not.toContain('Search type');
        expect(document.body.textContent).not.toContain('Min. rating');
        w.unmount();
    });

    it('validates required fields client side', async () => {
        const w = await open();
        Object.assign(w.vm.form, { city: '', business: '', max_results: 500 });
        expect(w.vm.clientValidate()).toBe(false);
        expect(Object.keys(w.vm.errors)).toEqual(expect.arrayContaining(['city', 'business', 'max_results']));
        w.unmount();
    });

    it('sends a category with the map circle', async () => {
        post.mockResolvedValue({ data: { message: 'queued', data: { uuid: 'run-1', label: 'x' } } });
        const w = await open();
        Object.assign(w.vm.form, { area: 'Prenestina', radius_meters: 2500 });
        document.querySelector('#discovery-form').dispatchEvent(new Event('submit'));
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/discovery-runs', expect.objectContaining({
            city: 'Roma', area: 'Prenestina', category: 'restaurant', query: null, latitude: 41.89193, longitude: 12.51133, radius_meters: 2500,
        }));
        expect(router.visit).toHaveBeenCalledWith('/discovery/run-1');
        expect(w.emitted('close')).toBeTruthy();
        w.unmount();
    });

    it('sends any typed business as a free-text query', async () => {
        post.mockResolvedValue({ data: { message: 'queued', data: { uuid: 'run-2' } } });
        const w = await open();
        w.vm.form.business = 'gelateria artigianale';
        expect(w.vm.payload()).toEqual(expect.objectContaining({ category: null, query: 'gelateria artigianale' }));
        w.unmount();
    });

    it('all types of business: sent as category "all" and needs a map point', async () => {
        const w = await open();
        w.vm.form.business = 'all';
        expect(w.vm.payload()).toEqual(expect.objectContaining({ category: 'all', query: null, latitude: 41.89193 }));
        await nextTick();
        expect(document.body.textContent).toContain('Every business type in the list');
        w.vm.changeCountry('FR');
        w.vm.form.city = 'Lyon';
        expect(w.vm.clientValidate()).toBe(false);
        expect(w.vm.errors.business[0]).toContain('Choose a point on the map');
        w.unmount();
    });

    it('country without seeded cities uses a free-text city and no circle', async () => {
        const w = await open();
        w.vm.changeCountry('FR');
        await nextTick();
        expect(w.vm.form.latitude).toBeNull();
        expect(document.querySelector('input#ds-city')).not.toBeNull();
        w.vm.form.city = 'Lyon';
        expect(w.vm.payload()).toEqual(expect.objectContaining({ country: 'FR', city: 'Lyon', latitude: null, radius_meters: null }));
        w.unmount();
    });

    it('choosing a city moves the circle and sets a radius by population', async () => {
        const w = await open();
        w.vm.selectCity({ value: 'Romano di Lombardia', label: 'Romano di Lombardia', city: { latitude: 45.52, longitude: 9.75, population: 20000 } });
        expect([w.vm.form.city, w.vm.form.latitude, w.vm.form.longitude, w.vm.form.radius_meters]).toEqual(['Romano di Lombardia', 45.52, 9.75, 3000]);
        w.unmount();
    });

    it('maps server errors on query/category to the business field', async () => {
        post.mockRejectedValue({ response: { data: { message: 'Invalid', errors: { city: ['The city field is required.'], query: ['Bad query'] } } } });
        const w = await open();
        document.querySelector('#discovery-form').dispatchEvent(new Event('submit'));
        await flushPromises();
        await nextTick();
        expect(document.body.textContent).toContain('The city field is required.');
        expect(document.body.textContent).toContain('Bad query');
        w.unmount();
    });
});

describe('SearchSelect', () => {
    const options = [{ value: 'IT', label: 'Italy' }, { value: 'ES', label: 'Spain' }, { value: 'BO', label: 'Bolivia' }];

    it('filters ignoring accents and picks with the keyboard', async () => {
        const w = mount(SearchSelect, { props: { modelValue: 'IT', options }, attachTo: document.body });
        await w.find('button.ss-toggle').trigger('click');
        const input = w.find('.ss-search input');
        await input.setValue('bol');
        expect(w.findAll('.ss-option').map((o) => o.text())).toEqual(['Bolivia']);
        await input.trigger('keydown', { key: 'Enter' });
        expect(w.emitted('update:modelValue')[0]).toEqual(['BO']);
        expect(w.find('.ss-menu').exists()).toBe(false);
        w.unmount();
    });

    it('allows a custom value', async () => {
        const w = mount(SearchSelect, { props: { modelValue: null, options: [{ value: 'restaurant', label: 'Restaurant' }], allowCustom: true }, attachTo: document.body });
        await w.find('button.ss-toggle').trigger('click');
        await w.find('.ss-search input').setValue('gelateria');
        await w.find('.ss-custom').trigger('mousedown');
        expect(w.emitted('select')[0][0]).toEqual({ value: 'gelateria', label: 'gelateria', custom: true });
        w.unmount();
    });

    it('uses the remote search', async () => {
        vi.useFakeTimers();
        const remote = vi.fn(async (q) => [{ value: 'Roma', label: 'Roma', sublabel: q }]);
        const w = mount(SearchSelect, { props: { modelValue: null, options: [], remote }, attachTo: document.body });
        await w.find('button.ss-toggle').trigger('click');
        await w.find('.ss-search input').setValue('ro');
        vi.advanceTimersByTime(300);
        vi.useRealTimers();
        await flushPromises();
        expect(remote).toHaveBeenLastCalledWith('ro');
        expect(w.find('.ss-option').text()).toContain('Roma');
        w.unmount();
    });
});
