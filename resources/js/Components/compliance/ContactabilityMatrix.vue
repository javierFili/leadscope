<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Grid3x3, Plus, Pencil, CircleCheck, Archive, TriangleAlert } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { http, apiCall, errorMessage } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { fmtDate } from '@/utils/format';
import { CONTACT_RULE, CONTACT_RULE_STATUS, CONTACT_CHANNEL, RECIPIENT_TYPE, SOURCE_TYPE, RULE_REQUIREMENTS } from '@/utils/labels';
import { t } from '@/i18n';

// Country × channel × recipient type × source → rule. Only "reviewed" rows allow contact;
// a draft or a missing row blocks it. Editing a reviewed row creates a new draft version.
const props = defineProps({ canManage: Boolean, countries: { type: Object, default: () => ({}) } });

const rows = ref([]);
const loading = ref(false);
const country = ref('');
const showRetired = ref(false);
async function load() {
    loading.value = true;
    const { data } = await http.get('/compliance/rules', { params: { country: country.value || undefined, include_retired: showRetired.value ? 1 : undefined } });
    rows.value = data.data;
    loading.value = false;
}
watch([country, showRetired], load);
onMounted(load);

const countryOptions = computed(() => [...new Set([...Object.keys(props.countries), ...rows.value.map((r) => r.country_code)])].sort());
const countryName = (code) => (props.countries[code] ? `${code} · ${t(props.countries[code])}` : code);
const pendingDrafts = computed(() => rows.value.filter((r) => r.status === 'draft').length);

// Create / edit
const editing = ref(null); // null | 'new' | rule
const errors = ref({});
const form = reactive({});
const extraRequirements = ref({}); // keys without a checkbox (subject_prefix, business_hours…) are kept as they are
function open(rule = null) {
    errors.value = {};
    editing.value = rule ?? 'new';
    const req = { ...(rule?.requirements ?? { identify_sender: true, source_notice: true, unsubscribe: true }) };
    Object.assign(form, {
        country_code: rule?.country_code ?? (country.value || 'BO'), channel: rule?.channel ?? 'email',
        recipient_type: rule?.recipient_type ?? 'any', source_type: rule?.source_type ?? 'any', rule: rule?.rule ?? 'allowed_optout',
        legal_reference: rule?.legal_reference ?? '', notes: rule?.notes ?? '', retention_days: rule?.retention_days ?? '',
        subject_prefix: req.subject_prefix ?? '',
        flags: Object.fromEntries(Object.keys(RULE_REQUIREMENTS).map((k) => [k, !!req[k]])),
    });
    extraRequirements.value = Object.fromEntries(Object.entries(req).filter(([k]) => !(k in RULE_REQUIREMENTS) && k !== 'subject_prefix'));
}
async function save() {
    const requirements = { ...extraRequirements.value, ...Object.fromEntries(Object.entries(form.flags).filter(([, v]) => v)) };
    if (form.subject_prefix) requirements.subject_prefix = form.subject_prefix;
    const payload = {
        country_code: form.country_code, channel: form.channel, recipient_type: form.recipient_type, source_type: form.source_type, rule: form.rule,
        requirements, legal_reference: form.legal_reference || null, notes: form.notes || null, retention_days: form.retention_days || null,
    };
    try {
        const { data } = editing.value === 'new' ? await http.post('/compliance/rules', payload) : await http.put(`/compliance/rules/${editing.value.uuid}`, payload);
        toast.success(data.message);
        editing.value = null;
        load();
    } catch (e) { errors.value = e.response?.data?.errors ?? {}; toast.error(t('Not saved'), errorMessage(e)); }
}
async function review(r) {
    if (!window.confirm(t('Mark this rule as reviewed? From now on it decides whether these contacts are allowed.'))) return;
    if (await apiCall((h) => h.post(`/compliance/rules/${r.uuid}/review`), { success: (d) => d.message })) load();
}
async function retire(r) {
    const reason = window.prompt(t('Reason for retiring this rule'));
    if (reason && await apiCall((h) => h.post(`/compliance/rules/${r.uuid}/retire`, { reason }), { success: (d) => d.message })) load();
}
const err = (k) => errors.value[k]?.[0];
const requirementList = (req) => Object.entries(req ?? {}).map(([k, v]) => (RULE_REQUIREMENTS[k] ? t(RULE_REQUIREMENTS[k]) : `${k}: ${v === true ? '✓' : v}`));
</script>

