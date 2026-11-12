<script setup>
import { onMounted, reactive, ref } from 'vue';
import { Plus, Mails, Pencil } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import Modal from '@/Components/Modal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import RichTextEditor from '@/Components/RichTextEditor.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { http, errorMessage } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { fmtRelative } from '@/utils/format';
import { t } from '@/i18n';

const props = defineProps({ languages: Object, variables: Object });
useBreadcrumbs(() => [{ label: t('Outreach') }, { label: t('Email Templates') }]);
const { can } = usePermissions();
const templates = ref([]);
const loading = ref(true);
const editing = ref(null);
const errors = ref({});
const form = reactive({ name: '', language: 'it', category: 'first_contact', subject: '', body_html: '<p></p>', active: true });
const CATEGORIES = { first_contact: 'First contact', follow_up: 'Follow up', report_delivery: 'Report delivery', other: 'Other' };

async function load() { loading.value = true; templates.value = (await http.get('/email-templates')).data.data; loading.value = false; }
onMounted(load);
function open(tpl = null) {
    editing.value = tpl ?? {};
    Object.assign(form, tpl ? { name: tpl.name, language: tpl.language, category: tpl.category, subject: tpl.subject, body_html: tpl.body_html, active: tpl.active } : { name: '', language: 'it', category: 'first_contact', subject: '', body_html: '<p></p>', active: true });
    errors.value = {};
}
async function save() {
    try {
        const { data } = editing.value.uuid ? await http.patch(`/email-templates/${editing.value.uuid}`, form) : await http.post('/email-templates', form);
        toast.success(data.message);
        editing.value = null;
        load();
    } catch (e) { errors.value = e.response?.data?.errors ?? {}; toast.error(t('Template not saved'), errorMessage(e)); }
}
</script>

<template>
  <PageHeader :title="$t('Email Templates')" :subtitle="$t('Reusable, versioned templates. Variables are replaced when a draft is created.')">
    <template #actions><button v-if="can('templates.manage')" class="btn btn-primary" @click="open()"><Plus />{{ $t('New template') }}</button></template>
  </PageHeader>
  <div class="row g-3">
    <div v-for="t in templates" :key="t.uuid" class="col-lg-6">
      <div class="card h-100">
        <div class="card-header"><div><div class="card-title"><Mails />{{ t.name }}</div><div class="card-subtitle">{{ $t(CATEGORIES[t.category]) }} · {{ $t(languages[t.language]) }} · v{{ t.version }} · {{ $t('updated :time', { time: fmtRelative(t.updated_at) }) }}</div></div>
          <div class="d-flex gap-2 align-items-center"><StatusBadge :label="t.active ? $t('Active') : $t('Inactive')" :tone="t.active ? 'success' : 'neutral'" /><button v-if="can('templates.manage')" class="btn btn-white btn-sm" @click="open(t)"><Pencil />{{ $t('Edit') }}</button></div></div>
        <div class="card-body"><div class="fw-600 mb-2">{{ t.subject }}</div><div class="mail-body p-0 fs-xs" style="max-height:180px;overflow:hidden" v-html="t.body_html" /></div>
      </div>
    </div>
    <div v-if="!loading && !templates.length" class="col-12"><div class="card"><EmptyState :icon="Mails" :title="$t('No templates')" :text="$t('Run php artisan db:seed to install the initial Italian templates.')" /></div></div>
  </div>

  <Modal :open="!!editing" :title="editing?.uuid ? $t('Edit template') : $t('New template')" :subtitle="$t('Changing subject or body creates a new version.')" size="xl" @close="editing = null">
    <form id="tpl-form" class="row g-3" @submit.prevent="save">
      <div class="col-md-5"><label class="form-label">{{ $t('Name') }}</label><input v-model="form.name" class="form-control" :class="{ 'is-invalid': errors.name }"><div class="invalid-feedback">{{ errors.name?.[0] }}</div></div>
      <div class="col-md-3"><label class="form-label">{{ $t('Category') }}</label><select v-model="form.category" class="form-select"><option v-for="(l, k) in CATEGORIES" :key="k" :value="k">{{ $t(l) }}</option></select></div>
      <div class="col-md-2"><label class="form-label">{{ $t('Language') }}</label><select v-model="form.language" class="form-select"><option v-for="(l, k) in languages" :key="k" :value="k">{{ $t(l) }}</option></select></div>
      <div class="col-md-2 d-flex align-items-end"><label class="form-check"><input v-model="form.active" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Active') }}</span></label></div>
      <div class="col-12"><label class="form-label">{{ $t('Subject') }}</label><input v-model="form.subject" class="form-control" :class="{ 'is-invalid': errors.subject }"><div class="invalid-feedback">{{ errors.subject?.[0] }}</div></div>
      <div class="col-12"><div class="border rounded"><RichTextEditor v-model="form.body_html" :label="$t('Template body')" /></div></div>
      <div class="col-12 fs-xs text-2">{{ $t('Variables:') }} <code v-for="(l, k) in variables" :key="k" class="me-2" :title="$t(l)" v-text="`{{${k}}}`" /></div>
    </form>
    <template #footer><button class="btn btn-white" @click="editing = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="tpl-form">{{ $t('Save') }}</button></template>
  </Modal>
</template>
