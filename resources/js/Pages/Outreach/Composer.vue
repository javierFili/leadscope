<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowLeft, Save, Send, Hourglass, Sparkles, RefreshCw, Wand2, Scissors, Languages, Target, ListChecks, MessageSquare, CircleCheck,
    CircleX, TriangleAlert, ShieldCheck, Paperclip, Trash2, History, Building2, Mail, PenLine, Braces, Check, Info, Lock, RotateCcw, FileText,
} from 'lucide-vue-next';
import RichTextEditor from '@/Components/RichTextEditor.vue';
import EmailPreview from '@/Components/EmailPreview.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { http, apiCall, errorMessage } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { confirm } from '@/composables/useConfirm';
import { unresolvedPlaceholders } from '@/utils/sanitize';
import { fmtDate, fmtRelative, fmtBytes } from '@/utils/format';
import { EMAIL_STATUS } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ draftUuid: String, company: Object, variables: Array, templates: Array, assistant: Object, sender: Object, branding: { type: Object, default: () => ({}) }, senderMissing: { type: Object, default: () => ({ required: [], recommended: [] }) }, mailer: String, requireReview: Boolean, requireLegalBasis: Boolean });
useBreadcrumbs(() => [{ label: t('Outreach'), href: '/emails/drafts' }, { label: t('Email Composer') }, { label: props.company.name }]);
const { can, user } = usePermissions();

const draft = ref(null);
const loadError = ref(null);
const form = reactive({ to_email: '', company_contact_id: null, cc: '', bcc: '', subject: '', body_html: '' });
const saveState = ref('saved'); // saved | dirty | saving | error
const device = ref('desktop');
const mobileTab = ref('editor');
const showAi = ref(true);
const editor = ref(null);
const comment = ref('');
const reviewComment = ref('');
const approach = ref('consultative');
const ai = reactive({ uuid: null, action: null, status: null, result: null, error: null, auto: false });

const variableValues = computed(() => Object.fromEntries(props.variables.map((v) => [v.key, v.value])));
const listToArray = (s) => s.split(/[,;\s]+/).map((x) => x.trim()).filter(Boolean);
const editable = computed(() => draft.value?.editable && can('emails.update'));
const placeholders = computed(() => unresolvedPlaceholders(form.body_html + ' ' + form.subject));

async function load() {
    try {
        const d = (await http.get(`/email-drafts/${props.draftUuid}`)).data.data;
        draft.value = d;
        setForm({ to_email: d.to_email ?? '', company_contact_id: d.company_contact_id, cc: d.cc.join(', '), bcc: d.bcc.join(', '), subject: d.subject, body_html: d.body_html });
        saveState.value = 'saved';
        loadError.value = null;
        // "Generate draft": the AI is writing this new email; it replaces the template text when ready.
        if (d.pending_ai && !ai.uuid) {
            Object.assign(ai, { uuid: d.pending_ai.uuid, action: 'generate', status: d.pending_ai.status, result: null, error: null, auto: true });
            pollAi();
        }
    } catch (e) { loadError.value = errorMessage(e); }
}
onMounted(load);

let timer = null;
// Programmatic updates (load, AI apply, restore) must not trigger autosave.
let suppress = false;
function setForm(values) {
    suppress = true;
    Object.assign(form, values);
    nextTick(() => { suppress = false; });
}
watch(form, () => {
    if (suppress || !editable.value) return;
    saveState.value = 'dirty';
    clearTimeout(timer);
    timer = setTimeout(save, 1500);
}, { deep: true });

