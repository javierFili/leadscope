<script setup>
import { router } from '@inertiajs/vue3';
import { Bug, RotateCcw, Trash2, ServerCrash, Plug, ListChecks, ShieldCheck } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { apiCall } from '@/utils/http';
import { confirm } from '@/composables/useConfirm';
import { fmtRelative, fmtDate } from '@/utils/format';
import { t } from '@/i18n';

defineProps({ failedJobs: Array, failedProcesses: Array, integrationErrors: Array, pendingJobs: Array, auditLogs: Array });
useBreadcrumbs(() => [{ label: t('System') }, { label: t('Errors & Failed Jobs') }]);
async function retry(uuid) { if (await apiCall((h) => h.post(`/system/failed-jobs/${uuid}/retry`), { success: (d) => d.message })) router.reload(); }
async function forget(uuid) {
    if (!(await confirm({ title: t('Delete failed job?'), text: t('The job payload will be removed permanently.'), confirmLabel: t('Delete'), tone: 'danger' }))) return;
    if (await apiCall((h) => h.delete(`/system/failed-jobs/${uuid}`), { success: (d) => d.message })) router.reload();
}
</script>

<template>
  <PageHeader :title="$t('Errors & Failed Jobs')" :subtitle="$t('Failed queue jobs, failed processes and provider errors. Use the correlation id to follow a process across modules.')" />
  <div class="row g-3 mb-3">
    <div v-for="q in pendingJobs" :key="q.queue" class="col-md-3"><div class="card kpi"><div class="kpi-value">{{ q.total }}</div><div class="kpi-label">{{ $t('Pending on “:queue”', { queue: q.queue }) }}</div><div class="kpi-desc">{{ $t('Oldest :time', { time: fmtRelative(new Date(q.oldest * 1000).toISOString()) }) }}</div></div></div>
    <div v-if="!pendingJobs.length" class="col-12"><div class="callout info"><ListChecks /><div>{{ $t('No jobs waiting. Workers:') }} <code>php artisan queue:work database --queue=emails,ai,analysis,discovery,reports,default</code></div></div></div>
  </div>
  <div class="card mb-3">
    <div class="card-header"><div class="card-title"><Bug />{{ $t('Failed jobs') }}</div></div>
    <div class="table-responsive"><table class="table align-middle">
      <thead><tr><th>{{ $t('Job') }}</th><th>{{ $t('Queue') }}</th><th>{{ $t('Exception') }}</th><th>{{ $t('Failed') }}</th><th /></tr></thead>
      <tbody>
        <tr v-for="j in failedJobs" :key="j.uuid"><td class="fs-xs">{{ j.job }}</td><td>{{ j.queue }}</td><td class="fs-xs text-danger">{{ j.exception }}</td><td class="text-nowrap">{{ fmtDate(j.failed_at, true) }}</td>
          <td class="text-end text-nowrap"><button class="btn btn-white btn-sm" @click="retry(j.uuid)"><RotateCcw />{{ $t('Retry') }}</button> <button class="btn btn-ghost btn-sm text-danger" @click="forget(j.uuid)"><Trash2 /></button></td></tr>
        <tr v-if="!failedJobs.length"><td colspan="5" class="text-center text-2 fs-xs py-3">{{ $t('No failed jobs.') }}</td></tr>
      </tbody></table></div>
  </div>
  <div class="row g-3">
    <div class="col-xl-6"><div class="card h-100">
      <div class="card-header"><div class="card-title"><ServerCrash />{{ $t('Failed processes') }}</div></div>
      <ul class="list-unstyled p-3 mb-0 d-flex flex-column gap-2 fs-xs">
        <li v-for="p in failedProcesses" :key="p.uuid"><strong>{{ p.label }}</strong> <StatusBadge :label="p.module" tone="neutral" /><div class="text-danger">{{ p.error }}</div><div class="text-3">{{ fmtDate(p.finished_at, true) }} · <code>{{ p.correlation_id }}</code></div></li>
        <li v-if="!failedProcesses.length" class="text-2">{{ $t('No failed processes.') }}</li>
      </ul></div></div>
    <div class="col-xl-6"><div class="card h-100">
      <div class="card-header"><div class="card-title"><Plug />{{ $t('Integration errors (7 days)') }}</div></div>
      <ul class="list-unstyled p-3 mb-0 d-flex flex-column gap-2 fs-xs">
        <li v-for="e in integrationErrors" :key="e.id"><strong>{{ e.provider }}.{{ e.operation }}</strong> · {{ e.status_code ?? e.error_type }} · {{ $t('attempt :n', { n: e.attempt }) }}<div class="text-danger">{{ e.error_message }}</div><div class="text-3">{{ fmtRelative(e.created_at) }} · <code>{{ e.correlation_id }}</code></div></li>
        <li v-if="!integrationErrors.length" class="text-2">{{ $t('No integration errors.') }}</li>
      </ul></div></div>
  </div>
  <div class="card mt-3">
    <div class="card-header"><div class="card-title"><ShieldCheck />{{ $t('Audit log') }}</div></div>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>{{ $t('Action') }}</th><th>{{ $t('Object') }}</th><th>{{ $t('User') }}</th><th>{{ $t('IP') }}</th><th>{{ $t('When') }}</th></tr></thead>
      <tbody><tr v-for="(a, i) in auditLogs" :key="i"><td>{{ a.action }}</td><td>{{ a.type }}</td><td>{{ a.user ?? $t('System') }}</td><td>{{ a.ip ?? '—' }}</td><td>{{ fmtRelative(a.created_at) }}</td></tr></tbody></table></div>
  </div>
</template>
