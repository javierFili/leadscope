<script setup>
import { inject, onMounted, ref } from 'vue';
import { Database, History, FileText, Download, Activity, Tag } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import { http } from '@/utils/http';
import { fmtDate, fmtRelative, fmtBytes } from '@/utils/format';
import { COMMERCIAL_STATUS } from '@/utils/labels';

const { company, state } = inject('lead');
const history = ref({ activity: [], status_history: [] });
onMounted(async () => { history.value = (await http.get(`/companies/${company.uuid}/history`).catch(() => null))?.data?.data ?? history.value; });
const REPORT_TONE = { ready: 'success', queued: 'neutral', generating: 'primary', failed: 'danger' };
</script>

<template>
  <div class="profile-grid even">
    <div class="d-flex flex-column gap-3">
      <div class="card">
        <div class="card-header"><div class="card-title"><Database />{{ $t('Data sources') }}</div></div>
        <div>
          <div v-for="s in company.source_records" :key="s.id" class="source-row">
            <span class="s-icon"><Database /></span>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex justify-content-between gap-2"><strong class="fs-xs">{{ s.provider }}</strong><span class="fs-2xs text-2">{{ fmtDate(s.fetched_at, true) }}</span></div>
              <div class="fs-2xs text-2">{{ $t('Fields: :fields', { fields: s.fields_provided.join(', ') || '—' }) }}</div>
              <div class="fs-2xs text-2">
                <template v-if="s.purged_at">{{ $t('Provider data purged :date (retention policy)', { date: fmtDate(s.purged_at) }) }}</template>
                <template v-else-if="s.expires_at">{{ $t('Cached until :date (provider retention policy)', { date: fmtDate(s.expires_at) }) }}</template>
                <template v-else>{{ $t('No expiry') }}</template>
                <template v-if="s.attribution"> · {{ s.attribution }}</template>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><div class="card-title"><FileText />{{ $t('Reports') }}</div></div>
        <div class="table-responsive">
          <table class="table align-middle">
            <thead><tr><th>{{ $t('Report') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Versions') }}</th></tr></thead>
            <tbody>
              <tr v-for="r in state.reports" :key="r.uuid">
                <td><span class="cell-strong">{{ r.type_label }}</span><div class="cell-sub">{{ r.language.toUpperCase() }} · {{ fmtRelative(r.updated_at) }}</div><div v-if="r.error_message" class="cell-sub text-danger">{{ r.error_message }}</div></td>
                <td><StatusBadge :label="r.status" :tone="REPORT_TONE[r.status]" /></td>
                <td><div class="d-flex flex-wrap gap-1"><a v-for="v in r.versions" :key="v.version" class="btn btn-white btn-sm" :href="`/reports/${r.uuid}/download?version=${v.version}`" :title="`${fmtDate(v.generated_at, true)} · ${fmtBytes(v.file_size)}`"><Download />v{{ v.version }}</a></div></td>
              </tr>
              <tr v-if="!state.reports.length"><td colspan="3" class="text-center fs-xs text-2 py-3">{{ $t('No reports generated.') }}</td></tr>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><div class="card-title"><Tag />{{ $t('Commercial status history') }}</div></div>
        <div class="card-body">
          <div v-for="h in history.status_history" :key="h.id" class="d-flex justify-content-between fs-xs mb-2">
            <span><StatusBadge :map="COMMERCIAL_STATUS" :value="h.from" v-if="h.from" /> → <StatusBadge :map="COMMERCIAL_STATUS" :value="h.to" /><span v-if="h.reason" class="text-2 ms-1">{{ h.reason }}</span></span>
            <span class="text-2">{{ h.user ?? $t('System') }} · {{ fmtRelative(h.created_at) }}</span>
          </div>
          <p v-if="!history.status_history.length" class="fs-xs text-2 mb-0">{{ $t('No status changes.') }}</p>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><div class="card-title"><History />{{ $t('Full history') }}</div><span class="fs-2xs text-2">{{ $t('All modules') }}</span></div>
      <div class="card-body">
        <ol class="timeline">
          <li v-for="h in history.activity" :key="h.id" class="t-item">
            <span class="t-dot" :class="{ danger: h.level === 'error' }"><Activity /></span>
            <div class="t-body"><div class="d-flex justify-content-between gap-2"><strong>{{ h.description }}</strong><span class="fs-xs text-2 text-nowrap" :title="fmtDate(h.created_at, true)">{{ fmtRelative(h.created_at) }}</span></div><p>{{ h.module }} · {{ h.action }} · {{ h.user ?? $t('System') }}</p></div>
          </li>
        </ol>
        <p v-if="!history.activity.length" class="fs-xs text-2 mb-0">{{ $t('No history yet.') }}</p>
      </div>
    </div>
  </div>
</template>
