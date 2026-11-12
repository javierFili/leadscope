<script setup>
import { onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Search, Inbox, ServerCrash, RotateCcw, Paperclip } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SkeletonRows from '@/Components/SkeletonRows.vue';
import Pagination from '@/Components/Pagination.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { http, apiCall, errorMessage } from '@/utils/http';
import { fmtRelative, fmtDate } from '@/utils/format';
import { EMAIL_STATUS, ELIGIBILITY } from '@/utils/labels';
import { t } from '@/i18n';

const props = defineProps({ box: String, boxes: Object });
useBreadcrumbs(() => [{ label: t('Outreach') }, { label: t(props.boxes[props.box]) }]);
const { can } = usePermissions();
const rows = ref([]);
const deliveries = ref([]);
const meta = ref(null);
const counts = ref({});
const loading = ref(true);
const error = ref(null);
const search = ref('');
const page = ref(1);
const view = ref(props.box === 'history' ? 'deliveries' : 'drafts');

async function load() {
    loading.value = true;
    try {
        if (view.value === 'deliveries') {
            const { data } = await http.get('/email-deliveries', { params: { page: page.value } });
            deliveries.value = data.data; meta.value = data.meta;
        } else {
            const { data } = await http.get('/email-drafts', { params: { box: props.box, search: search.value || undefined, page: page.value } });
            rows.value = data.data; meta.value = data.meta; counts.value = data.meta.counts;
        }
        error.value = null;
    } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; }
}
let timer;
watch(search, () => { clearTimeout(timer); timer = setTimeout(() => { page.value = 1; load(); }, 300); });
watch(view, () => { page.value = 1; load(); });
onMounted(load);
async function retry(d) { if (await apiCall((h) => h.post(`/email-deliveries/${d.uuid}/retry`), { success: t('Delivery re-queued') })) load(); }
const SUB = { drafts: 'Drafts and emails with requested changes.', review: 'Emails waiting for a reviewer decision.', approved: 'Approved emails, eligibility and sending queue.', history: 'Sent, failed and blocked communications.' };
</script>

<template>
  <PageHeader :title="$t(boxes[box])" :subtitle="$t(SUB[box])" />
  <div class="card">
    <div class="ls-tabs px-3">
      <Link v-for="(label, key) in boxes" :key="key" class="ls-tab" :class="{ active: key === box }" :href="`/emails/${key}`">{{ $t(label) }}<span v-if="counts[key] !== undefined" class="count">{{ counts[key] }}</span></Link>
    </div>
    <div class="leads-toolbar">
      <div v-if="view === 'drafts'" class="input-icon leads-search"><Search /><input v-model="search" class="form-control" type="search" :placeholder="$t('Search subject, recipient or company…')"></div>
      <div v-if="box === 'history'" class="segmented ms-auto"><button :class="{ active: view === 'deliveries' }" @click="view = 'deliveries'">{{ $t('Deliveries') }}</button><button :class="{ active: view === 'drafts' }" @click="view = 'drafts'">{{ $t('Emails') }}</button></div>
    </div>
    <div class="table-responsive">
      <table v-if="view === 'drafts'" class="table table-hover align-middle">
        <thead><tr><th>{{ $t('Company') }}</th><th>{{ $t('Subject') }}</th><th>{{ $t('Recipient') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Eligibility') }}</th><th>{{ $t('Version') }}</th><th>{{ $t('Updated') }}</th></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading" :rows="6" :cols="7" />
          <tr v-else-if="error"><td colspan="7"><EmptyState :icon="ServerCrash" :title="$t('Could not load emails')" :text="error" error /></td></tr>
          <tr v-else-if="!rows.length"><td colspan="7"><EmptyState :icon="Inbox" :title="$t('Nothing here')" :text="$t('Prepare an email from a lead profile to start.')" /></td></tr>
          <tr v-for="d in rows" v-else :key="d.uuid">
            <td><Link class="cell-strong text-body text-decoration-none" :href="`/leads/${d.company.uuid}`">{{ d.company.name }}</Link></td>
            <td><Link class="link" :href="`/emails/drafts/${d.uuid}/edit`">{{ d.subject || $t('(no subject)') }}</Link><Paperclip v-if="d.attachments_count" class="ms-1 text-3" style="width:13px" /></td>
            <td class="fs-xs">{{ d.to_email || '—' }}</td>
            <td><StatusBadge :map="EMAIL_STATUS" :value="d.status" /></td>
            <td><StatusBadge v-if="d.eligibility_status" :map="ELIGIBILITY" :value="d.eligibility_status" :dot="false" /><span v-else class="text-3 fs-xs">{{ $t('Not evaluated') }}</span></td>
            <td>v{{ d.version }}</td>
            <td class="text-nowrap fs-xs" :title="fmtDate(d.updated_at, true)">{{ fmtRelative(d.updated_at) }}<div class="text-3">{{ d.updated_by }}</div></td>
          </tr>
        </tbody>
      </table>
      <table v-else class="table align-middle">
        <thead><tr><th>{{ $t('Company') }}</th><th>{{ $t('Recipient') }}</th><th>{{ $t('Subject') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Attempts') }}</th><th>{{ $t('Timeline') }}</th><th /></tr></thead>
        <tbody>
          <SkeletonRows v-if="loading" :rows="6" :cols="7" />
          <tr v-else-if="!deliveries.length"><td colspan="7"><EmptyState :icon="Inbox" :title="$t('No deliveries yet')" /></td></tr>
          <tr v-for="d in deliveries" v-else :key="d.uuid">
            <td><Link v-if="d.company" class="cell-strong text-body text-decoration-none" :href="`/leads/${d.company.uuid}`">{{ d.company.name }}</Link></td>
            <td class="fs-xs">{{ d.to_email }}</td>
            <td><Link class="link" :href="`/emails/drafts/${d.draft_uuid}/edit`">{{ d.subject }}</Link> <span class="text-3 fs-xs">v{{ d.version }}</span></td>
            <td><StatusBadge :map="EMAIL_STATUS" :value="d.status" /><div v-if="d.error_message" class="cell-sub text-danger text-truncate" style="max-width:240px" :title="d.error_message">{{ d.error_message }}</div></td>
            <td>{{ d.attempts }}</td>
            <td class="fs-2xs text-2">{{ d.events.map(e => e.event).join(' → ') }}<div>{{ fmtDate(d.sent_at ?? d.queued_at, true) }}</div></td>
            <td><button v-if="d.status === 'failed' && can('emails.send')" class="btn btn-white btn-sm" @click="retry(d)"><RotateCcw />{{ $t('Retry') }}</button></td>
          </tr>
        </tbody>
      </table>
    </div>
    <Pagination v-if="meta" :meta="meta" @change="(p) => { page = p; load(); }" />
  </div>
</template>
