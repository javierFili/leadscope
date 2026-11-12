<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Radar, Play, Info, TriangleAlert } from 'lucide-vue-next';
import Modal from './Modal.vue';
import { http, errorMessage } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { t } from '@/i18n';

const props = defineProps({ open: Boolean });
const emit = defineEmits(['close', 'started']);

const options = ref(null);
const loadError = ref(null);
const saving = ref(false);
const errors = ref({});
const form = reactive({ country: 'IT', city: '', area: '', category: '', query: '', mode: 'text', radius_meters: 2000, latitude: '', longitude: '', max_results: 40, language: 'it', filters: { min_rating: '', only_with_website: false, exclude_closed: true } });

watch(() => props.open, async (open) => {
    if (!open || options.value) return;
    try {
        options.value = (await http.get('/discovery/options')).data.data;
        Object.assign(form, options.value.defaults);
    } catch (e) { loadError.value = errorMessage(e); }
});

const provider = computed(() => options.value?.providers.find((p) => p.name === options.value.active_provider));
const usageWarning = computed(() => {
    const u = options.value?.usage;
    if (!u || !u.monthly_limit) return null;
    const pct = Math.round(u.month_requests / u.monthly_limit * 100);
    return pct >= 80 ? t(':used of :limit monthly requests used (:pct%).', { used: u.month_requests, limit: u.monthly_limit, pct }) : null;
});
const err = (k) => errors.value[k]?.[0];

function clientValidate() {
    const e = {};
    if (!form.city || form.city.trim().length < 2) e.city = [t('City is required.')];
    if (!form.query && !form.category) e.query = [t('Provide a search query or choose a business category.')];
    if (!(form.max_results >= 1 && form.max_results <= (options.value?.max_results_limit ?? 60))) e.max_results = [t('Between 1 and :max.', { max: options.value?.max_results_limit ?? 60 })];
    if (form.mode === 'nearby' && (form.latitude === '' || form.longitude === '')) e.latitude = [t('Latitude and longitude are required for nearby search.')];
    errors.value = e;
    return Object.keys(e).length === 0;
}

async function submit() {
    if (!clientValidate()) return;
    saving.value = true;
    const payload = {
        ...form,
        latitude: form.latitude === '' ? null : Number(form.latitude),
        longitude: form.longitude === '' ? null : Number(form.longitude),
        radius_meters: form.latitude === '' ? null : form.radius_meters,
        filters: { ...form.filters, min_rating: form.filters.min_rating === '' ? null : Number(form.filters.min_rating) },
    };
    try {
        const { data } = await http.post('/discovery-runs', payload);
        toast.success(t('Search started'), data.message);
        emit('started', data.data);
        emit('close');
        router.visit(`/discovery/${data.data.uuid}`);
    } catch (e) {
        errors.value = e.response?.data?.errors ?? {};
        toast.error(t('Search not started'), errorMessage(e));
    } finally {
        saving.value = false;
    }
}
defineExpose({ form, clientValidate, errors });
</script>

