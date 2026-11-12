<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { UserPlus, Users, Pencil } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import Modal from '@/Components/Modal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { usePermissions } from '@/composables/usePermissions';
import { fmtRelative } from '@/utils/format';
import { t } from '@/i18n';

defineProps({ users: Array, roles: Array });
useBreadcrumbs(() => [{ label: t('System') }, { label: t('Users') }]);
const { user: me } = usePermissions();
const editing = ref(null);
const form = useForm({ name: '', email: '', password: '', role: 'analyst', is_active: true });
function open(u = null) {
    editing.value = u ?? {};
    form.defaults({ name: u?.name ?? '', email: u?.email ?? '', password: '', role: u?.role ?? 'analyst', is_active: u?.is_active ?? true });
    form.reset();
    form.clearErrors();
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => { editing.value = null; } };
    if (editing.value.id) form.transform((d) => ({ ...d, password: d.password || null })).patch(`/users/${editing.value.id}`, opts);
    else form.post('/users', opts);
}
const ROLE_TONE = { administrator: 'primary', analyst: 'info', reviewer: 'warning' };
</script>

<template>
  <PageHeader :title="$t('Users')" :subtitle="$t('Accounts and roles. Permissions are enforced in the backend.')">
    <template #actions><button class="btn btn-primary" @click="open()"><UserPlus />{{ $t('New user') }}</button></template>
  </PageHeader>
  <div class="card">
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>{{ $t('User') }}</th><th>{{ $t('Role') }}</th><th>{{ $t('Status') }}</th><th>{{ $t('Last login') }}</th><th /></tr></thead>
        <tbody>
          <tr v-for="u in users" :key="u.id">
            <td><div class="d-flex align-items-center gap-2"><span class="avatar sm">{{ u.initials }}</span><div><div class="cell-strong">{{ u.name }}</div><div class="cell-sub">{{ u.email }}</div></div></div></td>
            <td><StatusBadge :label="$t(u.role_label)" :tone="ROLE_TONE[u.role]" :dot="false" /></td>
            <td><StatusBadge :label="u.is_active ? $t('Active') : $t('Inactive')" :tone="u.is_active ? 'success' : 'neutral'" /></td>
            <td>{{ u.last_login_at ? fmtRelative(u.last_login_at) : $t('Never') }}</td>
            <td class="text-end"><button class="btn btn-white btn-sm" @click="open(u)"><Pencil />{{ $t('Edit') }}</button></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
  <Modal :open="!!editing" :title="editing?.id ? $t('Edit user') : $t('New user')" :icon="Users" @close="editing = null">
    <form id="user-form" class="row g-3" novalidate @submit.prevent="save">
      <div class="col-12"><label class="form-label">{{ $t('Name') }}</label><input v-model="form.name" class="form-control" :class="{ 'is-invalid': form.errors.name }"><div class="invalid-feedback">{{ form.errors.name }}</div></div>
      <div class="col-12"><label class="form-label">{{ $t('Email') }}</label><input v-model="form.email" type="email" class="form-control" :class="{ 'is-invalid': form.errors.email }"><div class="invalid-feedback">{{ form.errors.email }}</div></div>
      <div class="col-12"><label class="form-label">{{ editing?.id ? $t('New password (leave empty to keep)') : $t('Password') }}</label><input v-model="form.password" type="password" autocomplete="new-password" class="form-control" :class="{ 'is-invalid': form.errors.password }"><div class="invalid-feedback">{{ form.errors.password }}</div><div class="form-text fs-2xs">{{ $t('At least 10 characters with letters and numbers.') }}</div></div>
      <div class="col-md-6"><label class="form-label">{{ $t('Role') }}</label><select v-model="form.role" class="form-select" :disabled="editing?.id === me.id"><option v-for="r in roles" :key="r.value" :value="r.value">{{ $t(r.label) }}</option></select></div>
      <div v-if="editing?.id" class="col-md-6 d-flex align-items-end"><label class="form-check"><input v-model="form.is_active" type="checkbox" class="form-check-input" :disabled="editing?.id === me.id"> <span class="form-check-label">{{ $t('Active') }}</span></label></div>
    </form>
    <template #footer><button class="btn btn-white" @click="editing = null">{{ $t('Cancel') }}</button><button class="btn btn-primary" type="submit" form="user-form" :disabled="form.processing">{{ $t('Save') }}</button></template>
  </Modal>
</template>
