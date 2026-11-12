<script setup>
import { computed } from 'vue';
import { meta } from '@/utils/labels';

const props = defineProps({
    map: { type: Object, default: null },
    value: { type: [String, null], default: null },
    label: { type: String, default: null },
    tone: { type: String, default: null },
    dot: { type: Boolean, default: true },
});
const m = computed(() => (props.map ? meta(props.map, props.value) : { label: props.label ?? props.value, tone: props.tone ?? 'neutral' }));
</script>

<template>
  <span class="badge" :class="[`badge-soft-${tone ?? m.tone}`, { dot }]"><slot name="icon" />{{ $t(label ?? m.label) }}</span>
</template>
