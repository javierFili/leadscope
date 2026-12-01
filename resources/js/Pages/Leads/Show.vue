<script setup>
import { computed, onBeforeUnmount, onMounted, provide, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft, ScanSearch, FileText, Mail, Pencil, Star, Utensils, MapPin, Globe, Phone, RefreshCw, MonitorSmartphone, Target,
    LayoutGrid, Lightbulb, Building2, History, ChevronDown, Archive, Sparkles, Database, ShieldCheck, Receipt, Wrench, PlayCircle, FileChartColumn, Loader, TriangleAlert, Briefcase, Brain, Gauge, Users,
} from 'lucide-vue-next';
import CompanyLogo from '@/Components/CompanyLogo.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ScoreCard from '@/Components/ScoreCard.vue';
import ProcessList from '@/Components/ProcessList.vue';
import OverviewTab from './Partials/OverviewTab.vue';
import AnalysisTab from './Partials/AnalysisTab.vue';
import FindingsTab from './Partials/FindingsTab.vue';
import BusinessTab from './Partials/BusinessTab.vue';
import SourcesTab from './Partials/SourcesTab.vue';
import AssessmentTab from './Partials/AssessmentTab.vue';
import CommercialTab from './Partials/CommercialTab.vue';
import ReportsTab from './Partials/ReportsTab.vue';
import ActivityTab from './Partials/ActivityTab.vue';
import IntelligenceTab from './Partials/IntelligenceTab.vue';
import LeadScoreTab from './Partials/LeadScoreTab.vue';
import ContactsTab from './Partials/ContactsTab.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { useLeadActions } from '@/composables/useLeadActions';
import { usePolling } from '@/composables/usePolling';
import { http, apiCall } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { fmtRelative } from '@/utils/format';
import { COMMERCIAL_STATUS, LEAD_CATEGORY } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ company: Object, statuses: Array, tab: String, crmOptions: { type: Object, default: null } });
useBreadcrumbs(() => [{ label: t('Leads'), href: '/leads' }, { label: props.company.name }]);
const { can } = usePermissions();
const actions = useLeadActions();
const company = reactive({ ...props.company });

const TABS = [
    { key: 'overview', label: 'Overview', icon: LayoutGrid },
    { key: 'analysis', label: 'Website Analysis', icon: ScanSearch },
    { key: 'findings', label: 'Findings & Opportunities', icon: Lightbulb },
    { key: 'security', label: 'Security', icon: ShieldCheck },
    { key: 'technical', label: 'Technical Analysis', icon: Wrench },
    { key: 'commercial', label: 'Commercial Opportunities', icon: Target },
    { key: 'reports', label: 'Reports', icon: FileChartColumn },
    ...(props.crmOptions ? [{ key: 'activity', label: 'Activity & deals', icon: Briefcase }] : []),
    { key: 'intelligence', label: 'Intelligence', icon: Brain },
    { key: 'lead_score', label: 'Lead Score', icon: Gauge },
    { key: 'contacts', label: 'People & contacts', icon: Users },
    { key: 'business', label: 'Business Information', icon: Building2 },
    { key: 'sources', label: 'Sources & History', icon: History },
];
const tab = ref(TABS.some((x) => x.key === props.tab) ? props.tab : 'overview');
function selectTab(key) {
    tab.value = key;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', key);
    window.history.replaceState(window.history.state, '', url);
}

// Shared data for all tabs (loaded in parallel, refreshed while work is running)
const state = reactive({ scores: null, lead: null, analyses: [], latest: null, ai: null, findings: null, reports: [], processes: [], loading: true });
async function load() {
    const u = company.uuid;
    const get = (url) => http.get(url).then((r) => r.data.data).catch(() => null);
    const [scores, analyses, ai, findings, reports, processes, lead] = await Promise.all([
        get(`/companies/${u}/scores`), get(`/companies/${u}/website-analyses`), can('analysis.view') ? get(`/companies/${u}/ai-analyses`) : null,
        get(`/companies/${u}/findings`), can('reports.view') ? get(`/companies/${u}/reports`) : [], get(`/companies/${u}/processes`), get(`/companies/${u}/lead-score`),
    ]);
    Object.assign(state, { scores, analyses: analyses ?? [], ai, findings, reports: reports ?? [], processes: processes ?? [], lead });
    state.latest = state.analyses[0] ? await get(`/website-analyses/${state.analyses[0].uuid}`) : null;
    state.loading = false;
}
async function refreshCompany() {
    const data = await http.get(`/companies/${company.uuid}`).then((r) => r.data.data).catch(() => null);
    if (data) Object.assign(company, data);
}
async function reload() { await Promise.all([load(), refreshCompany()]); }
provide('lead', { company, state, reload });

const busy = computed(() => state.processes.length > 0
    || ['queued', 'running'].includes(state.analyses[0]?.status)
    || Object.values(state.ai?.latest ?? {}).some((a) => ['queued', 'running'].includes(a?.status))
    || state.reports.some((r) => ['queued', 'generating'].includes(r.status)));
