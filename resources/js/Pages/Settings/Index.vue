<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import { Settings, Radar, Cpu, ScanSearch, Mail, Gauge, KeyRound, Save, Info, FileCode } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import RichTextEditor from '@/Components/RichTextEditor.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { http, apiCall } from '@/utils/http';
import { fmtDate } from '@/utils/format';
import { t } from '@/i18n';

const props = defineProps({ values: Object, options: Object, secrets: Object, mail: Object });
useBreadcrumbs(() => [{ label: t('System') }, { label: t('Settings') }]);
const SECTIONS = [['general', 'General', Settings], ['discovery', 'Discovery', Radar], ['ai', 'AI', Cpu], ['website_analysis', 'Website Analysis', ScanSearch], ['email', 'Email', Mail], ['scoring', 'Scoring', Gauge]];
const initialSection = new URLSearchParams(window.location.search).get('section'); // deep links, e.g. ?section=...
const section = ref(SECTIONS.some(([k]) => k === initialSection) ? initialSection : 'general');
const forms = Object.fromEntries(Object.entries(props.values).map(([g, v]) => [g, useForm({ ...v })]));
function save(group) { forms[group].patch(`/settings/${group}`, { preserveScroll: true }); }

const profiles = ref(null);
const prompts = ref([]);
onMounted(async () => {
    profiles.value = (await http.get('/scoring/profiles')).data.data;
    prompts.value = (await http.get('/ai/prompt-versions').catch(() => ({ data: { data: [] } }))).data.data;
});
const weightSum = (type) => profiles.value?.[type].rules.reduce((s, r) => s + Number(r.weight), 0) ?? 0;
async function saveWeights(type) {
    const weights = Object.fromEntries(profiles.value[type].rules.map((r) => [r.factor, Number(r.weight)]));
    const data = await apiCall((h) => h.put(`/scoring/profiles/${type}`, { weights }), { success: (d) => d.message, errorTitle: t('Weights not saved') });
    if (data) profiles.value[type] = data.data;
}
const err = (g, k) => forms[g].errors[k];
</script>

