<script setup>
import { onMounted, reactive, ref } from 'vue';
import { BookOpen, Save, Plus, Briefcase, Lightbulb } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import Modal from '@/Components/Modal.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { http, apiCall } from '@/utils/http';
import { PRIORITY } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ categories: Object, facts: Array });
useBreadcrumbs(() => [{ label: t('Analysis') }, { label: t('Services & Signals') }]);
const { can } = usePermissions();
const catalog = reactive({ services: [], signals: [] });
const editing = ref(null); // { kind, item, rule }
const creating = ref(false);
const draft = reactive({ code: '', name: '', category: 'custom', commercial_value: 30, description: '' });

async function load() { Object.assign(catalog, (await http.get('/opportunity-catalog')).data.data); }
onMounted(load);

async function toggleService(s) {
    const r = await apiCall((h) => h.patch(`/opportunity-catalog/services/${s.code}`, { is_active: !s.is_active }), { success: t('Saved') });
    if (r) s.is_active = r.data.is_active;
}
async function saveService(s) {
    await apiCall((h) => h.patch(`/opportunity-catalog/services/${s.code}`, { name: s.name, commercial_value: Number(s.commercial_value), relevant_categories: s.relevant_categories?.length ? s.relevant_categories : null }), { success: t('Saved') });
}
async function createService() {
    if (await apiCall((h) => h.post('/opportunity-catalog/services', { ...draft, commercial_value: Number(draft.commercial_value) }), { success: t('Saved') })) { creating.value = false; await load(); }
}
function editSignal(sig) { editing.value = { item: { ...sig, services: [...sig.services] }, rule: JSON.stringify(sig.rule, null, 2), error: null }; }
async function saveSignal() {
    let rule;
    try { rule = JSON.parse(editing.value.rule); } catch { editing.value.error = t('The rule is not valid JSON.'); return; }
    const s = editing.value.item;
    if (await apiCall((h) => h.patch(`/opportunity-catalog/signals/${s.code}`, { name: s.name, need: s.need, priority: s.priority, base_confidence: Number(s.base_confidence), is_active: s.is_active, services: s.services, rule }), { success: t('Saved') })) {
        editing.value = null; await load();
    }
}
</script>

