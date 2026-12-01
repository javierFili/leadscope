<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Building2, Sparkles, ScanSearch, Target, FileChartColumn, Mail, Calendar, MapPin, Search, RefreshCw, TrendingUp, TrendingDown, ArrowRight, ServerCrash, Inbox, Activity } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import KpiCard from '@/Components/KpiCard.vue';
import ChartCanvas from '@/Components/charts/ChartCanvas.vue';
import ProcessList from '@/Components/ProcessList.vue';
import EmptyState from '@/Components/EmptyState.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import CompanyLogo from '@/Components/CompanyLogo.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import DiscoverySearchModal from '@/Components/DiscoverySearchModal.vue';
import AssessmentOverview from '@/Components/assessments/AssessmentOverview.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { usePolling } from '@/composables/usePolling';
import { http, errorMessage } from '@/utils/http';
import { fmtNumber, fmtRelative, fmtDate } from '@/utils/format';
import { t, intlLocale } from '@/i18n';
import { LOST_REASON } from '@/utils/labels';

const props = defineProps({ cities: Array });
useBreadcrumbs(() => [{ label: t('Dashboard') }]);
const { can } = usePermissions();

const days = ref(30);
const city = ref('');
const data = ref(null);
const loading = ref(true);
const error = ref(null);
const processes = ref([]);
const searchOpen = ref(false);

async function load() {
    loading.value = true;
    error.value = null;
    try {
        const res = await http.get('/dashboard', { params: { days: days.value, city: city.value || undefined } });
        data.value = res.data.data;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}
async function loadProcesses() {
    try { processes.value = (await http.get('/processes')).data.data; } catch { /* keep last state */ }
}
watch([days, city], load);
onMounted(() => { load(); loadProcesses(); });
const polling = usePolling(loadProcesses, { interval: 5000 });
onMounted(() => polling.start());

const KPIS = [
    { key: 'total_companies', label: 'Total Companies', icon: Building2, desc: 'All companies in the database', href: '/leads' },
    { key: 'new_leads', label: 'New Leads', icon: Sparkles, desc: 'Created in the selected period', href: '/leads/new' },
    { key: 'websites_analyzed', label: 'Websites Analyzed', icon: ScanSearch, desc: 'Analyses finished in the period', href: '/website-analyses' },
    { key: 'high_leads', label: 'High-potential leads', icon: Target, desc: 'Lead category strategic or high', href: '/leads?lead_category=high' },
    { key: 'reports_generated', label: 'Reports Generated', icon: FileChartColumn, desc: 'PDF versions in the period', href: '/reports' },
    { key: 'pending_emails', label: 'Pending Emails', icon: Mail, desc: 'Awaiting review or sending', href: '/emails/review' },
];

const shortDate = (d) => new Date(d).toLocaleDateString(intlLocale(), { day: 'numeric', month: 'short' });
const lineData = computed(() => data.value && ({
    labels: data.value.discovery_series.labels.map(shortDate),
    datasets: [
        { label: t('Leads discovered'), data: data.value.discovery_series.discovered, borderColor: '#2563EB', backgroundColor: 'rgba(37,99,235,.08)', fill: true, tension: 0.35, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5 },
        { label: t('Websites analyzed'), data: data.value.discovery_series.analyzed, borderColor: '#0D9488', fill: false, tension: 0.35, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5 },
    ],
}));
const lineOptions = { interaction: { mode: 'index', intersect: false }, plugins: { legend: { display: false } }, scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 8, maxRotation: 0 } }, y: { beginAtZero: true, grid: { color: '#F1F5F9' }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } } } };
const sum = (a) => a.reduce((x, y) => x + y, 0);

