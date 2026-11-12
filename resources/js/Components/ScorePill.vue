<script setup>
import { computed } from 'vue';
import { scoreTone } from '@/utils/format';

const props = defineProps({ value: { type: Number, default: null } });
const tone = computed(() => scoreTone(props.value));
</script>

<template>
  <span v-if="value === null" class="text-3 fs-xs">{{ $t('Not analyzed') }}</span>
  <span v-else class="score-pill">
    <span class="value">{{ value }}</span>
    <span class="progress"><span class="progress-bar" :class="`bg-${tone}`" :style="{ width: `${value}%` }" /></span>
  </span>
</template>
