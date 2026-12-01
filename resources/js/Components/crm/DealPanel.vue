<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, CalendarPlus, CircleCheck, FileText, Download, Lightbulb, ListTodo, Send, Trash2, Trophy, XCircle, History } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import RichTextEditor from '@/Components/RichTextEditor.vue';
import { http, apiCall } from '@/utils/http';
import { usePermissions } from '@/composables/usePermissions';
import { fmtDate, fmtNumber, fmtRelative } from '@/utils/format';
import { DEAL_STAGE, LOST_REASON, ACTIVITY_TYPE, MEETING_CHANNEL, MEETING_OUTCOME, PROPOSAL_STATUS } from '@/utils/labels';
import { t } from '@/i18n';

// Full view of one deal: stage, outcome, suggestion, activities, meetings, proposals, communications and history.
const props = defineProps({ uuid: { type: String, required: true }, options: { type: Object, required: true } });
const emit = defineEmits(['changed', 'deleted']);
const { can } = usePermissions();
const manage = computed(() => can('crm.manage'));

const deal = ref(null);
async function load() { deal.value = (await http.get(`/deals/${props.uuid}`)).data.data; }
onMounted(load);
watch(() => props.uuid, load);
function changed(data) { if (data?.data?.uuid) deal.value = data.data; emit('changed'); }

// Details
const edit = reactive({});
watch(deal, (d) => d && Object.assign(edit, {
    title: d.title, owner_id: d.owner?.id ?? null, estimated_amount: d.estimated_amount, currency: d.currency,
    probability: d.probability, expected_close_date: d.expected_close_date, source: d.source,
}), { immediate: true });
async function saveDetails() {
    const payload = { ...edit, estimated_amount: edit.estimated_amount === '' ? null : edit.estimated_amount, probability: edit.probability === '' ? null : edit.probability };
    changed(await apiCall((h) => h.patch(`/deals/${props.uuid}`, payload), { success: t('Deal updated') }));
}

// Stage
const closing = ref(null); // 'won' | 'lost' | stage value needing a reason
const stageForm = reactive({ stage: '', reason: '', lost_reason: '', lost_notes: '', won_amount: '' });
function askStage(stage) {
    Object.assign(stageForm, { stage, reason: '', lost_reason: '', lost_notes: '', won_amount: '' });
    closing.value = stage;
}
async function moveStage() {
    const p = { stage: stageForm.stage, reason: stageForm.reason || null };
    if (stageForm.stage === 'lost') Object.assign(p, { lost_reason: stageForm.lost_reason, lost_notes: stageForm.lost_notes || null });
    if (stageForm.stage === 'won') p.won_amount = stageForm.won_amount;
    const data = await apiCall((h) => h.post(`/deals/${props.uuid}/stage`, p), { success: t('Stage updated') });
    if (data) { closing.value = null; changed(data); }
}
async function suggestion(action) { changed(await apiCall((h) => h.post(`/deals/${props.uuid}/suggestion/${action}`))); }
async function remove() {
    if (!window.confirm(t('Delete this deal? Its activities stay in the company history.'))) return;
    if (await apiCall((h) => h.delete(`/deals/${props.uuid}`), { success: t('Deal deleted') })) emit('deleted');
}

// Activities
const act = reactive({ type: 'call', subject: '', body: '', due_at: '', direction: '' });
async function addActivity() {
    const data = await apiCall((h) => h.post('/crm/activities', { company: deal.value.company.uuid, deal: props.uuid, type: act.type, subject: act.subject, body: act.body || null, due_at: act.due_at || null, direction: act.direction || null }), { success: t('Activity recorded') });
    if (data) { Object.assign(act, { subject: '', body: '', due_at: '' }); await load(); emit('changed'); }
}
async function completeActivity(a) { if (await apiCall((h) => h.post(`/crm/activities/${a.uuid}/complete`))) { await load(); emit('changed'); } }

// Meetings
const meetingModal = ref(null); // null | 'new' | meeting
const mt = reactive({});
function openMeeting(m = null) {
    meetingModal.value = m ?? 'new';
    Object.assign(mt, { scheduled_at: m?.scheduled_at ? m.scheduled_at.slice(0, 16) : '', duration_min: m?.duration_min ?? 30, channel: m?.channel ?? 'video', location: m?.location ?? '', agenda: m?.agenda ?? '', notes: m?.notes ?? '', outcome: m?.outcome ?? '' });
}
async function saveMeeting() {
    const p = { ...mt, outcome: mt.outcome || null };
    const isNew = meetingModal.value === 'new';
    const data = await apiCall((h) => (isNew ? h.post(`/deals/${props.uuid}/meetings`, p) : h.patch(`/meetings/${meetingModal.value.uuid}`, p)), { success: isNew ? t('Meeting scheduled') : t('Meeting updated') });
    if (data) { meetingModal.value = null; await load(); emit('changed'); }
}

