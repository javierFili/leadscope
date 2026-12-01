<script setup>
import { reactive, ref } from 'vue';
import { Wallet, Save } from 'lucide-vue-next';
import { apiCall } from '@/utils/http';
import { fmtNumber } from '@/utils/format';
import { t } from '@/i18n';

const props = defineProps({ costs: Object, canManage: Boolean, scopes: Array });
const data = ref(props.costs);
const editing = ref(null);
const form = reactive({ monthly_limit_usd: 0, alert_threshold_pct: 70, active: true });
const saving = ref(false);

const usd = (v) => (v === null || v === undefined ? '—' : `$${fmtNumber(v, v < 1 ? 4 : 2)}`);
const tone = (b) => (b.percent === null ? 'neutral' : b.percent >= 100 ? 'danger' : b.percent >= b.alert_pct ? 'warning' : 'success');

function edit(scope) {
    const b = data.value.budgets.find((x) => x.scope === scope);
    Object.assign(form, { monthly_limit_usd: b?.limit ?? 0, alert_threshold_pct: b?.alert_pct ?? 70, active: b?.active ?? true });
    editing.value = scope;
}
async function save() {
    saving.value = true;
    const r = await apiCall((h) => h.put(`/integrations/budgets/${editing.value}`, form), { success: (d) => d.message, errorTitle: t('Budget not saved') });
    saving.value = false;
    if (r?.data) {
        data.value = r.data;
        editing.value = null;
    }
}
const unused = () => (props.scopes || []).filter((s) => !data.value.budgets.some((b) => b.scope === s));
</script>

<template>
  <div class="card mb-3">
    <div class="card-header">
      <div><div class="card-title"><Wallet />{{ $t('Costs and budgets') }} · {{ data.month }}</div>
        <div class="card-subtitle">{{ $t('Estimated from the official prices recorded for each SKU. Paid calls are blocked when a budget is reached; CRM and local features keep working.') }}</div></div>
      <div class="fs-5 fw-semibold">{{ usd(data.total) }}</div>
    </div>
    <div class="card-body">
      <div class="row g-3 mb-3">
        <div v-for="b in data.budgets" :key="b.scope" class="col-md-4">
          <div class="border rounded p-2 h-100" :data-testid="`budget-${b.scope}`">
            <div class="d-flex justify-content-between"><strong>{{ b.scope === 'global' ? $t('Global') : b.scope }}</strong>
              <span :class="`text-${tone(b)}`">{{ b.percent === null ? '—' : `${b.percent}%` }}</span></div>
            <div class="progress my-1" style="height: 6px"><div class="progress-bar" :class="`bg-${tone(b)}`" :style="{ width: `${Math.min(100, b.percent ?? 0)}%` }"></div></div>
            <div class="fs-xs text-2">{{ usd(b.spent) }} / {{ usd(b.limit) }} · {{ $t('alert at :pct%', { pct: b.alert_pct }) }}<span v-if="!b.active"> · {{ $t('inactive') }}</span></div>
            <button v-if="canManage" class="btn btn-link btn-sm p-0" @click="edit(b.scope)">{{ $t('Edit') }}</button>
          </div>
        </div>
        <div v-if="canManage && unused().length" class="col-md-4 d-flex align-items-center">
          <select class="form-select form-select-sm" @change="edit($event.target.value); $event.target.value = ''">
            <option value="">{{ $t('Add budget for…') }}</option>
            <option v-for="s in unused()" :key="s" :value="s">{{ s }}</option>
          </select>
        </div>
      </div>

      <form v-if="editing" class="row g-2 align-items-end mb-3" @submit.prevent="save">
        <div class="col-md-3"><label class="form-label">{{ $t('Monthly limit (USD) for :scope', { scope: editing }) }}</label><input v-model.number="form.monthly_limit_usd" type="number" min="0" step="0.01" class="form-control form-control-sm"></div>
        <div class="col-md-3"><label class="form-label">{{ $t('Alert threshold (%)') }}</label><input v-model.number="form.alert_threshold_pct" type="number" min="1" max="100" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-check"><input v-model="form.active" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Active') }}</span></label></div>
        <div class="col-md-4 d-flex gap-2"><button class="btn btn-primary btn-sm" :disabled="saving"><Save />{{ $t('Save') }}</button><button type="button" class="btn btn-light btn-sm" @click="editing = null">{{ $t('Cancel') }}</button></div>
      </form>

      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>{{ $t('Provider') }}</th><th>SKU</th><th class="text-end">{{ $t('Quantity') }}</th><th class="text-end">{{ $t('Calls') }}</th><th class="text-end">{{ $t('Cost') }}</th></tr></thead>
          <tbody>
            <tr v-for="r in data.by_sku" :key="`${r.provider}-${r.sku}-${r.unit}`">
              <td>{{ r.provider }}</td><td><code>{{ r.sku || $t('(no SKU)') }}</code> <span class="text-2 fs-xs">{{ $t(r.unit) }}</span></td>
              <td class="text-end">{{ fmtNumber(r.quantity) }}</td><td class="text-end">{{ fmtNumber(r.calls) }}</td><td class="text-end">{{ usd(r.cost) }}</td>
            </tr>
            <tr v-if="!data.by_sku.length"><td colspan="5" class="text-center text-2">{{ $t('No paid usage this month.') }}</td></tr>
          </tbody>
        </table>
      </div>
      <div v-if="data.unpriced_rows" class="fs-xs text-2 mt-2">{{ $t(':count usage rows have no price (cost unknown, not counted as zero).', { count: data.unpriced_rows }) }}</div>
    </div>
  </div>
</template>
