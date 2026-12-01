<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, RefreshCw, TriangleAlert, CircleCheck, Copy, Ban, Link2, ServerCrash } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import DiscoveryProgress from '@/Components/DiscoveryProgress.vue';
import { toast } from '@/composables/useToast';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { usePolling } from '@/composables/usePolling';
import { http, apiCall, errorMessage } from '@/utils/http';
import { fmtDate, fmtDuration } from '@/utils/format';
import { PROCESS_STATUS } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ runUuid: String, label: String });
useBreadcrumbs(() => [{ label: t('Leads'), href: '/leads' }, { label: t('Discovery Runs'), href: '/discovery' }, { label: props.label }]);
const { can } = usePermissions();
const run = ref(null);
const error = ref(null);
const filter = ref('all');
const busy = ref(null);

async function load() {
    try { run.value = (await http.get(`/discovery-runs/${props.runUuid}`)).data.data; error.value = null; } catch (e) { error.value = errorMessage(e); }
}
onMounted(load);
// Keep polling until the search AND the analysis of the new companies are finished.
const ACTIVE = ['queued', 'searching', 'saving', 'analyzing'];
const stage = computed(() => run.value?.pipeline?.stage ?? (['queued', 'running'].includes(run.value?.status) ? 'searching' : 'done'));
const poll = usePolling(load, { interval: 3000, shouldContinue: () => !run.value || ACTIVE.includes(stage.value) });
onMounted(() => poll.start());
watch(stage, (now, before) => {
    if (before && ACTIVE.includes(before) && now === 'done') toast.success(t('Search finished'), t(':count new companies are ready to review.', { count: run.value.companies_created }));
    if (before && ACTIVE.includes(before) && now === 'failed') toast.error(t('The search could not be completed.'), run.value.error_message ?? '');
});

const ACTION = { created: ['Created', 'success'], updated: ['Updated (existing)', 'info'], pending_review: ['Needs review', 'warning'], skipped: ['Skipped', 'neutral'], linked: ['Linked to existing', 'info'], ignored: ['Ignored', 'neutral'] };
const results = computed(() => (run.value?.results ?? []).filter((r) => filter.value === 'all' || r.action === filter.value));

async function resolve(item, decision) {
    busy.value = item.id;
    const ok = await apiCall((h) => h.post(`/discovery-results/${item.id}/resolve`, { decision }), { success: t('Result resolved') });
    busy.value = null;
    if (ok) load();
}
</script>