const OPP = [['strategic', 'Strategic priority', '#1E3A8A'], ['high', 'High potential', '#1E40AF'], ['medium', 'Medium potential', '#3B82F6'], ['low', 'Low potential', '#93C5FD'], ['insufficient_data', 'Insufficient data', '#FCD34D'], ['pending', 'Not calculated', '#CBD5E1']];
const oppTotal = computed(() => data.value ? sum(Object.values(data.value.lead_distribution)) : 0);
const donutData = computed(() => data.value && ({
    labels: OPP.map((o) => t(o[1])),
    datasets: [{ data: OPP.map((o) => data.value.lead_distribution[o[0]]), backgroundColor: OPP.map((o) => o[2]), borderColor: '#fff', borderWidth: 2, borderRadius: 3 }],
}));
const scoreData = computed(() => data.value && ({
    labels: data.value.website_score_distribution.map((b) => b.label),
    datasets: [{ label: t('Companies'), data: data.value.website_score_distribution.map((b) => b.value), backgroundColor: ['#DC2626', '#F97316', '#D97706', '#65A30D', '#16A34A'], borderRadius: 4 }],
}));
const activityData = computed(() => data.value && ({
    labels: data.value.analysis_activity.labels.map(shortDate),
    datasets: [
        { label: t('Website analyses'), data: data.value.analysis_activity.completed, backgroundColor: '#2563EB', borderRadius: 3, stack: 's' },
        { label: t('Failed analyses'), data: data.value.analysis_activity.failed, backgroundColor: '#FCA5A5', borderRadius: 3, stack: 's' },
        { label: t('AI analyses'), data: data.value.analysis_activity.ai, backgroundColor: '#0D9488', borderRadius: 3, stack: 'ai' },
    ],
}));
const barOptions = { plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true } } }, scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 10, maxRotation: 0 } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#F1F5F9' }, border: { display: false } } } };
const crmFunnelMax = computed(() => Math.max(1, data.value?.crm?.funnel?.[0]?.value ?? 1));
const moneyList = (m) => Object.entries(m ?? {}).map(([c, v]) => `${fmtNumber(v, 2)} ${c}`).join(' · ') || '—';
const funnelMax = computed(() => Math.max(1, data.value?.funnel?.[0]?.value ?? 1));
const levelTone = { info: 'neutral', warning: 'warning', error: 'danger' };
</script>