async function save(manual = false) {
    clearTimeout(timer);
    if (!editable.value) return true;
    saveState.value = 'saving';
    try {
        const { data } = await http.patch(`/email-drafts/${props.draftUuid}`, {
            to_email: form.to_email || null, company_contact_id: form.company_contact_id || null,
            cc: listToArray(form.cc), bcc: listToArray(form.bcc), subject: form.subject, body_html: form.body_html,
        });
        const statusChanged = data.data.status !== draft.value.status;
        Object.assign(draft.value, { version: data.data.version, status: data.data.status });
        saveState.value = 'saved';
        if (statusChanged && data.data.status === 'draft') toast.warning(t('Approval invalidated'), t('The email changed after review: request a new review.'));
        if (manual) toast.success(t('Draft saved'), t('Version :version', { version: data.data.version }));
        if (statusChanged || manual) refreshMeta();
        return true;
    } catch (e) {
        saveState.value = 'error';
        toast.error(t('Could not save'), errorMessage(e));
        return false;
    }
}
async function refreshMeta() {
    const d = (await http.get(`/email-drafts/${props.draftUuid}`).catch(() => null))?.data?.data;
    if (d) draft.value = { ...d };
}
function chooseContact(e) {
    const c = draft.value.contacts.find((x) => String(x.id) === e.target.value);
    form.company_contact_id = c?.id ?? null;
    form.to_email = c?.email ?? '';
}
// Inline "add email" when the company has no recorded email: same endpoint (and provenance) as the lead's Business tab.
const newContact = reactive({ value: '', source: 'manual', source_reference: '' });
const newContactErrors = ref({});
const addingContact = ref(false);
async function addEmail() {
    newContactErrors.value = {};
    addingContact.value = true;
    try {
        const { data } = await http.post(`/companies/${props.company.uuid}/contacts`, {
            type: 'email', value: newContact.value, source: newContact.source, source_reference: newContact.source_reference || null, is_primary: true,
        });
        const email = newContact.value;
        Object.assign(newContact, { value: '', source_reference: '' });
        await refreshMeta();
        const added = draft.value.contacts.find((c) => c.id === data.data?.id) ?? draft.value.contacts.find((c) => c.email === email.toLowerCase());
        form.company_contact_id = added?.id ?? null;
        form.to_email = added?.email ?? email;
        toast.success(t('Contact added'), t('Set as recipient: :email', { email: form.to_email }));
    } catch (e) {
        newContactErrors.value = e.response?.data?.errors ?? {};
        toast.error(t('Contact not added'), errorMessage(e));
    } finally {
        addingContact.value = false;
    }
}
function insertVariable(key) { editor.value?.insertHtml(`{{${key}}}`); }
function insertSignature() { if (props.sender.signature_html) editor.value?.insertHtml(props.sender.signature_html); else toast.info(t('No signature configured'), t('Set it in Settings › Email.')); }

async function submitReview() {
    if (!(await save())) return;
    if (await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/submit`), { success: t('Review requested'), errorTitle: t('Cannot request review') })) refreshMeta();
}
async function decide(decision) {
    if (await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/review`, { decision, comment: reviewComment.value || null }), { success: (d) => d.message, errorTitle: t('Review not saved') })) {
        reviewComment.value = '';
        refreshMeta();
    }
}
async function addComment() {
    if (!comment.value.trim()) return;
    if (await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/comments`, { comment: comment.value }), { success: t('Comment added') })) { comment.value = ''; refreshMeta(); }
}
async function recheck() {
    if (await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/eligibility`), { success: t('Eligibility re-evaluated') })) refreshMeta();
}
async function send() {
    if (!(await confirm({ title: t('Send this email?'), text: t('Version :version will be queued and sent to :email. Eligibility is checked again right before sending.', { version: draft.value.version, email: draft.value.to_email }), confirmLabel: t('Queue for sending') }))) return;
    if (await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/send`), { success: t('Email queued'), errorTitle: t('Not sent') })) refreshMeta();
}
async function attach(id) {
    if (await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/attachments`, { report_version_id: id }), { success: t('Report attached') })) refreshMeta();
}
async function detach(id) {
    if (await apiCall((h) => h.delete(`/email-drafts/${props.draftUuid}/attachments/${id}`), { success: t('Attachment removed') })) refreshMeta();
}
async function restore(version) {
    if (!(await confirm({ title: t('Restore version :version?', { version }), text: t('Its content will be saved as a new version. Current text stays in the history.'), confirmLabel: t('Restore') }))) return;
    if (await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/versions/${version}/restore`), { success: (d) => d.message })) load();
}

// ---- AI assistant (runs in the queue; we poll the AI analysis)
const ACTIONS = [
    ['generate', Sparkles, 'Generate Email', 'First version from the company evidence'],
    ['regenerate', RefreshCw, 'Regenerate', 'A different version'],
    ['improve_tone', Wand2, 'Improve Professional Tone', 'More courteous and professional'],
    ['shorter', Scissors, 'Make Shorter', 'About half the length'],
    ['personalize_findings', ListChecks, 'Personalize with Findings', 'Mention measured findings'],
    ['correct_language', Languages, 'Correct Italian', 'Grammar, spelling and style'],
    ['change_approach', Target, 'Change Sales Approach', 'Use the approach selected below'],
];
let pollTimer = null;
async function runAi(action) {
    if (!(await save())) return;
    const data = await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/assistant`, { action, approach: approach.value }), { errorTitle: t('Assistant unavailable') });
    if (!data) return;
    Object.assign(ai, { uuid: data.data.uuid, action, status: 'queued', result: null, error: null, auto: false });
    pollAi();
}
async function pollAi() {
    clearTimeout(pollTimer);
    try {
        const r = (await http.get(`/ai-analyses/${ai.uuid}`)).data.data;
        ai.status = r.status;
        if (r.status === 'completed' && ai.auto) { await finishAutoGeneration(r.result); return; }
        if (r.status === 'completed') { ai.result = r.result; return; }
        if (r.status === 'failed') { ai.error = r.error_message; return; }
    } catch (e) { ai.error = errorMessage(e); ai.status = 'failed'; return; }
    pollTimer = setTimeout(pollAi, 2500);
}
// The server applies an automatic generation unless the draft was edited meanwhile;
// in that case (or with unsaved typing) it stays as a normal proposal to apply by hand.
async function finishAutoGeneration(result) {
    const before = draft.value?.version;
    if (saveState.value === 'saved') await load();
    if (draft.value?.version !== before) {
        toast.success(t('Email written by the AI'), t('Generated from this company\'s measured evidence. Review it before sending.'));
        (result?.warnings ?? []).forEach((w) => toast.warning(t('Reviewer note'), w));
        Object.assign(ai, { uuid: null, status: null, result: null, auto: false });
        refreshMeta();
    } else {
        Object.assign(ai, { result, auto: false });
    }
}
async function applyAi() {
    const data = await apiCall((h) => h.post(`/email-drafts/${props.draftUuid}/assistant/${ai.uuid}/apply`), { success: (d) => d.message, errorTitle: t('Could not apply') });
    if (!data) return;
    setForm({ subject: data.data.subject, body_html: data.data.body_html });
    (data.data.warnings ?? []).forEach((w) => toast.warning(t('Reviewer note'), w));
    Object.assign(ai, { uuid: null, status: null, result: null });
    refreshMeta();
}
onBeforeUnmount(() => { clearTimeout(pollTimer); clearTimeout(timer); });

