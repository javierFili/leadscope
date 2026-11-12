<script setup>
import { computed, inject, onMounted, reactive } from 'vue';
import { Target, RefreshCw, Sparkles, Scale, ShieldAlert, Lightbulb, Briefcase, Cpu, CircleCheck, CircleX, Info, Mail } from 'lucide-vue-next';
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/Components/EmptyState.vue';
import ScoreRing from '@/Components/ScoreRing.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { usePermissions } from '@/composables/usePermissions';
import { usePolling } from '@/composables/usePolling';
import { http, apiCall } from '@/utils/http';
import { fmtDate } from '@/utils/format';
import { OPPORTUNITY_CLASS, PRIORITY, ELIGIBILITY, PROCESS_STATUS } from '@/utils/labels';
import { t } from '@/i18n';

const { company, state, reload } = inject('lead');
const { can } = usePermissions();
const s = reactive({ data: null, loading: true });
async function load() {
    s.data = await http.get(`/companies/${company.uuid}/opportunities`).then((r) => r.data.data).catch(() => null);
    s.loading = false;
}
const latest = computed(() => s.data?.latest ?? null);
const ai = computed(() => state.ai?.latest?.commercial_opportunity ?? null);
const aiResult = computed(() => (ai.value?.status === 'completed' ? ai.value.result : null));
const busy = computed(() => s.data?.processing || ['queued', 'running'].includes(ai.value?.status));
const poll = usePolling(async () => { await load(); await reload(); }, { interval: 4000, shouldContinue: () => busy.value });
onMounted(async () => { await load(); if (busy.value) poll.start(); });

async function recalc() { if (await apiCall((h) => h.post(`/companies/${company.uuid}/opportunities`), { success: t('Opportunity analysis queued') })) { await load(); poll.start(); } }
async function aiSummary() {
    if (await apiCall((h) => h.post(`/companies/${company.uuid}/opportunities/ai-summary`), { success: t('AI analysis queued'), errorTitle: t('AI analysis not started') })) { await reload(); poll.start(); }
}
const serviceName = (code) => latest.value?.services.find((x) => x.code === code)?.name ?? code;
</script>

