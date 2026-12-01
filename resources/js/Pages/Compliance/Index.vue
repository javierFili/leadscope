<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { ShieldCheck, Search, Plus, CircleCheck, CircleX, Ban, UserX, Scale, FileSignature, TriangleAlert, Grid3x3 } from 'lucide-vue-next';
import ContactabilityMatrix from '@/Components/compliance/ContactabilityMatrix.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Modal from '@/Components/Modal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Pagination from '@/Components/Pagination.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { http, apiCall, errorMessage } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { fmtDate } from '@/utils/format';
import { ELIGIBILITY } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ purposes: Object, legalBases: Object, requireReviewWithConsent: Boolean, countries: { type: Object, default: () => ({}) } });
useBreadcrumbs(() => [{ label: t('Outreach') }, { label: t('Compliance') }]);
const { can } = usePermissions();

const TABS = [['matrix', 'Contactability matrix', Grid3x3], ['consents', 'Consents', FileSignature], ['reviews', 'Legal reviews', Scale], ['suppressions', 'Suppression list', Ban], ['opt-outs', 'Opt-outs', UserX]];
const ADD_LABEL = { consents: 'Add consent', reviews: 'Add legal review', suppressions: 'Add suppression list', 'opt-outs': 'Add opt-out' };
const initialTab = new URLSearchParams(window.location.search).get('tab'); // deep links, e.g. ?tab=...
const tab = ref(TABS.some(([k]) => k === initialTab) ? initialTab : 'matrix');
const rows = ref([]);
const meta = ref(null);
const search = ref('');
const page = ref(1);
async function load() {
    if (tab.value === 'matrix') return; // the matrix component loads its own rows
    const { data } = await http.get(`/compliance/${tab.value}`, { params: { search: search.value || undefined, page: page.value } });
    rows.value = data.data; meta.value = data.meta;
}
watch([tab, search], () => { page.value = 1; load(); });
onMounted(load);

// Eligibility check
const check = reactive({ email: '', country: '', result: null, loading: false });
async function runCheck() {
    check.loading = true;
    const data = await apiCall((h) => h.post('/compliance/check', { email: check.email, country: check.country || null }), { errorTitle: t('Check failed') });
    check.result = data?.data ?? null;
    check.loading = false;
}

// Create forms
const modal = ref(null);
const errors = ref({});
const form = reactive({});
const DEFAULTS = {
    consents: { email: '', purpose: 'commercial_outreach', source: '', obtained_at: '', evidence: '' },
    reviews: { email: '', purpose: 'commercial_outreach', outcome: 'approved', legal_basis: 'soft_spam', notes: '', valid_until: '' },
    suppressions: { email: '', domain: '', reason: '' },
    'opt-outs': { email: '', notes: '' },
};
function openModal() { modal.value = tab.value; errors.value = {}; Object.keys(form).forEach((k) => delete form[k]); Object.assign(form, DEFAULTS[tab.value]); }
async function submit() {
    const payload = Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === '' ? null : v]));
    try {
        const { data } = await http.post(`/compliance/${modal.value}`, payload);
        toast.success(data.message);
        modal.value = null;
        load();
    } catch (e) { errors.value = e.response?.data?.errors ?? {}; toast.error(t('Not saved'), errorMessage(e)); }
}
async function revoke(r) {
    const reason = window.prompt(t('Reason for revoking this consent'));
    if (reason && await apiCall((h) => h.post(`/compliance/consents/${r.uuid}/revoke`, { reason }), { success: t('Consent revoked') })) load();
}
async function lift(r) {
    const reason = window.prompt(t('Reason for lifting this suppression'));
    if (reason && await apiCall((h) => h.post(`/compliance/suppressions/${r.id}/lift`, { reason }), { success: t('Suppression lifted') })) load();
}
const err = (k) => errors.value[k]?.[0];
</script>

