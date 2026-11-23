<script setup>
import { computed, inject, onMounted, ref } from 'vue';
import { FileText, TriangleAlert, Lightbulb, Activity, Briefcase, Info, Check, Cpu, Star, MessageSquare, Send, Loader } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import { usePermissions } from '@/composables/usePermissions';
import { http, apiCall } from '@/utils/http';
import { fmtDate, fmtRelative } from '@/utils/format';
import { SEVERITY, EMAIL_STATUS } from '@/utils/labels';
import { t } from '@/i18n';

const emit = defineEmits(['go']);
const { company, state } = inject('lead');
const { can } = usePermissions();

const summary = computed(() => state.ai?.latest?.executive_summary?.status === 'completed' ? state.ai.latest.executive_summary.result : null);
const opportunities = computed(() => state.ai?.latest?.business_opportunities?.result?.opportunities ?? []);
const findings = computed(() => (state.findings?.findings ?? []).slice(0, 4));
// Overall progress of the running work: only measurable when every task reports steps (never an invented percentage).
const overallPercent = computed(() => {
    const ps = state.processes ?? [];
    if (!ps.length || ps.some((p) => !p.progress.total)) return null;
    return Math.round(ps.reduce((a, p) => a + p.progress.current, 0) / ps.reduce((a, p) => a + p.progress.total, 0) * 100);
});
const history = ref([]);
const drafts = ref([]);
const notes = ref([]);
const note = ref('');

onMounted(async () => {
    const get = (u) => http.get(u).then((r) => r.data.data).catch(() => null);
    const [h, d, n] = await Promise.all([get(`/companies/${company.uuid}/history`), can('emails.view') ? get(`/email-drafts?company=${company.uuid}`) : null, get(`/companies/${company.uuid}/notes`)]);
    history.value = (h?.activity ?? []).slice(0, 5);
    drafts.value = d ?? [];
    notes.value = n ?? [];
});

const steps = computed(() => {
    const d = drafts.value;
    const done = [true, !!company.last_analyzed_at, state.reports.some((r) => r.current_version > 0), d.length > 0,
        d.some((x) => x.approved_at), d.some((x) => x.status === 'sent') || ['contacted', 'follow_up', 'converted'].includes(company.commercial_status)];
    return ['Discovered', 'Analyzed', 'Report', 'Email drafted', 'Approved', 'Contacted'].map((label, i) => ({ label, done: done[i] }));
});
const current = computed(() => steps.value.findIndex((s) => !s.done));
const nextStep = computed(() => {
    if (!company.website) return 'Add a website or evaluate a new digital presence';
    if (!company.last_analyzed_at) return 'Run the website analysis';
    if (!state.reports.length) return 'Generate a report';
    if (!drafts.value.length) return 'Prepare the outreach email';
    return 'Follow the email review and compliance status';
});
async function addNote() {
    if (!note.value.trim()) return;
    if (await apiCall((h) => h.post(`/companies/${company.uuid}/notes`, { body: note.value }), { success: t('Note added') })) {
        notes.value.unshift({ id: Date.now(), body: note.value, user: t('You'), created_at: new Date().toISOString() });
        note.value = '';
    }
}
</script>

