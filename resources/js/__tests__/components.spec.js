import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ScorePill from '@/Components/ScorePill.vue';
import ScoreRing from '@/Components/ScoreRing.vue';
import Pagination from '@/Components/Pagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ProcessList from '@/Components/ProcessList.vue';
import ScoreCard from '@/Components/ScoreCard.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ToastStack from '@/Components/ToastStack.vue';
import { EMAIL_STATUS } from '@/utils/labels';
import { confirm } from '@/composables/useConfirm';
import { toast, toastState } from '@/composables/useToast';

describe('StatusBadge', () => {
    it('renders label and tone from a map', () => {
        const w = mount(StatusBadge, { props: { map: EMAIL_STATUS, value: 'pending_review' } });
        expect(w.text()).toBe('Pending Review');
        expect(w.classes()).toContain('badge-soft-warning');
    });
    it('accepts explicit label and tone', () => {
        const w = mount(StatusBadge, { props: { label: 'Custom', tone: 'danger', dot: false } });
        expect(w.classes()).toEqual(expect.arrayContaining(['badge-soft-danger']));
        expect(w.classes()).not.toContain('dot');
    });
});

describe('score visuals', () => {
    it('ScorePill shows "Not analyzed" for missing scores', () => {
        expect(mount(ScorePill, { props: { value: null } }).text()).toBe('Not analyzed');
        const w = mount(ScorePill, { props: { value: 35 } });
        expect(w.text()).toContain('35');
        expect(w.find('.progress-bar').classes()).toContain('bg-danger');
    });
    it('ScoreRing shows n/a and no arc when unavailable', () => {
        const w = mount(ScoreRing, { props: { value: null } });
        expect(w.text()).toContain('n/a');
        expect(w.findAll('circle')).toHaveLength(1);
        expect(mount(ScoreRing, { props: { value: 80 } }).findAll('circle')).toHaveLength(2);
    });
    it('ScoreCard lists factors, marks unavailable ones and shows reasons', () => {
        const result = { score: 72, coverage: 80, reasons: ['Low website quality.'], factors: [
            { factor: 'a', label: 'Website weaknesses', value: 60, weight: 30, available: true, detail: null },
            { factor: 'b', label: 'Evidenced opportunities', value: null, weight: 15, available: false, detail: null },
        ] };
        const w = mount(ScoreCard, { props: { kind: 'opportunity', result, icon: { render: () => null } } });
        expect(w.text()).toContain('High commercial opportunity');
        expect(w.text()).toContain('Coverage 80%');
        expect(w.findAll('.bd-row.na')).toHaveLength(1);
        expect(w.text()).toContain('Low website quality.');
    });
});

describe('Pagination', () => {
    it('emits page changes and disables edges', async () => {
        const w = mount(Pagination, { props: { meta: { current_page: 1, last_page: 3, total: 55, from: 1, to: 25 } } });
        expect(w.text()).toContain('Showing 1–25 of 55');
        expect(w.find('[aria-label="Previous page"]').attributes('disabled')).toBeDefined();
        await w.find('[aria-label="Next page"]').trigger('click');
        expect(w.emitted('change')[0]).toEqual([2]);
    });
    it('shows empty text without pager', () => {
        const w = mount(Pagination, { props: { meta: { current_page: 1, last_page: 1, total: 0 } } });
        expect(w.text()).toContain('No results');
        expect(w.find('.pager').exists()).toBe(false);
    });
});

describe('ProcessList', () => {
    it('never invents a percentage for unmeasurable work', () => {
        const w = mount(ProcessList, { props: { processes: [
            { uuid: '1', label: 'AI summary', module: 'AIAnalysis', status: 'running', progress: { current: 0, total: null, percent: null }, created_at: new Date().toISOString(), started_at: new Date().toISOString() },
            { uuid: '2', label: 'Discovery', module: 'Discovery', status: 'running', progress: { current: 4, total: 10, percent: 40 }, created_at: new Date().toISOString(), started_at: new Date().toISOString() },
        ] } });
        const pcts = w.findAll('.job-pct').map((e) => e.text());
        expect(pcts).toEqual(['—', '40%']);
        expect(w.findAll('.progress')[0].classes()).toContain('indeterminate');
        expect(w.text()).toContain('4 / 10');
    });
});

describe('EmptyState', () => {
    it('renders title, text and slot', () => {
        const w = mount(EmptyState, { props: { title: 'Nothing', text: 'Try again', error: true }, slots: { default: '<button>Retry</button>' } });
        expect(w.classes()).toContain('error');
        expect(w.text()).toContain('Try again');
        expect(w.find('button').text()).toBe('Retry');
    });
});

describe('global feedback', () => {
    it('confirm dialog resolves the promise', async () => {
        const w = mount(ConfirmDialog, { attachTo: document.body });
        const promise = confirm({ title: 'Archive?', text: 'Sure?', confirmLabel: 'Archive', tone: 'danger' });
        await nextTick();
        document.querySelector('[data-test="confirm-ok"]').click();
        await expect(promise).resolves.toBe(true);
        w.unmount();
    });
    it('toasts are pushed and rendered', async () => {
        toastState.items.splice(0);
        const w = mount(ToastStack);
        toast.error('Failed', 'Network');
        await nextTick();
        expect(w.text()).toContain('Failed');
        expect(w.find('.ls-toast').classes()).toContain('error');
    });
});