<template>
  <div v-if="s.loading" class="skeleton skeleton-block" />
  <div v-else-if="!latest" class="card">
    <EmptyState :icon="Target" :title="$t('No opportunity analysis yet')" :text="$t('The opportunity analysis turns security and technical findings into evidenced commercial opportunities. It runs automatically after each assessment, or on demand.')">
      <button v-if="can('analysis.run')" class="btn btn-primary" :disabled="s.data?.processing" @click="recalc"><RefreshCw />{{ $t('Analyze opportunities') }}</button>
    </EmptyState>
  </div>
  <template v-else>
    <section class="card mb-3">
      <div class="card-body d-flex flex-wrap gap-4 align-items-center">
        <ScoreRing :value="latest.score" color="var(--ls-primary)" />
        <div class="flex-grow-1">
          <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
            <h3 class="h5 mb-0">{{ $t('Business Opportunity Score') }}</h3>
            <StatusBadge :map="OPPORTUNITY_CLASS" :value="latest.classification" :dot="false" />
            <span v-if="s.data.processing" class="badge badge-soft-primary"><RefreshCw class="spin" />{{ $t('Processing…') }}</span>
          </div>
          <div class="fs-xs text-2 d-flex flex-wrap gap-3">
            <span>{{ fmtDate(latest.computed_at, true) }}</span>
            <span>{{ $t('Coverage :pct%', { pct: Math.round(latest.coverage) }) }}</span>
            <span>{{ $t(':count signal(s) · :services service(s)', { count: latest.signals_count, services: latest.services_count }) }}</span>
            <span>{{ $t('Scoring v:scoring · profile v:profile', { scoring: latest.scoring_version, profile: latest.profile_version }) }}</span>
          </div>
          <p class="fs-2xs text-3 mb-0 mt-2">{{ $t('Prioritization indicator computed by configurable rules. It does not estimate revenue and does not guarantee a sale.') }}</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
          <button v-if="can('analysis.run')" class="btn btn-white" :disabled="s.data.processing" @click="recalc"><RefreshCw />{{ $t('Recalculate') }}</button>
          <button v-if="can('ai.run')" class="btn btn-white" :disabled="busy" @click="aiSummary"><Sparkles />{{ $t('AI commercial summary') }}</button>
          <Link v-if="can('emails.create')" class="btn btn-white" :href="`/emails/compose/${company.uuid}`"><Mail />{{ $t('Prepare Email') }}</Link>
        </div>
      </div>
    </section>

    <div class="row g-3">
      <div class="col-xl-8 d-flex flex-column gap-3">
        <div class="card">
          <div class="card-header"><div><div class="card-title"><Scale />{{ $t('How the score is calculated') }}</div><div class="card-subtitle">{{ latest.formula }}</div></div></div>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead><tr><th>{{ $t('Dimension') }}</th><th>{{ $t('Weight') }}</th><th>{{ $t('Value') }}</th><th>{{ $t('Contribution') }}</th><th>{{ $t('Detail') }}</th></tr></thead>
              <tbody>
                <tr v-for="b in latest.breakdown" :key="b.factor" :class="{ 'text-3': !b.available }">
                  <td class="fw-600">{{ b.label }}</td><td>{{ b.weight }}%</td><td>{{ b.available ? Math.round(b.value) : $t('Not available') }}</td>
                  <td>{{ b.contribution ?? '—' }}</td><td class="fs-2xs text-2">{{ b.detail }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><div class="card-title"><Lightbulb />{{ $t('Opportunities detected') }}</div></div>
          <div class="card-body d-flex flex-column gap-3">
            <p v-if="!latest.signals.length" class="fs-xs text-2 mb-0">{{ $t('No opportunity is supported by the available evidence.') }}</p>
            <div v-for="sig in latest.signals" :key="sig.code" class="mini-item">
              <span class="mi-icon"><Lightbulb /></span>
              <div class="flex-grow-1">
                <div class="fw-600 fs-xs d-flex flex-wrap gap-2 align-items-center">{{ sig.name }} <StatusBadge :map="PRIORITY" :value="sig.priority" :dot="false" />
                  <span class="text-3 fw-normal">{{ $t('Need: :need', { need: sig.need }) }} · {{ $t('confidence :percent%', { percent: Math.round(sig.confidence * 100) }) }}<template v-if="sig.relevance < 1"> · {{ $t('relevance :percent%', { percent: Math.round(sig.relevance * 100) }) }}</template></span></div>
                <div class="fs-2xs text-2 mt-1">{{ $t('Evidence') }}: <span v-for="e in sig.evidence" :key="e.ref + (e.affected ?? '')" class="me-2"><code>{{ e.ref }}</code><template v-if="e.severity"> ({{ e.severity }})</template></span></div>
                <div v-if="sig.services.length" class="fs-2xs mt-1"><Briefcase style="width:12px" /> {{ sig.services.join(', ') }}</div>
              </div>
            </div>
            <div v-if="latest.inputs?.insufficient_data?.length" class="border-top pt-2 fs-2xs text-2">
              <Info style="width:12px" /> {{ $t('Not evaluated for lack of data: :list', { list: latest.inputs.insufficient_data.join(', ') }) }}
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><div class="card-title"><Cpu />{{ $t('AI commercial summary') }}</div><StatusBadge v-if="ai" :map="PROCESS_STATUS" :value="ai.status" :dot="false" /></div>
          <div class="card-body">
            <template v-if="aiResult">
              <p>{{ aiResult.summary }}</p>
              <p class="fs-xs text-2">{{ aiResult.business_profile }}</p>
              <div class="f-label">{{ $t('Main problems') }}</div>
              <ul class="fs-xs"><li v-for="p in aiResult.problems" :key="p.title"><strong>{{ p.title }}</strong> — {{ p.explanation }} <span class="text-3">[{{ p.evidence_refs.join(', ') }}]</span></li></ul>
              <div class="f-label">{{ $t('Why it is an opportunity') }}</div><p class="fs-xs">{{ aiResult.opportunity_rationale }}</p>
              <div class="f-label">{{ $t('Proposed services') }}</div>
              <ul class="fs-xs"><li v-for="p in aiResult.proposed_services" :key="p.service_code"><strong>{{ serviceName(p.service_code) }}</strong> ({{ $t(PRIORITY[p.priority]?.label ?? p.priority) }}) — {{ p.argument }}</li></ul>
              <div class="f-label">{{ $t('Initial improvement proposal') }}</div><p class="fs-xs">{{ aiResult.improvement_proposal }}</p>
              <div class="f-label">{{ $t('Talking points') }}</div>
              <ul class="fs-xs"><li v-for="tp in aiResult.talking_points" :key="tp">{{ tp }}</li></ul>
              <p class="fs-2xs text-3 mb-0">{{ $t('Written by AI only from the structured analysis above; items without valid evidence were discarded automatically. The score is not changed by the AI.') }}</p>
            </template>
            <p v-else class="fs-xs text-2 mb-0">{{ ai?.error_message ?? $t('Generate the AI summary to obtain a commercial brief based only on these signals and findings.') }}</p>
          </div>
        </div>
      </div>

      <div class="col-xl-4 d-flex flex-column gap-3">
        <div class="card">
          <div class="card-header"><div class="card-title"><Briefcase />{{ $t('Recommended services') }}</div></div>
          <ul class="list-unstyled mb-0 p-3 d-flex flex-column gap-2 fs-xs">
            <li v-for="sv in latest.services" :key="sv.code" class="d-flex justify-content-between gap-2"><span class="fw-600">{{ sv.name }}</span><span class="text-3">{{ sv.signal_codes.join(', ') }}</span></li>
            <li v-if="!latest.services.length" class="text-2">{{ $t('No service recommended.') }}</li>
          </ul>
        </div>
        <div v-if="s.data.compliance" class="card">
          <div class="card-header"><div class="card-title"><ShieldAlert />{{ $t('Contact compliance') }}</div><StatusBadge :map="ELIGIBILITY" :value="s.data.compliance.status" :dot="false" /></div>
          <div class="p-3 fs-xs d-flex flex-column gap-1">
            <div class="callout warning mb-2"><ShieldAlert /><div>{{ $t('A high opportunity does not mean the company may be contacted: finding an e-mail is not consent (GDPR / art. 130 Codice Privacy). Every e-mail requires human approval and compliance eligibility.') }}</div></div>
            <div class="text-2">{{ s.data.compliance.email ?? $t('No e-mail address on file.') }}</div>
            <div v-for="c in s.data.compliance.checks" :key="c.key" class="d-flex gap-2"><component :is="c.passed ? CircleCheck : CircleX" :class="c.passed ? 'text-success' : 'text-danger'" style="width:14px" /> {{ c.label }}<span v-if="c.detail" class="text-3">· {{ c.detail }}</span></div>
            <div v-for="r in s.data.compliance.reasons" :key="r" class="text-danger">{{ r }}</div>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><div class="card-title">{{ $t('History') }}</div></div>
          <ul class="list-unstyled mb-0 p-3 d-flex flex-column gap-1 fs-xs">
            <li v-for="h in s.data.history" :key="h.uuid" class="d-flex justify-content-between"><span>{{ fmtDate(h.computed_at, true) }} · {{ $t(h.trigger) }}</span><span><strong>{{ h.score ?? '—' }}</strong> <StatusBadge :map="OPPORTUNITY_CLASS" :value="h.classification" :dot="false" /></span></li>
          </ul>
        </div>
      </div>
    </div>
  </template>
</template>
