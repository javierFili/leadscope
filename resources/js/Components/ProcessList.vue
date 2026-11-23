<script setup>
import { Loader, CircleCheck, CircleX, Clock } from 'lucide-vue-next';
import StatusBadge from './StatusBadge.vue';
import { PROCESS_STATUS } from '@/utils/labels';
import { fmtRelative } from '@/utils/format';

defineProps({ processes: { type: Array, required: true } });
const icons = { running: Loader, completed: CircleCheck, failed: CircleX, queued: Clock, cancelled: CircleX };
</script>

<template>
  <div class="jobs">
    <div v-for="p in processes" :key="p.uuid" class="job" :class="p.status">
      <span class="job-icon"><component :is="icons[p.status] ?? Clock" /></span>
      <div class="job-main">
        <div class="d-flex justify-content-between gap-2 align-items-start">
          <span class="job-name" :title="p.label">{{ p.label }}</span>
          <StatusBadge :map="PROCESS_STATUS" :value="p.status" />
        </div>
        <div class="job-detail">{{ p.module }}<template v-if="p.error"> · <span class="text-danger">{{ p.error }}</span></template><template v-else-if="p.result"> · {{ p.result }}</template></div>
        <div class="d-flex align-items-center gap-2 mt-2">
          <div class="progress flex-grow-1" :class="{ indeterminate: (p.status === 'running' && p.progress.percent === null) || p.status === 'queued', striped: p.status === 'running' && p.progress.percent !== null }" style="height:6px">
            <div class="progress-bar" :class="{ 'bg-success': p.status === 'completed', 'bg-danger': p.status === 'failed', 'bg-secondary': p.status === 'queued' }"
                 :style="{ width: `${p.progress.percent ?? (p.status === 'completed' ? 100 : p.status === 'running' ? 35 : 0)}%` }" />
          </div>
          <span class="job-pct" :title="p.progress.percent === null ? $t('Progress cannot be measured for this task') : ''">{{ p.progress.percent === null ? '—' : `${p.progress.percent}%` }}</span>
        </div>
        <div class="job-meta">
          <span>{{ p.started_at ? $t('Started :time', { time: fmtRelative(p.started_at) }) : $t('Queued :time', { time: fmtRelative(p.created_at) }) }}</span>
          <span v-if="p.progress.total">{{ p.progress.current }} / {{ p.progress.total }}</span>
          <span v-else-if="p.finished_at">{{ $t('Finished :time', { time: fmtRelative(p.finished_at) }) }}</span>
        </div>
      </div>
    </div>
  </div>
</template>
