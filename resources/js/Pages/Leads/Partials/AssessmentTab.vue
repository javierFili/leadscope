<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue';
import { ShieldCheck, Wrench, Play, CircleX, RotateCcw, GitCompare, Clock, TriangleAlert, Info, ExternalLink, ChevronDown, ChevronUp, Layers } from 'lucide-vue-next';
import EmptyState from '@/Components/EmptyState.vue';
import ScoreRing from '@/Components/ScoreRing.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import EvidenceList from '@/Components/assessments/EvidenceList.vue';
import { usePermissions } from '@/composables/usePermissions';
import { usePolling } from '@/composables/usePolling';
import { http, apiCall } from '@/utils/http';
import { fmtDate, fmtDuration } from '@/utils/format';
import { ASSESSMENT_STATUS, CHECK_STATUS, SEVERITY } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ type: { type: String, required: true } }); // security | technical
const { company } = inject('lead');
const { can } = usePermissions();
const isSecurity = computed(() => props.type === 'security');
const s = reactive({ latest: null, history: [], loading: true, diff: null });
const severity = ref('all');
const showChecks = ref(false);

async function load() {
    const get = (u) => http.get(u).then((r) => r.data.data).catch(() => null);
    const [latest, history] = await Promise.all([get(`/companies/${company.uuid}/assessments/${props.type}/latest`), get(`/companies/${company.uuid}/assessments?type=${props.type}`)]);
    Object.assign(s, { latest, history: history ?? [], loading: false });
}
const active = computed(() => ['pending', 'running'].includes(s.latest?.status));
const poll = usePolling(load, { interval: 4000, shouldContinue: () => active.value });
onMounted(async () => { await load(); if (active.value) poll.start(); });

async function run() {
    if (await apiCall((h) => h.post(`/companies/${company.uuid}/assessments`, { type: props.type }), { success: t('Assessment queued'), errorTitle: t('Assessment not started') })) { await load(); poll.start(); }
}
async function cancel() { if (await apiCall((h) => h.post(`/assessments/${s.latest.uuid}/cancel`), { success: t('Assessment cancelled') })) await load(); }
async function retry() { if (await apiCall((h) => h.post(`/assessments/${s.latest.uuid}/retry`), { success: t('Assessment queued') })) { await load(); poll.start(); } }
async function compare(h) {
    const r = await apiCall((x) => x.get(`/assessments/${h.uuid}/compare/${s.latest.uuid}`));
    if (r) s.diff = r.data;
}

const detected = computed(() => (s.latest?.findings ?? []).filter((f) => f.status === 'detected' && (severity.value === 'all' || f.severity === severity.value)));
const otherChecks = computed(() => (s.latest?.findings ?? []).filter((f) => f.status !== 'detected'));
const categoryLabel = (key) => s.latest?.categories?.find((c) => c.key === key)?.label ?? key;
const grouped = computed(() => {
    const out = {};
    for (const f of detected.value) (out[f.category] ??= []).push(f);
    return out;
});
const counts = computed(() => s.latest?.summary?.by_severity ?? {});
const run_ = (key) => s.latest?.runs?.find((r) => r.analyzer === key);
const tech = computed(() => run_('technology')?.data ?? null);
const conversion = computed(() => run_('conversion')?.data ?? null);
const CONVERSION = [['tel_links', 'Click-to-call'], ['whatsapp', 'WhatsApp'], ['contact_form', 'Contact form'], ['booking_link', 'Booking link'], ['booking_platform', 'Booking platform'], ['ordering', 'Online ordering'], ['menu_link', 'Digital menu'], ['opening_hours', 'Opening hours'], ['map', 'Map / directions']];
</script>

