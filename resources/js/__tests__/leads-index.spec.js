import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const get = vi.fn();
vi.mock('@/utils/http', () => ({
    http: { get: (...a) => get(...a) },
    apiCall: vi.fn(),
    errorMessage: (e) => e?.message ?? 'error',
}));

import LeadsIndex from '@/Pages/Leads/Index.vue';

const props = {
    preset: 'all',
    initialFilters: {},
    filterOptions: { countries: ['IT'], cities: ['Roma'], areas: ['Monti', 'Prati'], categories: ['restaurant'], sources: ['google_places'] },
    presetCounts: { all: 2, new: 1, pending: 1, analyzed: 1, favorites: 0 },
    statuses: [{ value: 'new', label: 'New' }, { value: 'interesting', label: 'Interesting' }],
    categories: { restaurant: 'Restaurant' },
};
const company = (over) => ({ uuid: 'u1', name: 'Trattoria Uno', business_category: 'restaurant', area: 'Monti', formatted_address: 'Via 1', website: 'https://uno.example', website_domain: 'uno.example', email: null, phone: '06 1', website_score: 40, opportunity_score: 30, opportunity_level: 'low', lead_score: 75, lead_category: 'high', commercial_status: 'new', last_analyzed_at: null, is_favorite: false, ...over });
const page = (rows) => ({ data: { data: rows, meta: { current_page: 1, last_page: 1, total: rows.length, from: 1, to: rows.length } } });

describe('Leads/Index', () => {
    beforeEach(() => { get.mockReset(); vi.useFakeTimers(); });

    // Phase 2: the Lead Score replaces the legacy Opportunity Score in the list (filters and sorting).
    it('loads rows, renders scores and status', async () => {
        get.mockResolvedValue(page([company()]));
        const w = mount(LeadsIndex, { props, global: { stubs: { DiscoverySearchModal: true } } });
        await flushPromises();
        expect(get).toHaveBeenCalledWith('/companies', { params: expect.objectContaining({ preset: 'all', sort: 'created_at', direction: 'desc', page: 1 }) });
        expect(w.text()).toContain('Trattoria Uno');
        expect(w.text()).toContain('75');
        expect(w.text()).toContain('High potential');
        expect(w.text()).toContain('1 companies');
    });

    it('applies filters, shows chips and clears them', async () => {
        get.mockResolvedValue(page([company()]));
        const w = mount(LeadsIndex, { props, global: { stubs: { DiscoverySearchModal: true } } });
        await flushPromises();
        await w.find('button[aria-expanded]').trigger('click');
        await w.find('#f-area').setValue('Monti');
        await w.find('#f-lead_category').setValue('high');
        await flushPromises();
        expect(get).toHaveBeenLastCalledWith('/companies', { params: expect.objectContaining({ area: 'Monti', lead_category: 'high', page: 1 }) });
        expect(w.findAll('.chip')).toHaveLength(2);
        await w.find('.chip button').trigger('click');
        await flushPromises();
        expect(get.mock.lastCall[1].params.area).toBeUndefined();
    });

    it('debounces search and toggles sorting', async () => {
        get.mockResolvedValue(page([company()]));
        const w = mount(LeadsIndex, { props, global: { stubs: { DiscoverySearchModal: true } } });
        await flushPromises();
        await w.find('input[type="search"]').setValue('uno');
        vi.advanceTimersByTime(350);
        await flushPromises();
        expect(get.mock.lastCall[1].params.search).toBe('uno');

        const sortHeader = w.findAll('.th-sort').find((e) => e.text().startsWith('Lead Score'));
        await sortHeader.trigger('click');
        await flushPromises();
        expect(get.mock.lastCall[1].params).toMatchObject({ sort: 'lead_score', direction: 'desc' });
        await sortHeader.trigger('click');
        await flushPromises();
        expect(get.mock.lastCall[1].params.direction).toBe('asc');
    });

    it('supports multi-select', async () => {
        get.mockResolvedValue(page([company(), company({ uuid: 'u2', name: 'Bar Due' })]));
        const w = mount(LeadsIndex, { props, global: { stubs: { DiscoverySearchModal: true } } });
        await flushPromises();
        await w.find('input[aria-label="Select all"]').setValue(true);
        expect(w.find('.bulk-bar').text()).toContain('2 selected');
    });

    it('shows empty and error states', async () => {
        get.mockResolvedValueOnce(page([]));
        const w = mount(LeadsIndex, { props, global: { stubs: { DiscoverySearchModal: true } } });
        await flushPromises();
        expect(w.text()).toContain('No companies found');

        get.mockRejectedValueOnce(new Error('Server down'));
        await w.find('button.btn-white').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Could not load companies');
        expect(w.text()).toContain('Server down');
    });
});
