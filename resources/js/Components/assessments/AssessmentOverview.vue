<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Wrench, ShieldAlert, Target, Hourglass, CircleX, ShieldCheck } from 'lucide-vue-next';
import KpiCard from '@/Components/KpiCard.vue';
import { fmtNumber } from '@/utils/format';
import { OPPORTUNITY_CLASS } from '@/utils/labels';

/** Dashboard block for the security / technical / commercial opportunity modules (real aggregates). */
const props = defineProps({ data: { type: Object, default: null }, loading: Boolean });
const KPIS = [
    { key: 'technically_analyzed', label: 'Technically analyzed', icon: Wrench, desc: 'Leads with a technical assessment' },
    { key: 'security_analyzed', label: 'Security assessed', icon: ShieldCheck, desc: 'Leads with a security assessment' },
    { key: 'with_security_problems', label: 'With security issues', icon: ShieldAlert, desc: 'Medium or higher severity detected' },
    { key: 'with_opportunities', label: 'With opportunities', icon: Target, desc: 'At least one evidenced signal', href: '/opportunities' },
    { key: 'pending', label: 'Pending assessments', icon: Hourglass, desc: 'Queued or running now' },
    { key: 'failed', label: 'Failed assessments', icon: CircleX, desc: 'In the selected period' },
];
const levels = computed(() => props.data?.opportunity_levels ?? {});
const levelTotal = computed(() => Object.values(levels.value).reduce((a, b) => a + b, 0));
const max = (list) => Math.max(1, ...(list ?? []).map((x) => x.value));
</script>

<template>
  <h2 class="h6 mt-4 mb-2 text-2">{{ $t('Assessments & commercial opportunities') }}</h2>
  <section class="kpi-grid">
    <KpiCard v-for="k in KPIS" :key="k.key" :icon="k.icon" :label="$t(k.label)" :description="$t(k.desc)" :href="k.href ?? null" :loading="loading && !data" :value="data?.[k.key] ?? null" />
  </section>
  <section v-if="data" class="dash-grid split">
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('Opportunities by classification') }}</div><div class="card-subtitle">{{ $t('Latest Business Opportunity Score of each lead') }}</div></div></div>
      <div class="card-body d-flex flex-column gap-2">
        <Link v-for="(n, k) in levels" :key="k" class="d-flex align-items-center gap-2 text-decoration-none text-body" :href="`/opportunities?classification=${k}`">
          <span class="fs-xs" style="width:150px">{{ $t(OPPORTUNITY_CLASS[k]?.label ?? k) }}</span>
          <div class="progress flex-grow-1" style="height:8px"><div class="progress-bar" :style="{ width: `${levelTotal ? n / levelTotal * 100 : 0}%` }" /></div>
          <strong class="fs-xs" style="width:40px;text-align:right">{{ fmtNumber(n) }}</strong>
        </Link>
      </div>
    </div>
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('Most demanded services') }}</div><div class="card-subtitle">{{ $t('According to detected signals') }}</div></div></div>
      <div class="card-body d-flex flex-column gap-2">
        <div v-for="s in data.top_services" :key="s.code" class="d-flex align-items-center gap-2">
          <span class="fs-xs text-truncate" style="width:190px" :title="s.label">{{ s.label }}</span>
          <div class="progress flex-grow-1" style="height:8px"><div class="progress-bar" :style="{ width: `${s.value / max(data.top_services) * 100}%` }" /></div>
          <strong class="fs-xs">{{ s.value }}</strong>
        </div>
        <p v-if="!data.top_services.length" class="fs-xs text-2 mb-0">{{ $t('No opportunity analysis yet.') }}</p>
      </div>
    </div>
  </section>
  <section v-if="data" class="dash-grid split">
    <div v-for="[key, title] in [['top_technical_problems', 'Most frequent technical problems'], ['top_security_problems', 'Most frequent security problems']]" :key="key" class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t(title) }}</div><div class="card-subtitle">{{ $t('Leads affected (latest assessments)') }}</div></div></div>
      <div class="card-body d-flex flex-column gap-2">
        <div v-for="p in data[key]" :key="p.code" class="d-flex align-items-center gap-2">
          <span class="fs-xs text-truncate" style="width:230px" :title="p.label">{{ p.label }}</span>
          <div class="progress flex-grow-1" style="height:8px"><div class="progress-bar bg-warning" :style="{ width: `${p.value / max(data[key]) * 100}%` }" /></div>
          <strong class="fs-xs">{{ p.value }}</strong>
        </div>
        <p v-if="!data[key].length" class="fs-xs text-2 mb-0">{{ $t('No problems detected yet.') }}</p>
      </div>
    </div>
  </section>
</template>
