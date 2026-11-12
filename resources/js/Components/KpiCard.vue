<script setup>
import { Link } from '@inertiajs/vue3';
import { fmtNumber } from '@/utils/format';

defineProps({
    icon: { type: [Object, Function], required: true },
    value: { type: Number, default: null },
    label: { type: String, required: true },
    description: { type: String, default: '' },
    href: { type: String, default: null },
    loading: Boolean,
});
</script>

<template>
  <div v-if="loading" class="card kpi">
    <div class="skeleton" style="width:34px;height:34px;border-radius:8px" />
    <div class="skeleton skeleton-title" style="width:55%;height:26px;margin-top:14px" />
    <div class="skeleton skeleton-text" style="width:70%" />
  </div>
  <component :is="href ? Link : 'div'" v-else :href="href" class="card kpi">
    <div class="kpi-top"><span class="kpi-icon"><component :is="icon" /></span><slot name="badge" /></div>
    <div class="kpi-value">{{ fmtNumber(value) }}</div>
    <div class="kpi-label">{{ label }}</div>
    <div v-if="description" class="kpi-desc">{{ description }}</div>
  </component>
</template>
