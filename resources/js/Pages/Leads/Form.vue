<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Save, TriangleAlert, Info, ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { http, errorMessage } from '@/utils/http';
import { toast } from '@/composables/useToast';
import { t } from '@/i18n';

const props = defineProps({ company: Object, categories: Object, countries: Object });
const editing = computed(() => !!props.company);
useBreadcrumbs(() => [{ label: t('Leads'), href: '/leads' }, ...(editing.value ? [{ label: props.company.name, href: `/leads/${props.company.uuid}` }] : []), { label: editing.value ? t('Edit') : t('New company') }]);

const FIELDS = ['name', 'business_category', 'description', 'website', 'phone', 'formatted_address', 'street', 'city', 'area', 'region', 'postal_code', 'country', 'latitude', 'longitude'];
const form = reactive(Object.fromEntries(FIELDS.map((f) => [f, props.company?.[f] ?? (f === 'country' ? 'IT' : '')])));
const contact = reactive({ email: '', email_source: '' });
const errors = ref({});
const saving = ref(false);
const duplicate = ref(null);
const force = ref(false);

let timer;
watch(() => [form.name, form.website, form.phone, form.city], () => {
    clearTimeout(timer);
    if (!form.name || form.name.length < 3) { duplicate.value = null; return; }
    timer = setTimeout(async () => {
        try {
            const { data } = await http.post('/companies/duplicate-check', { ...clean(), ignore: props.company?.uuid });
            duplicate.value = data.data.classification === 'different_company' ? null : data.data;
        } catch { duplicate.value = null; }
    }, 500);
});

function clean() {
    return Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === '' ? null : v]));
}

async function submit() {
    saving.value = true;
    errors.value = {};
    const payload = { ...clean(), ...(contact.email ? contact : {}), force: force.value };
    try {
        const { data } = editing.value
            ? await http.patch(`/companies/${props.company.uuid}`, payload)
            : await http.post('/companies', payload);
        toast.success(data.message);
        router.visit(`/leads/${data.data.uuid}`);
    } catch (e) {
        errors.value = e.response?.data?.errors ?? {};
        toast.error(t('Could not save the company'), errorMessage(e));
    } finally {
        saving.value = false;
    }
}
const err = (f) => errors.value[f]?.[0];
</script>

