<script setup>
import { computed, inject, ref } from 'vue';
import { Lightbulb, Cpu, Ruler, Quote, ArrowRight, CircleCheck, Sparkles, OctagonAlert, TriangleAlert, Info, Ban } from 'lucide-vue-next';
import EmptyState from '@/Components/EmptyState.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { usePermissions } from '@/composables/usePermissions';
import { apiCall } from '@/utils/http';
import { SEVERITY, PROCESS_STATUS } from '@/utils/labels';
import { fmtRelative } from '@/utils/format';

const emit = defineEmits(['run-ai']);
const { state } = inject('lead');
const { can } = usePermissions();
const source = ref('all');
const findings = computed(() => (state.findings?.findings ?? []).filter((f) => source.value === 'all' || f.source === source.value));
const opps = computed(() => state.ai?.latest?.business_opportunities?.result ?? null);
const aiStatus = computed(() => Object.values(state.ai?.latest ?? {}));
const SEV_ICON = { critical: OctagonAlert, high: OctagonAlert, medium: TriangleAlert, low: Info };

async function toggleReviewed(f) {
    const r = await apiCall((h) => h.patch(`/website-findings/${f.id}/review`));
    if (r) f.is_reviewed = r.data.is_reviewed;
}
</script>

<template>
  <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
    <div class="segmented">
      <button v-for="[k, l] in [['all', 'All'], ['rules', 'Measured rules'], ['ai', 'AI interpretation']]" :key="k" :class="{ active: source === k }" @click="source = k">{{ $t(l) }}</button>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
      <span v-for="a in aiStatus" :key="a.uuid" class="fs-2xs text-2"><StatusBadge :map="PROCESS_STATUS" :value="a.status" :label="`${a.type_label}: ${$t(PROCESS_STATUS[a.status]?.label)}`" /></span>
      <button v-if="can('ai.run')" class="btn btn-white btn-sm" :disabled="!state.findings?.analysis" @click="emit('run-ai')"><Sparkles />{{ $t('Run AI analysis') }}</button>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-xl-8">
      <div v-if="!findings.length" class="card"><EmptyState :icon="CircleCheck" :title="state.findings?.analysis ? $t('No findings in this view') : $t('No analysis yet')" :text="state.findings?.analysis ? $t('Measured rules found no relevant issue, or AI interpretation has not run.') : $t('Findings appear after a website analysis.')" /></div>
      <div class="findings">
        <article v-for="f in findings" :key="f.id" class="card finding" :class="[f.severity, { 'opacity-75': f.is_reviewed }]">
          <div class="f-head">
            <span class="f-icon"><component :is="SEV_ICON[f.severity]" /></span>
            <div class="f-title"><h3>{{ f.title }}</h3><div class="fs-xs text-2">{{ f.category }}</div></div>
            <StatusBadge :map="SEVERITY" :value="f.severity" />
          </div>
          <div class="f-grid">
            <div><div class="f-label">{{ $t('Description') }}</div><p>{{ f.description }}</p></div>
            <div><div class="f-label">{{ $t('Evidence') }}</div><div class="evidence"><Quote />{{ f.evidence }}</div></div>
            <div class="reco" style="grid-column: 1 / -1"><ArrowRight /><div><div class="f-label">{{ $t('Recommendation') }}</div><p>{{ f.recommendation }}</p></div></div>
          </div>
          <div class="f-foot">
            <span class="fs-xs text-2 d-flex align-items-center gap-2">
              <span class="badge badge-outline"><component :is="f.source === 'ai' ? Cpu : Ruler" />{{ f.source === 'ai' ? $t('AI interpretation') : $t('Measured rule') }}</span>
              <span v-if="f.source_metric">{{ $t('metric') }} <code>{{ f.source_metric }}</code></span>
              <span>{{ $t('confidence :percent%', { percent: Math.round(f.confidence * 100) }) }}</span>
            </span>
            <button class="btn btn-ghost btn-sm" @click="toggleReviewed(f)"><CircleCheck />{{ f.is_reviewed ? $t('Reviewed') : $t('Mark as reviewed') }}</button>
          </div>
        </article>
      </div>
    </div>
    <div class="col-xl-4 d-flex flex-column gap-3">
      <div class="card">
        <div class="card-header"><div class="card-title"><Lightbulb />{{ $t('Business opportunities') }}</div><span v-if="opps" class="badge badge-outline"><Cpu />AI</span></div>
        <div class="card-body d-flex flex-column gap-3">
          <template v-if="opps">
            <div v-for="o in opps.opportunities" :key="o.title" class="mini-item">
              <span class="mi-icon"><Lightbulb /></span>
              <div><div class="fw-600 fs-xs">{{ o.title }} <span class="badge badge-soft-primary">{{ o.priority }}</span></div>
                <div class="fs-xs">{{ o.rationale }}</div>
                <div class="fs-2xs text-2">{{ $t('Evidence: :items', { items: o.supporting_evidence.join(', ') }) }} · {{ $t('confidence :percent%', { percent: Math.round(o.confidence * 100) }) }}</div></div>
            </div>
            <div v-if="opps.not_recommended.length" class="border-top pt-2">
              <div class="f-label mb-1">{{ $t('Not justified by the evidence') }}</div>
              <div v-for="n in opps.not_recommended" :key="n.type" class="fs-xs text-2"><Ban style="width:12px" /> {{ n.type.replace('_', ' ') }} — {{ n.reason }}</div>
            </div>
          </template>
          <p v-else class="fs-xs text-2 mb-0">{{ $t('Run the AI analysis to identify opportunities. Every opportunity must cite measured evidence; unsupported items are discarded automatically.') }}</p>
        </div>
      </div>
      <div v-if="state.ai?.history?.length" class="card">
        <div class="card-header"><div class="card-title"><Cpu />{{ $t('AI analysis log') }}</div></div>
        <ul class="list-unstyled mb-0 p-3 d-flex flex-column gap-2 fs-xs">
          <li v-for="h in state.ai.history.slice(0, 8)" :key="h.uuid" class="d-flex justify-content-between gap-2">
            <span>{{ h.type_label }} <span class="text-3">· {{ h.model ?? h.provider }} · {{ $t('prompt') }} v{{ h.prompt_version ?? '—' }}</span><div v-if="h.error_message" class="text-danger">{{ h.error_message }}</div></span>
            <span class="text-nowrap"><StatusBadge :map="PROCESS_STATUS" :value="h.status" :dot="false" /> {{ fmtRelative(h.created_at) }}</span>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
