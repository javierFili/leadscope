<script setup>
import { inject, onMounted, ref } from 'vue';
import { Gauge, RefreshCw } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import { http, apiCall } from '@/utils/http';
import { usePermissions } from '@/composables/usePermissions';
import { fmtDate } from '@/utils/format';
import { LEAD_CATEGORY } from '@/utils/labels';
import { t } from '@/i18n';

// Explainable Lead Score: dimensions, weights, values, evidence, confidence, missing data and version.
const { company, reload } = inject('lead');
const { can } = usePermissions();
const data = ref(null);
async function load() { data.value = (await http.get(`/companies/${company.uuid}/lead-score`)).data.data; }
onMounted(load);
async function recalc() {
    const res = await apiCall((h) => h.post(`/companies/${company.uuid}/lead-score`), { success: t('Lead Score recalculated') });
    if (res) { data.value = res.data; reload(); }
}
const evidence = (e) => (e ? Object.entries(e).map(([k, v]) => `${k}: ${Array.isArray(v) ? v.map((x) => (typeof x === 'object' ? Object.values(x).join(' ') : x)).join(', ') : typeof v === 'object' && v !== null ? JSON.stringify(v) : v}`).join(' · ') : '');
</script>

<template>
  <div class="card">
    <div class="card-header">
      <div class="card-title"><Gauge />{{ $t('Lead Score') }}</div>
      <button v-if="can('analysis.run')" class="btn btn-white btn-sm" @click="recalc"><RefreshCw />{{ $t('Recalculate') }}</button>
    </div>
    <div v-if="!data" class="skeleton skeleton-block m-3" />
    <div v-else-if="!data.result" class="card-body fs-xs text-2">{{ $t('Not calculated yet.') }}</div>
    <template v-else>
      <div class="card-body d-flex flex-wrap gap-4 align-items-center">
        <div><div class="display-6 fw-bold tabular">{{ data.result.score ?? '—' }}</div><div class="fs-xs text-2">/ 100</div></div>
        <StatusBadge :map="LEAD_CATEGORY" :value="data.result.category" />
        <div class="fs-xs text-2">
          {{ $t('Coverage :pct%', { pct: Math.round(data.result.coverage) }) }} · {{ $t('Confidence :pct%', { pct: Math.round((data.result.confidence ?? 0) * 100) }) }}<br>
          {{ $t('Model :model · weights v:version · :date', { model: data.result.model_version, version: data.result.profile_version, date: fmtDate(data.result.calculated_at, true) }) }}
        </div>
      </div>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ $t('Dimension') }}</th><th>{{ $t('Weight') }}</th><th>{{ $t('Value') }}</th><th>{{ $t('Contribution') }}</th><th>{{ $t('Confidence') }}</th><th>{{ $t('Evidence / missing data') }}</th></tr></thead>
          <tbody>
            <tr v-for="f in data.result.factors" :key="f.factor" :class="{ 'opacity-50': !f.available }">
              <td class="fw-semibold">{{ $t(f.label) }}</td>
              <td class="tabular">{{ f.weight }}%</td>
              <td class="tabular">{{ f.available ? Math.round(f.value) : '—' }}</td>
              <td class="tabular">{{ f.contribution ?? '—' }}</td>
              <td class="tabular">{{ f.confidence !== null ? `${Math.round(f.confidence * 100)}%` : '—' }}</td>
              <td class="fs-xs text-2">{{ f.available ? evidence(f.evidence) || f.detail : $t(f.missing_reason ?? 'Not available') }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="fs-xs text-2 px-3 py-2 mb-0">{{ $t('Weights are edited in Settings › Scoring (Lead Score) and every change creates a new version. AI suggestions never change this score.') }}</p>
    </template>
  </div>
</template>