<template>
  <PageHeader :title="$t('Services & Signals')" :subtitle="$t('Configurable catalog used by the opportunity analysis. Changes apply to the next analyses; previous results keep their version.')" />

  <div class="card mb-3">
    <div class="card-header"><div class="card-title"><Briefcase />{{ $t('Service catalog') }}</div><button v-if="can('settings.manage')" class="btn btn-white btn-sm" @click="creating = true"><Plus />{{ $t('New service') }}</button></div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th>{{ $t('Code') }}</th><th>{{ $t('Name') }}</th><th>{{ $t('Category') }}</th><th>{{ $t('Commercial value (0-100)') }}</th><th>{{ $t('Relevant business categories') }}</th><th>{{ $t('Active') }}</th><th /></tr></thead>
        <tbody>
          <tr v-for="s in catalog.services" :key="s.code" :class="{ 'text-3': !s.is_active }">
            <td><code>{{ s.code }}</code></td>
            <td><input v-model="s.name" class="form-control form-control-sm" :disabled="!can('settings.manage')"><div class="fs-2xs text-3">{{ s.label }}</div></td>
            <td class="fs-xs">{{ s.category }}</td>
            <td style="width:120px"><input v-model.number="s.commercial_value" type="number" min="0" max="100" class="form-control form-control-sm" :disabled="!can('settings.manage')"></td>
            <td style="min-width:200px"><select v-model="s.relevant_categories" multiple class="form-select form-select-sm" :disabled="!can('settings.manage')" :aria-label="$t('Relevant business categories')"><option v-for="(l, k) in categories" :key="k" :value="k">{{ l }}</option></select><div class="fs-2xs text-3">{{ s.relevant_categories?.length ? '' : $t('All categories') }}</div></td>
            <td><input type="checkbox" class="form-check-input" :checked="s.is_active" :disabled="!can('settings.manage')" @change="toggleService(s)"></td>
            <td><button v-if="can('settings.manage')" class="btn btn-ghost btn-sm" @click="saveService(s)"><Save /></button></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><div><div class="card-title"><Lightbulb />{{ $t('Opportunity signals') }}</div><div class="card-subtitle">{{ $t('A signal fires only when its rule finds evidence; missing data never creates an opportunity.') }}</div></div></div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th>{{ $t('Signal') }}</th><th>{{ $t('Need') }}</th><th>{{ $t('Priority') }}</th><th>{{ $t('Confidence') }}</th><th>{{ $t('Services') }}</th><th>{{ $t('Rule') }}</th><th>{{ $t('Active') }}</th><th /></tr></thead>
        <tbody>
          <tr v-for="sig in catalog.signals" :key="sig.code" :class="{ 'text-3': !sig.is_active }">
            <td><div class="fw-600 fs-xs">{{ sig.label }}</div><code class="fs-2xs">{{ sig.code }}</code></td>
            <td class="fs-xs">{{ $t(sig.need) }}</td>
            <td><span class="badge" :class="`badge-soft-${PRIORITY[sig.priority]?.tone}`">{{ $t(PRIORITY[sig.priority]?.label ?? sig.priority) }}</span></td>
            <td class="fs-xs">{{ Math.round(sig.base_confidence * 100) }}%</td>
            <td class="fs-2xs">{{ sig.services.join(', ') }}</td>
            <td class="fs-2xs" style="max-width:280px"><code>{{ sig.rule.match }}: {{ sig.rule.conditions.map(c => c.type === 'fact' ? `${c.fact} ${c.op} ${JSON.stringify(c.value)}` : `${c.source}[${c.codes.join('|')}]≥${c.min_severity ?? 'low'}`).join(' · ') }}</code></td>
            <td>{{ sig.is_active ? $t('Yes') : $t('No') }}</td>
            <td><button v-if="can('settings.manage')" class="btn btn-ghost btn-sm" @click="editSignal(sig)">{{ $t('Edit') }}</button></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <Modal :open="!!editing" :title="$t('Edit signal')" :subtitle="editing?.item.code" size="lg" :icon="BookOpen" @close="editing = null">
    <div v-if="editing" class="row g-3">
      <div class="col-md-6"><label class="form-label">{{ $t('Name') }}</label><input v-model="editing.item.name" class="form-control"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Need') }}</label><input v-model="editing.item.need" class="form-control"></div>
      <div class="col-md-4"><label class="form-label">{{ $t('Priority') }}</label><select v-model="editing.item.priority" class="form-select"><option v-for="(m, k) in PRIORITY" :key="k" :value="k">{{ $t(m.label) }}</option></select></div>
      <div class="col-md-4"><label class="form-label">{{ $t('Base confidence (0-1)') }}</label><input v-model="editing.item.base_confidence" type="number" step="0.05" min="0" max="1" class="form-control"></div>
      <div class="col-md-4 d-flex align-items-end"><label class="form-check"><input v-model="editing.item.is_active" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Active') }}</span></label></div>
      <div class="col-12"><label class="form-label">{{ $t('Recommended services') }}</label><select v-model="editing.item.services" multiple class="form-select" size="6"><option v-for="s in catalog.services" :key="s.code" :value="s.code">{{ s.label }} ({{ s.code }})</option></select></div>
      <div class="col-12"><label class="form-label">{{ $t('Detection rule (JSON)') }}</label><textarea v-model="editing.rule" class="form-control font-monospace" rows="9" :class="{ 'is-invalid': editing.error }" /><div class="invalid-feedback">{{ editing.error }}</div>
        <div class="fs-2xs text-2 mt-1">{{ $t('Conditions: {"type":"finding","source":"security|technical","codes":[...],"min_severity":"low"} or {"type":"fact","fact":"...","op":"eq|neq|gte|lte|in","value":...}. Facts: :facts', { facts: facts.join(', ') }) }}</div></div>
    </div>
    <template #footer><button class="btn btn-white" @click="editing = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" @click="saveSignal"><Save />{{ $t('Save') }}</button></template>
  </Modal>

  <Modal :open="creating" :title="$t('New service')" :icon="Briefcase" @close="creating = false">
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label">{{ $t('Code') }}</label><input v-model="draft.code" class="form-control" placeholder="google_business_profile"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Category') }}</label><input v-model="draft.category" class="form-control"></div>
      <div class="col-12"><label class="form-label">{{ $t('Name') }}</label><input v-model="draft.name" class="form-control"></div>
      <div class="col-12"><label class="form-label">{{ $t('Description') }}</label><textarea v-model="draft.description" class="form-control" rows="2" /></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Commercial value (0-100)') }}</label><input v-model.number="draft.commercial_value" type="number" min="0" max="100" class="form-control"></div>
    </div>
    <template #footer><button class="btn btn-white" @click="creating = false">{{ $t('Cancel') }}</button><button class="btn btn-primary" @click="createService"><Save />{{ $t('Save') }}</button></template>
  </Modal>
</template>
