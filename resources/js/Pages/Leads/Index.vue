<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    Plus, RefreshCw, Download, Search, SlidersHorizontal, X, Globe, Mail, Phone, Eye, Ellipsis, ScanSearch, FileText,
    Star, History, ArrowUp, ArrowDown, ArrowUpDown, Building2, ServerCrash, Building, MapPin, Utensils, Target, Contact, Database, Tag,
    Factory, Cpu, Lightbulb, Briefcase,
} from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ScorePill from '@/Components/ScorePill.vue';
import CompanyLogo from '@/Components/CompanyLogo.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import Pagination from '@/Components/Pagination.vue';
import DiscoverySearchModal from '@/Components/DiscoverySearchModal.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { useLeadActions } from '@/composables/useLeadActions';
import { http, apiCall, errorMessage } from '@/utils/http';
import { fmtRelative, fmtDate } from '@/utils/format';
import { COMMERCIAL_STATUS, LEAD_CATEGORY, SIZE_BAND } from '@/utils/labels';
import { confirm } from '@/composables/useConfirm';
import { t } from '@/i18n';

const props = defineProps({
    preset: String,
    initialFilters: Object,
    filterOptions: Object,
    presetCounts: Object,
    statuses: Array,
    categories: Object,
});

const PRESETS = { all: 'All leads', new: 'New discoveries', pending: 'Pending analysis', analyzed: 'Analyzed', emailed: 'Email sent', favorites: 'Favorites' };
useBreadcrumbs(() => [{ label: t('Leads'), href: '/leads' }, { label: t(PRESETS[props.preset]) }]);

const { can } = usePermissions();
const actions = useLeadActions();

const FILTERS = computed(() => [
    { key: 'country', label: 'Country', icon: Globe, options: props.filterOptions.countries.map((v) => [v, v]) },
    { key: 'city', label: 'City', icon: Building, options: props.filterOptions.cities.map((v) => [v, v]) },
    { key: 'area', label: 'Area', icon: MapPin, options: props.filterOptions.areas.map((v) => [v, v]) },
    { key: 'business_category', label: 'Business Category', icon: Utensils, options: props.filterOptions.categories.map((v) => [v, props.categories[v] ?? v]) },
    { key: 'commercial_status', label: 'Commercial Status', icon: Tag, translate: true, options: props.statuses.map((s) => [s.value, s.label]) },
    { key: 'lead_category', label: 'Lead category', icon: Target, translate: true, options: Object.entries(LEAD_CATEGORY).map(([k, v]) => [k, v.label]) },
    { key: 'sector', label: 'Sector', icon: Factory, options: (props.filterOptions.sectors ?? []).map((s) => [s.code, s.name]) },
    { key: 'size_band', label: 'Company size', icon: Building, translate: true, options: Object.entries(SIZE_BAND) },
    { key: 'min_locations', label: 'Locations', icon: MapPin, translate: true, options: [['2', '2 or more'], ['3', '3 or more'], ['10', '10 or more']] },
    { key: 'technology', label: 'Technology', icon: Cpu, options: (props.filterOptions.technologies ?? []).map((v) => [v, v]) },
    { key: 'signal', label: 'Detected need', icon: Lightbulb, options: (props.filterOptions.signals ?? []).map((s) => [s.code, s.name]) },
    { key: 'service', label: 'Service we can offer', icon: Briefcase, options: (props.filterOptions.services ?? []).map((s) => [s.code, s.name]) },
    { key: 'email_type', label: 'Email type', icon: Mail, translate: true, options: [['verified', 'Verified email'], ['published', 'Published by the company'], ['provider', 'From a provider']] },
    { key: 'contact', label: 'Contact Availability', icon: Contact, translate: true, options: [['email', 'Has email'], ['phone', 'Has phone'], ['none', 'No contact data']] },
    { key: 'source', label: 'Data Source', icon: Database, options: props.filterOptions.sources.map((v) => [v, v]) },
]);