const poll = usePolling(reload, { interval: 4000, shouldContinue: () => busy.value });
onMounted(async () => { await load(); if (busy.value) poll.start(); });
function startPolling() { poll.start(); }

// "Being analyzed" panel: every queued/running job of this lead with its progress.
// When the last one finishes, the tabs are re-mounted so they show the new results.
const now = ref(Date.now());
const clock = setInterval(() => { now.value = Date.now(); }, 5000);
onBeforeUnmount(() => clearInterval(clock));
const stuckInQueue = computed(() => state.processes.some((p) => p.status === 'queued' && now.value - new Date(p.created_at).getTime() > 90_000));
watch(() => state.processes.length, (n, before) => {
    if (n === 0 && before > 0) { toast.success(t('Processing finished'), t('The results of this lead have been updated.')); tabKey.value++; refreshCompany(); }
});

async function runAnalysis() { if (await actions.analyze(company)) { await load(); startPolling(); } }
async function runAi() {
    if (await apiCall((h) => h.post(`/companies/${company.uuid}/ai-analyses/full`), { success: t('AI analyses queued'), errorTitle: t('AI analysis not started') })) { await load(); startPolling(); }
}
const tabKey = ref(0);
async function runAll() {
    const data = await apiCall((h) => h.post(`/companies/${company.uuid}/analyses/run-all`), { success: t('Analyses queued'), errorTitle: t('Analyses not started') });
    if (data) { tabKey.value++; await load(); startPolling(); }
}
async function report(type) { if (await actions.generateReport(company, type)) { await load(); startPolling(); } }
async function setStatus(status) {
    const data = await apiCall((h) => h.patch(`/companies/${company.uuid}/status`, { status }), { success: t('Status updated') });
    if (data) company.commercial_status = data.data.commercial_status;
}
const hasAnalysis = computed(() => state.analyses.some((a) => ['completed', 'partial'].includes(a.status)));
</script>

