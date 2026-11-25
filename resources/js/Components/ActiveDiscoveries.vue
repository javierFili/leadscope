<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Radar, TriangleAlert } from 'lucide-vue-next';
import { http } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { discoveryStageText, discoveryStagePercent } from '@/utils/discovery';
import { t } from '@/i18n';

/**
 * Top-bar indicator "N searches in progress", visible from any page.
 * Initial state comes with every page (shared prop activeDiscoveries); while
 * something is running it is refreshed every few seconds, and the user is told
 * when a search (incl. the analysis of its new companies) has finished.
 */
const POLL_MS = 5000;
const page = usePage();
const runs = ref(page.props.activeDiscoveries ?? []);
let timer = null;

function finished(previous, current) {
    const still = new Set(current.map((r) => r.uuid));
    for (const r of previous) {
        // The run page shows its own notice.
        if (still.has(r.uuid) || window.location.pathname === `/discovery/${r.uuid}`) continue;
        toast.success(t('Search finished'), r.companies_created
            ? t('“:label”: :count new companies are ready to review.', { label: r.label, count: r.companies_created })
            : t('“:label” has finished.', { label: r.label }));
    }
}

async function refresh() {
    try {
        const { data } = await http.get('/discovery-runs/active');
        finished(runs.value, data.data);
        runs.value = data.data;
    } catch { /* keep the last known state; retried on the next tick */ }
    schedule();
}
function schedule() {
    clearTimeout(timer);
    if (runs.value.length) timer = setTimeout(refresh, POLL_MS);
}

// Every page visit brings a fresh list (e.g. right after starting a search).
watch(() => page.props.activeDiscoveries, (value) => { runs.value = value ?? []; schedule(); }, { immediate: true });
onBeforeUnmount(() => clearTimeout(timer));

const stalled = computed(() => runs.value.some((r) => r.pipeline?.stalled));
const label = computed(() => (runs.value.length === 1 ? t(':count search in progress', { count: 1 }) : t(':count searches in progress', { count: runs.value.length })));
</script>

<template>
  <div v-if="runs.length" class="dropdown">
    <button class="discovery-pill" :class="{ stalled }" data-bs-toggle="dropdown" :aria-label="label" :title="label">
      <TriangleAlert v-if="stalled" />
      <span v-else class="spinner-border spinner-border-sm" aria-hidden="true" />
      <span class="d-none d-md-inline">{{ label }}</span>
      <span class="d-md-none">{{ runs.length }}</span>
    </button>
    <div class="dropdown-menu dropdown-menu-end dp-menu">
      <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom"><strong class="fs-xs"><Radar class="me-1" style="width:14px;height:14px" />{{ $t('Searches in progress') }}</strong></div>
      <Link v-for="r in runs" :key="r.uuid" :href="`/discovery/${r.uuid}`" class="dp-item">
        <span class="d-block fw-500 text-truncate">{{ r.label }}</span>
        <small :class="r.pipeline?.stalled ? 'text-warning' : 'text-2'">{{ discoveryStageText(r) }}</small>
        <div class="progress mt-1" :class="{ indeterminate: discoveryStagePercent(r) === null }" style="height:4px">
          <div class="progress-bar" :class="{ 'bg-warning': r.pipeline?.stalled }" :style="{ width: `${discoveryStagePercent(r) ?? 35}%` }" />
        </div>
      </Link>
      <div v-if="stalled" class="px-3 py-2 fs-2xs text-warning border-top">{{ $t('The background processor does not seem to be running: ask the administrator to start it.') }}</div>
      <Link href="/discovery" class="dropdown-item fs-xs border-top text-center py-2">{{ $t('View all searches') }}</Link>
    </div>
  </div>
</template>

<style scoped>
.discovery-pill { display: inline-flex; align-items: center; gap: .45rem; height: 34px; padding: 0 .75rem; border-radius: 999px; border: 1px solid var(--bs-primary-border-subtle); background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); font-size: .8rem; font-weight: 600; white-space: nowrap; }
.discovery-pill .spinner-border { width: .8rem; height: .8rem; border-width: .14em; }
.discovery-pill svg { width: 15px; height: 15px; }
.discovery-pill.stalled { border-color: var(--bs-warning-border-subtle); background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
.dp-menu { width: 320px; max-width: calc(100vw - 32px); padding: 0; }
.dp-item { display: block; padding: .6rem 1rem; color: inherit; text-decoration: none; border-bottom: 1px solid var(--bs-border-color-translucent); }
.dp-item:hover { background: var(--bs-tertiary-bg); }
</style>
