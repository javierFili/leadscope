<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({ title: { type: String, required: true }, subtitle: { type: String, default: '' } });
</script>

<template>
  <Head :title="title" />
  <div class="page-header">
    <div class="min-w-0">
      <h1>{{ title }}</h1>
      <p v-if="subtitle">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.actions" class="page-actions"><slot name="actions" /></div>
  </div>
</template>
