<script setup>
import { inject, onMounted, reactive, ref } from 'vue';
import { Users, Plus, Search, Trash2, Mail, Phone } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import { http, apiCall } from '@/utils/http';
import { usePermissions } from '@/composables/usePermissions';
import { fmtDate } from '@/utils/format';
import { PERSON_ORIGIN, VERIFICATION_STATUS, RECIPIENT_TYPE } from '@/utils/labels';
import { t } from '@/i18n';

// People and channels with provenance. Finding someone never authorizes contacting them: the matrix and human approval still apply.
const emit = defineEmits(['started']);
const { company, reload } = inject('lead');
const { can } = usePermissions();
const data = ref(null);
async function load() { data.value = (await http.get(`/companies/${company.uuid}/people`)).data.data; }
onMounted(load);

const adding = ref(false);
const form = reactive({});
function openAdd() { Object.assign(form, { full_name: '', job_title: '', role_code: '', profile_url: '', origin: 'manual', source_reference: '' }); adding.value = true; }
async function save() {
    const p = { ...form, role_code: form.role_code || null, profile_url: form.profile_url || null, source_reference: form.source_reference || null, source: form.origin === 'published_official' ? 'website' : form.origin };
    if (await apiCall((h) => h.post(`/companies/${company.uuid}/people`, p), { success: t('Person added') })) { adding.value = false; load(); reload(); }
}
async function remove(p) {
    if (!window.confirm(t('Remove this person and their personal data?'))) return;
    if (await apiCall((h) => h.delete(`/companies/${company.uuid}/people/${p.uuid}`), { success: t('Person removed') })) load();
}
const channel = reactive({ person: null, type: 'email', value: '' });
async function addChannel() {
    if (await apiCall((h) => h.post(`/companies/${company.uuid}/people/${channel.person.uuid}/channels`, { type: channel.type, value: channel.value }), { success: t('Contact added') })) { channel.person = null; channel.value = ''; load(); }
}
async function discover() {
    if (await apiCall((h) => h.post(`/companies/${company.uuid}/people/discover`), { success: t('Looking for people published on the website…') })) emit('started');
}
const role = (code) => data.value?.roles.find((r) => r.code === code)?.label ?? code;
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <div class="card">
      <div class="card-header">
        <div class="card-title"><Users />{{ $t('People') }}</div>
        <div v-if="can('leads.update')" class="d-flex gap-2">
          <button class="btn btn-white btn-sm" :disabled="!company.website" :title="$t('Reads at most 2 team pages of the company website')" @click="discover"><Search />{{ $t('Find on website') }}</button>
          <button class="btn btn-primary btn-sm" @click="openAdd"><Plus />{{ $t('Add person') }}</button>
        </div>
      </div>
      <div v-if="!data" class="skeleton skeleton-block m-3" />
      <div v-else class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ $t('Person') }}</th><th>{{ $t('Role') }}</th><th>{{ $t('Origin') }}</th><th>{{ $t('Channels') }}</th><th>{{ $t('Expires') }}</th><th /></tr></thead>
          <tbody>
            <tr v-for="p in data.people" :key="p.uuid">
              <td><strong>{{ p.full_name }}</strong><div class="cell-sub">{{ p.job_title ?? '' }}</div>
                <span v-if="p.contact_restriction && p.contact_restriction !== 'none'" class="badge badge-soft-danger">{{ p.contact_restriction }}</span></td>
              <td class="fs-xs">{{ p.role_code ? $t(role(p.role_code)) : '—' }}</td>
              <td class="fs-xs">{{ $t(PERSON_ORIGIN[p.origin] ?? p.origin) }}<div class="text-2 text-truncate" style="max-width: 200px">{{ p.source_reference }}</div><div class="text-2">{{ fmtDate(p.obtained_at) }}</div></td>
              <td class="fs-xs">
                <div v-for="c in p.contacts" :key="c.id"><component :is="c.type === 'email' ? Mail : Phone" style="width:12px" /> {{ c.value }} <StatusBadge :map="VERIFICATION_STATUS" :value="c.verification_status ?? 'unverified'" :dot="false" /></div>
                <button v-if="can('leads.update')" class="btn btn-link btn-sm p-0" @click="channel.person = p">{{ $t('Add channel') }}</button>
              </td>
              <td class="fs-xs">{{ p.expires_at ? fmtDate(p.expires_at) : '—' }}</td>
              <td><button v-if="can('leads.update')" class="btn btn-ghost btn-sm text-danger" :title="$t('Remove')" @click="remove(p)"><Trash2 /></button></td>
            </tr>
            <tr v-if="!data.people.length"><td colspan="6" class="fs-xs text-2 text-center py-3">{{ $t('No people recorded. Only people published by the company, entered by you or from an authorized provider are stored.') }}</td></tr>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><div class="card-title"><Mail />{{ $t('Company channels') }}</div></div>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ $t('Contact') }}</th><th>{{ $t('Recipient') }}</th><th>{{ $t('Origin') }}</th><th>{{ $t('Verification') }}</th><th>{{ $t('Obtained') }}</th></tr></thead>
          <tbody>
            <tr v-for="c in data?.channels ?? []" :key="c.id">
              <td>{{ c.value }}<div class="cell-sub">{{ c.type }}</div></td>
              <td class="fs-xs">{{ c.subject_type ? $t(RECIPIENT_TYPE[c.subject_type] ?? c.subject_type) : '—' }}</td>
              <td class="fs-xs">{{ c.origin ? $t(PERSON_ORIGIN[c.origin] ?? c.origin) : '—' }}<div class="text-2 text-truncate" style="max-width: 220px">{{ c.source_reference ?? c.source }}</div></td>
              <td><StatusBadge :map="VERIFICATION_STATUS" :value="c.verification_status ?? 'unverified'" :dot="false" /><div v-if="c.verification_method" class="fs-2xs text-2">{{ c.verification_method }}</div></td>
              <td class="fs-xs">{{ fmtDate(c.obtained_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <Modal :open="adding" :title="$t('Add person')" :subtitle="$t('Record where you found this person. Inferred people are not accepted.')" @close="adding = false">
    <form id="person-form" class="row g-3" @submit.prevent="save">
      <div class="col-md-6"><label class="form-label">{{ $t('Full name') }}</label><input v-model="form.full_name" class="form-control" required maxlength="160"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Job title') }}</label><input v-model="form.job_title" class="form-control" maxlength="160"></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Role') }}</label><select v-model="form.role_code" class="form-select"><option value="">{{ $t('From the job title') }}</option><option v-for="r in data?.roles ?? []" :key="r.code" :value="r.code">{{ $t(r.label) }}</option></select></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Origin') }}</label><select v-model="form.origin" class="form-select"><option v-for="o in ['manual', 'published_official', 'provider_authorized', 'inbound']" :key="o" :value="o">{{ $t(PERSON_ORIGIN[o]) }}</option></select></div>
      <div class="col-12"><label class="form-label">{{ $t('Source (URL or reference)') }}</label><input v-model="form.source_reference" class="form-control" maxlength="500" :required="form.origin !== 'manual'"></div>
      <div class="col-12"><label class="form-label">{{ $t('Public professional profile (optional)') }}</label><input v-model="form.profile_url" type="url" class="form-control" maxlength="500" placeholder="https://"></div>
    </form>
    <template #footer><button class="btn btn-white" @click="adding = false">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="person-form">{{ $t('Save') }}</button></template>
  </Modal>
  <Modal :open="!!channel.person" :title="$t('Add channel')" @close="channel.person = null">
    <form id="channel-form" class="row g-3" @submit.prevent="addChannel">
      <div class="col-4"><select v-model="channel.type" class="form-select"><option value="email">{{ $t('Email') }}</option><option value="phone">{{ $t('Phone') }}</option></select></div>
      <div class="col-8"><input v-model="channel.value" class="form-control" required maxlength="255"></div>
    </form>
    <template #footer><button class="btn btn-white" @click="channel.person = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="channel-form">{{ $t('Save') }}</button></template>
  </Modal>
</template>