<template>
  <div v-if="s.loading" class="skeleton skeleton-block" />
  <div v-else-if="!s.latest" class="card">
    <EmptyState :icon="isSecurity ? ShieldCheck : Wrench" :title="isSecurity ? $t('No security assessment yet') : $t('No technical assessment yet')"
      :text="!company.website ? $t('This company has no website on record, so no analysis can be performed.') : isSecurity ? $t('Passive external checks: HTTPS/TLS, security headers, cookies, DNS and e-mail security, information exposure, mixed content and reputation. Not a penetration test.') : $t('Performance (reuses PageSpeed results), technical SEO, mobile, accessibility, content, technology stack and conversion paths.')">
      <button v-if="company.website && can('analysis.run')" class="btn btn-primary" @click="run"><Play />{{ $t('Run assessment') }}</button>
    </EmptyState>
  </div>
  <template v-else>
    <div v-if="isSecurity" class="callout info mb-3"><Info /><div>{{ $t('Results come from passive, non-intrusive checks of public information. They are not a penetration test, do not certify the security of the site and the absence of a finding is not a guarantee.') }}</div></div>

    <section class="card mb-3">
      <div class="card-body d-flex flex-wrap gap-4 align-items-center">
        <ScoreRing :value="s.latest.score" />
        <div class="flex-grow-1">
          <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
            <h3 class="h5 mb-0">{{ isSecurity ? $t('Security Score') : $t('Technical Score') }}</h3>
            <StatusBadge :map="ASSESSMENT_STATUS" :value="s.latest.status" />
            <span v-if="s.latest.stale" class="badge badge-soft-warning">{{ $t('Expired: run again') }}</span>
          </div>
          <div class="fs-xs text-2 d-flex flex-wrap gap-3">
            <span><Clock style="width:13px" /> {{ fmtDate(s.latest.finished_at ?? s.latest.created_at, true) }}</span>
            <span>{{ $t('Coverage :pct%', { pct: Math.round(s.latest.coverage ?? 0) }) }}</span>
            <span>{{ $t('Confidence :pct%', { pct: Math.round((s.latest.confidence ?? 0) * 100) }) }}</span>
            <span>{{ $t('Scoring v:scoring · profile v:profile', { scoring: s.latest.scoring_version ?? '—', profile: s.latest.profile_version ?? '—' }) }}</span>
            <span>{{ fmtDuration(s.latest.duration_ms) }}</span>
          </div>
          <div class="d-flex flex-wrap gap-2 mt-2">
            <span v-for="sev in ['critical', 'high', 'medium', 'low', 'info']" :key="sev" class="badge" :class="`badge-soft-${SEVERITY[sev].tone}`">{{ $t(SEVERITY[sev].label) }}: {{ counts[sev] ?? 0 }}</span>
          </div>
          <p class="fs-2xs text-3 mb-0 mt-2">{{ $t('Internal indicator computed by deterministic rules from the findings; it is not a certification or a universal rating.') }}</p>
        </div>
        <div v-if="can('analysis.run')" class="d-flex gap-2 flex-wrap">
          <button v-if="active" class="btn btn-white" @click="cancel"><CircleX />{{ $t('Cancel') }}</button>
          <button v-else-if="['failed', 'partially_completed', 'cancelled'].includes(s.latest.status)" class="btn btn-white" @click="retry"><RotateCcw />{{ $t('Retry') }}</button>
          <button class="btn btn-primary" :disabled="active || !company.website" @click="run"><Play />{{ $t('Run again') }}</button>
        </div>
      </div>
      <div v-if="active" class="callout info m-3 mt-0"><Clock /><div>{{ s.latest.progress ? $t('Assessment in progress · step :current of :total. This page refreshes automatically.', { current: s.latest.progress.current, total: s.latest.progress.total }) : $t('Analysis in progress. This page refreshes automatically.') }}</div></div>
      <div v-if="s.latest.error_message && !active" class="callout warning m-3 mt-0"><TriangleAlert /><div>{{ s.latest.error_message }}</div></div>
    </section>

    <div class="row g-3">
      <div class="col-xl-8 d-flex flex-column gap-3">
        <div class="d-flex justify-content-between align-items-center">
          <h3 class="h6 mb-0">{{ $t('Detected issues') }} <span class="text-2">({{ detected.length }})</span></h3>
          <select v-model="severity" class="form-select form-select-sm w-auto" :aria-label="$t('Severity')">
            <option value="all">{{ $t('All severities') }}</option>
            <option v-for="sev in ['critical', 'high', 'medium', 'low', 'info']" :key="sev" :value="sev">{{ $t(SEVERITY[sev].label) }}</option>
          </select>
        </div>
        <div v-if="!detected.length" class="card"><EmptyState :icon="isSecurity ? ShieldCheck : Wrench" :title="$t('No issues detected in this view')" :text="$t('Not detecting a problem is not a guarantee: see the checks that could not be performed below.')" /></div>
        <div v-for="(items, cat) in grouped" :key="cat" class="d-flex flex-column gap-2">
          <div class="f-label">{{ categoryLabel(cat) }}</div>
          <article v-for="f in items" :key="f.id" class="card finding" :class="f.severity">
            <div class="f-head">
              <div class="f-title"><h3>{{ f.title }}</h3><div class="fs-xs text-2">{{ f.affected }}</div></div>
              <StatusBadge :map="SEVERITY" :value="f.severity" />
            </div>
            <div class="f-grid">
              <div><div class="f-label">{{ $t('Description') }}</div><p>{{ f.description }}</p></div>
              <div><div class="f-label">{{ $t('Evidence') }}</div><EvidenceList :evidence="f.evidence" /></div>
              <div v-if="f.recommendation" style="grid-column: 1 / -1"><div class="f-label">{{ $t('Recommendation') }}</div><p>{{ f.recommendation }}</p></div>
            </div>
            <div class="f-foot fs-xs text-2 d-flex flex-wrap gap-3">
              <span>{{ $t('confidence :percent%', { percent: Math.round(f.confidence * 100) }) }}</span>
              <span>{{ $t('Analyzer') }}: <code>{{ f.analyzer }} v{{ f.analyzer_version }}</code></span>
              <span>{{ fmtDate(f.detected_at, true) }}</span>
              <a v-if="f.reference" class="link" :href="f.reference" target="_blank" rel="noopener noreferrer nofollow"><ExternalLink style="width:12px" /> {{ $t('Reference') }}</a>
            </div>
          </article>
        </div>

        <div class="card">
          <button class="card-header bg-white border-0 text-start w-100" @click="showChecks = !showChecks">
            <div class="card-title"><Layers />{{ $t('All checks (:count)', { count: otherChecks.length }) }}</div><component :is="showChecks ? ChevronUp : ChevronDown" />
          </button>
          <div v-if="showChecks" class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead><tr><th>{{ $t('Check') }}</th><th>{{ $t('Category') }}</th><th>{{ $t('Result') }}</th><th>{{ $t('Detail') }}</th></tr></thead>
              <tbody>
                <tr v-for="c in otherChecks" :key="c.id">
                  <td class="fs-xs">{{ c.title }}<div v-if="c.affected" class="text-3 fs-2xs">{{ c.affected }}</div></td>
                  <td class="fs-xs">{{ categoryLabel(c.category) }}</td>
                  <td><StatusBadge :map="CHECK_STATUS" :value="c.status" :dot="false" /></td>
                  <td class="fs-2xs text-2">{{ c.description }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="col-xl-4 d-flex flex-column gap-3">
        <div class="card">
          <div class="card-header"><div class="card-title">{{ $t('Categories evaluated') }}</div></div>
          <div class="breakdown p-3">
            <div v-for="b in s.latest.breakdown" :key="b.factor" class="bd-row" :class="{ na: !b.available }" :title="b.detail || ''">
              <span>{{ b.label }} <small>{{ b.weight }}%</small></span>
              <div class="progress"><div class="progress-bar" :style="{ width: `${b.value ?? 0}%` }" /></div>
              <strong>{{ b.available ? Math.round(b.value) : '—' }}</strong>
            </div>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><div class="card-title">{{ $t('Analyzers') }}</div></div>
          <ul class="list-unstyled mb-0 p-3 d-flex flex-column gap-2 fs-xs">
            <li v-for="r in s.latest.runs" :key="r.analyzer" class="d-flex justify-content-between gap-2">
              <span><code>{{ r.analyzer }}</code> <span class="text-3">v{{ r.version }} · {{ fmtDuration(r.duration_ms) }}</span><div v-if="r.message" class="text-2">{{ r.message }}</div></span>
              <StatusBadge :map="CHECK_STATUS" :value="r.status" :dot="false" />
            </li>
          </ul>
        </div>
        <div v-if="tech" class="card">
          <div class="card-header"><div class="card-title">{{ $t('Technology stack') }}</div></div>
          <div class="p-3 d-flex flex-column gap-2 fs-xs">
            <div v-for="tc in tech.technologies" :key="tc.name" class="d-flex justify-content-between">
              <span>{{ tc.name }}<template v-if="tc.version"> {{ tc.version }}</template> <span class="text-3">· {{ tc.category }}</span></span>
              <span class="badge" :class="tc.confidence === 'confirmed' ? 'badge-soft-success' : 'badge-soft-neutral'">{{ tc.confidence === 'confirmed' ? $t('Confirmed') : $t('Probable') }}</span>
            </div>
            <span v-if="!tech.technologies?.length" class="text-2">{{ $t('No public technology identified.') }}</span>
          </div>
        </div>
        <div v-if="conversion" class="card">
          <div class="card-header"><div class="card-title">{{ $t('Conversion & booking') }}</div></div>
          <div class="p-3 d-flex flex-wrap gap-2">
            <span v-for="[k, label] in CONVERSION" :key="k" class="badge" :class="conversion[k] ? 'badge-soft-success' : 'badge-soft-neutral'">{{ $t(label) }}: {{ conversion[k] ? $t('Yes') : $t('No') }}</span>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><div class="card-title">{{ $t('History') }}</div></div>
          <ul class="list-unstyled mb-0 p-3 d-flex flex-column gap-2 fs-xs">
            <li v-for="(h, i) in s.history" :key="h.uuid" class="d-flex justify-content-between align-items-center gap-2">
              <span>{{ fmtDate(h.created_at, true) }} · <strong>{{ h.score ?? '—' }}</strong> <StatusBadge :map="ASSESSMENT_STATUS" :value="h.status" :dot="false" /></span>
              <button v-if="i > 0 && h.score !== null && s.latest.score !== null" class="btn btn-ghost btn-sm" @click="compare(h)"><GitCompare />{{ $t('Compare') }}</button>
            </li>
          </ul>
        </div>
      </div>
    </div>

    <Modal :open="!!s.diff" :title="$t('Differences between assessments')" size="lg" :icon="GitCompare" @close="s.diff = null">
      <template v-if="s.diff">
        <p class="fs-xs text-2">{{ fmtDate(s.diff.before.finished_at, true) }} → {{ fmtDate(s.diff.after.finished_at, true) }} · {{ $t('Score') }} {{ s.diff.before.score ?? '—' }} → {{ s.diff.after.score ?? '—' }}<template v-if="s.diff.score_delta !== null"> ({{ s.diff.score_delta > 0 ? '+' : '' }}{{ s.diff.score_delta }})</template></p>
        <div v-if="!s.diff.comparable" class="callout warning mb-2"><TriangleAlert /><div>{{ $t('The scoring version or weights changed between these executions: scores are not directly comparable.') }}</div></div>
        <div v-for="[key, label, tone] in [['new', 'New issues', 'danger'], ['resolved', 'Resolved issues', 'success'], ['changed', 'Severity changed', 'warning']]" :key="key" class="mb-2">
          <div class="f-label">{{ $t(label) }} ({{ s.diff[key].length }})</div>
          <div v-for="f in s.diff[key]" :key="f.code + f.affected" class="fs-xs"><span class="badge" :class="`badge-soft-${tone}`">{{ $t(SEVERITY[f.severity]?.label ?? f.severity) }}</span> {{ f.title }} <span class="text-3">{{ f.affected }}</span></div>
        </div>
        <p class="fs-xs text-2 mb-0">{{ $t(':count unchanged issue(s)', { count: s.diff.unchanged }) }}</p>
      </template>
    </Modal>
  </template>
</template>
