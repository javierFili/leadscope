<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Plus, Search, SquareKanban, List, CalendarClock, ServerCrash } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Modal from '@/Components/Modal.vue';
import DealPanel from '@/Components/crm/DealPanel.vue';
import NewDealModal from '@/Components/crm/NewDealModal.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { http, errorMessage } from '@/utils/http';
import { fmtDate, fmtNumber } from '@/utils/format';
import { DEAL_STAGE, ACTIVITY_TYPE } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ stages: Array, lostReasons: Array, activityTypes: Array, currencies: Array, users: Array, deal: String });
const options = computed(() => ({ stages: props.stages, lostReasons: props.lostReasons, activityTypes: props.activityTypes, currencies: props.currencies, users: props.users }));
useBreadcrumbs(() => [{ label: t('Sales') }, { label: t('Pipeline') }]);
const { can } = usePermissions();

const filters = reactive({ status: 'open', owner: '', q: '' });
const view = ref('board');
const board = ref(null);
const error = ref(null);
const pending = ref([]);
async function load() {
    try {
        const { data } = await http.get('/deals', { params: { status: filters.status, owner: filters.owner || undefined, q: filters.q || undefined } });
        board.value = data.data; error.value = null;
    } catch (e) { error.value = errorMessage(e); }
    pending.value = (await http.get('/crm/activities/pending').catch(() => null))?.data?.data ?? [];
}
let timer;
watch(filters, () => { clearTimeout(timer); timer = setTimeout(load, 300); }, { deep: true });
onMounted(load);

const columns = computed(() => {
    if (!board.value) return [];
    const visible = filters.status === 'open' ? props.stages.filter((s) => !['won', 'lost'].includes(s.value))
        : filters.status === 'all' ? props.stages : props.stages.filter((s) => s.value === filters.status);
    return visible.map((s) => ({ ...s, meta: board.value.stages.find((x) => x.value === s.value), deals: board.value.deals.filter((d) => d.stage === s.value) }));
});

const selected = ref(props.deal ?? null);
const creating = ref(false);
function created(deal) { creating.value = false; load(); selected.value = deal.uuid; }
</script>

