<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Radar, Play, Info, TriangleAlert, MapPin, Crosshair } from 'lucide-vue-next';
import Modal from './Modal.vue';
import SearchSelect from './SearchSelect.vue';
import LocationPicker from './LocationPicker.vue'; // Leaflet itself is imported lazily inside
import { http, errorMessage } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { t } from '@/i18n';

const props = defineProps({ open: Boolean });
const emit = defineEmits(['close', 'started']);

// Approximate centre of each country, used when no city is chosen yet.
const COUNTRY_VIEW = {
    IT: [42.5, 12.5, 5], ES: [40.2, -3.7, 5], FR: [46.6, 2.4, 5], DE: [51.1, 10.4, 5], PT: [39.6, -8.0, 6],
    BO: [-16.6, -64.7, 5], AR: [-38.4, -63.6, 4], BR: [-14.2, -51.9, 4], CL: [-35.7, -71.5, 4], CO: [4.6, -74.3, 5], EC: [-1.8, -78.2, 6],
    MX: [23.6, -102.5, 5], PY: [-23.4, -58.4, 6], PE: [-9.2, -75.0, 5], UY: [-32.5, -55.8, 6], VE: [6.4, -66.6, 5],
    BZ: [17.2, -88.5, 7], CR: [9.7, -83.8, 7], SV: [13.8, -88.9, 8], GT: [15.8, -90.2, 7], HN: [15.2, -86.2, 7], NI: [12.9, -85.2, 7], PA: [8.5, -80.8, 7],
};

const options = ref(null);
const loadError = ref(null);
const saving = ref(false);
const errors = ref({});
const picker = ref(null);
const form = reactive({
    country: 'BO', city: '', area: '', business: 'restaurant', max_results: 40, language: 'es',
    latitude: null, longitude: null, radius_meters: 5000,
    filters: { website: 'any', exclude_closed: true },
    region: '',
});
const regions = ref([]);
async function loadRegions() {
    regions.value = (await http.get('/discovery/regions', { params: { country: form.country } }).catch(() => null))?.data?.data ?? [];
}

const hasCities = computed(() => (options.value?.countries_with_cities ?? []).includes(form.country));
const countryOptions = computed(() => Object.entries(options.value?.countries ?? {}).map(([value, label]) => ({ value, label, sublabel: value })));
const ALL_TYPES = 'all';
// B2B sectors of our own taxonomy (LeadScope 2.0) first, then Google business types.
const sectorOptions = computed(() => (options.value?.sectors ?? []).flatMap((s) => [
    { value: `sector:${s.code}`, label: s.name, sublabel: t('Sector') },
    ...s.children.map((c) => ({ value: `sector:${c.code}`, label: `${s.name} › ${c.name}`, sublabel: t('Subsector') })),
]));
const isSector = computed(() => String(form.business).startsWith('sector:'));
const businessOptions = computed(() => [
    ...sectorOptions.value,
    { value: ALL_TYPES, label: t('All types of business'), sublabel: t(':count types', { count: Object.keys(options.value?.categories ?? {}).length }) },
    ...Object.entries(options.value?.categories ?? {}).map(([value, label]) => ({ value, label })),
]);
const isCategory = computed(() => form.business === ALL_TYPES || form.business in (options.value?.categories ?? {}));
const maxRadius = computed(() => options.value?.max_radius_meters ?? 50000);
const radiusLabel = computed(() => (form.radius_meters >= 1000 ? `${(form.radius_meters / 1000).toLocaleString(undefined, { maximumFractionDigits: 1 })} km` : `${form.radius_meters} m`));
const cityLabel = ref('');

function defaultRadius(population) {
    const r = options.value?.default_radius_meters ?? { large: 8000, medium: 5000, small: 3000 };
    return population >= 500000 ? r.large : population >= 50000 ? r.medium : r.small;
}

async function searchCities(term) {
    const { data } = await http.get('/discovery/cities', { params: { country: form.country, q: term || undefined, region: form.region || undefined } });
    return data.data.map((c) => ({ value: c.name, label: c.name, sublabel: c.region ?? '', city: c }));
}