<template>
  <Link class="back-link" href="/discovery"><ArrowLeft />{{ $t('Discovery Runs') }}</Link>
  <PageHeader :title="label" :subtitle="run ? $t(':provider · started by :user · :date', { provider: run.provider, user: run.user ?? $t('system'), date: fmtDate(run.created_at, true) }) : ''">
    <template #actions><button class="btn btn-white" @click="load"><RefreshCw />{{ $t('Refresh') }}</button></template>
  </PageHeader>

  <div v-if="error" class="card"><EmptyState :icon="ServerCrash" :title="$t('Could not load the run')" :text="error" error /></div>
  <template v-else-if="run">
    <DiscoveryProgress :run="run" />
    <div class="kpi-grid">
      <div class="card kpi"><div class="kpi-label">{{ $t('Status') }}</div><div class="mt-2"><StatusBadge :map="PROCESS_STATUS" :value="run.status" /></div></div>
      <div class="card kpi"><div class="kpi-value">{{ run.results_found }}</div><div class="kpi-label">{{ $t('Found') }}</div></div>
      <div class="card kpi"><div class="kpi-value text-success">{{ run.companies_created }}</div><div class="kpi-label">{{ $t('New companies') }}</div></div>
      <div class="card kpi"><div class="kpi-value">{{ run.companies_updated }}</div><div class="kpi-label">{{ $t('Existing (updated)') }}</div></div>
      <div class="card kpi"><div class="kpi-value text-warning">{{ run.pending_review }}</div><div class="kpi-label">{{ $t('Possible duplicates') }}</div></div>
      <div class="card kpi"><div class="kpi-value">{{ run.requests_made }}</div><div class="kpi-label">{{ $t('Provider requests') }}</div></div>
    </div>
    <div v-if="run.error_message && run.status !== 'failed'" class="callout danger mb-3"><TriangleAlert /><div>{{ run.error_message }}</div></div>
    <div v-if="run.pending_review" class="callout warning mb-3"><Copy /><div><strong>{{ $t(':count result(s) look like existing companies', { count: run.pending_review }) }}</strong> {{ $t('The match is ambiguous. They were not saved automatically: decide for each one below.') }}</div></div>

    <div class="card mb-3">
      <div class="card-header">
        <div class="card-title">{{ $t('Results') }}</div>
        <div class="segmented">
          <button v-for="f in ['all', 'pending_review', 'created', 'updated', 'skipped']" :key="f" :class="{ active: filter === f }" @click="filter = f">{{ f === 'all' ? $t('All') : $t(ACTION[f][0]) }}</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>{{ $t('Business') }}</th><th>{{ $t('Outcome') }}</th><th>{{ $t('Duplicate check') }}</th><th /></tr></thead>
          <tbody>
            <tr v-if="!results.length"><td colspan="4"><EmptyState :icon="CircleCheck" :title="run.status === 'running' || run.status === 'queued' ? $t('Waiting for results…') : $t('No results in this view')" /></td></tr>
            <tr v-for="r in results" :key="r.id">
              <td><div class="cell-strong">{{ r.name || $t('Data removed (Google retention policy)') }}</div><div class="cell-sub">{{ r.address || r.skip_reason }}</div></td>
              <td>
                <StatusBadge :label="$t(ACTION[r.action][0])" :tone="ACTION[r.action][1]" />
                <div v-if="r.company" class="mt-1"><Link class="link fs-xs" :href="`/leads/${r.company.uuid}`">{{ $t('Open :name', { name: r.company.name }) }}</Link></div>
              </td>
              <td>
                <template v-if="r.matched_company">
                  <div class="fs-xs">{{ $t('Matches') }} <Link class="link" :href="`/leads/${r.matched_company.uuid}`">{{ r.matched_company.name }}</Link> · {{ $t('score :score', { score: r.match_score }) }}</div>
                  <div class="cell-sub">{{ r.match_reasons.join(' · ') }}</div>
                </template>
                <span v-else class="text-3 fs-xs">{{ r.action === 'skipped' ? '—' : $t('No match') }}</span>
              </td>
              <td class="text-end">
                <div v-if="r.action === 'pending_review' && can('discovery.run')" class="d-inline-flex gap-1 flex-wrap justify-content-end">
                  <span v-if="!r.candidate_available" class="fs-xs text-danger me-2">{{ $t('Provider data expired') }}</span>
                  <button class="btn btn-white btn-sm" :disabled="busy === r.id || !r.candidate_available" @click="resolve(r, 'link')"><Link2 />{{ $t('Same company') }}</button>
                  <button class="btn btn-white btn-sm" :disabled="busy === r.id || !r.candidate_available" @click="resolve(r, 'create')"><CircleCheck />{{ $t('Different company') }}</button>
                  <button class="btn btn-ghost btn-sm" :disabled="busy === r.id" @click="resolve(r, 'ignore')"><Ban />{{ $t('Ignore') }}</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><div class="card-title">{{ $t('Provider queries') }}</div><span class="fs-xs text-2">{{ $t('Request bodies are stored without credentials') }}</span></div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>{{ $t('Page') }}</th><th>{{ $t('Operation') }}</th><th>{{ $t('Request') }}</th><th>{{ $t('Results') }}</th><th>{{ $t('Duration') }}</th><th>{{ $t('Status') }}</th></tr></thead>
          <tbody>
            <tr v-for="q in run.queries" :key="q.page + q.created_at">
              <td>{{ q.page }}</td><td>{{ q.operation }}</td>
              <td><code class="fs-2xs">{{ q.request.textQuery ?? JSON.stringify(q.request.includedTypes) }}</code></td>
              <td>{{ q.results }}</td><td>{{ fmtDuration(q.duration_ms) }}</td>
              <td><StatusBadge :label="q.success ? $t('OK') : $t('Failed')" :tone="q.success ? 'success' : 'danger'" /><div v-if="q.error" class="cell-sub text-danger">{{ q.error }}</div></td>
            </tr>
            <tr v-if="!run.queries.length"><td colspan="6" class="text-center text-2 fs-xs py-3">{{ $t('No queries executed yet.') }}</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </template>
  <div v-else class="skeleton skeleton-block" />
</template>