<template>
  <PageHeader :title="$t('Dashboard')" :subtitle="$t('Overview of business opportunities and platform activity.')">
    <template #actions>
      <div class="input-icon"><Calendar /><select v-model.number="days" class="form-select ps-5" :aria-label="$t('Period')"><option :value="7">{{ $t('Last 7 days') }}</option><option :value="30">{{ $t('Last 30 days') }}</option><option :value="90">{{ $t('Last 90 days') }}</option><option :value="365">{{ $t('Last 12 months') }}</option></select></div>
      <div class="input-icon"><MapPin /><select v-model="city" class="form-select ps-5" :aria-label="$t('City')"><option value="">{{ $t('All cities') }}</option><option v-for="c in cities" :key="c" :value="c">{{ c }}</option></select></div>
      <button class="btn btn-white btn-icon" :disabled="loading" :title="$t('Refresh')" @click="load"><RefreshCw :class="{ spin: loading }" /></button>
      <button v-if="can('discovery.run')" class="btn btn-primary" @click="searchOpen = true"><Search />{{ $t('New Search') }}</button>
    </template>
  </PageHeader>

  <div v-if="error" class="card mb-3"><EmptyState :icon="ServerCrash" :title="$t('Could not load the dashboard')" :text="error" error><button class="btn btn-white" @click="load">{{ $t('Retry') }}</button></EmptyState></div>

  <section class="kpi-grid">
    <KpiCard v-for="k in KPIS" :key="k.key" :icon="k.icon" :label="$t(k.label)" :description="$t(k.desc)" :href="k.href" :loading="loading && !data" :value="data?.kpis[k.key].value ?? null">
      <template #badge>
        <span v-if="data && data.kpis[k.key].delta !== null" class="kpi-delta" :class="data.kpis[k.key].delta >= 0 ? 'good' : 'bad'" :title="$t('vs. previous period')">
          <component :is="data.kpis[k.key].delta >= 0 ? TrendingUp : TrendingDown" />{{ data.kpis[k.key].delta > 0 ? '+' : '' }}{{ data.kpis[k.key].delta }}%
        </span>
      </template>
    </KpiCard>
  </section>

  <AssessmentOverview v-if="can('analysis.view')" :data="data?.assessments ?? null" :loading="loading" />

  <section class="dash-grid charts">
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('Leads Discovery Overview') }}</div><div class="card-subtitle">{{ $t('Companies discovered vs. websites analyzed per day') }}</div></div></div>
      <div class="card-body">
        <div v-if="data" class="line-totals">
          <div class="legend-stat"><span class="legend-swatch" style="background:#2563EB" /><div><small>{{ $t('Leads discovered') }}</small><strong>{{ fmtNumber(sum(data.discovery_series.discovered)) }}</strong></div></div>
          <div class="legend-stat"><span class="legend-swatch" style="background:#0D9488" /><div><small>{{ $t('Websites analyzed') }}</small><strong>{{ fmtNumber(sum(data.discovery_series.analyzed)) }}</strong></div></div>
        </div>
        <div class="chart-box"><ChartCanvas v-if="lineData" type="line" :data="lineData" :options="lineOptions" :label="$t('Leads discovery line chart')" /><div v-else class="skeleton skeleton-block h-100" /></div>
      </div>
    </div>
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('Lead Score distribution') }}</div><div class="card-subtitle">{{ $t('Companies by lead category') }}</div></div></div>
      <div class="card-body donut-wrap">
        <div class="chart-box donut position-relative">
          <ChartCanvas v-if="donutData && oppTotal" type="doughnut" :data="donutData" :options="{ cutout: '72%', plugins: { legend: { display: false } } }" :label="$t('Lead Score distribution')" />
          <div class="donut-center"><strong>{{ fmtNumber(oppTotal) }}</strong><small>{{ $t('companies') }}</small></div>
        </div>
        <div v-if="data" class="donut-legend">
          <Link v-for="o in OPP" :key="o[0]" class="item" :href="o[0] === 'pending' ? '/leads' : `/leads?lead_category=${o[0]}`">
            <span class="legend-swatch" :style="{ background: o[2] }" /><span class="label">{{ $t(o[1]) }}</span>
            <span class="value">{{ fmtNumber(data.lead_distribution[o[0]]) }}</span>
            <span class="pct">{{ oppTotal ? Math.round(data.lead_distribution[o[0]] / oppTotal * 100) : 0 }}%</span>
          </Link>
        </div>
      </div>
    </div>
  </section>

  <section class="dash-grid split">
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('Data funnel') }}</div><div class="card-subtitle">{{ $t('From discovery to conversion · conversion vs. previous stage') }}</div></div></div>
      <div class="card-body">
        <div v-if="data" class="funnel">
          <div v-for="(s, i) in data.funnel" :key="s.label" class="funnel-row">
            <div class="f-label"><span>{{ $t(s.label) }}</span><strong>{{ fmtNumber(s.value) }}</strong></div>
            <div class="f-track"><div class="f-bar" :style="{ width: `${Math.max(2, s.value / funnelMax * 100)}%`, opacity: 1 - i * 0.1 }" /></div>
            <div class="f-conv">{{ i && data.funnel[i - 1].value ? `${Math.round(s.value / data.funnel[i - 1].value * 100)}%` : '' }}</div>
          </div>
        </div>
        <div v-else class="skeleton skeleton-block" />
      </div>
    </div>
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('Website Score Distribution') }}</div><div class="card-subtitle">{{ $t('Analyzed companies by website quality') }}</div></div></div>
      <div class="card-body"><div class="chart-box bars"><ChartCanvas v-if="scoreData" type="bar" :data="scoreData" :options="{ plugins: { legend: { display: false } }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#F1F5F9' } } } }" :label="$t('Website score distribution')" /></div></div>
    </div>
  </section>

  <section v-if="data?.crm && can('crm.view')" class="dash-grid split">
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('CRM funnel') }}</div><div class="card-subtitle">{{ $t('Deals that reached each stage · conversion vs. previous stage') }}</div></div><Link class="btn btn-white btn-sm" href="/crm">{{ $t('Open pipeline') }}</Link></div>
      <div class="card-body">
        <div class="funnel">
          <div v-for="(s, i) in data.crm.funnel" :key="s.stage" class="funnel-row">
            <div class="f-label"><span>{{ $t(s.label) }}</span><strong>{{ fmtNumber(s.value) }}</strong></div>
            <div class="f-track"><div class="f-bar" :style="{ width: `${Math.max(2, s.value / crmFunnelMax * 100)}%`, opacity: 1 - i * 0.06 }" /></div>
            <div class="f-conv">{{ i && data.crm.funnel[i - 1].value ? `${Math.round(s.value / data.crm.funnel[i - 1].value * 100)}%` : '' }}</div>
          </div>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('CRM outcomes') }}</div><div class="card-subtitle">{{ $t('Amounts are shown per currency') }}</div></div></div>
      <div class="card-body">
        <dl class="row fs-sm mb-0">
          <dt class="col-7 fw-normal text-2">{{ $t('Open deals') }}</dt><dd class="col-5 text-end fw-semibold">{{ fmtNumber(data.crm.open) }}</dd>
          <dt class="col-7 fw-normal text-2">{{ $t('Estimated pipeline') }}</dt><dd class="col-5 text-end">{{ moneyList(data.crm.pipeline_amount) }}</dd>
          <dt class="col-7 fw-normal text-2">{{ $t('Won deals') }}</dt><dd class="col-5 text-end fw-semibold text-success">{{ fmtNumber(data.crm.won) }}</dd>
          <dt class="col-7 fw-normal text-2">{{ $t('Real revenue won') }}</dt><dd class="col-5 text-end">{{ moneyList(data.crm.won_amount) }}</dd>
          <dt class="col-7 fw-normal text-2">{{ $t('Lost deals') }}</dt><dd class="col-5 text-end fw-semibold">{{ fmtNumber(data.crm.lost) }}</dd>
        </dl>
        <div v-if="Object.keys(data.crm.lost_reasons).length" class="mt-3">
          <div class="fs-xs text-2 mb-1">{{ $t('Lost reasons') }}</div>
          <div v-for="(n, r) in data.crm.lost_reasons" :key="r" class="d-flex justify-content-between fs-xs"><span>{{ $t(LOST_REASON[r] ?? r) }}</span><strong>{{ n }}</strong></div>
        </div>
      </div>
    </div>
  </section>

  <section class="dash-grid split">
    <div class="card">
      <div class="card-header plain"><div><div class="card-title">{{ $t('Analysis Activity') }}</div><div class="card-subtitle">{{ $t('Website and AI analyses per day') }}</div></div></div>
      <div class="card-body"><div class="chart-box bars"><ChartCanvas v-if="activityData" type="bar" :data="activityData" :options="barOptions" :label="$t('Analysis activity')" /></div></div>
    </div>
    <div class="card">
      <div class="card-header"><div><div class="card-title">{{ $t('Background Processes') }}</div><div class="card-subtitle">{{ $t('Discovery, analysis, AI, reports · refreshes every 5 s') }}</div></div>
        <span class="badge badge-soft-primary dot">{{ $t(':count running', { count: processes.filter(p => p.status === 'running').length }) }}</span></div>
      <ProcessList v-if="processes.length" :processes="processes" />
      <EmptyState v-else :icon="Inbox" :title="$t('No recent processes')" :text="$t('Discovery runs, analyses, AI tasks and reports will appear here.')" />
    </div>
  </section>

  <section v-if="can('activity.view')" class="card mt-3">
    <div class="card-header"><div><div class="card-title">{{ $t('Recent Activity') }}</div><div class="card-subtitle">{{ $t('Discoveries, analyses, reports, emails and integration errors') }}</div></div>
      <Link class="btn btn-ghost btn-sm" href="/activity">{{ $t('View all') }}<ArrowRight /></Link></div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>{{ $t('Company') }}</th><th>{{ $t('Activity') }}</th><th>{{ $t('Module') }}</th><th>{{ $t('Date') }}</th><th>{{ $t('Responsible') }}</th></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading && !data" :rows="5" :cols="5" />
          <tr v-else-if="!data?.recent_activity.length"><td colspan="5"><EmptyState :icon="Activity" :title="$t('No activity yet')" :text="$t('Start a discovery search to populate the platform.')" /></td></tr>
          <tr v-for="a in data?.recent_activity ?? []" v-else :key="a.id">
            <td>
              <Link v-if="a.company" class="d-flex align-items-center gap-2 text-decoration-none text-body" :href="`/leads/${a.company.uuid}`"><CompanyLogo :name="a.company.name" :size="28" /><span><span class="cell-strong">{{ a.company.name }}</span><div class="cell-sub">{{ a.company.area || a.company.city }}</div></span></Link>
              <span v-else class="text-3">—</span>
            </td>
            <td>{{ a.description }}</td>
            <td><StatusBadge :label="a.module" :tone="levelTone[a.level]" /></td>
            <td class="text-nowrap" :title="fmtDate(a.created_at, true)">{{ fmtRelative(a.created_at) }}</td>
            <td>{{ a.user ?? $t('System') }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  <DiscoverySearchModal :open="searchOpen" @close="searchOpen = false" />
</template>