<template>
  <PageHeader :title="$t('Compliance')" :subtitle="$t('Contactability rules by country, consents, legal reviews and suppression for commercial communications.')">
    <template #actions><button v-if="can('compliance.manage') && tab !== 'matrix'" class="btn btn-primary" @click="openModal"><Plus />{{ $t(ADD_LABEL[tab]) }}</button></template>
  </PageHeader>

  <div class="row g-3 mb-3">
    <div class="col-lg-5">
      <div class="card h-100">
        <div class="card-header"><div class="card-title"><ShieldCheck />{{ $t('Eligibility check') }}</div></div>
        <div class="card-body">
          <form class="d-flex gap-2" @submit.prevent="runCheck"><input v-model="check.email" type="email" class="form-control" placeholder="name@company.it" required><select v-model="check.country" class="form-select" style="max-width: 130px" :aria-label="$t('Country')"><option value="">{{ $t('Country') }}</option><option v-for="(l, c) in countries" :key="c" :value="c">{{ c }}</option></select><button class="btn btn-white" :disabled="check.loading">{{ $t('Check') }}</button></form>
          <div v-if="check.result" class="mt-3">
            <StatusBadge :map="ELIGIBILITY" :value="check.result.status" />
            <ul class="list-unstyled fs-xs mt-2 mb-2 d-flex flex-column gap-1">
              <li v-for="c in check.result.checks" :key="c.key" class="d-flex gap-2"><component :is="c.passed ? CircleCheck : CircleX" :class="c.passed ? 'text-success' : 'text-danger'" style="width:14px" />{{ c.label }}<span v-if="c.detail" class="text-2">— {{ c.detail }}</span></li>
            </ul>
            <div v-if="check.result.reasons.length" class="callout warning"><TriangleAlert /><div>{{ check.result.reasons.join(' ') }}</div></div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="callout info h-100"><ShieldCheck /><div>
        <strong>{{ $t('How eligibility works.') }}</strong> {{ $t('Finding or technically verifying an address never authorizes marketing.') }} {{ $t('Each contact needs a reviewed rule of the contactability matrix for the country of the recipient; the rule decides whether opt-out is enough or consent, a legitimate-interest assessment or a legal review is required.') }} {{ $t('When a documented basis is required, the contact source must be documented') }} <strong>{{ $t('and') }}</strong> {{ requireReviewWithConsent ? $t('there is documented consent plus an approved legal review, or an approved legal review stating a valid basis (e.g. existing customer / soft spam).') : $t('there is documented consent, or an approved legal review stating a valid basis (e.g. existing customer / soft spam).') }}
        {{ $t('Opt-outs and suppressions always block sending, and eligibility is re-checked right before each email leaves the queue.') }} {{ $t('Every email includes a one-click unsubscribe link.') }}
      </div></div>
    </div>
  </div>

  <div class="card">
    <div class="ls-tabs px-3"><button v-for="[k, l, icon] in TABS" :key="k" class="ls-tab" :class="{ active: tab === k }" @click="tab = k"><component :is="icon" />{{ $t(l) }}</button></div>
    <ContactabilityMatrix v-if="tab === 'matrix'" :can-manage="can('compliance.rules.manage')" :countries="countries" />
    <template v-else>
    <div class="leads-toolbar"><div class="input-icon leads-search"><Search /><input v-model="search" class="form-control" type="search" :placeholder="$t('Search email…')"></div></div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr v-if="tab === 'consents'"><th>{{ $t('Email') }}</th><th>{{ $t('Purpose') }}</th><th>{{ $t('Source') }}</th><th>{{ $t('Obtained') }}</th><th>{{ $t('Evidence') }}</th><th>{{ $t('Status') }}</th><th /></tr>
          <tr v-else-if="tab === 'reviews'"><th>{{ $t('Subject') }}</th><th>{{ $t('Outcome') }}</th><th>{{ $t('Legal basis') }}</th><th>{{ $t('Notes') }}</th><th>{{ $t('Valid until') }}</th><th>{{ $t('Reviewer') }}</th></tr>
          <tr v-else-if="tab === 'suppressions'"><th>{{ $t('Email / domain') }}</th><th>{{ $t('Reason') }}</th><th>{{ $t('Source') }}</th><th>{{ $t('Created') }}</th><th>{{ $t('Status') }}</th><th /></tr>
          <tr v-else><th>{{ $t('Email') }}</th><th>{{ $t('Source') }}</th><th>{{ $t('Requested') }}</th><th>{{ $t('Notes') }}</th><th>{{ $t('Recorded by') }}</th></tr>
        </thead>
        <tbody>
          <tr v-if="!rows.length"><td colspan="7"><EmptyState :icon="ShieldCheck" :title="$t('No records')" /></td></tr>
          <template v-for="r in rows" :key="r.id">
            <tr v-if="tab === 'consents'"><td>{{ r.email }}</td><td>{{ purposes[r.purpose] ? $t(purposes[r.purpose]) : r.purpose }}</td><td class="fs-xs">{{ r.source }}</td><td>{{ fmtDate(r.obtained_at) }}</td><td class="fs-xs text-2" style="max-width:260px">{{ r.evidence }}</td>
              <td><StatusBadge :label="r.revoked_at ? $t('Revoked') : $t('Active')" :tone="r.revoked_at ? 'danger' : 'success'" /></td><td><button v-if="!r.revoked_at && can('compliance.manage')" class="btn btn-ghost btn-sm" @click="revoke(r)">{{ $t('Revoke') }}</button></td></tr>
            <tr v-else-if="tab === 'reviews'"><td>{{ r.email ?? $t('Company #:id', { id: r.company_id }) }}</td><td><StatusBadge :label="$t(r.outcome)" :tone="r.outcome === 'approved' ? 'success' : 'danger'" /></td><td class="fs-xs">{{ legalBases[r.legal_basis] ? $t(legalBases[r.legal_basis]) : '—' }}</td><td class="fs-xs text-2" style="max-width:260px">{{ r.notes }}</td><td>{{ fmtDate(r.valid_until) }}</td><td>{{ r.actor ?? '—' }}</td></tr>
            <tr v-else-if="tab === 'suppressions'"><td>{{ r.email ?? `*@${r.domain}` }}</td><td class="fs-xs">{{ r.reason }}</td><td>{{ r.source }}</td><td>{{ fmtDate(r.created_at) }}</td>
              <td><StatusBadge :label="r.lifted_at ? $t('Lifted') : $t('Active')" :tone="r.lifted_at ? 'neutral' : 'danger'" /></td><td><button v-if="!r.lifted_at && r.source !== 'opt_out' && can('compliance.manage')" class="btn btn-ghost btn-sm" @click="lift(r)">{{ $t('Lift') }}</button></td></tr>
            <tr v-else><td>{{ r.email }}</td><td>{{ r.source }}</td><td>{{ fmtDate(r.requested_at, true) }}</td><td class="fs-xs text-2">{{ r.notes ?? '—' }}</td><td>{{ r.actor ?? $t('Recipient') }}</td></tr>
          </template>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="(p) => { page = p; load(); }" />
    </template>
  </div>

  <Modal :open="!!modal" :title="$t(TABS.find(x => x[0] === modal)?.[1] ?? '')" :subtitle="$t('All entries are audited with the responsible user.')" size="lg" @close="modal = null">
    <form id="cmp-form" class="row g-3" novalidate @submit.prevent="submit">
      <div v-if="'email' in form" class="col-md-6"><label class="form-label">{{ $t('Email') }}</label><input v-model="form.email" type="email" class="form-control" :class="{ 'is-invalid': err('email') }"><div class="invalid-feedback">{{ err('email') }}</div></div>
      <template v-if="modal === 'consents'">
        <div class="col-md-6"><label class="form-label">{{ $t('Purpose') }}</label><select v-model="form.purpose" class="form-select"><option v-for="(l, k) in purposes" :key="k" :value="k">{{ $t(l) }}</option></select></div>
        <div class="col-md-8"><label class="form-label">{{ $t('Source (how was consent collected?)') }}</label><input v-model="form.source" class="form-control" :class="{ 'is-invalid': err('source') }"><div class="invalid-feedback">{{ err('source') }}</div></div>
        <div class="col-md-4"><label class="form-label">{{ $t('Obtained on') }}</label><input v-model="form.obtained_at" type="date" class="form-control" :class="{ 'is-invalid': err('obtained_at') }"><div class="invalid-feedback">{{ err('obtained_at') }}</div></div>
        <div class="col-12"><label class="form-label">{{ $t('Evidence (where is the proof stored?)') }}</label><textarea v-model="form.evidence" rows="3" class="form-control" :class="{ 'is-invalid': err('evidence') }" /><div class="invalid-feedback">{{ err('evidence') }}</div></div>
      </template>
      <template v-else-if="modal === 'reviews'">
        <div class="col-md-3"><label class="form-label">{{ $t('Outcome') }}</label><select v-model="form.outcome" class="form-select"><option value="approved">{{ $t('Approved') }}</option><option value="rejected">{{ $t('Rejected') }}</option></select></div>
        <div class="col-md-3"><label class="form-label">{{ $t('Valid until') }}</label><input v-model="form.valid_until" type="date" class="form-control"></div>
        <div class="col-md-12"><label class="form-label">{{ $t('Legal basis') }}</label><select v-model="form.legal_basis" class="form-select"><option v-for="(l, k) in legalBases" :key="k" :value="k">{{ $t(l) }}</option></select></div>
        <div class="col-12"><label class="form-label">{{ $t('Notes / justification') }}</label><textarea v-model="form.notes" rows="3" class="form-control" :class="{ 'is-invalid': err('notes') }" /><div class="invalid-feedback">{{ err('notes') }}</div></div>
      </template>
      <template v-else-if="modal === 'suppressions'">
        <div class="col-md-6"><label class="form-label">{{ $t('…or whole domain') }}</label><input v-model="form.domain" class="form-control" placeholder="example.it" :class="{ 'is-invalid': err('domain') }"><div class="invalid-feedback">{{ err('domain') }}</div></div>
        <div class="col-12"><label class="form-label">{{ $t('Reason') }}</label><input v-model="form.reason" class="form-control" :class="{ 'is-invalid': err('reason') }"><div class="invalid-feedback">{{ err('reason') }}</div></div>
      </template>
      <div v-else class="col-12"><label class="form-label">{{ $t('Notes') }}</label><textarea v-model="form.notes" rows="2" class="form-control" /></div>
    </form>
    <template #footer><button class="btn btn-white" @click="modal = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="cmp-form">{{ $t('Save') }}</button></template>
  </Modal>
</template>
