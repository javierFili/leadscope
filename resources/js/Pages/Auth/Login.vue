<script setup>
import { computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Radar, LogIn } from 'lucide-vue-next';
import { LOCALES } from '@/i18n';

defineOptions({ layout: null });

const form = useForm({ email: '', password: '', remember: false });
function submit() {
    form.post('/login', { onFinish: () => form.reset('password') });
}
const page = usePage();
const currentLocale = computed(() => page.props.locale ?? 'en');
function switchLocale(code) {
    if (code !== currentLocale.value) router.post('/locale', { locale: code }, { preserveScroll: true });
}
</script>

<template>
  <Head :title="$t('Sign in')" />
  <div class="auth-wrap">
    <div class="auth-card">
      <div class="d-flex align-items-center gap-2 mb-4 justify-content-center">
        <div class="brand-mark"><Radar /></div>
        <div><div class="fw-600">LeadScope</div><div class="fs-2xs text-2">{{ $t('Business Leads Intelligence') }}</div></div>
      </div>
      <form class="card" novalidate @submit.prevent="submit">
        <div class="card-body p-4">
          <h1 class="h2 mb-1">{{ $t('Sign in') }}</h1>
          <p class="text-2 fs-xs mb-4">{{ $t('Use the account provided by your administrator.') }}</p>
          <div class="mb-3">
            <label class="form-label" for="email">{{ $t('Email') }}</label>
            <input id="email" v-model="form.email" type="email" class="form-control" :class="{ 'is-invalid': form.errors.email }" autocomplete="username" required autofocus>
            <div v-if="form.errors.email" class="invalid-feedback">{{ form.errors.email }}</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">{{ $t('Password') }}</label>
            <input id="password" v-model="form.password" type="password" class="form-control" :class="{ 'is-invalid': form.errors.password }" autocomplete="current-password" required>
            <div v-if="form.errors.password" class="invalid-feedback">{{ form.errors.password }}</div>
          </div>
          <div class="form-check mb-4">
            <input id="remember" v-model="form.remember" class="form-check-input" type="checkbox">
            <label class="form-check-label fs-xs" for="remember">{{ $t('Keep me signed in') }}</label>
          </div>
          <button class="btn btn-primary w-100" type="submit" :disabled="form.processing">
            <span v-if="form.processing" class="spinner-border spinner-border-sm" /> <LogIn v-else /> {{ $t('Sign in') }}
          </button>
        </div>
      </form>
      <div class="d-flex justify-content-center gap-1 mt-3" role="group" :aria-label="$t('Language')">
        <button v-for="(name, code) in LOCALES" :key="code" type="button" class="btn btn-sm" :class="code === currentLocale ? 'btn-white fw-600' : 'btn-ghost text-2'" :aria-pressed="code === currentLocale" :data-locale="code" @click="switchLocale(code)">{{ name }}</button>
      </div>
    </div>
  </div>
</template>