<template>
  <Link class="back-link" href="/leads"><ArrowLeft />{{ $t('Business Leads') }}</Link>
  <section class="card profile-head">
    <div class="ph-main">
      <CompanyLogo :name="company.name" :size="56" />
      <div class="ph-info">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <h1>{{ company.name }}</h1>
          <div class="dropdown">
            <button class="btn p-0 border-0" :disabled="!can('leads.update')" :aria-label="$t('Change commercial status')" data-bs-toggle="dropdown">
              <StatusBadge :map="COMMERCIAL_STATUS" :value="company.commercial_status"><template #icon /></StatusBadge><ChevronDown v-if="can('leads.update')" style="width:12px" />
            </button>
            <div class="dropdown-menu"><button v-for="s in statuses" :key="s.value" class="dropdown-item" @click="setStatus(s.value)">{{ $t(s.label) }}</button></div>
          </div>
          <StatusBadge v-if="company.lead_category" :map="LEAD_CATEGORY" :value="company.lead_category" :dot="false" />
          <span v-if="busy" class="badge badge-soft-primary"><RefreshCw class="spin" />{{ $t('Processing…') }}</span>
        </div>
        <div class="profile-meta">
          <span v-if="company.business_category"><Utensils />{{ company.business_category }}</span>
          <span v-if="company.formatted_address"><MapPin />{{ company.formatted_address }}<template v-if="company.area"> · {{ company.area }}</template></span>
          <span v-if="company.website"><Globe /><a class="link" :href="company.website" target="_blank" rel="noopener noreferrer nofollow">{{ company.website_domain }}</a></span>
          <span v-else class="text-3"><Globe />{{ $t('No website') }}</span>
          <span><Phone />{{ company.phone || '—' }}</span>
          <span><Mail />{{ company.email || $t('No email recorded') }}</span>
          <span v-if="company.tax_id && company.tax_id_type !== 'PIVA'" :title="company.tax_id_source_reference ? $t('Found on :url', { url: company.tax_id_source_reference }) : null"><Receipt />{{ company.tax_id_type }} {{ company.tax_id }}</span>
          <span v-if="company.locations_count > 1"><MapPin />{{ $t(':count locations', { count: company.locations_count }) }}</span>
          <span v-if="company.vat_number" :title="company.vat_source_reference ? $t('Found on :url', { url: company.vat_source_reference }) : null"><Receipt />{{ $t('VAT') }} IT{{ company.vat_number }}</span>
          <span v-else-if="!company.tax_id" class="text-3"><Receipt />{{ $t('No fiscal id recorded') }}</span>
        </div>
        <div class="profile-sources">
          <span class="fs-xs text-2">{{ $t('Sources:') }}</span>
          <span v-for="s in [...new Set(company.source_records.map(r => r.provider))]" :key="s" class="tag"><Database />{{ s }}</span>
          <span class="fs-xs text-2 ms-1"><RefreshCw style="width:12px" /> {{ $t('Updated :time', { time: fmtRelative(company.updated_at) }) }}</span>
        </div>
      </div>
    </div>
    <div class="ph-actions">
      <button v-if="can('analysis.run')" class="btn btn-primary" :disabled="!company.website || ['queued', 'running'].includes(state.analyses[0]?.status)" @click="runAnalysis"><ScanSearch />{{ $t('Run Analysis') }}</button>
      <button v-if="can('analysis.run')" class="btn btn-white" :title="$t('Website analysis, security, technical and opportunity analyses (valid results are reused)')" @click="runAll"><PlayCircle />{{ $t('Run all analyses') }}</button>
      <button v-if="can('ai.run')" class="btn btn-white" :disabled="!hasAnalysis" :title="$t('Findings, opportunities and executive summary')" @click="runAi"><Sparkles />{{ $t('AI Analysis') }}</button>
      <div v-if="can('reports.generate')" class="dropdown">
        <button class="btn btn-white" data-bs-toggle="dropdown"><FileText />{{ $t('Generate Report') }}<ChevronDown /></button>
        <div class="dropdown-menu dropdown-menu-end">
          <button class="dropdown-item" @click="report('website_analysis')">{{ $t('Website Analysis Report') }}</button>
          <button class="dropdown-item" @click="report('business_opportunity')">{{ $t('Business Opportunity Report') }}</button>
          <button class="dropdown-item" @click="report('executive_summary')">{{ $t('Executive Summary') }}</button>
          <button class="dropdown-item" @click="report('consolidated')">{{ $t('Consolidated Assessment Report') }}</button>
        </div>
      </div>
      <Link v-if="can('emails.create')" class="btn btn-white" :href="`/emails/compose/${company.uuid}`"><Mail />{{ $t('Prepare Email') }}</Link>
      <Link v-if="can('leads.update')" class="btn btn-white" :href="`/leads/${company.uuid}/edit`"><Pencil />{{ $t('Edit') }}</Link>
      <button v-if="can('leads.favorite')" class="btn btn-white btn-icon" :class="{ 'is-fav': company.is_favorite }" :title="company.is_favorite ? $t('Remove from favorites') : $t('Add to favorites')" @click="actions.toggleFavorite(company)"><Star /></button>
      <button v-if="can('leads.delete')" class="btn btn-white btn-icon text-danger" :title="$t('Archive')" @click="actions.archive(company, () => router.visit('/leads'))"><Archive /></button>
    </div>
  </section>

  <section v-if="state.processes.length" class="card lead-progress mb-3" role="status" aria-live="polite">
    <div class="card-header">
      <div class="card-title"><Loader class="spin" />{{ $t('Analyzing this lead…') }}</div>
      <span class="fs-xs text-2">{{ $t(':count task(s) in progress', { count: state.processes.length }) }}</span>
    </div>
    <div class="card-body">
      <p class="fs-xs text-2 mb-3">{{ $t('This can take a few minutes. You can keep working: this page updates by itself when each step finishes.') }}</p>
      <div v-if="stuckInQueue" class="callout warning mb-3"><TriangleAlert /><div>{{ $t('A task has been waiting in the queue for more than a minute. Check that the queue worker is running (php artisan queue:work).') }}</div></div>
      <ProcessList :processes="state.processes" />
    </div>
  </section>

  <section class="score-grid">
    <ScoreCard kind="website" :result="state.scores?.website" :icon="MonitorSmartphone" />
    <ScoreCard kind="lead" :result="state.lead?.result" :icon="Target" />
  </section>

  <nav class="ls-tabs profile-tabs" :aria-label="$t('Lead sections')">
    <button v-for="t in TABS" :key="t.key" class="ls-tab" :class="{ active: tab === t.key }" @click="selectTab(t.key)"><component :is="t.icon" />{{ $t(t.label) }}
      <span v-if="t.key === 'findings' && state.findings?.findings.length" class="count">{{ state.findings.findings.length }}</span></button>
  </nav>
  <div v-if="state.loading" class="skeleton skeleton-block" />
  <template v-else>
    <OverviewTab v-if="tab === 'overview'" @go="selectTab" />
    <AnalysisTab v-else-if="tab === 'analysis'" @run="runAnalysis" />
    <FindingsTab v-else-if="tab === 'findings'" @run-ai="runAi" />
    <BusinessTab v-else-if="tab === 'business'" />
    <SourcesTab v-else-if="tab === 'sources'" />
    <AssessmentTab v-else-if="tab === 'security'" :key="`security-${tabKey}`" type="security" />
    <AssessmentTab v-else-if="tab === 'technical'" :key="`technical-${tabKey}`" type="technical" />
    <CommercialTab v-else-if="tab === 'commercial'" :key="`commercial-${tabKey}`" />
    <ReportsTab v-else-if="tab === 'reports'" @generate="report" />
    <ActivityTab v-else-if="tab === 'activity' && crmOptions" :crm-options="crmOptions" />
    <IntelligenceTab v-else-if="tab === 'intelligence'" :key="`intel-${tabKey}`" />
    <LeadScoreTab v-else-if="tab === 'lead_score'" :key="`lead-${tabKey}`" />
    <ContactsTab v-else-if="tab === 'contacts'" :key="`contacts-${tabKey}`" @started="startPolling" />
  </template>
</template>