// Proposals
const proposalModal = ref(null);
const pr = reactive({});
function openProposal(p = null) {
    proposalModal.value = p ?? 'new';
    Object.assign(pr, { title: p?.title ?? `${t('Proposal')} — ${deal.value.company?.name ?? ''}`, amount: p?.amount ?? deal.value.estimated_amount ?? '', currency: p?.currency ?? deal.value.currency, body_html: p?.body_html ?? '' });
}
async function saveProposal() {
    const p = { ...pr, amount: pr.amount === '' ? null : pr.amount };
    const isNew = proposalModal.value === 'new';
    const data = await apiCall((h) => (isNew ? h.post(`/deals/${props.uuid}/proposals`, p) : h.patch(`/proposals/${proposalModal.value.uuid}`, p)), { success: t('Proposal saved') });
    if (data) { proposalModal.value = null; await load(); }
}
async function proposalStatus(p, status) {
    if (await apiCall((h) => h.post(`/proposals/${p.uuid}/status`, { status }), { success: t('Proposal updated') })) { await load(); emit('changed'); }
}

const nextStages = computed(() => props.options.stages.filter((s) => !['won', 'lost'].includes(s.value) && s.value !== deal.value?.stage));
const money = (v, c) => (v === null || v === undefined ? '—' : `${fmtNumber(v, 2)} ${c}`);
</script>

