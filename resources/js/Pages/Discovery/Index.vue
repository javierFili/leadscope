<script setup>
import { onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Search, Radar, RefreshCw, ServerCrash } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import Pagination from '@/Components/Pagination.vue';
import DiscoverySearchModal from '@/Components/DiscoverySearchModal.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { usePolling } from '@/composables/usePolling';
import { http, errorMessage } from '@/utils/http';
import { fmtRelative, fmtDate } from '@/utils/format';
import { PROCESS_STATUS } from '@/utils/labels';
import { ACTIVE_DISCOVERY_STAGES, discoveryStageText } from '@/utils/discovery';
import { t } from '@/i18n';

useBreadcrumbs(() => [{ label: t('Leads'), href: '/leads' }, { label: t('Discovery Runs') }]);
const { can } = usePermissions();
const runs = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref(null);
const open = ref(false);
const page = ref(1);

async function load() {
    try {
        const { data } = await http.get('/discovery-runs', { params: { page: page.value } });
        runs.value = data.data; meta.value = data.meta; error.value = null;
    } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; }
}
onMounted(load);
const isActive = (r) => ['queued', 'running'].includes(r.status) || ACTIVE_DISCOVERY_STAGES.includes(r.pipeline?.stage);
const poll = usePolling(load, { interval: 4000, shouldContinue: () => runs.value.some(isActive) });
const stageText = discoveryStageText;
onMounted(() => poll.start());
</script>

<template>
  <PageHeader :title="$t('Discovery Runs')" :subtitle="$t('Searches executed against the configured business data providers.')">
    <template #actions>
      <button class="btn btn-white" @click="load"><RefreshCw />{{ $t('Refresh') }}</button>
      <button v-if="can('discovery.run')" class="btn btn-primary" @click="open = true"><Search />{{ $t('New Search') }}</button>
    </template>
  </PageHeader>
  <div class="card">
    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead><tr><th>{{ $t('Search') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Found') }}</th><th>{{ $t('New') }}</th><th>{{ $t('Updated') }}</th><th>{{ $t('To review') }}</th><th>{{ $t('Requests') }}</th><th>{{ $t('Started by') }}</th><th>{{ $t('Date') }}</th></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading" :rows="6" :cols="9" />
          <tr v-else-if="error"><td colspan="9"><EmptyState :icon="ServerCrash" :title="$t('Could not load runs')" :text="error" error /></td></tr>
          <tr v-else-if="!runs.length"><td colspan="9"><EmptyState :icon="Radar" :title="$t('No searches yet')" :text="$t('Start a discovery search to find companies (e.g. Ristoranti in Prenestina, Roma).')"><button v-if="can('discovery.run')" class="btn btn-primary" @click="open = true"><Search />{{ $t('New Search') }}</button></EmptyState></td></tr>
          <tr v-for="r in runs" v-else :key="r.uuid">
            <td><Link class="cell-strong text-body text-decoration-none" :href="`/discovery/${r.uuid}`">{{ r.label }}</Link><div class="cell-sub">{{ r.provider }} · {{ $t('max :count', { count: r.max_results }) }}</div></td>
            <td>
              <StatusBadge :map="PROCESS_STATUS" :value="r.status" />
              <div v-if="stageText(r)" class="cell-sub d-flex align-items-center gap-1" :class="{ 'text-warning': r.pipeline?.stalled }"><span v-if="!r.pipeline?.stalled" class="spinner-border spinner-border-sm" style="width:.7rem;height:.7rem;border-width:.12em" />{{ stageText(r) }}</div>
            </td>
            <td class="tabular">{{ r.results_found }}</td>
            <td class="tabular text-success fw-600">{{ r.companies_created }}</td>
            <td class="tabular">{{ r.companies_updated }}</td>
            <td><span v-if="r.pending_review" class="badge badge-soft-warning">{{ r.pending_review }}</span><span v-else class="text-3">0</span></td>
            <td class="tabular">{{ r.requests_made }}</td>
            <td>{{ r.user ?? '—' }}</td>
            <td class="text-nowrap" :title="fmtDate(r.created_at, true)">{{ fmtRelative(r.created_at) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="(p) => { page = p; load(); }" />
  </div>
  <DiscoverySearchModal :open="open" @close="open = false" />
</template>