<template>
  <PageHeader :title="$t('Settings')" :subtitle="$t('Non-secret configuration. API keys and passwords stay in .env and are never shown here.')" />
  <div class="row g-3">
    <div class="col-lg-3">
      <div class="card"><nav class="p-2 d-flex flex-column gap-1">
        <button v-for="[k, l, icon] in SECTIONS" :key="k" class="btn btn-ghost justify-content-start" :class="{ active: section === k, 'btn-white': section === k }" @click="section = k"><component :is="icon" />{{ $t(l) }}</button>
      </nav></div>
      <div class="card mt-3"><div class="card-header"><div class="card-title"><KeyRound />{{ $t('Secrets (.env)') }}</div></div>
        <ul class="list-unstyled p-3 mb-0 fs-xs d-flex flex-column gap-1"><li v-for="(set, name) in secrets" :key="name" class="d-flex justify-content-between"><code>{{ name }}</code><span :class="set ? 'text-success' : 'text-danger'">{{ set ? $t('set') : $t('missing') }}</span></li></ul>
        <div class="px-3 pb-3 fs-2xs text-2">{{ $t('Edit them in') }} <code>.env</code> {{ $t('and run') }} <code>php artisan config:clear</code>. {{ $t('See') }} <Link class="link" href="/integrations">{{ $t('Integrations') }}</Link>.</div>
      </div>
    </div>

    <div class="col-lg-9">
      <form v-if="section === 'general'" class="card" @submit.prevent="save('general')">
        <div class="card-header"><div class="card-title">{{ $t('General') }}</div></div>
        <div class="card-body row g-3">
          <div class="col-md-6"><label class="form-label">{{ $t('Application name') }}</label><input v-model="forms.general.app_name" class="form-control" :class="{ 'is-invalid': err('general', 'app_name') }"><div class="invalid-feedback">{{ err('general', 'app_name') }}</div></div>
          <div class="col-md-3"><label class="form-label">{{ $t('Language') }}</label><select v-model="forms.general.language" class="form-select"><option value="es">{{ $t('Español') }}</option><option value="it">{{ $t('Italiano') }}</option><option value="en">{{ $t('English') }}</option></select></div>
          <div class="col-md-3"><label class="form-label">{{ $t('Currency') }}</label><select v-model="forms.general.currency" class="form-select"><option v-for="c in options.currencies" :key="c">{{ c }}</option></select></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Time zone') }}</label><select v-model="forms.general.timezone" class="form-select"><option v-for="tz in options.timezones" :key="tz">{{ tz }}</option></select></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Default country') }}</label><select v-model="forms.general.default_country" class="form-select"><option v-for="(l, c) in options.countries" :key="c" :value="c">{{ $t(l) }}</option></select></div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end"><button class="btn btn-primary" :disabled="forms.general.processing"><Save />{{ $t('Save') }}</button></div>
      </form>

      <form v-if="section === 'discovery'" class="card" @submit.prevent="save('discovery')">
        <div class="card-header"><div class="card-title">{{ $t('Discovery') }}</div></div>
        <div class="card-body row g-3">
          <div class="col-md-6"><label class="form-label">{{ $t('Active provider') }}</label><select v-model="forms.discovery.active_provider" class="form-select"><option v-for="p in options.providers" :key="p">{{ p }}</option></select></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Default max results') }}</label><input v-model.number="forms.discovery.default_max_results" type="number" class="form-control" :class="{ 'is-invalid': err('discovery', 'default_max_results') }"><div class="invalid-feedback">{{ err('discovery', 'default_max_results') }}</div></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Default city') }}</label><input v-model="forms.discovery.default_city" class="form-control"></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Default category') }}</label><select v-model="forms.discovery.default_category" class="form-select"><option v-for="(l, k) in options.categories" :key="k" :value="k">{{ $t(l) }}</option></select></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Default language') }}</label><select v-model="forms.discovery.default_language" class="form-select"><option v-for="(l, k) in options.languages" :key="k" :value="k">{{ $t(l) }}</option></select></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Monthly request limit (0 = unlimited)') }}</label><input v-model.number="forms.discovery.monthly_request_limit" type="number" min="0" class="form-control"></div>
          <div class="col-md-6 d-flex align-items-end"><label class="form-check"><input v-model="forms.discovery.auto_analyze_new_companies" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Analyze websites of new companies automatically') }}</span></label></div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end"><button class="btn btn-primary" :disabled="forms.discovery.processing"><Save />{{ $t('Save') }}</button></div>
      </form>

      <template v-if="section === 'ai'">
        <form class="card" @submit.prevent="save('ai')">
          <div class="card-header"><div class="card-title">{{ $t('Artificial intelligence') }}</div></div>
          <div class="card-body row g-3">
            <div class="col-md-6"><label class="form-label">{{ $t('AI provider') }}</label><select v-model="forms.ai.provider" class="form-select"><option v-for="(label, key) in options.llm_providers" :key="key" :value="key">{{ label }}</option></select>
              <div class="fs-2xs text-2">{{ $t('API keys stay in .env:') }} {{ forms.ai.provider === 'deepseek' ? 'DEEPSEEK_API_KEY' : 'ANTHROPIC_API_KEY' }} — {{ (forms.ai.provider === 'deepseek' ? secrets.DEEPSEEK_API_KEY : secrets.ANTHROPIC_API_KEY) ? $t('configured') : $t('not configured') }}</div></div>
            <div class="col-md-6"><label class="form-label">{{ $t('Default analysis tier') }}</label><select v-model="forms.ai.default_tier" class="form-select"><option value="basic">{{ $t('Basic (cheap)') }}</option><option value="standard">{{ $t('Standard') }}</option><option value="deep">{{ $t('Deep (expensive)') }}</option></select>
              <div class="fs-2xs text-2">{{ $t('Models per tier') }}: <span v-for="(t, name) in (options.llm_tiers[forms.ai.provider] || {})" :key="name" class="me-2"><strong>{{ name }}</strong> {{ t.model || forms.ai.model }}</span></div></div>
            <div class="col-md-6"><label class="form-label">{{ $t('Claude model (standard tier)') }}</label><select v-model="forms.ai.model" class="form-select"><option v-for="m in options.models" :key="m">{{ m }}</option></select></div>
            <div class="col-md-3"><label class="form-label">{{ $t('Max tokens') }}</label><input v-model.number="forms.ai.max_tokens" type="number" class="form-control" :class="{ 'is-invalid': err('ai', 'max_tokens') }"><div class="invalid-feedback">{{ err('ai', 'max_tokens') }}</div></div>
            <div class="col-md-3"><label class="form-label">{{ $t('Effort') }}</label><select v-model="forms.ai.effort" class="form-select"><option v-for="e in ['low', 'medium', 'high', 'xhigh', 'max']" :key="e">{{ e }}</option></select></div>
            <div class="col-md-6"><label class="form-label">{{ $t('Output language') }}</label><select v-model="forms.ai.output_language" class="form-select"><option value="it">{{ $t('Italiano') }}</option><option value="en">{{ $t('English') }}</option><option value="es">{{ $t('Español') }}</option></select></div>
            <div class="col-md-6 d-flex align-items-end"><label class="form-check"><input v-model="forms.ai.auto_run_after_website_analysis" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Run AI analysis after each website analysis') }}</span></label></div>
            <div class="col-12"><label class="form-check"><input v-model="forms.ai.email_marketing_review" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Marketing review of AI emails (second pass)') }}</span></label>
              <div class="fs-2xs text-2">{{ $t('After the first draft, an AI marketing specialist rewrites it to be clearer and more attractive, without adding data. Doubles the AI cost of each new email.') }}</div></div>
            <div class="col-12"><label class="form-label">{{ $t('Services we offer (used by the email AI)') }}</label><textarea v-model="forms.ai.agency_services" rows="5" class="form-control" :class="{ 'is-invalid': err('ai', 'agency_services') }"></textarea><div class="invalid-feedback">{{ err('ai', 'agency_services') }}</div>
              <div class="fs-2xs text-2">{{ $t('One service per line. The AI may present them in emails but never invents prices, clients or results.') }}</div></div>
            <div class="col-12"><div class="callout info"><Info /><div>{{ $t('Temperature is not configurable: the current Claude API (version 2026-10-21) does not accept sampling parameters.') }} {{ $t('Depth/cost is controlled with') }} <strong>effort</strong>. {{ $t('Responses use Structured Outputs (JSON Schema) and are validated again in Laravel.') }}</div></div></div>
          </div>
          <div class="card-footer bg-white d-flex justify-content-end"><button class="btn btn-primary" :disabled="forms.ai.processing"><Save />{{ $t('Save') }}</button></div>
        </form>
        <div class="card mt-3"><div class="card-header"><div class="card-title"><FileCode />{{ $t('Prompt & schema versions') }}</div></div>
          <div class="table-responsive"><table class="table align-middle"><thead><tr><th>{{ $t('Type') }}</th><th>{{ $t('Prompt') }}</th><th>{{ $t('Schema') }}</th><th>{{ $t('Checksum') }}</th><th>{{ $t('Registered') }}</th><th>{{ $t('Active') }}</th></tr></thead>
            <tbody><tr v-for="p in prompts" :key="p.type + p.version"><td>{{ p.type }}</td><td>v{{ p.version }}</td><td>v{{ p.schema_version }}</td><td><code>{{ p.checksum }}</code></td><td>{{ fmtDate(p.created_at) }}</td><td>{{ p.is_active ? $t('Yes') : $t('No') }}</td></tr></tbody></table></div>
        </div>
      </template>

      <form v-if="section === 'website_analysis'" class="card" @submit.prevent="save('website_analysis')">
        <div class="card-header"><div class="card-title">{{ $t('Website Analysis (PageSpeed Insights)') }}</div></div>
        <div class="card-body row g-3">
          <div class="col-md-6 d-flex gap-4"><label class="form-check"><input v-model="forms.website_analysis.strategy_mobile" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Mobile strategy') }}</span></label><label class="form-check"><input v-model="forms.website_analysis.strategy_desktop" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Desktop strategy') }}</span></label></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Categories') }}</label><div class="d-flex flex-wrap gap-3"><label v-for="c in options.psi_categories" :key="c" class="form-check"><input v-model="forms.website_analysis.categories" :value="c" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ c }}</span></label></div><div class="text-danger fs-xs">{{ err('website_analysis', 'categories') }}</div></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Timeout per strategy (s)') }}</label><input v-model.number="forms.website_analysis.timeout" type="number" class="form-control" :class="{ 'is-invalid': err('website_analysis', 'timeout') }"><div class="invalid-feedback">{{ err('website_analysis', 'timeout') }}</div></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Re-analysis frequency (days)') }}</label><input v-model.number="forms.website_analysis.reanalysis_days" type="number" class="form-control"></div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end"><button class="btn btn-primary" :disabled="forms.website_analysis.processing"><Save />{{ $t('Save') }}</button></div>
      </form>

      <form v-if="section === 'email'" class="card" @submit.prevent="save('email')">
        <div class="card-header"><div class="card-title">{{ $t('Email') }}</div><span class="fs-xs text-2">{{ $t('Mailer: :mailer · :server · from :from', { mailer: mail.mailer, server: `${mail.host || $t('no host')}:${mail.port}`, from: mail.from || '—' }) }}</span></div>
        <div class="card-body row g-3">
          <div class="col-md-4"><label class="form-label">{{ $t('Sender name') }}</label><input v-model="forms.email.sender_name" class="form-control"></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Sender company') }}</label><input v-model="forms.email.sender_company" class="form-control"></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Reply-to') }}</label><input v-model="forms.email.reply_to" type="email" class="form-control" :class="{ 'is-invalid': err('email', 'reply_to') }"><div class="invalid-feedback">{{ err('email', 'reply_to') }}</div></div>
          <div class="col-12"><h6 class="mb-0 mt-2">{{ $t('Email design and contact footer') }}</h6><div class="fs-2xs text-2">{{ $t('Shown at the end of every email sent. The logo is read from public/brand-logo.png (optional) and shown next to the company name.') }}</div></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Footer: team') }}</label><input v-model="forms.email.footer_team" class="form-control" :class="{ 'is-invalid': err('email', 'footer_team') }" placeholder="El equipo de Su Empresa"><div class="invalid-feedback">{{ err('email', 'footer_team') }}</div></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Footer: email') }}</label><input v-model="forms.email.footer_email" type="email" class="form-control" :class="{ 'is-invalid': err('email', 'footer_email') }"><div class="invalid-feedback">{{ err('email', 'footer_email') }}</div></div>
          <div class="col-md-4"><label class="form-label">{{ $t('Footer: phone') }}</label><input v-model="forms.email.footer_phone" class="form-control" :class="{ 'is-invalid': err('email', 'footer_phone') }"><div class="invalid-feedback">{{ err('email', 'footer_phone') }}</div></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Footer: website (optional)') }}</label><input v-model="forms.email.footer_website" class="form-control" :class="{ 'is-invalid': err('email', 'footer_website') }" placeholder="www.suempresa.com"><div class="invalid-feedback">{{ err('email', 'footer_website') }}</div></div>
          <div class="col-md-3"><label class="form-label">{{ $t('Brand colour') }}</label><div class="d-flex gap-2"><input v-model="forms.email.brand_color" type="color" class="form-control form-control-color"><input v-model="forms.email.brand_color" class="form-control" :class="{ 'is-invalid': err('email', 'brand_color') }" maxlength="7"></div><div class="invalid-feedback d-block">{{ err('email', 'brand_color') }}</div></div>
          <div class="col-md-3"><label class="form-label">{{ $t('Accent colour') }}</label><div class="d-flex gap-2"><input v-model="forms.email.accent_color" type="color" class="form-control form-control-color"><input v-model="forms.email.accent_color" class="form-control" :class="{ 'is-invalid': err('email', 'accent_color') }" maxlength="7"></div><div class="invalid-feedback d-block">{{ err('email', 'accent_color') }}</div></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Always send a hidden copy (BCC) to') }}</label><input v-model="forms.email.always_bcc" type="email" class="form-control" :class="{ 'is-invalid': err('email', 'always_bcc') }" placeholder="contacto@suempresa.com"><div class="invalid-feedback">{{ err('email', 'always_bcc') }}</div><div class="fs-2xs text-2">{{ $t('Internal copy of every email sent; the client does not see it. Leave empty to disable.') }}</div></div>
          <div class="col-12"><label class="form-label">{{ $t('Signature') }}</label><div class="border rounded"><RichTextEditor v-model="forms.email.signature_html" :label="$t('Signature')" /></div></div>
          <div class="col-md-6"><label class="form-label">{{ $t('Daily sending limit') }}</label><input v-model.number="forms.email.daily_send_limit" type="number" class="form-control"></div>
          <div class="col-md-6 d-flex align-items-end"><label class="form-check"><input v-model="forms.email.require_review" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Four-eyes review (author cannot approve)') }}</span></label></div>
          <div class="col-12"><label class="form-check"><input v-model="forms.email.require_legal_basis" type="checkbox" class="form-check-input"> <span class="form-check-label">{{ $t('Require a documented legal basis (consent or legal review) before sending') }}</span></label>
            <div class="fs-2xs text-2">{{ $t('When disabled, any approved email can be sent; opt-outs and the suppression list are always respected.') }}</div></div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end"><button class="btn btn-primary" :disabled="forms.email.processing"><Save />{{ $t('Save') }}</button></div>
      </form>

      <template v-if="section === 'scoring' && profiles">
        <div v-for="type in Object.keys(profiles)" :key="type" class="card mb-3">
          <div class="card-header"><div class="card-title">{{ type === 'website' ? $t('Website Score weights') : type === 'opportunity' ? $t('Opportunity Score weights') : $t(':name weights', { name: profiles[type].name }) }}</div><span class="fs-xs" :class="weightSum(type) === 100 ? 'text-success' : 'text-danger'">{{ $t('Total :sum% · profile v:version', { sum: weightSum(type), version: profiles[type].version }) }}</span></div>
          <div class="card-body row g-3">
            <div v-for="r in profiles[type].rules" :key="r.factor" class="col-md-4"><label class="form-label">{{ $t(r.label) }}</label><div class="input-group"><input v-model.number="r.weight" type="number" min="0" max="100" class="form-control"><span class="input-group-text">%</span></div></div>
          </div>
          <div class="card-footer bg-white d-flex justify-content-between align-items-center"><span class="fs-2xs text-2">{{ $t('Missing data is never scored as zero: weights are renormalized over available factors and coverage is shown.') }}</span><button class="btn btn-primary" :disabled="weightSum(type) !== 100" @click="saveWeights(type)"><Save />{{ $t('Save weights') }}</button></div>
        </div>
      </template>
    </div>
  </div>
</template>