function selectCity(option) {
    if (!option) { form.city = ''; cityLabel.value = ''; form.latitude = null; form.longitude = null; return; }
    form.city = option.value;
    cityLabel.value = option.label;
    if (option.city) {
        form.latitude = option.city.latitude;
        form.longitude = option.city.longitude;
        form.radius_meters = defaultRadius(option.city.population);
    }
}

/** Applies the default city (Settings › Discovery) with its coordinates when the country has seeded cities. */
async function applyDefaultCity(name) {
    form.city = name ?? '';
    cityLabel.value = form.city;
    if (!name || !hasCities.value) return;
    try {
        const found = (await searchCities(name)).find((o) => o.value.toLowerCase() === name.toLowerCase());
        if (found) selectCity(found);
    } catch { /* city stays as plain text */ }
}

watch(() => props.open, async (open) => {
    if (!open || options.value) return;
    try {
        options.value = (await http.get('/discovery/options')).data.data;
        const d = options.value.defaults;
        Object.assign(form, { country: d.country, language: d.language, max_results: d.max_results, business: d.category || 'restaurant' });
        await applyDefaultCity(d.city);
        loadRegions();
    } catch (e) { loadError.value = errorMessage(e); }
});

function changeCountry(code) {
    form.country = code;
    form.city = '';
    cityLabel.value = '';
    form.latitude = null;
    form.longitude = null;
    form.language = options.value?.country_languages?.[code] ?? 'es'; // results in the language of the country
    form.region = '';
    loadRegions();
    const v = COUNTRY_VIEW[code];
    if (v) picker.value?.setView(v[0], v[1], v[2]);
}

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
    if (!form.business || String(form.business).trim().length < 2) e.business = [t('Choose or type the type of business.')];
    else if (form.business === ALL_TYPES && form.latitude === null) e.business = [t('Choose a point on the map to search all types of business.')];
    if (!(form.max_results >= 1 && form.max_results <= (options.value?.max_results_limit ?? 60))) e.max_results = [t('Between 1 and :max.', { max: options.value?.max_results_limit ?? 60 })];
    errors.value = e;
    return Object.keys(e).length === 0;
}

function payload() {
    const located = form.latitude !== null && form.longitude !== null;
    return {
        country: form.country, city: form.city.trim(), area: form.area.trim() || null,
        category: isCategory.value ? form.business : null,
        query: isCategory.value || isSector.value ? null : String(form.business).trim(),
        sector: isSector.value ? String(form.business).slice(7) : null,
        region: form.region || null,
        max_results: form.max_results, language: form.language,
        latitude: located ? Number(form.latitude) : null,
        longitude: located ? Number(form.longitude) : null,
        radius_meters: located ? form.radius_meters : null,
        filters: { ...form.filters },
    };
}

async function submit() {
    if (!clientValidate()) return;
    saving.value = true;
    try {
        const { data } = await http.post('/discovery-runs', payload());
        toast.success(t('Search started'), data.message);
        emit('started', data.data);
        emit('close');
        router.visit(`/discovery/${data.data.uuid}`);
    } catch (e) {
        const server = e.response?.data?.errors ?? {};
        // The business field maps to category/query on the server.
        if (server.query || server.category) server.business = server.query ?? server.category;
        if (server.latitude && form.business === ALL_TYPES) server.business = server.latitude;
        errors.value = server;
        toast.error(t('Search not started'), errorMessage(e));
    } finally {
        saving.value = false;
    }
}
defineExpose({ form, clientValidate, errors, payload, selectCity, changeCountry });
</script>