<template>
  <div class="profile-grid">
    <div class="d-flex flex-column gap-3">
      <div class="card">
        <div class="card-header"><div class="card-title"><FileText />{{ $t('Executive summary') }}</div>
          <span v-if="summary" class="badge badge-outline"><Cpu />{{ $t('AI · confidence :percent%', { percent: Math.round(summary.confidence * 100) }) }}</span>
          <span v-else class="badge badge-outline">{{ $t('Deterministic') }}</span></div>
        <div class="card-body">
          <template v-if="summary">
            <p class="summary-text mb-2">{{ summary.summary }}</p>
            <div v-if="summary.recommendations.length" class="fs-xs"><strong>{{ $t('Recommendations:') }}</strong>
              <ul class="mb-0 ps-3"><li v-for="r in summary.recommendations" :key="r.title"><strong>{{ r.title }}</strong> ({{ r.priority }}) — {{ r.detail }}</li></ul></div>
            <p v-if="summary.unavailable_information.length" class="fs-xs text-2 mt-2 mb-0">{{ $t('Not available: :items', { items: summary.unavailable_information.join('; ') }) }}</p>
          </template>
          <p v-else-if="company.last_analyzed_at" class="summary-text mb-0">
            {{ $t(':name has a website score of :website/100 and an opportunity score of :opportunity/100.', { name: company.name, website: company.website_score ?? '—', opportunity: company.opportunity_score ?? '—' }) }}
            {{ $t('The technical analysis found :count findings.', { count: state.findings?.findings.length ?? 0 }) }} {{ $t('Run the AI analysis to obtain a narrative summary.') }}
          </p>
          <p v-else class="summary-text mb-0 text-2">{{ company.website ? $t('No analysis yet. Run a website analysis to generate the executive summary.') : $t('No website on record: this itself may be an opportunity for a new web presence.') }}</p>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <div class="card h-100">
            <div class="card-header"><div class="card-title"><TriangleAlert />{{ $t('Main problems') }}</div><button class="btn btn-ghost btn-sm" @click="emit('go', 'findings')">{{ $t('See all') }}</button></div>
            <div class="card-body d-flex flex-column gap-3">
              <div v-for="f in findings" :key="f.id" class="mini-item"><span class="sev-dot" :class="f.severity" /><div><div class="fw-600 fs-xs">{{ f.title }}</div><div class="fs-2xs text-2">{{ f.category }} · {{ $t(SEVERITY[f.severity]?.label) }} · {{ f.evidence }}</div></div></div>
              <p v-if="!findings.length" class="text-2 fs-xs mb-0">{{ company.last_analyzed_at ? $t('No relevant problems detected.') : $t('Available after analysis.') }}</p>
            </div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="card h-100">
            <div class="card-header"><div class="card-title"><Lightbulb />{{ $t('Opportunities detected') }}</div></div>
            <div class="card-body d-flex flex-column gap-3">
              <div v-for="o in opportunities.slice(0, 4)" :key="o.title" class="mini-item"><span class="mi-icon"><Lightbulb /></span><div><div class="fw-600 fs-xs">{{ o.title }}</div><div class="fs-2xs text-2">{{ o.expected_benefit }} · {{ $t('confidence :percent%', { percent: Math.round(o.confidence * 100) }) }}</div></div></div>
              <p v-if="!opportunities.length" class="text-2 fs-xs mb-0">{{ $t('Opportunities are identified by the AI analysis from measured evidence only.') }}</p>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><div class="card-title"><Activity />{{ $t('Recent activity') }}</div><button class="btn btn-ghost btn-sm" @click="emit('go', 'sources')">{{ $t('Full history') }}</button></div>
        <div class="card-body">
          <ol class="timeline">
            <li v-for="h in history" :key="h.id" class="t-item"><span class="t-dot" :class="{ danger: h.level === 'error' }"><Activity /></span>
              <div class="t-body"><div class="d-flex justify-content-between gap-2"><strong>{{ h.description }}</strong><span class="fs-xs text-2 text-nowrap" :title="fmtDate(h.created_at, true)">{{ fmtRelative(h.created_at) }}</span></div><p>{{ h.module }} · {{ h.user ?? $t('System') }}</p></div></li>
          </ol>
          <p v-if="!history.length" class="text-2 fs-xs mb-0">{{ $t('No activity yet.') }}</p>
        </div>
      </div>
    </div>

    <div class="d-flex flex-column gap-3">
      <div class="card">
        <div class="card-header"><div class="card-title"><Briefcase />{{ $t('Commercial status') }}</div></div>
        <div class="card-body">
          <ol class="stepper">
            <li v-for="(s, i) in steps" :key="s.label" class="step" :class="{ done: s.done, current: i === current }"><span class="s-dot"><Check v-if="s.done" /><template v-else>{{ i + 1 }}</template></span><span>{{ $t(s.label) }}</span></li>
          </ol>
          <div v-if="state.processes?.length" class="mt-3" role="status">
            <div class="d-flex justify-content-between fs-xs mb-1"><span><Loader class="spin" style="width:13px" /> {{ $t('Analyzing this lead…') }}</span><span class="text-2">{{ $t(':count task(s) in progress', { count: state.processes.length }) }}</span></div>
            <div class="progress" :class="overallPercent === null ? 'indeterminate' : 'striped'" style="height:6px"><div class="progress-bar" :style="{ width: `${overallPercent ?? 35}%` }" /></div>
            <div class="fs-2xs text-3 mt-1">{{ $t('This can take a few minutes.') }}</div>
          </div>
          <dl class="kv compact mt-3">
            <dt>{{ $t('Email') }}</dt><dd><StatusBadge v-if="drafts[0]" :map="EMAIL_STATUS" :value="drafts[0].status" /><span v-else class="text-3">{{ $t('No draft') }}</span></dd>
            <dt>{{ $t('Next step') }}</dt><dd>{{ $t(nextStep) }}</dd>
          </dl>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><div class="card-title"><Info />{{ $t('General data') }}</div></div>
        <div class="card-body">
          <dl class="kv compact">
            <dt>{{ $t('Category') }}</dt><dd>{{ company.business_category || '—' }}</dd>
            <dt>{{ $t('Area') }}</dt><dd>{{ [company.area, company.city].filter(Boolean).join(', ') || '—' }}</dd>
            <dt>{{ $t('Rating') }}</dt><dd><span v-if="company.rating"><Star style="width:13px;color:#F59E0B;fill:#F59E0B" /> <strong>{{ company.rating }}</strong> <span class="text-2">({{ company.ratings_count }})</span></span><span v-else class="text-3">{{ $t('Not available') }}</span></dd>
            <dt>{{ $t('Discovered') }}</dt><dd>{{ fmtDate(company.created_at) }}</dd>
            <dt>{{ $t('Last analysis') }}</dt><dd>{{ fmtDate(company.last_analyzed_at, true) }}</dd>
          </dl>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><div class="card-title"><MessageSquare />{{ $t('Notes') }}</div></div>
        <div class="card-body">
          <div v-if="can('leads.notes')" class="d-flex gap-2 mb-3"><input v-model="note" class="form-control form-control-sm" :placeholder="$t('Add a note…')" maxlength="5000" @keydown.enter="addNote"><button class="btn btn-white btn-sm btn-icon" :aria-label="$t('Add note')" @click="addNote"><Send /></button></div>
          <div v-for="n in notes.slice(0, 5)" :key="n.id" class="mb-2 fs-xs"><div>{{ n.body }}</div><div class="text-3">{{ n.user }} · {{ fmtRelative(n.created_at) }}</div></div>
          <p v-if="!notes.length" class="text-3 fs-xs mb-0">{{ $t('No notes.') }}</p>
        </div>
      </div>
    </div>
  </div>
</template>
