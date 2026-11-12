<script setup>
import { onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Search, FileChartColumn, Download, ServerCrash } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import Pagination from '@/Components/Pagination.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePolling } from '@/composables/usePolling';
import { http, errorMessage } from '@/utils/http';
import { fmtDate, fmtBytes, fmtRelative } from '@/utils/format';
import { t } from '@/i18n';

const props = defineProps({ types: Object });
useBreadcrumbs(() => [{ label: t('Analysis') }, { label: t('Reports') }]);
const rows = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref(null);
const filters = ref({ type: '', search: '' });
const page = ref(1);
async function load() {
    try {
        const { data } = await http.get('/reports', { params: { ...filters.value, page: page.value } });
        rows.value = data.data; meta.value = data.meta; error.value = null;
    } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; }
}
let timer;
watch(filters, () => { clearTimeout(timer); timer = setTimeout(() => { page.value = 1; load(); }, 300); }, { deep: true });
onMounted(load);
const poll = usePolling(load, { interval: 4000, shouldContinue: () => rows.value.some((r) => ['queued', 'generating'].includes(r.status)) });
onMounted(() => poll.start());
const TONE = { ready: 'success', queued: 'neutral', generating: 'primary', failed: 'danger' };
</script>

<template>
  <PageHeader :title="$t('Reports')" :subtitle="$t('PDF reports generated from analyses. Each version keeps the data it was built from.')" />
  <div class="card">
    <div class="leads-toolbar">
      <div class="input-icon leads-search"><Search /><input v-model="filters.search" class="form-control" type="search" :placeholder="$t('Search company…')"></div>
      <select v-model="filters.type" class="form-select w-auto"><option value="">{{ $t('All types') }}</option><option v-for="(l, k) in types" :key="k" :value="k">{{ $t(l) }}</option></select>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead><tr><th>{{ $t('Company') }}</th><th>{{ $t('Report') }}</th><th>{{ $t('Language') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Latest version') }}</th><th>{{ $t('Updated') }}</th><th /></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading" :rows="6" :cols="7" />
          <tr v-else-if="error"><td colspan="7"><EmptyState :icon="ServerCrash" :title="$t('Could not load reports')" :text="error" error /></td></tr>
          <tr v-else-if="!rows.length"><td colspan="7"><EmptyState :icon="FileChartColumn" :title="$t('No reports yet')" :text="$t('Generate reports from a lead profile after a website analysis.')" /></td></tr>
          <tr v-for="r in rows" v-else :key="r.uuid">
            <td><Link class="cell-strong text-body text-decoration-none" :href="`/leads/${r.company.uuid}?tab=sources`">{{ r.company.name }}</Link></td>
            <td>{{ $t(r.type_label) }}<div v-if="r.error_message" class="cell-sub text-danger">{{ r.error_message }}</div></td>
            <td>{{ r.language.toUpperCase() }}</td>
            <td><StatusBadge :label="$t(r.status)" :tone="TONE[r.status]" /></td>
            <td><template v-if="r.latest">v{{ r.latest.version }} · {{ fmtBytes(r.latest.file_size) }}<div class="cell-sub">{{ fmtDate(r.latest.generated_at, true) }}</div></template><span v-else class="text-3">—</span></td>
            <td class="text-nowrap">{{ fmtRelative(r.updated_at) }}</td>
            <td class="text-end"><a v-if="r.latest" class="btn btn-white btn-sm" :href="`/reports/${r.uuid}/download`"><Download />{{ $t('Download') }}</a></td>
          </tr>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="(p) => { page = p; load(); }" />
  </div>
</template>
