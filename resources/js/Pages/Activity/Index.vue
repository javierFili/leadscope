<script setup>
import { onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Search, Activity } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import Pagination from '@/Components/Pagination.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { http } from '@/utils/http';
import { fmtDate, fmtRelative } from '@/utils/format';
import { t as tr } from '@/i18n';

defineProps({ modules: Array });
useBreadcrumbs(() => [{ label: tr('Recent Activity') }]);
const rows = ref([]);
const meta = ref(null);
const loading = ref(true);
const filters = ref({ module: '', level: '', search: '' });
const page = ref(1);
async function load() {
    loading.value = true;
    const { data } = await http.get('/activity', { params: { ...Object.fromEntries(Object.entries(filters.value).filter(([, v]) => v)), page: page.value } });
    rows.value = data.data; meta.value = data.meta; loading.value = false;
}
let t;
watch(filters, () => { clearTimeout(t); t = setTimeout(() => { page.value = 1; load(); }, 300); }, { deep: true });
onMounted(load);
const TONE = { info: 'neutral', warning: 'warning', error: 'danger' };
</script>

<template>
  <PageHeader :title="$t('Recent Activity')" :subtitle="$t('Everything that happened across modules: discoveries, analyses, reports, emails and errors.')" />
  <div class="card">
    <div class="leads-toolbar">
      <div class="input-icon leads-search"><Search /><input v-model="filters.search" class="form-control" type="search" :placeholder="$t('Search activity…')"></div>
      <select v-model="filters.module" class="form-select w-auto"><option value="">{{ $t('All modules') }}</option><option v-for="m in modules" :key="m" :value="m">{{ $t(m) }}</option></select>
      <select v-model="filters.level" class="form-select w-auto"><option value="">{{ $t('All levels') }}</option><option value="info">{{ $t('Info') }}</option><option value="warning">{{ $t('Warning') }}</option><option value="error">{{ $t('Error') }}</option></select>
    </div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>{{ $t('When') }}</th><th>{{ $t('Module') }}</th><th>{{ $t('Activity') }}</th><th>{{ $t('Company') }}</th><th>{{ $t('User') }}</th><th>{{ $t('Correlation') }}</th></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading" :rows="8" :cols="6" />
          <tr v-else-if="!rows.length"><td colspan="6"><EmptyState :icon="Activity" :title="$t('No activity')" /></td></tr>
          <tr v-for="a in rows" v-else :key="a.id">
            <td class="text-nowrap" :title="fmtDate(a.created_at, true)">{{ fmtRelative(a.created_at) }}</td>
            <td><StatusBadge :label="a.module" :tone="TONE[a.level]" /></td>
            <td>{{ a.description }}<div class="cell-sub">{{ a.action }}</div></td>
            <td><Link v-if="a.company" class="link" :href="`/leads/${a.company.uuid}`">{{ a.company.name }}</Link><span v-else class="text-3">—</span></td>
            <td>{{ a.user ?? $t('System') }}</td>
            <td><code class="fs-2xs">{{ a.correlation_id?.slice(0, 8) }}</code></td>
          </tr>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="(p) => { page = p; load(); }" />
  </div>
</template>