<template>
  <Link class="back-link" :href="editing ? `/leads/${company.uuid}` : '/leads'"><ArrowLeft />{{ editing ? company.name : $t('Business Leads') }}</Link>
  <PageHeader :title="editing ? $t('Edit :name', { name: company.name }) : $t('New company')" :subtitle="$t('Business information is validated and normalized server side.')" />

  <form class="row g-3" novalidate @submit.prevent="submit">
    <div class="col-lg-8">
      <div class="card">
        <div class="card-header"><div class="card-title">{{ $t('Business information') }}</div></div>
        <div class="card-body row g-3">
          <div class="col-md-8">
            <label class="form-label" for="name">{{ $t('Name') }} *</label>
            <input id="name" v-model="form.name" class="form-control" :class="{ 'is-invalid': err('name') }" maxlength="255" required>
            <div class="invalid-feedback">{{ err('name') }}</div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="cat">{{ $t('Category') }}</label>
            <select id="cat" v-model="form.business_category" class="form-select">
              <option value="">—</option>
              <option v-for="(label, key) in categories" :key="key" :value="key">{{ label }}</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="website">{{ $t('Website') }}</label>
            <input id="website" v-model="form.website" class="form-control" :class="{ 'is-invalid': err('website') }" placeholder="https://…">
            <div class="invalid-feedback">{{ err('website') }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="phone">{{ $t('Phone') }}</label>
            <input id="phone" v-model="form.phone" class="form-control" :class="{ 'is-invalid': err('phone') }" placeholder="+39 06 …">
            <div class="invalid-feedback">{{ err('phone') }}</div>
          </div>
          <div class="col-12">
            <label class="form-label" for="desc">{{ $t('Description') }}</label>
            <textarea id="desc" v-model="form.description" class="form-control" rows="2" maxlength="2000" />
          </div>
          <div class="col-12">
            <label class="form-label" for="addr">{{ $t('Formatted address') }}</label>
            <input id="addr" v-model="form.formatted_address" class="form-control" maxlength="500">
          </div>
          <div class="col-md-4"><label class="form-label" for="city">{{ $t('City') }}</label><input id="city" v-model="form.city" class="form-control"></div>
          <div class="col-md-4"><label class="form-label" for="area">{{ $t('Area / Neighborhood') }}</label><input id="area" v-model="form.area" class="form-control"></div>
          <div class="col-md-4"><label class="form-label" for="pc">{{ $t('Postal code') }}</label><input id="pc" v-model="form.postal_code" class="form-control"></div>
          <div class="col-md-4"><label class="form-label" for="region">{{ $t('Region') }}</label><input id="region" v-model="form.region" class="form-control"></div>
          <div class="col-md-4">
            <label class="form-label" for="country">{{ $t('Country') }}</label>
            <select id="country" v-model="form.country" class="form-select"><option v-for="(label, code) in countries" :key="code" :value="code">{{ label }}</option></select>
          </div>
          <div class="col-md-2"><label class="form-label" for="lat">{{ $t('Latitude') }}</label><input id="lat" v-model="form.latitude" class="form-control" :class="{ 'is-invalid': err('latitude') }" inputmode="decimal"></div>
          <div class="col-md-2"><label class="form-label" for="lng">{{ $t('Longitude') }}</label><input id="lng" v-model="form.longitude" class="form-control" :class="{ 'is-invalid': err('longitude') }" inputmode="decimal"></div>
        </div>
      </div>
    </div>

    <div class="col-lg-4 d-flex flex-column gap-3">
      <div class="card">
        <div class="card-header"><div class="card-title">{{ editing ? $t('Add email contact') : $t('Email contact') }}</div></div>
        <div class="card-body">
          <label class="form-label" for="email">{{ $t('Email') }}</label>
          <input id="email" v-model="contact.email" type="email" class="form-control mb-1" :class="{ 'is-invalid': err('email') }">
          <div class="invalid-feedback">{{ err('email') }}</div>
          <label class="form-label mt-3" for="esrc">{{ $t('Where was it obtained?') }} <span v-if="contact.email">*</span></label>
          <input id="esrc" v-model="contact.email_source" class="form-control" :class="{ 'is-invalid': err('email_source') }" :placeholder="$t('e.g. Contact page of the website')">
          <div class="invalid-feedback">{{ err('email_source') }}</div>
          <div class="callout warning mt-3"><TriangleAlert /><div>{{ $t('Finding an email address does not authorize commercial communications. Consent or a documented legal basis is managed in Compliance.') }}</div></div>
        </div>
      </div>

      <div v-if="duplicate" class="callout" :class="duplicate.classification === 'confirmed_match' ? 'danger' : 'warning'">
        <TriangleAlert />
        <div>
          <strong>{{ duplicate.classification === 'confirmed_match' ? $t('This company already exists') : $t('Possible duplicate') }}:</strong>
          <Link :href="`/leads/${duplicate.company.uuid}`" class="link">{{ duplicate.company.name }}</Link>
          <div>{{ duplicate.reasons.join(' · ') }}</div>
          <label v-if="duplicate.classification === 'confirmed_match' && !editing" class="form-check mt-2">
            <input v-model="force" class="form-check-input" type="checkbox"> <span class="form-check-label">{{ $t('It is a different business, create anyway') }}</span>
          </label>
        </div>
      </div>
      <div v-else class="callout info"><Info /><div>{{ $t('Duplicates are checked by website domain, phone, name and location while you type.') }}</div></div>

      <button class="btn btn-primary" type="submit" :disabled="saving"><span v-if="saving" class="spinner-border spinner-border-sm" /><Save v-else />{{ editing ? $t('Save changes') : $t('Create company') }}</button>
    </div>
  </form>
</template>