<template>
  <Modal :open="open" :title="$t('New lead search')" :subtitle="$t('Configure a discovery run. It is executed in the background by the queue worker.')" size="lg" :icon="Radar" @close="emit('close')">
    <div v-if="loadError" class="callout danger"><TriangleAlert /><div>{{ loadError }}</div></div>
    <form v-else id="discovery-form" class="row g-3" novalidate @submit.prevent="submit">
      <div class="col-md-4">
        <label class="form-label" for="ds-country">{{ $t('Country') }}</label>
        <select id="ds-country" v-model="form.country" class="form-select"><option v-for="(label, code) in options?.countries" :key="code" :value="code">{{ label }}</option></select>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="ds-city">{{ $t('City') }} *</label>
        <input id="ds-city" v-model="form.city" class="form-control" :class="{ 'is-invalid': err('city') }" placeholder="Roma">
        <div class="invalid-feedback">{{ err('city') }}</div>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="ds-area">{{ $t('Area / Neighborhood') }}</label>
        <input id="ds-area" v-model="form.area" class="form-control" placeholder="Prenestina">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="ds-cat">{{ $t('Business category') }}</label>
        <select id="ds-cat" v-model="form.category" class="form-select"><option value="">— {{ $t('Any') }} —</option><option v-for="(label, key) in options?.categories" :key="key" :value="key">{{ label }}</option></select>
      </div>
      <div class="col-md-8">
        <label class="form-label" for="ds-query">{{ $t('Search query') }}</label>
        <input id="ds-query" v-model="form.query" class="form-control" :class="{ 'is-invalid': err('query') }" placeholder="Ristorante">
        <div class="invalid-feedback">{{ err('query') }}</div>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="ds-max">{{ $t('Maximum results') }}</label>
        <input id="ds-max" v-model.number="form.max_results" type="number" min="1" :max="options?.max_results_limit" class="form-control" :class="{ 'is-invalid': err('max_results') }">
        <div class="invalid-feedback">{{ err('max_results') }}</div>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="ds-lang">{{ $t('Language') }}</label>
        <select id="ds-lang" v-model="form.language" class="form-select"><option v-for="(label, code) in options?.languages" :key="code" :value="code">{{ label }}</option></select>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="ds-mode">{{ $t('Search type') }}</label>
        <select id="ds-mode" v-model="form.mode" class="form-select"><option value="text">{{ $t('Text search') }}</option><option value="nearby">{{ $t('Nearby (coordinates)') }}</option></select>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="ds-rating">{{ $t('Min. rating') }}</label>
        <input id="ds-rating" v-model="form.filters.min_rating" type="number" step="0.5" min="0" max="5" class="form-control" :placeholder="$t('Any')">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="ds-lat">{{ $t('Latitude') }} <span class="text-3">{{ $t('(optional bias)') }}</span></label>
        <input id="ds-lat" v-model="form.latitude" class="form-control" :class="{ 'is-invalid': err('latitude') }" inputmode="decimal" placeholder="41.8919">
        <div class="invalid-feedback">{{ err('latitude') }}</div>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="ds-lng">{{ $t('Longitude') }}</label>
        <input id="ds-lng" v-model="form.longitude" class="form-control" :class="{ 'is-invalid': err('longitude') }" inputmode="decimal" placeholder="12.5300">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="ds-radius">{{ $t('Radius (m)') }}</label>
        <input id="ds-radius" v-model.number="form.radius_meters" type="number" min="100" :max="options?.max_radius_meters" class="form-control" :disabled="form.latitude === ''">
      </div>
      <div class="col-12 d-flex gap-4 flex-wrap">
        <label class="form-check"><input v-model="form.filters.only_with_website" class="form-check-input" type="checkbox"> <span class="form-check-label">{{ $t('Only businesses with a website') }}</span></label>
        <label class="form-check"><input v-model="form.filters.exclude_closed" class="form-check-input" type="checkbox"> <span class="form-check-label">{{ $t('Exclude permanently closed') }}</span></label>
      </div>
      <div class="col-12">
        <div class="callout info"><Info /><div>
          {{ $t('Provider:') }} <strong>{{ provider?.capabilities.label ?? options?.active_provider }}</strong>
          <template v-if="provider"> · {{ $t('max :count results per search', { count: provider.capabilities.max_results }) }} · {{ $t('data kept :days days (place IDs indefinitely)', { days: provider.policy.retention_days }) }} · {{ provider.policy.attribution }}</template>.
          {{ $t('Emails are not provided by this source.') }}
          <span v-if="provider && !provider.available" class="text-danger d-block mt-1">{{ $t('The provider API key is not configured: the search will be rejected.') }}</span>
          <span v-if="usageWarning" class="text-warning d-block mt-1">{{ usageWarning }}</span>
        </div></div>
      </div>
    </form>
    <template #footer>
      <button class="btn btn-white" type="button" @click="emit('close')">{{ $t('Cancel') }}</button>
      <button class="btn btn-primary" type="submit" form="discovery-form" :disabled="saving || !options"><span v-if="saving" class="spinner-border spinner-border-sm" /><Play v-else />{{ $t('Start search') }}</button>
    </template>
  </Modal>
</template>
