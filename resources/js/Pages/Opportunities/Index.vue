<script setup>
import { onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Search, Target, ServerCrash } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ScorePill from '@/Components/ScorePill.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import Pagination from '@/Components/Pagination.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { http, errorMessage } from '@/utils/http';
import { fmtDate } from '@/utils/format';
import { OPPORTUNITY_CLASS, SEVERITY } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ services: Array, classification: Object });
useBreadcrumbs(() => [{ label: t('Analysis') }, { label: t('Commercial Opportunities') }]);
const params = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
const filters = ref({ search: '', classification: params.get('classification') ?? '', service: params.get('service') ?? '', sort: 'score', direction: '' });
const rows = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref(null);
const page = ref(1);
const SORTS = [['score', 'Business Opportunity Score'], ['signals', 'Number of opportunities'], ['severity', 'Severity of technical problems'], ['potential', 'Service potential'], ['confidence', 'Data confidence'], ['computed_at', 'Last analysis']];
const SEV_BY_RANK = ['critical', 'high', 'medium', 'low', 'info'];

async function load() {
    try {
        const f = filters.value;
        const { data } = await http.get('/opportunities', { params: { search: f.search || undefined, classification: f.classification || undefined, service: f.service || undefined, sort: f.sort, direction: f.direction || undefined, page: page.value } });
        rows.value = data.data; meta.value = data.meta; error.value = null;
    } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; }
}
let timer;
watch(filters, () => { clearTimeout(timer); timer = setTimeout(() => { page.value = 1; load(); }, 300); }, { deep: true });
onMounted(load);
</script>

<template>
  <PageHeader :title="$t('Commercial Opportunities')" :subtitle="$t('Leads prioritized by the Business Opportunity Score. A high score is not an authorization to contact the company.')" />
  <div class="card">
    <div class="leads-toolbar flex-wrap">
      <div class="input-icon leads-search"><Search /><input v-model="filters.search" class="form-control" type="search" :placeholder="$t('Search company…')"></div>
      <select v-model="filters.classification" class="form-select w-auto" :aria-label="$t('Classification')"><option value="">{{ $t('All classifications') }}</option><option v-for="(m, k) in OPPORTUNITY_CLASS" :key="k" :value="k">{{ $t(m.label) }}</option></select>
      <select v-model="filters.service" class="form-select w-auto" :aria-label="$t('Service')"><option value="">{{ $t('All services') }}</option><option v-for="s in services" :key="s.code" :value="s.code">{{ s.name }}</option></select>
      <select v-model="filters.sort" class="form-select w-auto" :aria-label="$t('Sort by')"><option v-for="[k, l] in SORTS" :key="k" :value="k">{{ $t('Sort: :field', { field: $t(l) }) }}</option></select>
      <select v-model="filters.direction" class="form-select w-auto" :aria-label="$t('Direction')"><option value="">{{ $t('Default order') }}</option><option value="desc">{{ $t('Descending') }}</option><option value="asc">{{ $t('Ascending') }}</option></select>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead><tr><th>{{ $t('Company') }}</th><th>{{ $t('Score') }}</th><th>{{ $t('Classification') }}</th><th>{{ $t('Opportunities') }}</th><th>{{ $t('Most severe issue') }}</th><th>{{ $t('Service potential') }}</th><th>{{ $t('Data confidence') }}</th><th>{{ $t('Services') }}</th><th>{{ $t('Last analysis') }}</th></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading" :rows="6" :cols="9" />
          <tr v-else-if="error"><td colspan="9"><EmptyState :icon="ServerCrash" :title="$t('Could not load opportunities')" :text="error" error /></td></tr>
          <tr v-else-if="!rows.length"><td colspan="9"><EmptyState :icon="Target" :title="$t('No opportunity analysis yet')" :text="$t('Run the analyses from a lead profile (Run all analyses).')" /></td></tr>
          <tr v-for="r in rows" v-else :key="r.uuid">
            <td><Link class="cell-strong text-body text-decoration-none" :href="`/leads/${r.company.uuid}?tab=commercial`">{{ r.company.name }}</Link><div class="cell-sub">{{ [r.company.area, r.company.city].filter(Boolean).join(' · ') }}</div></td>
            <td><ScorePill :value="r.score" /></td>
            <td><StatusBadge :map="OPPORTUNITY_CLASS" :value="r.classification" :dot="false" /></td>
            <td>{{ r.signals_count }}</td>
            <td><StatusBadge v-if="r.max_severity_rank !== null" :map="SEVERITY" :value="SEV_BY_RANK[r.max_severity_rank]" :dot="false" /><span v-else class="text-3">—</span></td>
            <td>{{ r.service_potential ?? '—' }}</td><td>{{ r.data_confidence ?? '—' }}</td>
            <td class="fs-2xs" style="max-width:220px">{{ r.services.map(s => s.name).join(', ') || '—' }}</td>
            <td class="text-nowrap fs-xs">{{ fmtDate(r.computed_at, true) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="(p) => { page = p; load(); }" />
  </div>
</template>
