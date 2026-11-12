<script setup>
/** Renders structured evidence (measured/observed values) as a compact key/value list. Untrusted values are text only. */
const props = defineProps({ evidence: { type: [Object, Array], default: () => ({}) } });
const show = (v) => (v === null || v === undefined || v === '' ? null : Array.isArray(v) ? v.map((x) => (typeof x === 'object' ? JSON.stringify(x) : x)).join(', ') : typeof v === 'object' ? JSON.stringify(v) : String(v));
const entries = () => Object.entries(props.evidence ?? {}).filter(([, v]) => show(v) !== null);
</script>

<template>
  <dl v-if="entries().length" class="evidence-list mb-0">
    <template v-for="[k, v] in entries()" :key="k"><dt>{{ k }}</dt><dd>{{ show(v) }}</dd></template>
  </dl>
  <span v-else class="fs-xs text-3">{{ $t('No evidence values') }}</span>
</template>

<style scoped>
.evidence-list { display: grid; grid-template-columns: max-content 1fr; gap: 2px 12px; font-size: .75rem; }
.evidence-list dt { color: var(--ls-text-2, #64748b); font-weight: 500; }
.evidence-list dd { margin: 0; word-break: break-word; font-family: var(--bs-font-monospace); }
</style>