<template>
  <div v-if="!deal" class="skeleton skeleton-block" />
  <div v-else class="deal-panel">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <StatusBadge :map="DEAL_STAGE" :value="deal.stage" />
      <Link v-if="deal.company" class="link fw-semibold" :href="`/leads/${deal.company.uuid}?tab=activity`">{{ deal.company.name }}</Link>
      <span v-if="deal.company?.city" class="fs-xs text-2">{{ deal.company.city }} · {{ deal.company.country }}</span>
      <span v-if="deal.created_by_backfill" class="badge badge-soft-neutral">{{ $t('Migrated') }}</span>
      <div v-if="manage" class="ms-auto d-flex gap-2">
        <template v-if="deal.open">
          <div class="dropdown">
            <button class="btn btn-white btn-sm" data-bs-toggle="dropdown"><ArrowRight />{{ $t('Move to…') }}</button>
            <div class="dropdown-menu"><button v-for="s in nextStages" :key="s.value" class="dropdown-item" @click="askStage(s.value)">{{ $t(s.label) }}</button></div>
          </div>
          <button class="btn btn-success btn-sm" @click="askStage('won')"><Trophy />{{ $t('Won') }}</button>
          <button class="btn btn-white btn-sm text-danger" @click="askStage('lost')"><XCircle />{{ $t('Lost') }}</button>
        </template>
        <button v-else class="btn btn-white btn-sm" @click="askStage('negotiation')">{{ $t('Reopen') }}</button>
        <button class="btn btn-ghost btn-sm text-danger" :title="$t('Delete')" @click="remove"><Trash2 /></button>
      </div>
    </div>

    <div v-if="deal.suggested_stage" class="callout info mb-3"><Lightbulb /><div class="flex-grow-1">
      {{ $t('Suggested stage: :stage', { stage: $t(DEAL_STAGE[deal.suggested_stage]?.label ?? deal.suggested_stage) }) }}<span v-if="deal.suggested_reason" class="text-2"> · {{ deal.suggested_reason }}</span>
      <div v-if="manage" class="mt-2 d-flex gap-2"><button class="btn btn-primary btn-sm" @click="suggestion('accept')">{{ $t('Confirm') }}</button><button class="btn btn-white btn-sm" @click="suggestion('dismiss')">{{ $t('Dismiss') }}</button></div>
    </div></div>

    <div v-if="deal.stage === 'won'" class="callout success mb-3"><Trophy /><div>{{ $t('Won :date · real amount :amount', { date: fmtDate(deal.won_at), amount: money(deal.won_amount, deal.currency) }) }}<span v-if="deal.won_amount === null"> ({{ $t('unknown') }})</span></div></div>
    <div v-if="deal.stage === 'lost'" class="callout danger mb-3"><XCircle /><div>{{ $t('Lost :date · :reason', { date: fmtDate(deal.lost_at), reason: $t(LOST_REASON[deal.lost_reason] ?? deal.lost_reason ?? '—') }) }}<div v-if="deal.lost_notes" class="fs-xs">{{ deal.lost_notes }}</div></div></div>

    <form class="row g-2 mb-3" @submit.prevent="saveDetails">
      <div class="col-md-6"><label class="form-label">{{ $t('Title') }}</label><input v-model="edit.title" class="form-control form-control-sm" maxlength="200" :disabled="!manage"></div>
      <div class="col-md-3"><label class="form-label">{{ $t('Owner') }}</label><select v-model="edit.owner_id" class="form-select form-select-sm" :disabled="!manage"><option :value="null">—</option><option v-for="u in options.users" :key="u.id" :value="u.id">{{ u.name }}</option></select></div>
      <div class="col-md-3"><label class="form-label">{{ $t('Source') }}</label><input v-model="edit.source" class="form-control form-control-sm" maxlength="40" :disabled="!manage"></div>
      <div class="col-md-3"><label class="form-label">{{ $t('Estimated amount') }}</label><input v-model="edit.estimated_amount" type="number" min="0" step="0.01" class="form-control form-control-sm" :disabled="!manage"></div>
      <div class="col-md-2"><label class="form-label">{{ $t('Currency') }}</label><select v-model="edit.currency" class="form-select form-select-sm" :disabled="!manage"><option v-for="c in options.currencies" :key="c">{{ c }}</option></select></div>
      <div class="col-md-2"><label class="form-label">{{ $t('Probability %') }}</label><input v-model="edit.probability" type="number" min="0" max="100" class="form-control form-control-sm" :disabled="!manage"></div>
      <div class="col-md-3"><label class="form-label">{{ $t('Expected close') }}</label><input v-model="edit.expected_close_date" type="date" class="form-control form-control-sm" :disabled="!manage"></div>
      <div class="col-md-2 d-flex align-items-end"><button v-if="manage" class="btn btn-white btn-sm w-100" type="submit">{{ $t('Save') }}</button></div>
      <div class="col-12 fs-xs text-2">{{ $t('Next activity') }}: {{ deal.next_activity_at ? fmtDate(deal.next_activity_at, true) : $t('none scheduled') }}</div>
    </form>

    <div class="row g-3">
      <div class="col-lg-7">
        <h6 class="d-flex align-items-center gap-1"><ListTodo />{{ $t('Activities') }}</h6>
        <form v-if="manage" class="row g-2 mb-2" @submit.prevent="addActivity">
          <div class="col-4"><select v-model="act.type" class="form-select form-select-sm" :aria-label="$t('Type')"><option v-for="k in options.activityTypes" :key="k" :value="k">{{ $t(ACTIVITY_TYPE[k] ?? k) }}</option></select></div>
          <div class="col-8"><input v-model="act.subject" class="form-control form-control-sm" required maxlength="255" :placeholder="$t('Subject')"></div>
          <div class="col-12"><textarea v-model="act.body" rows="2" class="form-control form-control-sm" maxlength="5000" :placeholder="$t('Notes (optional)')" /></div>
          <div class="col-6"><input v-model="act.due_at" type="datetime-local" class="form-control form-control-sm" :title="$t('Due date: leave empty to record it as done now')"></div>
          <div class="col-3"><select v-model="act.direction" class="form-select form-select-sm" :aria-label="$t('Direction')"><option value="">{{ $t('Auto') }}</option><option value="outbound">{{ $t('Outbound') }}</option><option value="inbound">{{ $t('Inbound') }}</option><option value="internal">{{ $t('Internal') }}</option></select></div>
          <div class="col-3"><button class="btn btn-primary btn-sm w-100" type="submit">{{ act.due_at ? $t('Schedule') : $t('Record') }}</button></div>
        </form>
        <ul class="list-unstyled mb-3">
          <li v-for="a in deal.activities" :key="a.uuid" class="border-bottom py-2 d-flex gap-2">
            <div class="flex-grow-1 min-w-0">
              <div class="fs-sm"><strong>{{ $t(ACTIVITY_TYPE[a.type] ?? a.type) }}</strong> · {{ a.subject }}<span v-if="a.automatic" class="badge badge-soft-neutral ms-1">{{ $t('Automatic') }}</span></div>
              <div v-if="a.body" class="fs-xs text-2 text-pre-line">{{ a.body }}</div>
              <div class="fs-2xs text-2">{{ a.user ?? $t('System') }} · <template v-if="a.done_at">{{ $t('done') }} {{ fmtRelative(a.done_at) }}</template><span v-else :class="{ 'text-danger fw-semibold': a.overdue }">{{ $t('due') }} {{ fmtDate(a.due_at, true) }}</span><template v-if="a.outcome"> · {{ a.outcome }}</template></div>
            </div>
            <button v-if="manage && !a.done_at" class="btn btn-ghost btn-sm text-success" :title="$t('Mark as done')" @click="completeActivity(a)"><CircleCheck /></button>
          </li>
          <li v-if="!deal.activities.length" class="fs-xs text-2">{{ $t('No activities yet.') }}</li>
        </ul>

        <h6 class="d-flex align-items-center gap-1"><Send />{{ $t('Communications') }}</h6>
        <ul class="list-unstyled fs-xs mb-0">
          <li v-for="c in deal.communications" :key="c.id" class="py-1">{{ fmtDate(c.occurred_at, true) }} · {{ c.channel }} · {{ c.summary }}<span v-if="c.approval_reference" class="text-2"> · {{ c.approval_reference }}</span></li>
          <li v-if="!deal.communications.length" class="text-2">{{ $t('No contact has been made yet.') }}</li>
        </ul>
      </div>
      <div class="col-lg-5">
        <h6 class="d-flex align-items-center gap-1"><CalendarPlus />{{ $t('Meetings') }}<button v-if="manage" class="btn btn-white btn-sm ms-auto" @click="openMeeting()">{{ $t('Schedule') }}</button></h6>
        <ul class="list-unstyled fs-xs mb-3">
          <li v-for="m in deal.meetings" :key="m.uuid" class="py-1 d-flex justify-content-between gap-2">
            <span>{{ fmtDate(m.scheduled_at, true) }} · {{ $t(MEETING_CHANNEL[m.channel] ?? m.channel) }}<template v-if="m.outcome"> · <strong>{{ $t(MEETING_OUTCOME[m.outcome]) }}</strong></template></span>
            <button v-if="manage" class="btn btn-ghost btn-sm" @click="openMeeting(m)">{{ $t('Edit') }}</button>
          </li>
          <li v-if="!deal.meetings.length" class="text-2">{{ $t('No meetings.') }}</li>
        </ul>

        <h6 class="d-flex align-items-center gap-1"><FileText />{{ $t('Proposals') }}<button v-if="manage" class="btn btn-white btn-sm ms-auto" @click="openProposal()">{{ $t('New version') }}</button></h6>
        <ul class="list-unstyled fs-xs mb-3">
          <li v-for="p in deal.proposals" :key="p.uuid" class="py-1">
            <div class="d-flex align-items-center gap-2"><strong>v{{ p.version }}</strong><span class="text-truncate">{{ p.title }}</span><StatusBadge :map="PROPOSAL_STATUS" :value="p.status" class="ms-auto" /></div>
            <div class="d-flex gap-1 mt-1">
              <span class="text-2 me-auto">{{ money(p.amount, p.currency) }}</span>
              <a class="btn btn-ghost btn-sm" :href="`/api/v1/proposals/${p.uuid}/pdf`" :title="$t('Download PDF')"><Download /></a>
              <template v-if="manage">
                <button v-if="p.status === 'draft'" class="btn btn-ghost btn-sm" @click="openProposal(p)">{{ $t('Edit') }}</button>
                <button v-if="p.status === 'draft'" class="btn btn-ghost btn-sm" @click="proposalStatus(p, 'sent')">{{ $t('Mark as sent') }}</button>
                <button v-if="p.status === 'sent'" class="btn btn-ghost btn-sm text-success" @click="proposalStatus(p, 'accepted')">{{ $t('Accepted') }}</button>
                <button v-if="p.status === 'sent'" class="btn btn-ghost btn-sm text-danger" @click="proposalStatus(p, 'rejected')">{{ $t('Rejected') }}</button>
              </template>
            </div>
          </li>
          <li v-if="!deal.proposals.length" class="text-2">{{ $t('No proposals.') }}</li>
        </ul>

        <h6 class="d-flex align-items-center gap-1"><History />{{ $t('Stage history') }}</h6>
        <ul class="list-unstyled fs-xs mb-0">
          <li v-for="(h, i) in deal.history" :key="i" class="py-1">
            <template v-if="h.from">{{ $t(DEAL_STAGE[h.from]?.label ?? h.from) }} → </template><strong>{{ $t(DEAL_STAGE[h.to]?.label ?? h.to) }}</strong>
            <div class="text-2">{{ h.automatic ? $t('Automatic') : (h.user ?? $t('System')) }} · {{ fmtDate(h.created_at, true) }}<template v-if="h.reason"> · {{ h.reason }}</template></div>
          </li>
        </ul>
      </div>
    </div>

    <Modal :open="!!closing" :title="closing === 'won' ? $t('Mark deal as won') : closing === 'lost' ? $t('Mark deal as lost') : $t('Move to :stage', { stage: $t(DEAL_STAGE[closing]?.label ?? '') })" @close="closing = null">
      <form id="stage-form" class="row g-3" @submit.prevent="moveStage">
        <div v-if="closing === 'won'" class="col-12"><label class="form-label">{{ $t('Real amount won') }} ({{ deal.currency }})</label><input v-model="stageForm.won_amount" type="number" min="0" step="0.01" required class="form-control"><div class="form-text">{{ $t('The real revenue, not the estimate. Enter 0 if it was free.') }}</div></div>
        <template v-if="closing === 'lost'">
          <div class="col-12"><label class="form-label">{{ $t('Lost reason') }}</label><select v-model="stageForm.lost_reason" class="form-select" required><option value="" disabled>—</option><option v-for="r in options.lostReasons" :key="r.value" :value="r.value">{{ $t(r.label) }}</option></select></div>
          <div class="col-12"><label class="form-label">{{ $t('Notes') }}</label><textarea v-model="stageForm.lost_notes" rows="2" class="form-control" maxlength="2000" /></div>
        </template>
        <div class="col-12"><label class="form-label">{{ $t('Comment (optional)') }}</label><input v-model="stageForm.reason" class="form-control" maxlength="500"></div>
      </form>
      <template #footer><button class="btn btn-white" @click="closing = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="stage-form">{{ $t('Confirm') }}</button></template>
    </Modal>

    <Modal :open="!!meetingModal" :title="meetingModal === 'new' ? $t('Schedule meeting') : $t('Edit meeting')" @close="meetingModal = null">
      <form id="meeting-form" class="row g-3" @submit.prevent="saveMeeting">
        <div class="col-md-7"><label class="form-label">{{ $t('Date and time') }}</label><input v-model="mt.scheduled_at" type="datetime-local" required class="form-control"></div>
        <div class="col-md-5"><label class="form-label">{{ $t('Duration (min)') }}</label><input v-model="mt.duration_min" type="number" min="5" max="600" class="form-control"></div>
        <div class="col-md-5"><label class="form-label">{{ $t('Channel') }}</label><select v-model="mt.channel" class="form-select"><option v-for="(l, k) in MEETING_CHANNEL" :key="k" :value="k">{{ $t(l) }}</option></select></div>
        <div class="col-md-7"><label class="form-label">{{ $t('Place or link') }}</label><input v-model="mt.location" class="form-control" maxlength="500"></div>
        <div class="col-12"><label class="form-label">{{ $t('Agenda') }}</label><textarea v-model="mt.agenda" rows="2" class="form-control" /></div>
        <template v-if="meetingModal !== 'new'">
          <div class="col-12"><label class="form-label">{{ $t('Notes') }}</label><textarea v-model="mt.notes" rows="3" class="form-control" /></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Outcome') }}</label><select v-model="mt.outcome" class="form-select"><option value="">{{ $t('Pending') }}</option><option v-for="(l, k) in MEETING_OUTCOME" :key="k" :value="k">{{ $t(l) }}</option></select></div>
        </template>
      </form>
      <template #footer><button class="btn btn-white" @click="meetingModal = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="meeting-form">{{ $t('Save') }}</button></template>
    </Modal>

    <Modal :open="!!proposalModal" size="lg" :title="proposalModal === 'new' ? $t('New proposal version') : $t('Edit proposal')" :subtitle="$t('Written by you. Sending happens outside the app: mark it as sent afterwards.')" @close="proposalModal = null">
      <form id="proposal-form" class="row g-3" @submit.prevent="saveProposal">
        <div class="col-12"><label class="form-label">{{ $t('Title') }}</label><input v-model="pr.title" required maxlength="200" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">{{ $t('Amount') }}</label><input v-model="pr.amount" type="number" min="0" step="0.01" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">{{ $t('Currency') }}</label><select v-model="pr.currency" class="form-select"><option v-for="c in options.currencies" :key="c">{{ c }}</option></select></div>
        <div class="col-12"><div class="border rounded"><RichTextEditor v-model="pr.body_html" :label="$t('Proposal body')" /></div></div>
      </form>
      <template #footer><button class="btn btn-white" @click="proposalModal = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="proposal-form">{{ $t('Save') }}</button></template>
    </Modal>
  </div>
</template>
