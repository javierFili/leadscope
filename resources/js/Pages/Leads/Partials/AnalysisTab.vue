<script setup>
import { computed, inject, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ScanSearch, Gauge, Clock, Play, CircleCheck, CircleAlert, CircleX, CircleMinus, Lock, Phone, GitCompare, TriangleAlert } from 'lucide-vue-next';
import EmptyState from '@/Components/EmptyState.vue';
import ScoreRing from '@/Components/ScoreRing.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { usePermissions } from '@/composables/usePermissions';
import { fmtDate, fmtDuration, scoreTone } from '@/utils/format';
import { PROCESS_STATUS } from '@/utils/labels';
import { t } from '@/i18n';

const emit = defineEmits(['run']);
const { company, state } = inject('lead');
const { can } = usePermissions();
const strategy = ref('mobile');
const a = computed(() => state.latest);
const run = computed(() => a.value?.runs.find((r) => r.strategy === strategy.value));

const METRICS = [
    { key: 'lcp', name: 'Largest Contentful Paint', good: 2500, poor: 4000, unit: 'ms' },
    { key: 'inp', name: 'Interaction to Next Paint', good: 200, poor: 500, unit: 'ms' },
    { key: 'cls', name: 'Cumulative Layout Shift', good: 0.1, poor: 0.25, unit: '' },
    { key: 'fcp', name: 'First Contentful Paint', good: 1800, poor: 3000, unit: 'ms' },
    { key: 'ttfb', name: 'Time to First Byte', good: 800, poor: 1800, unit: 'ms' },
    { key: 'speed_index', name: 'Speed Index', good: 3400, poor: 5800, unit: 'ms' },
    { key: 'tbt', name: 'Total Blocking Time', good: 200, poor: 600, unit: 'ms' },
];
const metric = (source, key) => run.value?.metrics.find((m) => m.source === source && m.key === key);
const fmtValue = (m) => (m.unit === 'unitless' ? Number(m.value).toFixed(2) : m.value >= 1000 ? `${(m.value / 1000).toFixed(1)} s` : `${Math.round(m.value)} ms`);
const RATING = { good: ['Good', 'success'], needs_improvement: ['Needs improvement', 'warning'], poor: ['Poor', 'danger'] };
const gaugePos = (m, def) => Math.min(100, (m.value / (def.poor * 1.6)) * 100);
const CATS = [['performance', 'Performance'], ['accessibility', 'Accessibility'], ['best_practices', 'Best Practices'], ['seo', 'SEO']];
const auditsBy = (cat) => (run.value?.audits ?? []).filter((x) => x.category === cat);
const failing = (cat) => auditsBy(cat).filter((x) => x.passed === false);
const signals = computed(() => a.value?.homepage_signals ?? {});
const checks = computed(() => {
    const s = signals.value;
    if (!s || s.https === undefined) return [];
    const yes = (v) => (v ? 'pass' : 'fail');
    return [
        { group: 'Security', icon: Lock, items: [
            { name: 'HTTPS', status: yes(s.https), detail: s.final_url },
            { name: 'HSTS header', status: s.https ? (s.hsts ? 'pass' : 'warn') : 'na' },
            { name: 'X-Content-Type-Options', status: s.x_content_type_options ? 'pass' : 'warn' },
            { name: 'Frame protection', status: s.frame_protection ? 'pass' : 'warn' },
        ] },
        { group: 'Contactability', icon: Phone, items: s.html_parsed ? [
            { name: 'Click-to-call link', status: yes(s.tel_links > 0), detail: t(':count tel: link(s)', { count: s.tel_links }) },
            { name: 'Email link or form', status: yes(s.mailto_links > 0 || s.forms > 0), detail: t(':mailto mailto · :forms form(s)', { mailto: s.mailto_links, forms: s.forms }) },
            { name: 'Contact page link', status: s.contact_page_link ? 'pass' : 'warn' },
            { name: 'Booking link', status: s.booking_link ? 'pass' : 'warn' },
            { name: 'Viewport meta tag', status: yes(s.viewport_meta) },
        ] : [{ name: 'Homepage HTML', status: 'na', detail: t('Not available') }] },
    ];
});
const ICON = { pass: CircleCheck, warn: CircleAlert, fail: CircleX, na: CircleMinus };
</script>

