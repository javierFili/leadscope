<script setup>
import { computed } from 'vue';
import { initials, logoColor } from '@/utils/format';

const props = defineProps({ name: { type: String, default: '' }, size: { type: Number, default: 34 } });
const style = computed(() => ({ background: logoColor(props.name), width: `${props.size}px`, height: `${props.size}px` }));
</script>

<template>
  <span class="company-logo" :style="style" aria-hidden="true">{{ initials(name) }}</span>
</template>
