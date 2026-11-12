<script setup>
import { onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Search, ScanSearch, ServerCrash } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ScorePill from '@/Components/ScorePill.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import Pagination from '@/Components/Pagination.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePolling } from '@/composables/usePolling';
import { http, errorMessage } from '@/utils/http';
import { fmtDate, fmtDuration } from '@/utils/format';
import { PROCESS_STATUS } from '@/utils/labels';
import { t } from '@/i18n';

useBreadcrumbs(() => [{ label: t('Analysis') }, { label: t('Website Analysis') }]);
const rows = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref(null);
const filters = ref({ status: '', search: '' });
const page = ref(1);
async function load() {
    try {
        const { data } = await http.get('/website-analyses', { params: { status: filters.value.status || undefined, search: filters.value.search || undefined, page: page.value } });
        rows.value = data.data; meta.value = data.meta; error.value = null;
    } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; }
}
let timer;
watch(filters, () => { clearTimeout(timer); timer = setTimeout(() => { page.value = 1; load(); }, 300); }, { deep: true });
onMounted(load);
const poll = usePolling(load, { interval: 4000, shouldContinue: () => rows.value.some((r) => ['queued', 'running'].includes(r.status)) });
onMounted(() => poll.start());
</script>

<template>
  <PageHeader :title="$t('Website Analysis')" :subtitle="$t('Every PageSpeed Insights execution (mobile and desktop) with its results and errors.')" />
  <div class="card">
    <div class="leads-toolbar">
      <div class="input-icon leads-search"><Search /><input v-model="filters.search" class="form-control" type="search" :placeholder="$t('Search company…')"></div>
      <select v-model="filters.status" class="form-select w-auto"><option value="">{{ $t('All statuses') }}</option><option v-for="s in ['queued', 'running', 'completed', 'partial', 'failed']" :key="s" :value="s">{{ $t(PROCESS_STATUS[s].label) }}</option></select>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead><tr><th>{{ $t('Company') }}</th><th>{{ $t('URL') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Website score') }}</th><th>{{ $t('Mobile perf.') }}</th><th>{{ $t('Desktop perf.') }}</th><th>{{ $t('Findings') }}</th><th>{{ $t('Duration') }}</th><th>{{ $t('Date') }}</th></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading" :rows="6" :cols="9" />
          <tr v-else-if="error"><td colspan="9"><EmptyState :icon="ServerCrash" :title="$t('Could not load analyses')" :text="error" error /></td></tr>
          <tr v-else-if="!rows.length"><td colspan="9"><EmptyState :icon="ScanSearch" :title="$t('No analyses yet')" :text="$t('Run an analysis from a lead profile or from the leads table.')" /></td></tr>
          <tr v-for="a in rows" v-else :key="a.uuid">
            <td><Link class="cell-strong text-body text-decoration-none" :href="`/leads/${a.company.uuid}?tab=analysis`">{{ a.company.name }}</Link></td>
            <td class="fs-xs text-truncate" style="max-width:220px" :title="a.final_url ?? a.requested_url">{{ a.final_url ?? a.requested_url }}</td>
            <td><StatusBadge :map="PROCESS_STATUS" :value="a.status" /><div v-if="a.error_message" class="cell-sub text-danger text-truncate" style="max-width:220px" :title="a.error_message">{{ a.error_message }}</div></td>
            <td><ScorePill :value="a.company.website_score" /></td>
            <td>{{ a.scores.mobile?.performance ?? '—' }}</td><td>{{ a.scores.desktop?.performance ?? '—' }}</td>
            <td>{{ a.findings_count ?? '—' }}</td><td>{{ fmtDuration(a.duration_ms) }}</td>
            <td class="text-nowrap fs-xs">{{ fmtDate(a.created_at, true) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="(p) => { page = p; load(); }" />
  </div>
</template>
