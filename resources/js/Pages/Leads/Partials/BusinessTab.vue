<script setup>
import { inject, reactive, ref } from 'vue';
import { Building2, Contact, Plus, BadgeCheck, Trash2, TriangleAlert, MapPin } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import { usePermissions } from '@/composables/usePermissions';
import { apiCall, errorMessage, http } from '@/utils/http';
import { confirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import { fmtDate } from '@/utils/format';
import { t } from '@/i18n';

const { company, reload } = inject('lead');
const { can } = usePermissions();
const adding = ref(false);
const errors = ref({});
const form = reactive({ type: 'email', value: '', source: 'manual', source_reference: '', is_primary: false });

const FIELDS = [
    ['Legal / trade name', 'name'], ['Category', 'business_category'], ['Description', 'description'], ['Website', 'website'],
    ['Phone', 'phone'], ['Address', 'formatted_address'], ['Street', 'street'], ['Postal code', 'postal_code'], ['Area', 'area'],
    ['City', 'city'], ['Region', 'region'], ['Country', 'country'], ['Business status', 'business_status'],
    ['Google Place ID', 'google_place_id'], ['Coordinates', null],
];

async function addContact() {
    errors.value = {};
    try {
        await http.post(`/companies/${company.uuid}/contacts`, form);
        toast.success(t('Contact added'));
        Object.assign(form, { value: '', source_reference: '', is_primary: false });
        adding.value = false;
        reload();
    } catch (e) {
        errors.value = e.response?.data?.errors ?? {};
        toast.error(t('Contact not added'), errorMessage(e));
    }
}
async function verify(c) {
    if (await apiCall((h) => h.patch(`/companies/${company.uuid}/contacts/${c.id}/verify`), { success: (d) => d.message })) reload();
}
async function remove(c) {
    if (!(await confirm({ title: t('Remove contact?'), text: t(':value will be removed from this company.', { value: c.value }), confirmLabel: t('Remove'), tone: 'danger' }))) return;
    if (await apiCall((h) => h.delete(`/companies/${company.uuid}/contacts/${c.id}`), { success: t('Contact removed') })) reload();
}
</script>

<template>
  <div class="profile-grid even">
    <div class="card">
      <div class="card-header"><div class="card-title"><Building2 />{{ $t('Company data') }}</div></div>
      <div class="card-body">
        <dl class="kv">
          <template v-for="[label, key] in FIELDS" :key="label">
            <dt>{{ $t(label) }}</dt>
            <dd v-if="key">{{ company[key] || '—' }}</dd>
            <dd v-else>
              <template v-if="company.latitude">{{ company.latitude }}, {{ company.longitude }}
                <a class="link ms-2" :href="company.google_place_id ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(company.name)}&query_place_id=${company.google_place_id}` : `https://www.google.com/maps/search/?api=1&query=${company.latitude},${company.longitude}`" target="_blank" rel="noopener noreferrer"><MapPin style="width:13px" />{{ $t('Map') }}</a>
              </template><template v-else>—</template>
            </dd>
          </template>
        </dl>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><div class="card-title"><Contact />{{ $t('Contacts & provenance') }}</div>
        <button v-if="can('leads.update')" class="btn btn-white btn-sm" @click="adding = !adding"><Plus />{{ $t('Add contact') }}</button></div>
      <div class="card-body">
        <form v-if="adding" class="row g-2 mb-3 p-3 rounded" style="background:var(--ls-bg)" novalidate @submit.prevent="addContact">
          <div class="col-md-4"><label class="form-label">{{ $t('Type') }}</label><select v-model="form.type" class="form-select form-select-sm"><option value="email">{{ $t('Email') }}</option><option value="phone">{{ $t('Phone') }}</option><option value="website">{{ $t('Website') }}</option><option value="contact_form">{{ $t('Contact form URL') }}</option></select></div>
          <div class="col-md-8"><label class="form-label">{{ $t('Value') }}</label><input v-model="form.value" class="form-control form-control-sm" :class="{ 'is-invalid': errors.value }"><div class="invalid-feedback">{{ errors.value?.[0] }}</div></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Source') }}</label><select v-model="form.source" class="form-select form-select-sm"><option value="manual">{{ $t('Manual') }}</option><option value="website">{{ $t('Company website') }}</option><option value="phone_call">{{ $t('Phone call') }}</option><option value="business_card">{{ $t('Business card') }}</option></select></div>
          <div class="col-md-8"><label class="form-label">{{ $t('Where exactly? (evidence)') }}</label><input v-model="form.source_reference" class="form-control form-control-sm" :placeholder="$t('e.g. https://…/contatti')"></div>
          <div class="col-12 d-flex justify-content-between align-items-center">
            <label class="form-check"><input v-model="form.is_primary" type="checkbox" class="form-check-input"> <span class="form-check-label fs-xs">{{ $t('Primary') }}</span></label>
            <button class="btn btn-primary btn-sm" type="submit">{{ $t('Save contact') }}</button>
          </div>
        </form>
        <div class="callout warning mb-3"><TriangleAlert /><div>{{ $t('Recording or verifying a contact does not authorize commercial emails. Consent or a reviewed legal basis is required (Compliance).') }}</div></div>
        <table class="table align-middle">
          <thead><tr><th>{{ $t('Contact') }}</th><th>{{ $t('Source') }}</th><th>{{ $t('Status') }}</th><th /></tr></thead>
          <tbody>
            <tr v-for="c in company.contacts" :key="c.id">
              <td><span class="cell-strong">{{ c.value }}</span><div class="cell-sub">{{ c.type }}<template v-if="c.is_primary"> · {{ $t('primary') }}</template></div></td>
              <td><div class="fs-xs">{{ c.source }}</div><div class="cell-sub text-truncate" style="max-width:200px" :title="c.source_reference">{{ c.source_reference || '—' }} · {{ fmtDate(c.created_at) }}</div></td>
              <td><StatusBadge :label="c.verified_at ? $t('Verified') : $t('Found')" :tone="c.verified_at ? 'info' : 'neutral'" /></td>
              <td class="text-end text-nowrap">
                <button v-if="can('leads.update') && !c.verified_at" class="btn btn-ghost btn-sm" :title="$t('Mark verified')" @click="verify(c)"><BadgeCheck /></button>
                <button v-if="can('leads.update')" class="btn btn-ghost btn-sm text-danger" :title="$t('Remove')" @click="remove(c)"><Trash2 /></button>
              </td>
            </tr>
            <tr v-if="!company.contacts.length"><td colspan="4" class="text-center text-2 fs-xs py-3">{{ $t('No contacts recorded. Google Places does not provide email addresses.') }}</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