const SAVE_LABEL = { saved: 'All changes saved', dirty: 'Unsaved changes', saving: 'Saving…', error: 'Save failed' };
const reviewHistory = computed(() => draft.value?.approvals ?? []);
const canReview = computed(() => can('emails.review') && draft.value?.status === 'pending_review');
const contact = computed(() => draft.value?.contacts.find((c) => c.email === form.to_email));

/** Scrolls to a field of the composer (switching to the editor tab on mobile) and focuses it. */
function goTo(id) {
    mobileTab.value = 'editor';
    nextTick(() => { const el = document.getElementById(id); el?.scrollIntoView({ behavior: 'smooth', block: 'center' }); el?.focus?.({ preventScroll: true }); });
}

/**
 * Sending checklist. Each missing requirement explains what is wrong and links to where it is fixed.
 * `blocking: false` items are warnings (they do not disable the Send button; the server re-checks everything).
 */
const requirements = computed(() => {
    const d = draft.value;
    if (!d) return [];
    const e = d.eligibility;
    const check = (key) => e?.checks?.find((c) => c.key === key);
    const approved = d.approved_version === d.version;
    const bodyText = (form.body_html || '').replace(/<[^>]*>/g, '').trim();
    const items = [];

    items.push(form.to_email
        ? { key: 'recipient', label: t('Recipient'), ok: true, detail: form.to_email }
        : { key: 'recipient', label: t('Recipient'), ok: false, detail: d.contacts.length ? t('Choose who receives the email.') : t('This company has no email recorded.'),
            action: d.contacts.length ? { label: t('Choose recipient'), click: () => goTo('to') } : { label: t('Add an email to the lead'), href: `/leads/${props.company.uuid}?tab=business` } });

    if (!form.subject.trim()) items.push({ key: 'content', label: t('Subject and body'), ok: false, detail: t('The subject is empty.'), action: { label: t('Write the subject'), click: () => goTo('subject') } });
    else if (!bodyText) items.push({ key: 'content', label: t('Subject and body'), ok: false, detail: t('The body is empty.'), action: { label: t('Write the body'), click: () => goTo('subject') } });
    else if (placeholders.value.length) items.push({ key: 'content', label: t('Subject and body'), ok: false, detail: t(':count placeholder(s) to fill: :list', { count: placeholders.value.length, list: placeholders.value.slice(0, 4).join(', ') }), action: { label: t('Go to the editor'), click: () => goTo('subject') } });
    else items.push({ key: 'content', label: t('Subject and body'), ok: true, detail: t('Complete') });

    if (approved) items.push({ key: 'approval', label: t('Human approval'), ok: true, detail: t('Approved by :name', { name: d.approved_by }) });
    else if (d.status === 'pending_review') items.push({ key: 'approval', label: t('Human approval'), ok: false, detail: t('Waiting for a reviewer to approve version :version.', { version: d.version }), action: { label: t('Go to review'), click: () => document.getElementById('review-card')?.scrollIntoView({ behavior: 'smooth', block: 'center' }) } });
    else items.push({ key: 'approval', label: t('Human approval'), ok: false, detail: t('Version :version has not been sent for review yet.', { version: d.version }),
        action: can('emails.submit') && ['draft', 'changes_requested'].includes(d.status) ? { label: t('Request review'), click: submitReview } : null });

    if (!e) {
        items.push({ key: 'optout', label: t('Not unsubscribed or blocked'), ok: false, detail: t('Not evaluated yet.'), action: { label: t('Check now'), click: recheck } });
    } else {
        const optOut = check('not_opted_out');
        const suppressed = check('not_suppressed');
        if (optOut && !optOut.passed) items.push({ key: 'optout', label: t('Not unsubscribed or blocked'), ok: false, detail: t('The recipient asked not to be contacted.') + (optOut.detail ? ` (${optOut.detail})` : ''), action: can('compliance.view') ? { label: t('View opt-outs'), href: '/compliance?tab=opt-outs' } : null });
        else if (suppressed && !suppressed.passed) items.push({ key: 'optout', label: t('Not unsubscribed or blocked'), ok: false, detail: t('Address or domain is in the suppression list.') + (suppressed.detail ? ` (${suppressed.detail})` : ''), action: can('compliance.view') ? { label: t('View suppression list'), href: '/compliance?tab=suppressions' } : null });
        else if (!optOut) items.push({ key: 'optout', label: t('Not unsubscribed or blocked'), ok: false, detail: e.reasons?.join(' ') || t('Not evaluated yet.'), action: { label: t('Check again'), click: recheck } });
        else items.push({ key: 'optout', label: t('Not unsubscribed or blocked'), ok: true, detail: t('No opt-out or suppression for this address') });

        if (props.requireLegalBasis) {
            items.push(e.eligible
                ? { key: 'legal', label: t('Documented legal basis'), ok: true, detail: e.legal_basis }
                : { key: 'legal', label: t('Documented legal basis'), ok: false, detail: e.reasons?.join(' '), action: can('compliance.view') ? { label: t('Record consent or legal review'), href: '/compliance?tab=consents' } : null });
        }
    }

    items.push(props.mailer === 'smtp'
        ? { key: 'smtp', label: t('SMTP server'), ok: true, detail: t('Configured'), blocking: false }
        : { key: 'smtp', label: t('SMTP server'), ok: false, blocking: false, detail: t('The mailer is :mailer: emails are written to the log instead of being delivered.', { mailer: props.mailer }), action: can('integrations.manage') ? { label: t('View integrations'), href: '/integrations' } : null });

    // Sender details live in Settings › Email: only what is missing is asked for.
    const SENDER_LABELS = { sender_company: t('Company name'), footer_email: t('Contact email'), footer_phone: t('Phone'), footer_website: t('Website'), sender_name: t('Sender name') };
    const fixSender = can('settings.manage') ? { label: t('Complete in Settings'), href: '/settings?section=email' } : null;
    const required = props.senderMissing?.required ?? [];
    const recommended = (props.senderMissing?.recommended ?? []).filter((k) => !required.includes(k));
    if (required.length) items.push({ key: 'sender', label: t('Sender details'), ok: false, detail: t('Missing: :list', { list: required.map((k) => SENDER_LABELS[k] ?? k).join(', ') }), action: fixSender });
    else if (recommended.length) items.push({ key: 'sender', label: t('Sender details'), ok: false, blocking: false, detail: t('Recommended to fill in: :list', { list: recommended.map((k) => SENDER_LABELS[k] ?? k).join(', ') }), action: fixSender });
    else items.push({ key: 'sender', label: t('Sender details'), ok: true, detail: t('Complete') });

    return items;
});
const missing = computed(() => requirements.value.filter((r) => !r.ok && r.blocking !== false));
const canSend = computed(() => can('emails.send') && ['approved', 'eligible_for_sending'].includes(draft.value?.status) && !missing.value.length);
</script>

