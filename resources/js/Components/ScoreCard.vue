<script setup>
import { computed } from 'vue';
import ScoreRing from './ScoreRing.vue';
import { LEAD_CATEGORY } from '@/utils/labels';

const props = defineProps({
    kind: { type: String, required: true }, // website | opportunity | lead
    result: { type: Object, default: null },
    icon: { type: [Object, Function], required: true },
});
const value = computed(() => props.result?.score ?? null);
const verdict = computed(() => {
    const v = value.value;
    if (v === null) return 'Not available yet';
    if (props.kind === 'website') return v < 40 ? 'Poor website quality' : v < 70 ? 'Below average website quality' : 'Good website quality';
    if (props.kind === 'lead') return LEAD_CATEGORY[props.result?.category]?.label ?? 'Not available yet';
    return v >= 70 ? 'High commercial opportunity' : v >= 40 ? 'Medium commercial opportunity' : 'Low commercial opportunity';
});
</script>

<template>
  <div class="card score-card">
    <div class="sc-head">
      <ScoreRing :value="value" :color="kind !== 'website' ? 'var(--ls-primary)' : null" />
      <div>
        <div class="sc-eyebrow"><component :is="icon" />{{ kind === 'website' ? $t('Website Score') : kind === 'lead' ? $t('Lead Score') : $t('Opportunity Score') }}</div>
        <div class="sc-verdict">{{ $t(verdict) }}</div>
        <p v-if="kind === 'website'">{{ $t('Technical and UX quality of the current website.') }} <strong>{{ $t('Higher is better.') }}</strong></p>
        <p v-else-if="kind === 'lead'">{{ $t('How attractive the account is for us: capacity, fit, need, timing, access and data quality.') }} <strong>{{ $t('A prioritization index, not a probability.') }}</strong></p>
        <p v-else>{{ $t('Commercial potential of offering web services.') }} <strong>{{ $t('Not a guarantee of conversion.') }}</strong></p>
      </div>
    </div>
    <div v-if="result" class="breakdown">
      <div class="bd-title d-flex justify-content-between"><span>{{ kind === 'website' ? $t('How it is calculated') : $t('Contributing factors') }}</span><span>{{ $t('Coverage :pct%', { pct: Math.round(result.coverage) }) }}</span></div>
      <div v-for="f in result.factors" :key="f.factor" class="bd-row" :class="{ na: !f.available }" :title="f.detail || ''">
        <span>{{ $t(f.label) }} <small>{{ f.weight }}%</small></span>
        <div class="progress"><div class="progress-bar" :style="{ width: `${f.value ?? 0}%` }" /></div>
        <strong>{{ f.available ? Math.round(f.value) : '—' }}</strong>
      </div>
      <ul v-if="kind === 'lead' && result.missing?.length" class="fs-xs text-2 mb-0 mt-2 ps-3">
        <li v-for="m in result.missing" :key="m.factor">{{ $t(m.reason) }}</li>
      </ul>
      <ul v-if="kind === 'opportunity' && result.reasons.length" class="fs-xs text-2 mb-0 mt-2 ps-3">
        <li v-for="r in result.reasons" :key="r">{{ r }}</li>
      </ul>
    </div>
  </div>
</template>
