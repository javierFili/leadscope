<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, TrendingUp, TrendingDown, Minus } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { fmtDate } from '@/utils/format';
import { t } from '@/i18n';

const props = defineProps({ company: Object, comparison: Object });
useBreadcrumbs(() => [{ label: t('Leads'), href: '/leads' }, { label: props.company.name, href: `/leads/${props.company.uuid}?tab=analysis` }, { label: t('Compare analyses') }]);
const fmt = (v, label) => (v === null ? '—' : label.includes('score') || label.includes('CLS') ? Number(v).toFixed(label.includes('CLS') ? 2 : 0) : Math.abs(v) >= 1000 ? `${(v / 1000).toFixed(1)} s` : `${Math.round(v)} ms`);
</script>

<template>
  <Link class="back-link" :href="`/leads/${company.uuid}?tab=analysis`"><ArrowLeft />{{ company.name }}</Link>
  <PageHeader :title="$t('Compare analyses')" :subtitle="$t(':before → :after · findings :findings_before → :findings_after', { before: fmtDate(comparison.before.date, true), after: fmtDate(comparison.after.date, true), findings_before: comparison.findings.before, findings_after: comparison.findings.after })" />
  <div class="card">
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>{{ $t('Metric') }}</th><th>{{ $t('Before') }}</th><th>{{ $t('After') }}</th><th>{{ $t('Change') }}</th></tr></thead>
        <tbody>
          <tr v-for="r in comparison.rows" :key="r.label">
            <td>{{ r.label }}</td><td class="tabular">{{ fmt(r.before, r.label) }}</td><td class="tabular">{{ fmt(r.after, r.label) }}</td>
            <td><span :class="{ 'text-success': r.trend === 'better', 'text-danger': r.trend === 'worse', 'text-3': r.trend === 'same' }" class="d-inline-flex align-items-center gap-1">
              <component :is="r.trend === 'better' ? TrendingUp : r.trend === 'worse' ? TrendingDown : Minus" style="width:14px" />{{ r.delta === null ? $t('n/a') : r.delta > 0 ? `+${fmt(r.delta, r.label)}` : fmt(r.delta, r.label) }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p class="fs-xs text-2 p-3 mb-0">{{ $t('Only values measured in both executions are compared. Lab and field data are shown separately.') }}</p>
  </div>
</template>
