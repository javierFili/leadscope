<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue';
import { Brain, Plus, MapPin, Archive } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import { http, apiCall } from '@/utils/http';
import { usePermissions } from '@/composables/usePermissions';
import { fmtDate } from '@/utils/format';
import { FACT_TYPE, FACT_SOURCE, SIZE_BAND } from '@/utils/labels';
import { t } from '@/i18n';

// Facts about the company: every value shows its evidence, source, date, confidence and type (fact / inference / unknown).
const { company, reload } = inject('lead');
const { can } = usePermissions();
const data = ref(null);
const history = ref(false);
async function load() { data.value = (await http.get(`/companies/${company.uuid}/facts`, { params: { history: history.value ? 1 : undefined } })).data.data; }
onMounted(load);

const groups = computed(() => {
    const out = {};
    for (const f of data.value?.facts ?? []) (out[f.key] ??= { label: f.label, facts: [] }).facts.push(f);
    return out;
});
function show(f) {
    const v = f.value ?? {};
    if (f.fact_type === 'unknown') return t('Not found');
    if (f.key === 'size_band') return t(SIZE_BAND[v.band] ?? v.band);
    if (f.key === 'sector') return v.name ?? v.code;
    if (f.key === 'locations_count') return String(v.count);
    if (f.key === 'technology') return [v.name, v.version].filter(Boolean).join(' ');
    if ('value' in v) return typeof v.value === 'boolean' ? (v.value ? t('Yes') : t('No')) : String(v.value);
    return Object.values(v).filter((x) => x !== null).join(' · ');
}

const adding = ref(false);
const form = reactive({ key: 'sector', text: '', subject: '', fact_type: 'fact', source_reference: '', note: '' });
async function save() {
    const value = form.fact_type === 'unknown' ? null : (form.key === 'size_band' ? { band: form.text } : form.key === 'locations_count' ? { count: Number(form.text) } : form.key === 'sector' ? { code: form.text } : { value: form.text });
    const ok = await apiCall((h) => h.post(`/companies/${company.uuid}/facts`, { key: form.key, value, subject: form.subject || null, fact_type: form.fact_type, source_reference: form.source_reference, note: form.note || null }), { success: t('Fact recorded') });
    if (ok) { adding.value = false; await load(); reload(); }
}
async function retire(f) { if (await apiCall((h) => h.post(`/companies/${company.uuid}/facts/${f.id}/retire`), { success: t('Fact retired') })) { await load(); reload(); } }
</script>