<template>
  <Link class="back-link" :href="`/leads/${company.uuid}`"><ArrowLeft />{{ company.name }}</Link>
  <div v-if="loadError" class="card"><EmptyState :icon="Mail" :title="$t('Could not load the email')" :text="loadError" error /></div>
  <template v-else-if="draft">
    <div class="page-header mb-3">
      <div class="min-w-0">
        <h1>{{ $t('Email Composer') }}</h1>
        <div class="d-flex flex-wrap align-items-center gap-3 mt-2 fs-xs text-2">
          <span class="d-inline-flex align-items-center gap-1"><Building2 style="width:14px" />{{ company.name }}</span>
          <span>Italiano · v{{ draft.version }}</span>
          <StatusBadge :map="EMAIL_STATUS" :value="draft.status" />
          <span :class="{ 'text-warning': saveState === 'dirty', 'text-danger': saveState === 'error', 'text-success': saveState === 'saved' }"><Check v-if="saveState === 'saved'" style="width:13px" /> {{ $t(SAVE_LABEL[saveState]) }}</span>
        </div>
      </div>
      <div class="page-actions">
        <button class="btn btn-white d-none d-xl-inline-flex" :class="{ active: showAi }" @click="showAi = !showAi"><Sparkles />{{ $t('AI Assistant') }}</button>
      </div>
    </div>

    <div v-if="mailer !== 'smtp'" class="callout warning mb-3"><TriangleAlert /><div>{{ $t('The mailer is') }} <strong>{{ mailer }}</strong>{{ $t(': emails are written to the log instead of being delivered.') }} {{ $t('Configure SMTP in') }} <code>.env</code> {{ $t('to send real emails.') }}</div></div>
    <div v-if="!draft.editable" class="callout info mb-3"><Lock /><div>{{ $t('This email is :status and can no longer be edited.', { status: $t(EMAIL_STATUS[draft.status].label).toLowerCase() }) }}</div></div>

    <div class="segmented composer-tabs">
      <button :class="{ active: mobileTab === 'editor' }" @click="mobileTab = 'editor'"><PenLine />{{ $t('Editor') }}</button>
      <button :class="{ active: mobileTab === 'preview' }" @click="mobileTab = 'preview'"><Mail />{{ $t('Preview') }}</button>
      <button :class="{ active: mobileTab === 'ai' }" @click="mobileTab = 'ai'"><Sparkles />{{ $t('Assistant') }}</button>
    </div>

    <div class="composer" :class="{ 'has-ai': showAi }" :data-mtab="mobileTab">
      <!-- ============ EDITOR ============ -->
      <div class="composer-col composer-editor">
        <div class="card">
          <div class="card-header"><div class="card-title"><Mail />{{ $t('Recipient') }}</div></div>
          <div class="card-body recipient-grid">
            <div>
              <label class="form-label" for="to">{{ $t('To') }}</label>
              <select v-if="draft.contacts.length" id="to" class="form-select" :disabled="!editable" :value="contact?.id ?? ''" @change="chooseContact">
                <option value="">{{ $t('— Choose a recorded contact —') }}</option>
                <option v-for="c in draft.contacts" :key="c.id" :value="c.id">{{ c.email }}{{ c.verified ? ' ✓' : '' }}</option>
              </select>
              <form v-else-if="editable && can('leads.update')" class="new-contact" novalidate @submit.prevent="addEmail">
                <div class="fs-2xs text-2 mb-2"><TriangleAlert style="width:13px" /> {{ $t('No email recorded. Add it here: it is saved as a company contact with its source and used as recipient.') }}</div>
                <input id="to" v-model.trim="newContact.value" type="email" class="form-control form-control-sm mb-2" :class="{ 'is-invalid': newContactErrors.value }" placeholder="nome@azienda.it" autocomplete="off">
                <div v-if="newContactErrors.value" class="invalid-feedback d-block mb-2">{{ newContactErrors.value[0] }}</div>
                <div class="d-flex gap-2 mb-2">
                  <select v-model="newContact.source" class="form-select form-select-sm" :aria-label="$t('Source')" style="max-width:45%"><option value="manual">{{ $t('Manual') }}</option><option value="website">{{ $t('Company website') }}</option><option value="phone_call">{{ $t('Phone call') }}</option><option value="business_card">{{ $t('Business card') }}</option></select>
                  <input v-model.trim="newContact.source_reference" class="form-control form-control-sm" :aria-label="$t('Where exactly? (evidence)')" :placeholder="$t('Where exactly? (evidence)')">
                </div>
                <button class="btn btn-primary btn-sm" type="submit" :disabled="!newContact.value || addingContact"><Check />{{ $t('Save and use as recipient') }}</button>
              </form>
              <div v-else class="callout warning"><TriangleAlert /><div>{{ $t('No email recorded.') }} <Link class="link" :href="`/leads/${company.uuid}?tab=business`">{{ $t('Add a contact with its source') }}</Link>.</div></div>
              <div v-if="contact" class="fs-2xs text-2 mt-1">{{ $t('Source: :source', { source: contact.source }) }}<template v-if="contact.source_reference"> — {{ contact.source_reference }}</template></div>
            </div>
            <div><label class="form-label" for="cc">{{ $t('CC') }}</label><input id="cc" v-model="form.cc" class="form-control" :disabled="!editable" :placeholder="$t('comma separated')"></div>
            <div><label class="form-label" for="bcc">{{ $t('BCC') }}</label><input id="bcc" v-model="form.bcc" class="form-control" :disabled="!editable" :placeholder="$t('comma separated')"></div>
            <div><label class="form-label">{{ $t('From') }}</label><div class="fs-xs pt-2">{{ sender.name }} &lt;{{ sender.email || $t('not configured') }}&gt;</div></div>
          </div>
        </div>

        <div class="card editor-card">
          <div class="subject-row"><label for="subject">{{ $t('Subject') }}</label><input id="subject" v-model="form.subject" maxlength="255" :disabled="!editable" :placeholder="$t('Email subject')"></div>
          <RichTextEditor ref="editor" v-model="form.body_html" :disabled="!editable">
            <template #toolbar-end>
              <div class="dropdown d-inline-block">
                <button class="btn btn-ghost btn-sm" data-bs-toggle="dropdown" :disabled="!editable" type="button"><Braces />{{ $t('Variables') }}</button>
                <div class="dropdown-menu dropdown-menu-end"><button v-for="v in variables" :key="v.key" class="dropdown-item" type="button" @click="insertVariable(v.key)">{{ $t(v.label) }}<span class="ms-auto fs-2xs text-3">{{ v.value ? '' : $t('empty') }}</span></button></div>
              </div>
              <button class="btn btn-ghost btn-sm" type="button" :disabled="!editable" @click="insertSignature"><PenLine />{{ $t('Signature') }}</button>
            </template>
          </RichTextEditor>
          <div class="editor-foot">
            <span v-if="placeholders.length" class="ph-warn"><TriangleAlert style="width:13px" />{{ $t(':count placeholder(s) to fill: :list', { count: placeholders.length, list: placeholders.slice(0, 4).join(', ') }) }}</span>
            <span v-else class="ph-ok"><CircleCheck style="width:13px" />{{ $t('No pending placeholders') }}</span>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><div class="card-title"><Paperclip />{{ $t('Attachments') }}</div><span class="fs-2xs text-2">{{ $t('Only generated report PDFs can be attached') }}</span></div>
          <div class="card-body">
            <div v-for="a in draft.attachments" :key="a.id" class="d-flex justify-content-between align-items-center mb-2">
              <span class="attach"><FileText /><span><strong>{{ a.filename }}</strong><small>{{ fmtBytes(a.size) }}</small></span></span>
              <button v-if="editable" class="btn btn-ghost btn-sm text-danger" @click="detach(a.id)"><Trash2 /></button>
            </div>
            <div v-if="editable" class="d-flex flex-wrap gap-2">
              <button v-for="r in draft.available_reports.filter(r => !draft.attachments.some(a => a.report_version_id === r.id))" :key="r.id" class="btn btn-white btn-sm" @click="attach(r.id)"><Paperclip />{{ r.title }} v{{ r.version }}</button>
              <span v-if="!draft.available_reports.length" class="fs-xs text-2">{{ $t('No reports yet.') }} <Link class="link" :href="`/leads/${company.uuid}`">{{ $t('Generate one from the lead profile.') }}</Link></span>
            </div>
          </div>
        </div>
      </div>

      <!-- ============ PREVIEW ============ -->
      <div class="composer-col composer-preview">
        <EmailPreview v-model:device="device" :subject="form.subject" :body="form.body_html" :to="form.to_email" :cc="listToArray(form.cc)" :sender="sender" :branding="branding" :variables="variableValues" :attachments="draft.attachments" />
      </div>

      <!-- ============ AI ASSISTANT ============ -->
      <div v-if="showAi || mobileTab === 'ai'" class="composer-col composer-ai">
        <div class="card ai-card">
          <div class="card-header"><div class="card-title"><Sparkles />{{ $t('AI Email Assistant') }}</div></div>
          <div class="p-3 d-flex flex-column gap-3">
            <div class="ai-actions">
              <button v-for="[key, icon, label, hint] in ACTIONS" :key="key" class="ai-action" :disabled="!editable || ['queued', 'running'].includes(ai.status) || !can('emails.update')" @click="runAi(key)">
                <component :is="icon" :class="{ spin: ai.action === key && ['queued', 'running'].includes(ai.status) }" /><span><strong>{{ $t(label) }}</strong><small>{{ $t(hint) }}</small></span>
              </button>
            </div>
            <div>
              <div class="state-label mb-1 fs-2xs fw-600 text-3 text-uppercase">{{ $t('Sales approach') }}</div>
              <select v-model="approach" class="form-select form-select-sm"><option v-for="(label, key) in assistant.approaches" :key="key" :value="key">{{ $t(label) }}</option></select>
            </div>
            <div v-if="ai.status" class="callout" :class="ai.status === 'failed' ? 'danger' : ai.status === 'completed' ? 'success' : 'info'">
              <component :is="ai.status === 'failed' ? CircleX : ai.status === 'completed' ? CircleCheck : RefreshCw" :class="{ spin: !['failed', 'completed'].includes(ai.status) }" />
              <div class="flex-grow-1">
                <template v-if="ai.status === 'completed'"><strong>{{ $t('Proposal ready:') }}</strong> “{{ ai.result.subject }}”
                  <div v-if="ai.result.first_draft" class="fs-2xs mt-1">{{ $t('Reviewed and rewritten by the AI marketing specialist.') }}</div>
                  <div v-if="ai.result.warnings?.length" class="mt-1">{{ ai.result.warnings.join(' ') }}</div>
                  <div class="d-flex gap-2 mt-2"><button class="btn btn-primary btn-sm" @click="applyAi">{{ $t('Apply to editor') }}</button><button class="btn btn-white btn-sm" @click="Object.assign(ai, { uuid: null, status: null })">{{ $t('Discard') }}</button></div></template>
                <template v-else-if="ai.status === 'failed'">{{ ai.error }}</template>
                <template v-else>{{ ai.auto ? $t('The AI is writing this email from the company\'s measured evidence. The template text will be replaced automatically (about 1 minute).') : $t('The assistant is writing from the company\'s measured evidence…') }}</template>
              </div>
            </div>
            <p class="fs-2xs text-2 mb-0">{{ $t('Texts are generated only from verified data of this company. Every proposal is saved as a new version and must be reviewed by a human before sending.') }}</p>
          </div>
        </div>
      </div>
    </div>

    <!-- ============ COMPLIANCE + REVIEW + VERSIONS ============ -->
    <div class="row g-3 mt-1">
      <div class="col-xl-5">
        <div class="compliance-box h-100">
          <div class="d-flex justify-content-between align-items-center"><div class="card-title"><ShieldCheck />{{ $t('Sending requirements') }}</div><button class="btn btn-white btn-sm" @click="recheck"><RotateCcw />{{ $t('Re-check') }}</button></div>
          <div v-if="missing.length" class="callout warning"><TriangleAlert /><div>{{ $t(':count requirement(s) missing before you can send.', { count: missing.length }) }}</div></div>
          <div v-else class="callout success"><CircleCheck /><div>{{ $t('Everything is ready to send.') }}</div></div>
          <ul class="list-unstyled mb-0 fs-xs d-flex flex-column gap-2">
            <li v-for="r in requirements" :key="r.key" class="d-flex gap-2">
              <component :is="r.ok ? CircleCheck : r.blocking === false ? TriangleAlert : CircleX" :class="r.ok ? 'text-success' : r.blocking === false ? 'text-warning' : 'text-danger'" style="width:15px;flex-shrink:0;margin-top:1px" />
              <div class="min-w-0">
                <strong>{{ r.label }}</strong><span v-if="r.detail" class="text-2"> — {{ r.detail }}</span>
                <div v-if="!r.ok && r.action" class="mt-1">
                  <Link v-if="r.action.href" class="link fw-semibold" :href="r.action.href">{{ r.action.label }} →</Link>
                  <button v-else type="button" class="btn btn-link btn-sm p-0 fw-semibold" @click="r.action.click">{{ r.action.label }} →</button>
                </div>
              </div>
            </li>
          </ul>
          <p v-if="requireLegalBasis" class="fs-2xs text-2 mb-0"><Info style="width:12px" /> {{ $t('Technical verification of an address does not demonstrate authorization for commercial communications (GDPR, art. 130 Codice Privacy).') }}</p>
        </div>
      </div>
      <div class="col-xl-4">
        <div id="review-card" class="card h-100">
          <div class="card-header"><div class="card-title"><MessageSquare />{{ $t('Review') }}</div></div>
          <div class="card-body d-flex flex-column gap-2">
            <template v-if="canReview">
              <textarea v-model="reviewComment" class="form-control form-control-sm" rows="2" :placeholder="$t('Comment (required to reject or request changes)')" maxlength="2000" />
              <div class="d-flex gap-2 flex-wrap">
                <button class="btn btn-success btn-sm" @click="decide('approved')"><CircleCheck />{{ $t('Approve') }}</button>
                <button class="btn btn-white btn-sm" @click="decide('changes_requested')">{{ $t('Request changes') }}</button>
                <button class="btn btn-white btn-sm text-danger" @click="decide('rejected')"><CircleX />{{ $t('Reject') }}</button>
              </div>
              <p v-if="requireReview" class="fs-2xs text-2 mb-0">{{ $t('Four-eyes rule: the author of the last version cannot approve it.') }}</p>
            </template>
            <div class="d-flex gap-2"><input v-model="comment" class="form-control form-control-sm" :placeholder="$t('Add a comment…')" maxlength="2000" @keydown.enter="addComment"><button class="btn btn-white btn-sm" @click="addComment">{{ $t('Add') }}</button></div>
            <ul class="list-unstyled mb-0 fs-xs d-flex flex-column gap-2" style="max-height:220px;overflow:auto">
              <li v-for="(a, i) in reviewHistory" :key="i"><strong>{{ $t(a.decision.replace('_', ' ')) }}</strong> · v{{ a.version }} · {{ a.reviewer ?? '—' }} · <span class="text-2">{{ fmtRelative(a.created_at) }}</span><div v-if="a.comment" class="text-2">“{{ a.comment }}”</div></li>
              <li v-if="!reviewHistory.length" class="text-3">{{ $t('No review activity yet.') }}</li>
            </ul>
          </div>
        </div>
      </div>
      <div class="col-xl-3">
        <div class="card h-100">
          <div class="card-header"><div class="card-title"><History />{{ $t('Versions') }}</div></div>
          <ul class="list-unstyled mb-0 p-3 fs-xs d-flex flex-column gap-2" style="max-height:300px;overflow:auto">
            <li v-for="v in draft.versions" :key="v.version" class="d-flex justify-content-between gap-2">
              <span><strong>v{{ v.version }}</strong> · {{ v.change_source }}<div class="text-2">{{ v.created_by ?? $t('System') }} · {{ fmtDate(v.created_at, true) }}</div></span>
              <button v-if="editable && v.version !== draft.version" class="btn btn-ghost btn-sm" :title="$t('Restore')" @click="restore(v.version)"><RotateCcw /></button>
            </li>
          </ul>
        </div>
      </div>
    </div>

    <div v-if="draft.deliveries.length" class="card mt-3">
      <div class="card-header"><div class="card-title"><Send />{{ $t('Deliveries') }}</div></div>
      <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>{{ $t('Version') }}</th><th>{{ $t('To') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Attempts') }}</th><th>{{ $t('Events') }}</th></tr></thead>
        <tbody><tr v-for="d in draft.deliveries" :key="d.uuid"><td>v{{ d.version }}</td><td>{{ d.to_email }}</td><td><StatusBadge :map="EMAIL_STATUS" :value="d.status" /><div v-if="d.error_message" class="cell-sub text-danger">{{ d.error_message }}</div></td><td>{{ d.attempts }}</td>
          <td class="fs-2xs text-2">{{ d.events.map(e => `${e.event} ${fmtRelative(e.created_at)}`).join(' → ') }}</td></tr></tbody>
      </table></div>
    </div>

    <div class="composer-footer">
      <span class="fs-xs text-2">{{ $t('Version :version · :state', { version: draft.version, state: $t(SAVE_LABEL[saveState]) }) }}</span>
      <div class="d-flex gap-2 flex-wrap">
        <button v-if="editable" class="btn btn-white" :disabled="saveState === 'saving'" @click="save(true)"><Save />{{ $t('Save draft') }}</button>
        <button v-if="can('emails.submit') && ['draft', 'changes_requested'].includes(draft.status)" class="btn btn-primary" @click="submitReview"><Hourglass />{{ $t('Request review') }}</button>
        <button v-if="can('emails.send') && ['approved', 'eligible_for_sending'].includes(draft.status)" class="btn btn-success" :disabled="!canSend" :title="canSend ? '' : missing.map((r) => r.label).join(' · ')" @click="send"><Send />{{ $t('Send') }}</button>
      </div>
    </div>
  </template>
  <div v-else class="skeleton skeleton-block" />
</template>
