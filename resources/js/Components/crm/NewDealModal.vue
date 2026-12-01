<script setup>
import { reactive, ref, watch } from 'vue';
import Modal from '@/Components/Modal.vue';
import SearchSelect from '@/Components/SearchSelect.vue';
import { http, apiCall } from '@/utils/http';
import { t } from '@/i18n';

// Opens a deal for a company (given, or searched among the leads).
const props = defineProps({ open: Boolean, options: { type: Object, required: true }, company: { type: Object, default: null } });
const emit = defineEmits(['close', 'created']);
const form = reactive({ company: null, title: '', stage: 'discovered', estimated_amount: '', currency: 'USD', owner_id: null, source: '' });
const companyLabel = ref('');
watch(() => props.open, (o) => {
    if (!o) return;
    Object.assign(form, { company: props.company?.uuid ?? null, title: props.company?.name ?? '', stage: 'discovered', estimated_amount: '', currency: props.options.currencies[0] ?? 'USD', owner_id: null, source: '' });
    companyLabel.value = props.company?.name ?? '';
});
async function searchCompanies(term) {
    const { data } = await http.get('/companies', { params: { search: term, per_page: 10 } });
    return data.data.map((c) => ({ value: c.uuid, label: c.name, sublabel: [c.city, c.country].filter(Boolean).join(' · ') }));
}
function pick(o) { form.company = o.value; companyLabel.value = o.label; if (!form.title) form.title = o.label; }
async function save() {
    const payload = { ...form, estimated_amount: form.estimated_amount === '' ? null : form.estimated_amount, title: form.title || null, source: form.source || null };
    const data = await apiCall((h) => h.post('/deals', payload), { success: t('Deal created') });
    if (data) emit('created', data.data);
}
const openStages = () => props.options.stages.filter((s) => !['won', 'lost'].includes(s.value));
</script>

<template>
  <Modal :open="open" :title="$t('New deal')" @close="emit('close')">
    <form id="new-deal-form" class="row g-3" @submit.prevent="save">
      <div v-if="!company" class="col-12"><label class="form-label">{{ $t('Company') }}</label>
        <SearchSelect :model-value="form.company" :label="companyLabel" :remote="searchCompanies" :placeholder="$t('Search company…')" @select="pick" /></div>
      <div class="col-12"><label class="form-label">{{ $t('Title') }}</label><input v-model="form.title" class="form-control" maxlength="200"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Stage') }}</label><select v-model="form.stage" class="form-select"><option v-for="s in openStages()" :key="s.value" :value="s.value">{{ $t(s.label) }}</option></select></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Owner') }}</label><select v-model="form.owner_id" class="form-select"><option :value="null">{{ $t('Me / company owner') }}</option><option v-for="u in options.users" :key="u.id" :value="u.id">{{ u.name }}</option></select></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Estimated amount') }}</label><input v-model="form.estimated_amount" type="number" min="0" step="0.01" class="form-control"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Currency') }}</label><select v-model="form.currency" class="form-select"><option v-for="c in options.currencies" :key="c">{{ c }}</option></select></div>
      <div class="col-12"><label class="form-label">{{ $t('Source') }}</label><input v-model="form.source" class="form-control" maxlength="40" :placeholder="$t('discovery, referral, event, tender…')"></div>
    </form>
    <template #footer><button class="btn btn-white" @click="emit('close')">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="new-deal-form" :disabled="!form.company">{{ $t('Create deal') }}</button></template>
  </Modal>
</template>
