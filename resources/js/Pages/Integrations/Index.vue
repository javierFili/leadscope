<script setup>
import { ref } from 'vue';
import { Plug, CircleCheck, CircleX, KeyRound, Activity, PlugZap } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import CostsPanel from '@/Components/integrations/CostsPanel.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { apiCall } from '@/utils/http';
import { fmtRelative, fmtNumber, fmtDuration } from '@/utils/format';
import { t } from '@/i18n';

defineProps({ integrations: Array, recentLogs: Array, costs: Object, canManageCosts: Boolean, budgetScopes: Array });
useBreadcrumbs(() => [{ label: t('System') }, { label: t('Integrations') }]);
const testing = ref(null);
const results = ref({});
async function test(key) {
    testing.value = key;
    const r = await apiCall((h) => h.post(`/integrations/${key}/test`), { success: (d) => d.message, errorTitle: t('Connection test failed') });
    results.value[key] = r ? { ok: true, message: r.message } : { ok: false };
    testing.value = null;
}
const UNIT = { request: 'requests', input_tokens: 'input tokens', output_tokens: 'output tokens', cache_read_tokens: 'cached input tokens' };
</script>

<template>
  <PageHeader :title="$t('Integrations')" :subtitle="$t('Status of external providers. Credentials live only in .env and are never displayed.')" />
  <CostsPanel v-if="costs" :costs="costs" :can-manage="canManageCosts" :scopes="budgetScopes" />
  <div class="row g-3">
    <div v-for="i in integrations" :key="i.key" class="col-xl-6">
      <div class="card h-100">
        <div class="card-header">
          <div><div class="card-title"><Plug />{{ i.label }}</div><div class="card-subtitle">{{ $t('Used by :module', { module: $t(i.module) }) }}</div></div>
          <div class="d-flex gap-2">
            <StatusBadge :label="i.enabled ? $t('Enabled') : $t('Disabled')" :tone="i.enabled ? 'success' : 'neutral'" />
            <StatusBadge :label="i.configured ? $t('Configured') : $t('Not configured')" :tone="i.configured ? 'success' : 'warning'" />
          </div>
        </div>
        <div class="card-body">
          <dl class="kv compact mb-3">
            <template v-for="(v, k) in i.details" :key="k"><dt>{{ $t(k) }}</dt><dd>{{ typeof v === 'string' ? $t(v) : v }}</dd></template>
            <dt>{{ $t('Last success') }}</dt><dd>{{ i.last_success_at ? fmtRelative(i.last_success_at) : '—' }}</dd>
            <dt>{{ $t('Last error') }}</dt><dd><span v-if="i.last_error_at" class="text-danger">{{ fmtRelative(i.last_error_at) }} · {{ i.last_error }}</span><span v-else>—</span></dd>
            <dt>{{ $t('Last 24 h') }}</dt><dd>{{ $t(':requests requests · :failures failures', { requests: i.requests_24h, failures: i.failures_24h }) }}</dd>
            <dt>{{ $t('This month') }}</dt><dd><span v-for="u in i.usage_month" :key="u.unit" class="me-2">{{ fmtNumber(u.quantity) }} {{ UNIT[u.unit] ? $t(UNIT[u.unit]) : u.unit }}<template v-if="u.cost"> (~${{ u.cost }})</template></span><span v-if="!i.usage_month.length">—</span></dd>
          </dl>
          <div class="d-flex flex-wrap gap-2 mb-3">
            <span v-for="e in i.env" :key="e.name" class="tag" :class="e.set ? 'text-success' : 'text-danger'"><KeyRound />{{ e.name }}: {{ e.set ? $t('set') : $t('missing') }}</span>
          </div>
          <div class="d-flex align-items-center gap-2">
            <button v-if="i.testable" class="btn btn-white btn-sm" :disabled="testing === i.key" @click="test(i.key)"><PlugZap />{{ testing === i.key ? $t('Testing…') : $t('Test connection') }}</button>
            <span v-if="results[i.key]" class="fs-xs d-inline-flex align-items-center gap-1" :class="results[i.key].ok ? 'text-success' : 'text-danger'"><component :is="results[i.key].ok ? CircleCheck : CircleX" style="width:14px" />{{ results[i.key].ok ? results[i.key].message : $t('Failed') }}</span>
            <span v-if="!i.testable" class="fs-2xs text-2">{{ $t('No free test endpoint: status comes from real requests.') }}</span>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div class="card mt-3">
    <div class="card-header"><div class="card-title"><Activity />{{ $t('Recent requests') }}</div><span class="fs-2xs text-2">{{ $t('Endpoints without query strings · no secrets stored') }}</span></div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>{{ $t('Provider') }}</th><th>{{ $t('Operation') }}</th><th>{{ $t('Endpoint') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Attempt') }}</th><th>{{ $t('Duration') }}</th><th>{{ $t('When') }}</th></tr></thead>
        <tbody>
          <tr v-for="l in recentLogs" :key="l.id">
            <td>{{ l.provider }}</td><td>{{ l.operation }}</td><td class="fs-2xs text-2">{{ l.method }} {{ l.endpoint }}</td>
            <td><StatusBadge :label="l.status_code ? String(l.status_code) : (l.error_type ?? $t('error'))" :tone="l.success ? 'success' : 'danger'" /><div v-if="l.error_message" class="cell-sub text-danger text-truncate" style="max-width:280px" :title="l.error_message">{{ l.error_message }}</div></td>
            <td>{{ l.attempt }}</td><td>{{ fmtDuration(l.duration_ms) }}</td><td class="text-nowrap">{{ fmtRelative(l.created_at) }}</td>
          </tr>
          <tr v-if="!recentLogs.length"><td colspan="7" class="text-center text-2 fs-xs py-3">{{ $t('No provider requests yet.') }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
