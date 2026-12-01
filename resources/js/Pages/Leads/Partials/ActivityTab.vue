<script setup>
import { inject, onMounted, reactive, ref } from 'vue';
import { Plus, Briefcase, ListTodo, Send } from 'lucide-vue-next';
import StatusBadge from '@/Components/StatusBadge.vue';
import Modal from '@/Components/Modal.vue';
import DealPanel from '@/Components/crm/DealPanel.vue';
import NewDealModal from '@/Components/crm/NewDealModal.vue';
import { http, apiCall } from '@/utils/http';
import { usePermissions } from '@/composables/usePermissions';
import { fmtDate, fmtNumber, fmtRelative } from '@/utils/format';
import { DEAL_STAGE, ACTIVITY_TYPE } from '@/utils/labels';
import { t } from '@/i18n';

// CRM block of the company file: deals, activities (calls, notes, tasks…) and real communications.
const props = defineProps({ crmOptions: { type: Object, required: true } });
const { company, reload } = inject('lead');
const { can } = usePermissions();
const data = ref(null);
async function load() { data.value = (await http.get(`/companies/${company.uuid}/crm`).catch(() => null))?.data?.data ?? { deals: [], activities: [], communications: [] }; }
onMounted(load);

const selected = ref(null);
const creating = ref(false);
function changed() { load(); reload(); }
const act = reactive({ type: 'note', subject: '', body: '', due_at: '' });
async function addActivity() {
    const ok = await apiCall((h) => h.post('/crm/activities', { company: company.uuid, type: act.type, subject: act.subject, body: act.body || null, due_at: act.due_at || null }), { success: t('Activity recorded') });
    if (ok) { Object.assign(act, { subject: '', body: '', due_at: '' }); load(); }
}
</script>

<template>
  <div v-if="!data" class="skeleton skeleton-block" />
  <div v-else class="profile-grid even">
    <div class="d-flex flex-column gap-3">
      <div class="card">
        <div class="card-header"><div class="card-title"><Briefcase />{{ $t('Deals') }}</div><button v-if="can('crm.manage')" class="btn btn-white btn-sm" @click="creating = true"><Plus />{{ $t('New deal') }}</button></div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <tbody>
              <tr v-for="d in data.deals" :key="d.uuid" role="button" @click="selected = d.uuid">
                <td><span class="cell-strong">{{ d.title }}</span><div class="cell-sub">{{ d.owner?.name ?? '—' }} · {{ fmtRelative(d.updated_at) }}</div></td>
                <td><StatusBadge :map="DEAL_STAGE" :value="d.stage" /><div v-if="d.suggested_stage" class="fs-2xs text-info">{{ $t('Suggestion pending') }}</div></td>
                <td class="text-end fs-xs">{{ d.won_amount !== null ? `${fmtNumber(d.won_amount, 2)} ${d.currency}` : d.estimated_amount !== null ? `~${fmtNumber(d.estimated_amount, 2)} ${d.currency}` : '' }}</td>
              </tr>
              <tr v-if="!data.deals.length"><td class="fs-xs text-2 text-center py-3">{{ $t('No deals for this company.') }}</td></tr>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><div class="card-title"><Send />{{ $t('Communications') }}</div><span class="fs-2xs text-2">{{ $t('Contacts that really happened') }}</span></div>
        <ul class="list-unstyled mb-0 p-3 fs-xs">
          <li v-for="c in data.communications" :key="c.id" class="py-1">{{ fmtDate(c.occurred_at, true) }} · {{ c.channel }} · {{ c.summary }}<span class="text-2"> · {{ c.recorded_by ?? $t('System') }}</span></li>
          <li v-if="!data.communications.length" class="text-2">{{ $t('No contact has been made yet.') }}</li>
        </ul>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><div class="card-title"><ListTodo />{{ $t('Activity') }}</div></div>
      <div class="card-body">
        <form v-if="can('crm.manage')" class="row g-2 mb-3" @submit.prevent="addActivity">
          <div class="col-4"><select v-model="act.type" class="form-select form-select-sm" :aria-label="$t('Type')"><option v-for="k in crmOptions.activityTypes" :key="k" :value="k">{{ $t(ACTIVITY_TYPE[k] ?? k) }}</option></select></div>
          <div class="col-8"><input v-model="act.subject" class="form-control form-control-sm" required maxlength="255" :placeholder="$t('Subject')"></div>
          <div class="col-12"><textarea v-model="act.body" rows="2" class="form-control form-control-sm" maxlength="5000" :placeholder="$t('Notes (optional)')" /></div>
          <div class="col-8"><input v-model="act.due_at" type="datetime-local" class="form-control form-control-sm" :title="$t('Due date: leave empty to record it as done now')"></div>
          <div class="col-4"><button class="btn btn-primary btn-sm w-100" type="submit">{{ act.due_at ? $t('Schedule') : $t('Record') }}</button></div>
        </form>
        <ul class="list-unstyled mb-0">
          <li v-for="a in data.activities" :key="a.uuid" class="border-bottom py-2">
            <div class="fs-sm"><strong>{{ $t(ACTIVITY_TYPE[a.type] ?? a.type) }}</strong> · {{ a.subject }}<span v-if="a.automatic" class="badge badge-soft-neutral ms-1">{{ $t('Automatic') }}</span></div>
            <div v-if="a.body" class="fs-xs text-2 text-pre-line">{{ a.body }}</div>
            <div class="fs-2xs text-2">{{ a.user ?? $t('System') }} · <template v-if="a.done_at">{{ fmtRelative(a.done_at) }}</template><span v-else :class="{ 'text-danger fw-semibold': a.overdue }">{{ $t('due') }} {{ fmtDate(a.due_at, true) }}</span><template v-if="a.deal"> · {{ a.deal.title }}</template></div>
          </li>
          <li v-if="!data.activities.length" class="fs-xs text-2">{{ $t('No activities yet.') }}</li>
        </ul>
      </div>
    </div>
  </div>
  <Modal :open="!!selected" size="xl" :title="$t('Deal')" @close="selected = null">
    <DealPanel v-if="selected" :uuid="selected" :options="crmOptions" @changed="changed" @deleted="selected = null; changed()" />
  </Modal>
  <NewDealModal :open="creating" :options="crmOptions" :company="company" @close="creating = false" @created="(d) => { creating = false; changed(); selected = d.uuid; }" />
</template>