<template>
  <div>
    <div class="leads-toolbar d-flex flex-wrap gap-2 align-items-center">
      <select v-model="country" class="form-select" style="max-width: 240px" :aria-label="$t('Country')">
        <option value="">{{ $t('All countries') }}</option>
        <option v-for="c in countryOptions" :key="c" :value="c">{{ countryName(c) }}</option>
      </select>
      <label class="form-check mb-0"><input v-model="showRetired" type="checkbox" class="form-check-input">{{ $t('Show retired versions') }}</label>
      <button v-if="canManage" class="btn btn-primary btn-sm ms-auto" @click="open()"><Plus />{{ $t('Add rule') }}</button>
    </div>
    <div class="callout info mx-3 mb-2"><TriangleAlert /><div>
      {{ $t('Contact is allowed only by a reviewed rule for the country of the recipient. Countries without a reviewed rule, and drafts, block contact. The global “require legal basis” setting can only make allowed-with-opt-out rules stricter.') }}
      <strong v-if="pendingDrafts">{{ $t(':count drafts pending review.', { count: pendingDrafts }) }}</strong>
      {{ $t('Not legal advice: review each rule with a lawyer of the country.') }}
    </div></div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>{{ $t('Country') }}</th><th>{{ $t('Channel') }}</th><th>{{ $t('Recipient') }}</th><th>{{ $t('Source') }}</th><th>{{ $t('Rule') }}</th><th>{{ $t('Requirements') }}</th><th>{{ $t('Legal reference') }}</th><th>{{ $t('Status') }}</th><th /></tr></thead>
        <tbody>
          <tr v-if="!rows.length && !loading"><td colspan="9"><EmptyState :icon="Grid3x3" :title="$t('No rules')" /></td></tr>
          <tr v-for="r in rows" :key="r.uuid" :class="{ 'opacity-50': r.status === 'retired' }" :data-testid="`rule-${r.country_code}-${r.channel}-${r.recipient_type}`">
            <td class="text-nowrap">{{ countryName(r.country_code) }}</td>
            <td>{{ $t(CONTACT_CHANNEL[r.channel] ?? r.channel) }}</td>
            <td class="fs-xs">{{ $t(RECIPIENT_TYPE[r.recipient_type] ?? r.recipient_type) }}</td>
            <td class="fs-xs">{{ $t(SOURCE_TYPE[r.source_type] ?? r.source_type) }}</td>
            <td><StatusBadge :map="CONTACT_RULE" :value="r.rule" /></td>
            <td class="fs-xs text-2" style="max-width: 220px">{{ requirementList(r.requirements).join(' · ') || '—' }}</td>
            <td class="fs-xs text-2" style="max-width: 240px">{{ r.legal_reference ?? '—' }}</td>
            <td class="text-nowrap"><StatusBadge :map="CONTACT_RULE_STATUS" :value="r.status" /><div class="fs-xs text-2">v{{ r.version }}<template v-if="r.reviewed_at"> · {{ fmtDate(r.reviewed_at) }}<template v-if="r.reviewer"> · {{ r.reviewer }}</template></template></div></td>
            <td class="text-nowrap">
              <template v-if="canManage && r.status !== 'retired'">
                <button class="btn btn-ghost btn-sm" :title="$t('Edit')" @click="open(r)"><Pencil /></button>
                <button v-if="r.status === 'draft'" class="btn btn-ghost btn-sm text-success" :title="$t('Mark as reviewed')" @click="review(r)"><CircleCheck /></button>
                <button class="btn btn-ghost btn-sm" :title="$t('Retire')" @click="retire(r)"><Archive /></button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <Modal :open="!!editing" :title="editing === 'new' ? $t('Add rule') : $t('Edit rule')" :subtitle="editing !== 'new' && editing?.status === 'reviewed' ? $t('Saving creates a new draft version; the reviewed version keeps applying until the new one is reviewed.') : $t('New rules are drafts and block contact until they are reviewed.')" size="lg" @close="editing = null">
      <form id="rule-form" class="row g-3" novalidate @submit.prevent="save">
        <div class="col-md-3"><label class="form-label">{{ $t('Country') }}</label>
          <input v-model="form.country_code" class="form-control text-uppercase" maxlength="2" :disabled="editing !== 'new'" :class="{ 'is-invalid': err('country_code') }" list="rule-countries">
          <datalist id="rule-countries"><option v-for="(l, c) in countries" :key="c" :value="c">{{ $t(l) }}</option></datalist>
          <div class="invalid-feedback">{{ err('country_code') }}</div></div>
        <div class="col-md-3"><label class="form-label">{{ $t('Channel') }}</label><select v-model="form.channel" class="form-select" :disabled="editing !== 'new'"><option v-for="(l, k) in CONTACT_CHANNEL" :key="k" :value="k">{{ $t(l) }}</option></select></div>
        <div class="col-md-3"><label class="form-label">{{ $t('Recipient') }}</label><select v-model="form.recipient_type" class="form-select" :disabled="editing !== 'new'"><option v-for="(l, k) in RECIPIENT_TYPE" :key="k" :value="k">{{ $t(l) }}</option></select></div>
        <div class="col-md-3"><label class="form-label">{{ $t('Source') }}</label><select v-model="form.source_type" class="form-select" :disabled="editing !== 'new'"><option v-for="(l, k) in SOURCE_TYPE" :key="k" :value="k">{{ $t(l) }}</option></select></div>
        <div class="col-md-6"><label class="form-label">{{ $t('Rule') }}</label><select v-model="form.rule" class="form-select" :class="{ 'is-invalid': err('rule') }"><option v-for="(m, k) in CONTACT_RULE" :key="k" :value="k">{{ $t(m.label) }}</option></select><div class="invalid-feedback">{{ err('rule') }}</div></div>
        <div class="col-md-3"><label class="form-label">{{ $t('Subject prefix') }}</label><input v-model="form.subject_prefix" class="form-control" placeholder="PUBLICIDAD"></div>
        <div class="col-md-3"><label class="form-label">{{ $t('Retention (days)') }}</label><input v-model="form.retention_days" type="number" min="1" class="form-control" :class="{ 'is-invalid': err('retention_days') }"><div class="invalid-feedback">{{ err('retention_days') }}</div></div>
        <div class="col-12"><label class="form-label">{{ $t('Requirements') }}</label>
          <div class="d-flex flex-wrap gap-3"><label v-for="(l, k) in RULE_REQUIREMENTS" :key="k" class="form-check mb-0"><input v-model="form.flags[k]" type="checkbox" class="form-check-input">{{ $t(l) }}</label></div>
          <div v-if="Object.keys(extraRequirements).length" class="fs-xs text-2 mt-1">{{ $t('Also kept:') }} {{ Object.entries(extraRequirements).map(([k, v]) => `${k}: ${v}`).join(' · ') }}</div></div>
        <div class="col-12"><label class="form-label">{{ $t('Legal reference') }}</label><input v-model="form.legal_reference" class="form-control" :class="{ 'is-invalid': err('legal_reference') }"><div class="invalid-feedback">{{ err('legal_reference') }}</div></div>
        <div class="col-12"><label class="form-label">{{ $t('Notes') }}</label><textarea v-model="form.notes" rows="2" class="form-control" /></div>
      </form>
      <template #footer><button class="btn btn-white" @click="editing = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="rule-form">{{ $t('Save') }}</button></template>
    </Modal>
  </div>
</template>