// An empty PHP array arrives as [] (not {}): normalize before reading keys.
const initial = Array.isArray(props.initialFilters) ? {} : { ...props.initialFilters };
const state = reactive({
    search: initial.search ?? '',
    filters: Object.fromEntries(['country', 'city', 'area', 'business_category', 'commercial_status', 'opportunity', 'contact', 'source', 'has_website',
        'lead_category', 'sector', 'size_band', 'min_locations', 'technology', 'signal', 'service', 'email_type']
        .map((k) => [k, initial[k] ?? ''])),
    sort: typeof initial.sort === 'string' ? initial.sort : (props.preset === 'emailed' ? 'last_email_sent_at' : 'created_at'),
    direction: initial.direction === 'asc' ? 'asc' : 'desc',
    page: 1,
    perPage: 25,
});
const showFilters = ref(Object.values(state.filters).some(Boolean));
const rows = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref(null);
const selected = ref(new Set());
const searchOpen = ref(false);

const activeFilters = computed(() => FILTERS.value.filter((f) => state.filters[f.key]).map((f) => ({
    key: f.key, label: f.label, value: (f.options.find(([v]) => v === state.filters[f.key]) ?? [null, state.filters[f.key]])[1], translate: f.translate,
})));

function params() {
    return {
        preset: props.preset,
        search: state.search || undefined,
        ...Object.fromEntries(Object.entries(state.filters).filter(([, v]) => v)),
        sort: state.sort, direction: state.direction, page: state.page, per_page: state.perPage,
    };
}

let requestId = 0;
async function load() {
    const id = ++requestId;
    loading.value = true;
    error.value = null;
    try {
        const { data } = await http.get('/companies', { params: params() });
        if (id !== requestId) return;
        rows.value = data.data;
        meta.value = data.meta;
        selected.value = new Set();
        const qs = new URLSearchParams(Object.entries(params()).filter(([k, v]) => v !== undefined && !['preset', 'page', 'per_page'].includes(k)));
        window.history.replaceState(window.history.state, '', `${window.location.pathname}?${qs}`);
    } catch (e) {
        if (id === requestId) error.value = errorMessage(e);
    } finally {
        if (id === requestId) loading.value = false;
    }
}

let debounce;
watch(() => state.search, () => { clearTimeout(debounce); debounce = setTimeout(() => { state.page = 1; load(); }, 300); });
watch(() => ({ ...state.filters }), () => { state.page = 1; load(); }, { deep: true });
onMounted(load);

function sortBy(key) {
    if (state.sort === key) state.direction = state.direction === 'asc' ? 'desc' : 'asc';
    else { state.sort = key; state.direction = key === 'name' || key === 'area' ? 'asc' : 'desc'; }
    load();
}
function sortIcon(key) { return state.sort !== key ? ArrowUpDown : state.direction === 'asc' ? ArrowUp : ArrowDown; }
function goPage(p) { state.page = p; load(); }
function clearFilters() { Object.keys(state.filters).forEach((k) => { state.filters[k] = ''; }); }

const allSelected = computed(() => rows.value.length > 0 && rows.value.every((r) => selected.value.has(r.uuid)));
function toggleAll(e) { selected.value = e.target.checked ? new Set(rows.value.map((r) => r.uuid)) : new Set(); }
function toggleRow(uuid) { const s = new Set(selected.value); s.has(uuid) ? s.delete(uuid) : s.add(uuid); selected.value = s; }

const bulkStatus = ref('');
async function bulk(action) {
    const ids = [...selected.value];
    if (action === 'archive' && !(await confirm({ title: t('Archive :count companies?', { count: ids.length }), text: t('Archived companies are hidden from lists.'), confirmLabel: t('Archive'), tone: 'danger' }))) return;
    if (action === 'status' && !bulkStatus.value) return;
    const ok = await apiCall((h) => h.post('/companies/bulk', { action, ids, status: bulkStatus.value || undefined }), { success: (d) => d.message });
    if (ok) { bulkStatus.value = ''; load(); }
}

const exportUrl = computed(() => `/leads/export?${new URLSearchParams(Object.entries(params()).filter(([k, v]) => v !== undefined && !['page', 'per_page'].includes(k)))}`);

