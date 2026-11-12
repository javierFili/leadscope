<script setup>
import { computed } from 'vue';
import { scoreTone } from '@/utils/format';

const props = defineProps({
    value: { type: Number, default: null },
    label: { type: String, default: '/100' },
    color: { type: String, default: null },
    small: Boolean,
});
const r = 50;
const circumference = 2 * Math.PI * r;
const offset = computed(() => circumference * (1 - Math.max(0, Math.min(100, props.value ?? 0)) / 100));
const stroke = computed(() => props.color ?? { success: 'var(--ls-success)', warning: 'var(--ls-warning)', danger: 'var(--ls-danger)', neutral: 'var(--ls-border-strong)' }[scoreTone(props.value)]);
</script>

<template>
  <div class="ring" :class="{ sm: small }" role="img" :aria-label="value === null ? $t('Not available') : $t(':value out of 100', { value })">
    <svg viewBox="0 0 120 120">
      <circle class="ring-track" cx="60" cy="60" :r="r" fill="none" stroke-width="10" />
      <circle v-if="value !== null" class="ring-value" cx="60" cy="60" :r="r" fill="none" stroke-width="10" :stroke="stroke" :stroke-dasharray="circumference" :stroke-dashoffset="offset" />
    </svg>
    <div class="ring-label"><div><strong>{{ value === null ? '—' : value }}</strong><small>{{ value === null ? $t('n/a') : label }}</small></div></div>
  </div>
</template>