<template>
  <div class="profile-grid even">
    <div class="card">
      <div class="card-header">
        <div class="card-title"><Brain />{{ $t('Company intelligence') }}</div>
        <div class="d-flex gap-2 align-items-center">
          <label class="form-check mb-0 fs-xs"><input v-model="history" type="checkbox" class="form-check-input" @change="load">{{ $t('Show history') }}</label>
          <button v-if="can('leads.update')" class="btn btn-white btn-sm" @click="adding = true"><Plus />{{ $t('Add fact') }}</button>
        </div>
      </div>
      <div v-if="!data" class="skeleton skeleton-block m-3" />
      <div v-else-if="!data.facts.length" class="card-body fs-xs text-2">{{ $t('No facts yet. They appear after discovery, the technical analysis, or when a person adds them.') }}</div>
      <div v-else class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ $t('Data') }}</th><th>{{ $t('Value') }}</th><th>{{ $t('Type') }}</th><th>{{ $t('Confidence') }}</th><th>{{ $t('Source') }}</th><th>{{ $t('Date') }}</th><th /></tr></thead>
          <tbody>
            <template v-for="(g, key) in groups" :key="key">
              <tr v-for="f in g.facts" :key="f.id" :class="{ 'opacity-50': !f.is_current }">
                <td class="fs-xs fw-semibold">{{ $t(g.label) }}</td>
                <td :title="f.evidence ? JSON.stringify(f.evidence) : ''">{{ show(f) }}</td>
                <td><StatusBadge :map="FACT_TYPE" :value="f.fact_type" :dot="false" /></td>
                <td class="tabular">{{ Math.round(f.confidence * 100) }}%</td>
                <td class="fs-xs"><span>{{ $t(FACT_SOURCE[f.source_type] ?? f.source_type) }}</span>
                  <div v-if="f.source_reference" class="text-2 text-truncate" style="max-width: 220px"><a v-if="f.source_reference.startsWith('http')" class="link" :href="f.source_reference" target="_blank" rel="noopener noreferrer nofollow">{{ f.source_reference }}</a><template v-else>{{ f.source_reference }}</template></div></td>
                <td class="fs-xs text-nowrap">{{ fmtDate(f.observed_at) }}<div v-if="f.expires_at" class="text-2">{{ $t('until :date', { date: fmtDate(f.expires_at) }) }}</div></td>
                <td><button v-if="can('leads.update') && f.is_current" class="btn btn-ghost btn-sm" :title="$t('Retire')" @click="retire(f)"><Archive /></button></td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><div class="card-title"><MapPin />{{ $t('Locations') }}</div><span class="fs-xs text-2">{{ $t(':count in total', { count: company.locations_count ?? 1 }) }}</span></div>
      <ul class="list-unstyled mb-0 p-3 fs-xs">
        <li class="py-1"><strong>{{ $t('Main') }}</strong> · {{ company.formatted_address ?? company.city ?? '—' }}</li>
        <li v-for="l in company.locations ?? []" :key="l.id" class="py-1">{{ l.label }} · {{ l.formatted_address ?? l.city }}<span class="text-2"> · {{ l.source }}<template v-if="l.expires_at"> · {{ $t('until :date', { date: fmtDate(l.expires_at) }) }}</template></span></li>
      </ul>
      <div class="card-body pt-0 fs-xs text-2">
        <div>{{ $t('Fiscal id') }}: <strong v-if="company.tax_id">{{ company.tax_id_type }} {{ company.tax_id }}</strong><span v-else>{{ $t('not recorded') }}</span></div>
        <div v-if="company.group">{{ $t('Group') }}: <strong>{{ company.group.name }}</strong></div>
      </div>
    </div>
  </div>

  <Modal :open="adding" :title="$t('Add fact')" :subtitle="$t('Record only what you can back with a source (URL, document, conversation).')" @close="adding = false">
    <form id="fact-form" class="row g-3" @submit.prevent="save">
      <div class="col-md-6"><label class="form-label">{{ $t('Data') }}</label><select v-model="form.key" class="form-select"><option v-for="k in data?.keys ?? []" :key="k.code" :value="k.code">{{ $t(k.label) }}</option></select></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Type') }}</label><select v-model="form.fact_type" class="form-select"><option value="fact">{{ $t('Fact') }}</option><option value="unknown">{{ $t('Searched and not found') }}</option></select></div>
      <div v-if="form.fact_type === 'fact'" class="col-md-6"><label class="form-label">{{ $t('Value') }}</label>
        <select v-if="form.key === 'size_band'" v-model="form.text" class="form-select" required><option v-for="b in data?.size_bands ?? []" :key="b" :value="b">{{ $t(SIZE_BAND[b]) }}</option></select>
        <input v-else v-model="form.text" class="form-control" required maxlength="200"></div>
      <div v-if="data?.keys.find((k) => k.code === form.key)?.multi" class="col-md-6"><label class="form-label">{{ $t('Subject') }}</label><input v-model="form.subject" class="form-control" maxlength="120"></div>
      <div class="col-12"><label class="form-label">{{ $t('Source (URL or reference)') }}</label><input v-model="form.source_reference" class="form-control" required maxlength="500"></div>
      <div class="col-12"><label class="form-label">{{ $t('Note') }}</label><input v-model="form.note" class="form-control" maxlength="1000"></div>
    </form>
    <template #footer><button class="btn btn-white" @click="adding = false">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="fact-form">{{ $t('Save') }}</button></template>
  </Modal>
</template>