<template>
  <PageHeader :title="$t('Pipeline')" :subtitle="$t('Deals from discovery to won or lost. Moving a deal updates the commercial status of the company.')">
    <template #actions><button v-if="can('crm.manage')" class="btn btn-primary" @click="creating = true"><Plus />{{ $t('New deal') }}</button></template>
  </PageHeader>

  <div v-if="pending.length" class="card mb-3">
    <div class="card-header"><div class="card-title"><CalendarClock />{{ $t('My pending activities') }}</div></div>
    <ul class="list-unstyled mb-0 px-3 py-2 fs-xs">
      <li v-for="a in pending" :key="a.uuid" class="py-1 d-flex gap-2">
        <span :class="{ 'text-danger fw-semibold': a.overdue }">{{ fmtDate(a.due_at, true) }}</span>
        <span>{{ $t(ACTIVITY_TYPE[a.type] ?? a.type) }} · {{ a.subject }}</span>
        <button v-if="a.deal" class="btn btn-link btn-sm p-0 ms-auto" @click="selected = a.deal.uuid">{{ a.deal.title }}</button>
      </li>
    </ul>
  </div>

  <div class="card">
    <div class="leads-toolbar flex-wrap">
      <div class="input-icon leads-search"><Search /><input v-model="filters.q" class="form-control" type="search" :placeholder="$t('Search deal or company…')"></div>
      <select v-model="filters.status" class="form-select w-auto" :aria-label="$t('Status')">
        <option value="open">{{ $t('Open deals') }}</option><option value="won">{{ $t('Won') }}</option><option value="lost">{{ $t('Lost') }}</option><option value="all">{{ $t('All') }}</option>
      </select>
      <select v-model="filters.owner" class="form-select w-auto" :aria-label="$t('Owner')"><option value="">{{ $t('All owners') }}</option><option value="me">{{ $t('My deals') }}</option><option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option></select>
      <div class="btn-group ms-auto">
        <button class="btn btn-white btn-sm" :class="{ active: view === 'board' }" :title="$t('Columns by stage')" @click="view = 'board'"><SquareKanban /></button>
        <button class="btn btn-white btn-sm" :class="{ active: view === 'list' }" :title="$t('List')" @click="view = 'list'"><List /></button>
      </div>
    </div>
    <div v-if="error" class="p-3"><EmptyState :icon="ServerCrash" :title="$t('Could not load the pipeline')" :text="error" error /></div>
    <div v-else-if="!board" class="skeleton skeleton-block m-3" />
    <div v-else-if="!board.deals.length" class="p-3"><EmptyState :icon="SquareKanban" :title="$t('No deals')" :text="$t('Create a deal from a lead, or it is created automatically when an email is sent.')" /></div>
    <div v-else-if="view === 'board'" class="crm-board">
      <div v-for="c in columns" :key="c.value" class="crm-col">
        <div class="crm-col-head"><StatusBadge :map="DEAL_STAGE" :value="c.value" /><span class="fs-2xs text-2">{{ c.meta?.count ?? 0 }}<template v-if="c.meta?.amount"> · {{ fmtNumber(c.meta.amount) }}</template></span></div>
        <button v-for="d in c.deals" :key="d.uuid" class="crm-card" :data-testid="`deal-${d.uuid}`" @click="selected = d.uuid">
          <strong class="d-block text-truncate">{{ d.title }}</strong>
          <span class="d-block fs-2xs text-2 text-truncate">{{ d.company?.name }}<template v-if="d.company?.city"> · {{ d.company.city }}</template></span>
          <span class="d-flex justify-content-between fs-2xs mt-1">
            <span>{{ d.estimated_amount !== null ? `${fmtNumber(d.estimated_amount)} ${d.currency}` : '' }}{{ d.won_amount !== null ? `${fmtNumber(d.won_amount)} ${d.currency}` : '' }}</span>
            <span class="text-2">{{ d.owner?.name ?? '' }}</span>
          </span>
          <span v-if="d.next_activity_at" class="d-block fs-2xs text-primary mt-1">{{ $t('Next') }}: {{ fmtDate(d.next_activity_at, true) }}</span>
          <span v-if="d.suggested_stage" class="badge badge-soft-info mt-1">{{ $t('Suggestion pending') }}</span>
        </button>
      </div>
    </div>
    <div v-else class="table-responsive">
      <table class="table table-hover align-middle">
        <thead><tr><th>{{ $t('Deal') }}</th><th>{{ $t('Stage') }}</th><th>{{ $t('Amount') }}</th><th>{{ $t('Owner') }}</th><th>{{ $t('Next activity') }}</th><th>{{ $t('Updated') }}</th></tr></thead>
        <tbody>
          <tr v-for="d in board.deals" :key="d.uuid" role="button" @click="selected = d.uuid">
            <td><span class="cell-strong">{{ d.title }}</span><div class="cell-sub">{{ d.company?.name }}</div></td>
            <td><StatusBadge :map="DEAL_STAGE" :value="d.stage" /></td>
            <td>{{ d.won_amount ?? d.estimated_amount ?? '—' }} <span class="text-2">{{ d.currency }}</span></td>
            <td>{{ d.owner?.name ?? '—' }}</td>
            <td>{{ d.next_activity_at ? fmtDate(d.next_activity_at, true) : '—' }}</td>
            <td>{{ fmtDate(d.updated_at) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="board?.truncated" class="fs-xs text-2 px-3">{{ $t('Only the first 500 deals are shown: use the filters.') }}</p>
  </div>

  <Modal :open="!!selected" size="xl" :title="$t('Deal')" @close="selected = null">
    <DealPanel v-if="selected" :uuid="selected" :options="options" @changed="load" @deleted="selected = null; load()" />
  </Modal>
  <NewDealModal :open="creating" :options="options" @close="creating = false" @created="created" />
</template>

<style scoped>
.crm-board { display: flex; gap: 12px; overflow-x: auto; padding: 12px; align-items: flex-start; }
.crm-col { flex: 0 0 220px; background: var(--bs-tertiary-bg, #f8fafc); border-radius: 8px; padding: 8px; display: flex; flex-direction: column; gap: 6px; min-height: 120px; }
.crm-col-head { display: flex; justify-content: space-between; align-items: center; gap: 4px; padding: 2px 2px 6px; }
.crm-card { text-align: left; background: var(--bs-body-bg, #fff); border: 1px solid var(--bs-border-color, #e2e8f0); border-radius: 6px; padding: 8px; font-size: .8125rem; width: 100%; }
.crm-card:hover { border-color: var(--bs-primary); }
</style>