<template>
  <div v-if="!a" class="card">
    <EmptyState :icon="ScanSearch" :title="$t('No analysis available')" :text="company.website ? $t('Run a website analysis for :domain to see performance, accessibility, SEO, security and contactability results.', { domain: company.website_domain }) : $t('This company has no website on record, so no analysis can be performed.')">
      <button v-if="company.website && can('analysis.run')" class="btn btn-primary" @click="emit('run')"><Play />{{ $t('Run Analysis') }}</button>
    </EmptyState>
  </div>
  <template v-else>
    <div class="analysis-bar">
      <div class="d-flex flex-wrap align-items-center gap-3">
        <StatusBadge :map="PROCESS_STATUS" :value="a.status" />
        <div class="segmented"><button v-for="s in a.strategies" :key="s" :class="{ active: strategy === s }" @click="strategy = s">{{ s === 'mobile' ? $t('Mobile') : $t('Desktop') }}</button></div>
        <span class="fs-xs text-2"><Clock style="width:13px" /> {{ fmtDate(a.finished_at ?? a.created_at, true) }} · v{{ a.version }} · {{ fmtDuration(a.duration_ms) }}</span>
      </div>
      <span class="fs-xs text-2">{{ a.final_url ?? a.requested_url }}<template v-if="run?.lighthouse_version"> · Lighthouse {{ run.lighthouse_version }}</template></span>
    </div>
    <div v-if="a.status === 'running' || a.status === 'queued'" class="callout info mb-3"><Gauge /><div>{{ a.progress ? $t('Analysis in progress · step :current of :total. This page refreshes automatically.', { current: a.progress.current, total: a.progress.total }) : $t('Analysis in progress. This page refreshes automatically.') }}</div></div>
    <div v-if="a.error_message" class="callout warning mb-3"><TriangleAlert /><div>{{ a.error_message }}</div></div>
    <div v-if="run?.status === 'failed'" class="callout danger mb-3"><CircleX /><div>{{ $t(':strategy analysis failed: :error', { strategy: strategy === 'mobile' ? $t('Mobile') : $t('Desktop'), error: run.error }) }}</div></div>

    <template v-if="run?.status === 'completed'">
      <div class="card mb-3">
        <div class="card-header"><div><div class="card-title"><Gauge />{{ $t('Lighthouse scores · :strategy', { strategy: strategy === 'mobile' ? $t('Mobile') : $t('Desktop') }) }}</div><div class="card-subtitle">{{ $t('0–49 poor · 50–89 needs improvement · 90+ good') }}</div></div></div>
        <div class="card-body d-flex flex-wrap gap-4 justify-content-around">
          <div v-for="[k, label] in CATS" :key="k" class="text-center"><ScoreRing :value="run.scores[k]" small /><div class="fs-xs fw-600 mt-1">{{ $t(label) }}</div></div>
        </div>
      </div>

      <div v-for="source in ['field', 'lab']" :key="source" class="card mb-3">
        <div class="card-header">
          <div><div class="card-title">{{ source === 'field' ? $t('Field data — real users (CrUX, p75)') : $t('Lab data — Lighthouse simulation') }}</div>
            <div class="card-subtitle">{{ source === 'field' ? $t('Measured from real Chrome users over the last 28 days') : $t('Single controlled load; not real-user data') }}</div></div>
          <span v-if="source === 'field' && !run.has_field_data" class="badge badge-soft-neutral">{{ $t('Not enough real-user traffic') }}</span>
        </div>
        <div class="card-body">
          <div class="metrics">
            <template v-for="def in METRICS" :key="def.key">
              <div v-if="metric(source, def.key)" class="metric">
                <div class="d-flex justify-content-between align-items-center"><span class="m-key" :title="$t(def.name)">{{ def.key.toUpperCase().replace('_', ' ') }}</span>
                  <StatusBadge v-if="metric(source, def.key).rating" :label="$t(RATING[metric(source, def.key).rating][0])" :tone="RATING[metric(source, def.key).rating][1]" /></div>
                <div class="m-value">{{ fmtValue(metric(source, def.key)) }}</div>
                <div class="m-name">{{ $t(def.name) }}<template v-if="metric(source, def.key).scope === 'origin'"> · {{ $t('origin-level') }}</template></div>
                <div class="gauge">
                  <div class="g-track"><span class="g-good" :style="{ width: `${def.good / (def.poor * 1.6) * 100}%` }" /><span class="g-warn" :style="{ width: `${(def.poor - def.good) / (def.poor * 1.6) * 100}%` }" /><span class="g-poor" style="flex:1" /></div>
                  <span class="g-marker" :style="{ left: `${gaugePos(metric(source, def.key), def)}%` }" />
                </div>
              </div>
              <div v-else-if="source === 'lab' ? def.key !== 'inp' : run.has_field_data" class="metric na"><span class="m-key">{{ def.key.toUpperCase().replace('_', ' ') }}</span><div class="m-value">{{ $t('Not available') }}</div><div class="m-name">{{ $t(def.name) }}</div></div>
            </template>
          </div>
          <p v-if="source === 'field' && !run.has_field_data" class="fs-xs text-2 mb-0 mt-2">{{ $t('No real-user Core Web Vitals are published for this site. Values are not estimated.') }}</p>
        </div>
      </div>

      <div class="check-grid">
        <div v-for="[k, label] in CATS.slice(1)" :key="k" class="card">
          <div class="card-header"><div class="card-title">{{ $t(label) }}</div><div><span class="check-score" :class="scoreTone(run.scores[k])">{{ run.scores[k] ?? '—' }}</span><span class="fs-xs text-2">/100</span></div></div>
          <div class="checks">
            <div v-for="x in failing(k).slice(0, 8)" :key="x.audit_id" class="check fail"><span class="c-icon"><CircleX /></span><div><div class="c-name">{{ x.title }}</div><div v-if="x.display_value" class="c-detail">{{ x.display_value }}</div></div></div>
            <div v-if="!failing(k).length" class="check pass"><span class="c-icon"><CircleCheck /></span><div class="c-name">{{ $t('All :count audits passed', { count: auditsBy(k).length }) }}</div></div>
            <div v-else class="fs-2xs text-2 px-2">{{ $t(':passed of :total audits passed', { passed: auditsBy(k).filter(x => x.passed).length, total: auditsBy(k).length }) }}</div>
          </div>
        </div>
        <div v-for="g in checks" :key="g.group" class="card">
          <div class="card-header"><div class="card-title"><component :is="g.icon" />{{ $t(g.group) }}</div><span class="fs-2xs text-2">{{ $t('Homepage check') }}</span></div>
          <div class="checks">
            <div v-for="i in g.items" :key="i.name" class="check" :class="i.status"><span class="c-icon"><component :is="ICON[i.status]" /></span><div><div class="c-name">{{ $t(i.name) }}</div><div v-if="i.detail" class="c-detail">{{ i.detail }}</div></div></div>
          </div>
        </div>
      </div>
    </template>

    <div class="card mt-3">
      <div class="card-header"><div class="card-title">{{ $t('Analysis history') }}</div></div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>{{ $t('Date') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Mobile perf.') }}</th><th>{{ $t('Desktop perf.') }}</th><th>{{ $t('Findings') }}</th><th>{{ $t('Version') }}</th><th /></tr></thead>
          <tbody>
            <tr v-for="(h, i) in state.analyses" :key="h.uuid">
              <td>{{ fmtDate(h.created_at, true) }}</td><td><StatusBadge :map="PROCESS_STATUS" :value="h.status" /></td>
              <td>{{ h.scores.mobile?.performance ?? '—' }}</td><td>{{ h.scores.desktop?.performance ?? '—' }}</td><td>{{ h.findings_count ?? '—' }}</td><td>v{{ h.version }}</td>
              <td class="text-end"><Link v-if="i > 0 && state.analyses[0].status !== 'failed' && h.status !== 'failed'" class="btn btn-white btn-sm" :href="`/website-analyses/compare/${h.uuid}/${state.analyses[0].uuid}`"><GitCompare />{{ $t('Compare with latest') }}</Link></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </template>
</template>
