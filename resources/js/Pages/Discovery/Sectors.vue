<script setup>
import { onMounted, reactive, ref } from 'vue';
import { Factory, Plus, Pencil } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import Modal from '@/Components/Modal.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { http, apiCall } from '@/utils/http';
import { t } from '@/i18n';

// Own B2B sector taxonomy: used by discovery searches (search terms, Google types) and by the Lead Score (ICP fit).
defineProps({ googleTypes: Array });
useBreadcrumbs(() => [{ label: t('Leads') }, { label: t('Sectors') }]);
const { can } = usePermissions();
const sectors = ref(null);
async function load() { sectors.value = (await http.get('/sectors', { params: { include_inactive: 1 } })).data.data; }
onMounted(load);

const editing = ref(null);
const form = reactive({});
const LANGS = ['es', 'pt', 'en'];
function open(sector = null, parent = null) {
    editing.value = sector ?? { isNew: true, parent };
    Object.assign(form, {
        code: sector?.code ?? (parent ? `${parent.code}.` : ''), name_es: sector?.name_es ?? '', name_en: sector?.name_en ?? '',
        icp_fit: sector?.icp_fit ?? parent?.icp_fit ?? 50, active: sector?.active ?? true, google_types: (sector?.google_types ?? []).join(', '),
        terms: Object.fromEntries(LANGS.map((l) => [l, (sector?.search_terms?.[l] ?? []).join(', ')])),
    });
}
const list = (s) => s.split(',').map((x) => x.trim()).filter(Boolean);
async function save() {
    const payload = {
        name_es: form.name_es, name_en: form.name_en, icp_fit: Number(form.icp_fit), active: form.active, google_types: list(form.google_types),
        search_terms: Object.fromEntries(LANGS.map((l) => [l, list(form.terms[l])]).filter(([, v]) => v.length)),
    };
    const isNew = editing.value.isNew;
    if (isNew) Object.assign(payload, { code: form.code, parent_code: editing.value.parent?.code ?? null });
    const ok = await apiCall((h) => (isNew ? h.post('/sectors', payload) : h.patch(`/sectors/${editing.value.code}`, payload)), { success: t('Sector saved') });
    if (ok) { editing.value = null; load(); }
}
</script>

<template>
  <PageHeader :title="$t('Sectors')" :subtitle="$t('B2B taxonomy used to search companies and to compute the ICP fit of the Lead Score.')">
    <template #actions><button v-if="can('settings.manage')" class="btn btn-primary" @click="open()"><Plus />{{ $t('New sector') }}</button></template>
  </PageHeader>
  <div class="card">
    <div v-if="!sectors" class="skeleton skeleton-block m-3" />
    <EmptyState v-else-if="!sectors.length" :icon="Factory" :title="$t('No sectors')" :text="$t('Run the SectorSeeder to load the initial taxonomy.')" />
    <div v-else class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>{{ $t('Sector') }}</th><th>{{ $t('ICP fit') }}</th><th>{{ $t('Google types') }}</th><th>{{ $t('Search terms (es)') }}</th><th /></tr></thead>
        <tbody>
          <template v-for="s in sectors" :key="s.code">
            <tr :class="{ 'opacity-50': !s.active }">
              <td><strong>{{ s.name }}</strong><div class="cell-sub">{{ s.code }}</div></td>
              <td>{{ s.icp_fit }}</td>
              <td class="fs-xs text-2">{{ s.google_types.join(', ') || '—' }}</td>
              <td class="fs-xs text-2">{{ (s.search_terms.es ?? []).join(', ') }}</td>
              <td class="text-nowrap"><template v-if="can('settings.manage')"><button class="btn btn-ghost btn-sm" :title="$t('Edit')" @click="open(s)"><Pencil /></button><button class="btn btn-ghost btn-sm" :title="$t('Add subsector')" @click="open(null, s)"><Plus /></button></template></td>
            </tr>
            <tr v-for="c in s.children" :key="c.code" :class="{ 'opacity-50': !c.active }">
              <td class="ps-4">{{ c.name }}<div class="cell-sub">{{ c.code }}</div></td>
              <td>{{ c.icp_fit }}</td>
              <td class="fs-xs text-2">{{ c.google_types.join(', ') || '—' }}</td>
              <td class="fs-xs text-2">{{ (c.search_terms.es ?? []).join(', ') }}</td>
              <td><button v-if="can('settings.manage')" class="btn btn-ghost btn-sm" :title="$t('Edit')" @click="open(c)"><Pencil /></button></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>

  <Modal :open="!!editing" :title="editing?.isNew ? $t('New sector') : $t('Edit sector')" size="lg" @close="editing = null">
    <form id="sector-form" class="row g-3" @submit.prevent="save">
      <div v-if="editing?.isNew" class="col-md-6"><label class="form-label">{{ $t('Code') }}</label><input v-model="form.code" class="form-control" required maxlength="60" pattern="[a-z0-9_]+(\.[a-z0-9_]+)?"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('ICP fit (0–100)') }}</label><input v-model="form.icp_fit" type="number" min="0" max="100" class="form-control" required></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Name (Spanish)') }}</label><input v-model="form.name_es" class="form-control" required maxlength="120"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Name (English)') }}</label><input v-model="form.name_en" class="form-control" required maxlength="120"></div>
      <div class="col-12"><label class="form-label">{{ $t('Google types (comma separated)') }}</label><input v-model="form.google_types" class="form-control" list="google-types"><datalist id="google-types"><option v-for="g in googleTypes" :key="g" :value="g" /></datalist></div>
      <div v-for="l in LANGS" :key="l" class="col-md-4"><label class="form-label">{{ $t('Search terms') }} ({{ l }})</label><input v-model="form.terms[l]" class="form-control"></div>
      <div class="col-12"><label class="form-check"><input v-model="form.active" type="checkbox" class="form-check-input">{{ $t('Active') }}</label></div>
    </form>
    <template #footer><button class="btn btn-white" @click="editing = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="sector-form">{{ $t('Save') }}</button></template>
  </Modal>
</template>