<template>
  <Modal :open="open" :title="$t('New lead search')" :subtitle="$t('Choose what and where to search. It runs in the background.')" size="lg" :icon="Radar" @close="emit('close')">
    <div v-if="loadError" class="callout danger"><TriangleAlert /><div>{{ loadError }}</div></div>
    <form v-else id="discovery-form" class="row g-3" novalidate @submit.prevent="submit">
      <div class="col-md-6">
        <label class="form-label" for="ds-business">{{ $t('Type of business') }} *</label>
        <SearchSelect id="ds-business" v-model="form.business" :options="businessOptions" :label="form.business" allow-custom custom-label="Search for “:text”" :invalid="!!err('business')" :placeholder="$t('E.g. restaurant, dentist, hardware store…')" />
        <div v-if="err('business')" class="invalid-feedback d-block">{{ err('business') }}</div>
        <div v-if="form.business === 'all'" class="form-text">{{ $t('Every business type in the list, inside the map circle. Uses up to 7 provider requests when the area is busy.') }}</div>
        <div v-else class="form-text">{{ $t('Pick from the list or type any business (e.g. “gelateria artigianale”).') }}</div>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="ds-country">{{ $t('Country') }}</label>
        <SearchSelect id="ds-country" :model-value="form.country" :options="countryOptions" @select="(o) => o && changeCountry(o.value)" />
      </div>
      <div class="col-md-6">
        <label class="form-label" for="ds-city">{{ $t('City') }} *</label>
        <SearchSelect v-if="hasCities" id="ds-city" :key="form.country" :model-value="form.city || null" :label="cityLabel" :remote="searchCities" :invalid="!!err('city')" :placeholder="$t('Choose a city')" @select="selectCity" />
        <input v-else id="ds-city" v-model="form.city" class="form-control" :class="{ 'is-invalid': err('city') }" :placeholder="$t('City name')">
        <div v-if="err('city')" class="invalid-feedback d-block">{{ err('city') }}</div>
      </div>
      <div v-if="regions.length" class="col-md-6">
        <label class="form-label" for="ds-region">{{ $t('Region / department') }} <span class="text-3">({{ $t('optional') }})</span></label>
        <select id="ds-region" v-model="form.region" class="form-select"><option value="">{{ $t('All regions') }}</option><option v-for="r in regions" :key="r" :value="r">{{ r }}</option></select>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="ds-area">{{ $t('Area / Neighborhood') }} <span class="text-3">({{ $t('optional') }})</span></label>
        <input id="ds-area" v-model="form.area" class="form-control" :placeholder="$t('E.g. city centre')">
      </div>

      <div class="col-12">
        <div class="d-flex justify-content-between align-items-end gap-3 flex-wrap mb-2">
          <div>
            <label class="form-label mb-0"><MapPin style="width:14px" /> {{ $t('Search area') }}</label>
            <div class="form-text mt-0">{{ $t('Click the map or drag the pin to move the centre. Only businesses inside the circle are kept.') }}</div>
          </div>
          <button v-if="form.latitude !== null" type="button" class="btn btn-white btn-sm" @click="picker?.fit()"><Crosshair />{{ $t('Centre map') }}</button>
        </div>
        <LocationPicker v-if="open && options" ref="picker" v-model:latitude="form.latitude" v-model:longitude="form.longitude" :radius="form.radius_meters" height="280px" />
        <div class="row g-2 align-items-center mt-1">
          <div class="col-sm-8">
            <label class="form-label mb-0" for="ds-radius">{{ $t('Radius') }}: <strong>{{ radiusLabel }}</strong></label>
            <input id="ds-radius" v-model.number="form.radius_meters" type="range" class="form-range" min="500" :max="maxRadius" step="500" :disabled="form.latitude === null">
          </div>
          <div class="col-sm-4 fs-2xs text-2 text-sm-end">
            <template v-if="form.latitude !== null">{{ form.latitude.toFixed(5) }}, {{ form.longitude.toFixed(5) }}</template>
            <template v-else>{{ $t('No point chosen: the whole city is searched.') }}</template>
          </div>
        </div>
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
      <div class="col-md-6 d-flex flex-column justify-content-end gap-1">
        <select v-model="form.filters.website" class="form-select form-select-sm" :aria-label="$t('Website')">
          <option value="any">{{ $t('With or without website') }}</option><option value="with">{{ $t('Only businesses with a website') }}</option><option value="without">{{ $t('Only businesses without a website') }}</option>
        </select>
        <label class="form-check mb-0"><input v-model="form.filters.exclude_closed" class="form-check-input" type="checkbox"> <span class="form-check-label">{{ $t('Exclude permanently closed') }}</span></label>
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