async function runAnalysis(c) { if (await actions.analyze(c)) load(); }
</script>

<template>
  <PageHeader :title="$t('Business Leads')" :subtitle="$t('Discover, analyze and manage potential business opportunities.')">
    <template #actions>
      <button class="btn btn-white" :disabled="loading" @click="load"><RefreshCw :class="{ spin: loading }" />{{ $t('Refresh') }}</button>
      <a class="btn btn-white" :href="exportUrl"><Download />{{ $t('Export CSV') }}</a>
      <Link v-if="can('leads.create')" class="btn btn-white" href="/leads/create"><Plus />{{ $t('Add company') }}</Link>
      <button v-if="can('discovery.run')" class="btn btn-primary" @click="searchOpen = true"><Search />{{ $t('New Search') }}</button>
    </template>
  </PageHeader>

  <div class="card">
    <div class="ls-tabs px-3">
      <Link v-for="(label, key) in PRESETS" :key="key" class="ls-tab" :class="{ active: key === preset }" :href="key === 'all' ? '/leads' : `/leads/${key}`">
        {{ $t(label) }}<span class="count">{{ presetCounts[key] }}</span>
      </Link>
    </div>

    <div class="leads-toolbar">
      <div class="input-icon leads-search"><Search /><input v-model="state.search" class="form-control" type="search" :placeholder="$t('Search company, website, address or phone…')" :aria-label="$t('Search leads')"></div>
      <button class="btn btn-white" :class="{ active: showFilters }" :aria-expanded="showFilters" @click="showFilters = !showFilters">
        <SlidersHorizontal />{{ $t('Filters') }}<span v-if="activeFilters.length" class="filter-count">{{ activeFilters.length }}</span>
      </button>
      <select v-model="state.filters.has_website" class="form-select w-auto" :aria-label="$t('Website filter')">
        <option value="">{{ $t('Any website') }}</option><option value="1">{{ $t('With website') }}</option><option value="0">{{ $t('Without website') }}</option>
      </select>
      <span class="ms-auto fs-xs text-2">{{ meta ? $t(':count companies', { count: meta.total }) : '' }}</span>
    </div>

    <div v-if="showFilters" class="filters-panel">
      <div class="filters-grid">
        <div v-for="f in FILTERS" :key="f.key">
          <label class="form-label" :for="`f-${f.key}`"><component :is="f.icon" />{{ $t(f.label) }}</label>
          <select :id="`f-${f.key}`" v-model="state.filters[f.key]" class="form-select form-select-sm">
            <option value="">{{ $t('Any') }}</option>
            <option v-for="[value, label] in f.options" :key="value" :value="value">{{ f.translate ? $t(label) : label }}</option>
          </select>
        </div>
      </div>
      <div class="d-flex justify-content-end mt-2"><button class="btn btn-ghost btn-sm" @click="clearFilters"><X />{{ $t('Clear all filters') }}</button></div>
    </div>

    <div v-if="activeFilters.length" class="d-flex flex-wrap gap-2 px-3 pb-3 align-items-center">
      <span v-for="f in activeFilters" :key="f.key" class="chip">{{ $t(f.label) }}: <strong>{{ f.translate ? $t(f.value) : f.value }}</strong><button :aria-label="$t('Remove :filter', { filter: $t(f.label) })" @click="state.filters[f.key] = ''"><X /></button></span>
    </div>

    <div v-if="selected.size" class="bulk-bar">
      <span>{{ $t(':count selected', { count: selected.size }) }}</span>
      <div class="d-flex gap-2 flex-wrap align-items-center">
        <template v-if="can('leads.update')">
          <select v-model="bulkStatus" class="form-select form-select-sm w-auto" :aria-label="$t('New status')">
            <option value="">{{ $t('Change status…') }}</option>
            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ $t(s.label) }}</option>
          </select>
          <button class="btn btn-white btn-sm" :disabled="!bulkStatus" @click="bulk('status')">{{ $t('Apply') }}</button>
        </template>
        <button v-if="can('leads.favorite')" class="btn btn-white btn-sm" @click="bulk('favorite')"><Star />{{ $t('Favorite') }}</button>
        <button v-if="can('leads.delete')" class="btn btn-white btn-sm text-danger" @click="bulk('archive')">{{ $t('Archive') }}</button>
        <button class="btn btn-ghost btn-sm" @click="selected = new Set()">{{ $t('Clear') }}</button>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle leads-table">
        <thead>
          <tr>
            <th style="width:40px"><input class="form-check-input" type="checkbox" :checked="allSelected" :aria-label="$t('Select all')" @change="toggleAll"></th>
            <th><span class="th-sort" :class="{ 'is-sorted': state.sort === 'name' }" @click="sortBy('name')">{{ $t('Company') }}<component :is="sortIcon('name')" /></span></th>
            <th><span class="th-sort" :class="{ 'is-sorted': state.sort === 'area' }" @click="sortBy('area')">{{ $t('Location') }}<component :is="sortIcon('area')" /></span></th>
            <th class="d-none d-xxl-table-cell">{{ $t('Website') }}</th>
            <th>{{ $t('Contact') }}</th>
            <th><span class="th-sort" :class="{ 'is-sorted': state.sort === 'website_score' }" @click="sortBy('website_score')">{{ $t('Website Score') }}<component :is="sortIcon('website_score')" /></span></th>
            <th><span class="th-sort" :class="{ 'is-sorted': state.sort === 'lead_score' }" @click="sortBy('lead_score')">{{ $t('Lead Score') }}<component :is="sortIcon('lead_score')" /></span></th>
            <th><span class="th-sort" :class="{ 'is-sorted': state.sort === 'commercial_status' }" @click="sortBy('commercial_status')">{{ $t('Status') }}<component :is="sortIcon('commercial_status')" /></span></th>
            <th v-if="preset === 'emailed'" class="d-none d-xl-table-cell"><span class="th-sort" :class="{ 'is-sorted': state.sort === 'last_email_sent_at' }" @click="sortBy('last_email_sent_at')">{{ $t('Last email sent') }}<component :is="sortIcon('last_email_sent_at')" /></span></th>
            <th v-else class="d-none d-xl-table-cell"><span class="th-sort" :class="{ 'is-sorted': state.sort === 'last_analyzed_at' }" @click="sortBy('last_analyzed_at')">{{ $t('Last Analysis') }}<component :is="sortIcon('last_analyzed_at')" /></span></th>
            <th />
          </tr>
        </thead>
        <tbody>
          <SkeletonRows v-if="loading && !rows.length" :rows="8" :cols="10" />
          <tr v-else-if="error"><td colspan="10"><EmptyState :icon="ServerCrash" :title="$t('Could not load companies')" :text="error" error><button class="btn btn-white" @click="load"><RefreshCw />{{ $t('Retry') }}</button></EmptyState></td></tr>
          <tr v-else-if="!rows.length">
            <td colspan="10">
              <EmptyState :icon="Building2" :title="$t('No companies found')" :text="activeFilters.length || state.search ? $t('Try removing some filters or changing the search.') : $t('Start a discovery search or add a company manually.')">
                <button v-if="activeFilters.length" class="btn btn-white" @click="clearFilters">{{ $t('Clear filters') }}</button>
                <button v-else-if="can('discovery.run')" class="btn btn-primary" @click="searchOpen = true"><Search />{{ $t('New Search') }}</button>
              </EmptyState>
            </td>
          </tr>
          <tr v-for="c in rows" v-else :key="c.uuid" :class="{ 'is-selected': selected.has(c.uuid) }" :style="{ opacity: loading ? .6 : 1 }">
            <td><input class="form-check-input" type="checkbox" :checked="selected.has(c.uuid)" :aria-label="$t('Select :name', { name: c.name })" @change="toggleRow(c.uuid)"></td>
            <td style="min-width:220px">
              <div class="d-flex align-items-center gap-2">
                <CompanyLogo :name="c.name" />
                <div class="min-w-0">
                  <Link class="cell-strong text-decoration-none text-body" :href="`/leads/${c.uuid}`">{{ c.name }}</Link>
                  <span v-if="c.is_favorite" class="fav-star" :title="$t('Favorite')"><Star /></span>
                  <div class="cell-sub">{{ categories[c.business_category] ?? c.business_category ?? '—' }}</div>
                </div>
              </div>
            </td>
            <td><div class="text-nowrap">{{ c.area || c.city || '—' }}</div><div class="cell-sub text-truncate" style="max-width:180px" :title="c.formatted_address">{{ c.formatted_address }}</div></td>
            <td class="d-none d-xxl-table-cell">
              <span v-if="c.website" class="web-cell" :title="c.website"><Globe /><span>{{ c.website_domain }}</span></span>
              <span v-else class="text-3 fs-xs">{{ $t('No website') }}</span>
            </td>
            <td>
              <span class="contact-dots">
                <span class="contact-dot" :class="{ on: c.email }" :title="c.email || $t('No email recorded')"><Mail /></span>
                <span class="contact-dot" :class="{ on: c.phone }" :title="c.phone || $t('No phone')"><Phone /></span>
                <span class="contact-dot" :class="{ on: c.website }" :title="c.website || $t('No website')"><Globe /></span>
              </span>
            </td>
            <td><ScorePill :value="c.website_score" /></td>
            <td>
              <span class="d-inline-flex align-items-center gap-2 text-nowrap">
                <strong v-if="c.lead_score !== null" class="tabular">{{ c.lead_score }}</strong>
                <StatusBadge v-if="c.lead_category" :map="LEAD_CATEGORY" :value="c.lead_category" :dot="false" />
                <span v-else class="text-3">—</span>
              </span>
            </td>
            <td><StatusBadge :map="COMMERCIAL_STATUS" :value="c.commercial_status" /></td>
            <td v-if="preset === 'emailed'" class="d-none d-xl-table-cell text-nowrap"><span v-if="c.last_email_sent_at" :title="fmtDate(c.last_email_sent_at, true)">{{ fmtRelative(c.last_email_sent_at) }}</span><span v-else class="text-3">—</span></td>
            <td v-else class="d-none d-xl-table-cell text-nowrap"><span v-if="c.last_analyzed_at" :title="fmtDate(c.last_analyzed_at, true)">{{ fmtRelative(c.last_analyzed_at) }}</span><span v-else class="text-3">{{ $t('Never') }}</span></td>
            <td class="text-end">
              <div class="d-inline-flex gap-1 align-items-center">
                <Link class="btn btn-white btn-sm" :href="`/leads/${c.uuid}`"><Eye /><span class="d-none d-lg-inline">{{ $t('View') }}</span></Link>
                <div class="dropdown">
                  <button class="icon-btn sm" data-bs-toggle="dropdown" :aria-label="$t('More actions')"><Ellipsis /></button>
                  <div class="dropdown-menu dropdown-menu-end">
                    <button v-if="can('analysis.run')" class="dropdown-item" :disabled="!c.website" @click="runAnalysis(c)"><ScanSearch />{{ $t('Analyze website') }}</button>
                    <button v-if="can('reports.generate')" class="dropdown-item" :disabled="!c.last_analyzed_at" @click="actions.generateReport(c)"><FileText />{{ $t('Generate report') }}</button>
                    <button v-if="can('emails.create')" class="dropdown-item" @click="actions.prepareEmail(c)"><Mail />{{ $t('Prepare email') }}</button>
                    <div class="dropdown-divider" />
                    <button v-if="can('leads.favorite')" class="dropdown-item" @click="actions.toggleFavorite(c)"><Star />{{ c.is_favorite ? $t('Remove from favorites') : $t('Add to favorites') }}</button>
                    <Link class="dropdown-item" :href="`/leads/${c.uuid}?tab=sources`"><History />{{ $t('Sources & history') }}</Link>
                  </div>
                </div>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="goPage" />
  </div>

  <DiscoverySearchModal :open="searchOpen" @close="searchOpen = false" />
</template>
