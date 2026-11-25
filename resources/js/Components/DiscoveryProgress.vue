<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Clock, Search, Database, Gauge, CircleCheck, CircleX, TriangleAlert, Loader } from 'lucide-vue-next';
import { t } from '@/i18n';

/**
 * Step-by-step progress of a discovery run for users who do not know the system:
 * what is happening now, what comes next, how long it usually takes and whether
 * they need to do anything. Data: run.pipeline (DiscoveryProgressService).
 */
const props = defineProps({ run: { type: Object, required: true } });

const now = ref(Date.now());
let ticker = null;
onMounted(() => { ticker = setInterval(() => { now.value = Date.now(); }, 1000); });
onBeforeUnmount(() => clearInterval(ticker));

const p = computed(() => props.run.pipeline ?? { stage: 'done', stalled: false, analysis: null });
const a = computed(() => p.value.analysis);
const analysisSkipped = computed(() => ['analyzing', 'done'].includes(p.value.stage) && (!a.value || !a.value.auto || a.value.total === 0));

const STEPS = [
    { key: 'queued', icon: Clock, label: 'In queue' },
    { key: 'searching', icon: Search, label: 'Searching Google Maps' },
    { key: 'saving', icon: Database, label: 'Saving results' },
    { key: 'analyzing', icon: Gauge, label: 'Analyzing new companies' },
    { key: 'done', icon: CircleCheck, label: 'Ready' },
];
const ORDER = STEPS.map((s) => s.key);
const current = computed(() => (p.value.stage === 'failed' ? -1 : ORDER.indexOf(p.value.stage)));
function stepState(i) {
    if (p.value.stage === 'failed') return i === 0 ? 'done' : 'upcoming';
    if (ORDER[i] === 'analyzing' && analysisSkipped.value) return 'skipped';
    if (i < current.value || (p.value.stage === 'done' && i === current.value)) return 'done';
    return i === current.value ? 'current' : 'upcoming';
}

const since = (iso) => (iso ? Math.max(0, Math.round((now.value - new Date(iso).getTime()) / 1000)) : 0);
function duration(seconds) {
    if (seconds < 60) return t(':count s', { count: seconds });
    const m = Math.floor(seconds / 60);
    return seconds % 60 ? t(':min min :sec s', { min: m, sec: seconds % 60 }) : t(':min min', { min: m });
}
const elapsed = computed(() => duration(since(props.run.created_at)));
const eta = computed(() => (a.value?.eta_seconds ? (a.value.eta_seconds < 60 ? t('less than a minute') : t('about :min min', { min: Math.ceil(a.value.eta_seconds / 60) })) : null));
const savingPct = computed(() => props.run.progress?.percent ?? 0);
const analysisPct = computed(() => (a.value?.total ? Math.round((a.value.ready / a.value.total) * 100) : 0));
const active = computed(() => ['queued', 'searching', 'saving', 'analyzing'].includes(p.value.stage));
</script>

