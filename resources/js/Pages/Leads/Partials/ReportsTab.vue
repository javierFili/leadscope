<script setup>
import { inject } from 'vue';
import { FileChartColumn, Download, FileText } from 'lucide-vue-next';
import EmptyState from '@/Components/EmptyState.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { usePermissions } from '@/composables/usePermissions';
import { fmtBytes, fmtDate } from '@/utils/format';
import { PROCESS_STATUS } from '@/utils/labels';

const emit = defineEmits(['generate']);
const { state } = inject('lead');
const { can } = usePermissions();
const TYPES = [['consolidated', 'Consolidated Assessment Report'], ['website_analysis', 'Website Analysis Report'], ['business_opportunity', 'Business Opportunity Report'], ['executive_summary', 'Executive Summary']];
const STATUS = { ...PROCESS_STATUS, generating: { label: 'Running', tone: 'primary' }, ready: { label: 'Ready', tone: 'success' } };
</script>

<template>
  <div class="card">
    <div class="card-header">
      <div><div class="card-title"><FileChartColumn />{{ $t('Reports') }}</div><div class="card-subtitle">{{ $t('Every generation is kept as a version with the exact data it was built from.') }}</div></div>
      <div v-if="can('reports.generate')" class="d-flex gap-2 flex-wrap">
        <button v-for="[k, l] in TYPES" :key="k" class="btn btn-white btn-sm" @click="emit('generate', k)"><FileText />{{ $t(l) }}</button>
      </div>
    </div>
    <EmptyState v-if="!state.reports.length" :icon="FileChartColumn" :title="$t('No reports yet')" :text="$t('The consolidated report combines security, technical and opportunity analyses (in Italian by default).')" />
    <div v-else class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>{{ $t('Report') }}</th><th>{{ $t('Language') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Versions') }}</th><th /></tr></thead>
        <tbody>
          <tr v-for="r in state.reports" :key="r.uuid">
            <td class="fw-600">{{ r.type_label }}<div v-if="r.error_message" class="fs-2xs text-danger">{{ r.error_message }}</div></td>
            <td class="text-uppercase fs-xs">{{ r.language }}</td>
            <td><StatusBadge :map="STATUS" :value="r.status" /></td>
            <td class="fs-xs">
              <div v-for="v in (r.versions ?? []).slice(0, 3)" :key="v.version">v{{ v.version }} · {{ fmtDate(v.generated_at, true) }} · {{ fmtBytes(v.file_size) }}</div>
            </td>
            <td class="text-end"><a v-if="r.current_version > 0" class="btn btn-white btn-sm" :href="`/reports/${r.uuid}/download`"><Download />{{ $t('Download') }}</a></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