<template>
  <div class="card mb-3 dp" :class="p.stage">
    <!-- Steps -->
    <ol class="dp-steps">
      <li v-for="(s, i) in STEPS" :key="s.key" :class="stepState(i)">
        <span class="dp-dot">
          <Loader v-if="stepState(i) === 'current'" class="spin" />
          <CircleCheck v-else-if="stepState(i) === 'done'" />
          <component :is="s.icon" v-else />
        </span>
        <span class="dp-label">{{ $t(s.label) }}</span>
      </li>
    </ol>

    <!-- What is happening now -->
    <div class="dp-body">
      <template v-if="p.stage === 'queued'">
        <strong>{{ $t('Your search is waiting to start.') }}</strong>
        <p>{{ $t('It starts within a few seconds, as soon as the background processor picks it up.') }}</p>
      </template>
      <template v-else-if="p.stage === 'searching'">
        <strong>{{ $t('We are searching for businesses on Google Maps.') }}</strong>
        <p>{{ $t('This usually takes less than a minute. Results will appear below as soon as they are saved.') }}</p>
        <div class="progress indeterminate"><div class="progress-bar" /></div>
      </template>
      <template v-else-if="p.stage === 'saving'">
        <strong>{{ $t('Saving results and checking for duplicates: :current of :total businesses.', { current: run.progress.current, total: run.progress.total }) }}</strong>
        <div class="progress mt-2"><div class="progress-bar" :style="{ width: `${savingPct}%` }" /></div>
      </template>
      <template v-else-if="p.stage === 'analyzing'">
        <strong>{{ $t('We found :count new companies. Now we are analyzing their websites: :ready of :total ready.', { count: a.new_companies, ready: a.ready, total: a.total }) }}</strong>
        <p>{{ $t('Each website takes about a minute (speed, security, GDPR, AI summary). You can leave this page or keep working: the analysis continues in the background.') }}</p>
        <div class="d-flex align-items-center gap-2">
          <div class="progress flex-grow-1" :class="{ indeterminate: !a.total }"><div class="progress-bar" :style="{ width: `${analysisPct}%` }" /></div>
          <span v-if="eta" class="fs-xs text-2 text-nowrap">{{ $t('Remaining: :time', { time: eta }) }}</span>
        </div>
      </template>
      <template v-else-if="p.stage === 'done'">
        <strong v-if="run.companies_created">{{ $t('Search finished: :count new companies are ready to review.', { count: run.companies_created }) }}</strong>
        <strong v-else>{{ $t('Search finished: no new companies (the results were already in your leads or were filtered out).') }}</strong>
        <p v-if="a && a.total">{{ $t(':ready websites analyzed', { ready: a.ready - a.failed }) }}<template v-if="a.failed"> · {{ $t(':count could not be analyzed', { count: a.failed }) }}</template><template v-if="a.without_website"> · {{ $t(':count without website', { count: a.without_website }) }}</template>.</p>
        <p v-else-if="a && !a.auto && run.companies_created">{{ $t('Automatic analysis is off (Settings › Discovery): open each company to analyze its website.') }}</p>
        <div v-if="run.companies_created" class="mt-2"><Link class="btn btn-primary btn-sm" href="/leads">{{ $t('Go to leads') }}</Link></div>
      </template>
      <template v-else-if="p.stage === 'failed'">
        <strong class="text-danger"><CircleX class="me-1" />{{ $t('The search could not be completed.') }}</strong>
        <p>{{ run.error_message }}</p>
      </template>

      <div v-if="active" class="fs-xs text-3 mt-2">{{ $t('Time since start: :time', { time: elapsed }) }}</div>

      <div v-if="p.stalled" class="callout warning mt-3 mb-0">
        <TriangleAlert />
        <div>
          <strong>{{ $t('This is taking longer than usual.') }}</strong>
          {{ $t('The background processor (queue worker) does not seem to be running, so the work is waiting. Ask the administrator to start it; nothing is lost, it will continue from here.') }}
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.dp-steps { display: flex; list-style: none; margin: 0; padding: 1rem 1rem .5rem; gap: .25rem; overflow-x: auto; }
.dp-steps li { flex: 1 1 0; min-width: 96px; display: flex; flex-direction: column; align-items: center; text-align: center; gap: .35rem; position: relative; color: var(--bs-secondary-color); font-size: .78rem; }
.dp-steps li:not(:last-child)::after { content: ''; position: absolute; top: 15px; left: calc(50% + 18px); right: calc(-50% + 18px); height: 2px; background: var(--bs-border-color); }
.dp-steps li.done:not(:last-child)::after { background: var(--bs-success); }
.dp-dot { width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; background: var(--bs-tertiary-bg); border: 2px solid var(--bs-border-color); }
.dp-dot :deep(svg) { width: 16px; height: 16px; }
.dp-steps li.done .dp-dot { background: var(--bs-success); border-color: var(--bs-success); color: #fff; }
.dp-steps li.current { color: var(--bs-body-color); font-weight: 600; }
.dp-steps li.current .dp-dot { border-color: var(--bs-primary); color: var(--bs-primary); }
.dp-steps li.skipped { opacity: .45; text-decoration: line-through; }
.dp-body { padding: .5rem 1.25rem 1.25rem; }
.dp-body p { margin: .25rem 0 .5rem; color: var(--bs-secondary-color); font-size: .875rem; }
.spin { animation: dp-spin 1s linear infinite; }
@keyframes dp-spin { to { transform: rotate(360deg); } }
</style>
