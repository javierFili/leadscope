<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Radar, PanelLeftClose, Menu, Search, Bell, ChevronDown, ChevronRight, House, LogOut, Settings, CircleX, CircleCheck, Database, Languages, Check,
} from 'lucide-vue-next';
import { NAVIGATION, isActive } from './navigation';
import { breadcrumbState } from '@/composables/useBreadcrumbs';
import { toast } from '@/composables/useToast';
import { http } from '@/utils/http';
import { fmtRelative } from '@/utils/format';
import ToastStack from '@/Components/ToastStack.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import CompanyLogo from '@/Components/CompanyLogo.vue';
import ActiveDiscoveries from '@/Components/ActiveDiscoveries.vue';
import { t, LOCALES } from '@/i18n';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const permissions = computed(() => user.value?.permissions ?? []);
const navCounts = computed(() => page.props.navCounts ?? {});
const notifications = computed(() => page.props.notifications ?? []);

const collapsed = ref(false);
const drawerOpen = ref(false);
try { collapsed.value = localStorage.getItem('ls.sidebar.collapsed') === '1'; } catch { /* storage unavailable */ }
function toggleCollapse() {
    collapsed.value = !collapsed.value;
    try { localStorage.setItem('ls.sidebar.collapsed', collapsed.value ? '1' : '0'); } catch { /* ignore */ }
}

const sections = computed(() => NAVIGATION
    .map((s) => ({ ...s, items: s.items.filter((i) => !i.permission || permissions.value.includes(i.permission)) }))
    .filter((s) => s.items.length));

// Flash messages → toasts
watch(() => page.props.flash, (flash) => {
    if (flash?.success) toast.success(flash.success);
    if (flash?.error) toast.error(t('Action blocked'), flash.error);
}, { immediate: true, deep: true });

// Close drawer on navigation
const removeNavListener = router.on('navigate', () => { drawerOpen.value = false; });

// Global search
const q = ref('');
const results = ref([]);
const searching = ref(false);
const showResults = ref(false);
const searchInput = ref(null);
let debounce = null;
watch(q, (value) => {
    clearTimeout(debounce);
    if (value.trim().length < 2) { results.value = []; return; }
    debounce = setTimeout(async () => {
        searching.value = true;
        try {
            const { data } = await http.get('/companies', { params: { search: value, per_page: 6 } });
            results.value = data.data ?? [];
        } catch { results.value = []; } finally { searching.value = false; }
    }, 250);
});
function goSearch() {
    if (q.value.trim()) router.visit(`/leads?search=${encodeURIComponent(q.value.trim())}`);
    showResults.value = false;
}
function onSlash(e) {
    if (e.key === '/' && !['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName) && !document.activeElement?.isContentEditable) {
        e.preventDefault();
        searchInput.value?.focus();
    }
}
onMounted(() => document.addEventListener('keydown', onSlash));
onBeforeUnmount(() => { document.removeEventListener('keydown', onSlash); removeNavListener(); });

function hideResults() { setTimeout(() => { showResults.value = false; }, 150); }

function logout() { router.post('/logout'); }
const currentLocale = computed(() => page.props.locale ?? 'en');
function switchLocale(code) {
    if (code !== currentLocale.value) router.post('/locale', { locale: code }, { preserveScroll: true });
}
</script>

<template>
  <div class="app" :class="{ 'is-collapsed': collapsed, 'is-drawer-open': drawerOpen }">
    <aside class="sidebar" :aria-label="$t('Main navigation')">
      <div class="sidebar-brand">
        <div class="brand-mark"><Radar /></div>
        <div class="brand-text"><span class="brand-name">LeadScope</span><span class="brand-sub">{{ $t('Business Leads Intelligence') }}</span></div>
      </div>
      <nav class="sidebar-nav">
        <div v-for="section in sections" :key="section.title" class="nav-section">
          <div class="nav-section-title">{{ $t(section.title) }}</div>
          <Link v-for="item in section.items" :key="item.href" :href="item.href" class="side-link" :class="{ active: isActive(item, page.url) }" :title="collapsed ? $t(item.label) : undefined">
            <component :is="item.icon" /><span class="side-label">{{ $t(item.label) }}</span>
            <span v-if="item.badge && navCounts[item.badge]" class="side-badge">{{ navCounts[item.badge] }}</span>
          </Link>
        </div>
      </nav>
      <div class="sidebar-footer">
        <div class="env-pill" :title="$t('Data comes from the configured providers')"><Database /><span>{{ $t('Live data · MySQL') }}</span></div>
        <button class="sidebar-collapse" type="button" @click="toggleCollapse"><PanelLeftClose /><span>{{ $t('Collapse') }}</span></button>
      </div>
    </aside>
    <div class="sidebar-backdrop" @click="drawerOpen = false" />

    <div class="main">
      <header class="topbar">
        <div class="topbar-left">
          <button class="icon-btn menu-toggle" :aria-label="$t('Open navigation')" @click="drawerOpen = true"><Menu /></button>
          <nav class="breadcrumbs" :aria-label="$t('Breadcrumb')">
            <Link href="/dashboard" :aria-label="$t('Home')"><House /></Link>
            <template v-for="(crumb, i) in breadcrumbState.items" :key="i">
              <ChevronRight />
              <span v-if="i === breadcrumbState.items.length - 1" class="current">{{ crumb.label }}</span>
              <Link v-else-if="crumb.href" :href="crumb.href">{{ crumb.label }}</Link>
              <span v-else>{{ crumb.label }}</span>
            </template>
          </nav>
        </div>

        <div class="topbar-right">
          <div v-if="permissions.includes('leads.view')" class="global-search">
            <Search />
            <input ref="searchInput" v-model="q" type="search" :placeholder="$t('Search companies…')" autocomplete="off" :aria-label="$t('Global search')"
                   @focus="showResults = true" @blur="hideResults" @keydown.enter="goSearch">
            <kbd>/</kbd>
            <div v-if="showResults && q.trim().length >= 2" class="global-search-results">
              <div v-if="searching" class="gs-empty">{{ $t('Searching…') }}</div>
              <template v-else-if="results.length">
                <Link v-for="c in results" :key="c.uuid" :href="`/leads/${c.uuid}`" class="gs-item">
                  <CompanyLogo :name="c.name" :size="28" />
                  <span class="min-w-0"><span class="d-block text-truncate">{{ c.name }}</span><small>{{ [c.area, c.city].filter(Boolean).join(' · ') }}</small></span>
                </Link>
              </template>
              <div v-else class="gs-empty">{{ $t('No companies match “:query”.', { query: q }) }}</div>
            </div>
          </div>

          <ActiveDiscoveries />

          <div class="dropdown">
            <button class="icon-btn" :class="{ 'has-dot': notifications.some(n => n.unread) }" data-bs-toggle="dropdown" :aria-label="$t('Notifications')"><Bell /></button>
            <div class="dropdown-menu dropdown-menu-end notif-menu">
              <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom"><strong class="fs-xs">{{ $t('Notifications') }}</strong><span class="fs-2xs text-2">{{ $t('Background processes') }}</span></div>
              <template v-if="notifications.length">
                <Link v-for="n in notifications" :key="n.id" :href="n.href || '/dashboard'" class="notif-item">
                  <span class="notif-icon" :class="n.status === 'failed' ? 'badge-soft-danger' : 'badge-soft-success'"><component :is="n.status === 'failed' ? CircleX : CircleCheck" /></span>
                  <span class="min-w-0"><span class="d-block fw-500 text-truncate">{{ n.label }}</span><small>{{ n.status === 'failed' ? $t('Failed') : $t('Completed') }} · {{ fmtRelative(n.finished_at) }}</small></span>
                </Link>
              </template>
              <div v-else class="p-3 text-center fs-xs text-2">{{ $t('No recent notifications.') }}</div>
            </div>
          </div>

          <div class="dropdown">
            <button class="user-chip" data-bs-toggle="dropdown" :aria-label="$t('User menu')">
              <span class="avatar sm">{{ user?.initials }}</span>
              <span class="user-chip-text"><strong>{{ user?.name }}</strong><small>{{ user?.role_label }}</small></span>
              <ChevronDown />
            </button>
            <div class="dropdown-menu dropdown-menu-end">
              <div class="px-3 py-2 border-bottom mb-1"><strong class="d-block fs-xs">{{ user?.name }}</strong><small class="text-2">{{ user?.email }}</small></div>
              <Link v-if="permissions.includes('settings.manage')" class="dropdown-item" href="/settings"><Settings />{{ $t('Settings') }}</Link>
              <button class="dropdown-item" type="button" @click="logout"><LogOut />{{ $t('Sign out') }}</button>
              <div class="dropdown-divider" />
              <div class="px-3 pt-1 pb-1 fs-2xs text-2 text-uppercase"><Languages class="me-1" style="width:12px;height:12px" />{{ $t('Language') }}</div>
              <button v-for="(name, code) in LOCALES" :key="code" class="dropdown-item d-flex justify-content-between align-items-center" type="button" :class="{ active: code === currentLocale }" :aria-current="code === currentLocale ? 'true' : undefined" :data-locale="code" @click="switchLocale(code)"><span>{{ name }}</span><Check v-if="code === currentLocale" /></button>
            </div>
          </div>
        </div>
      </header>

      <main class="content" tabindex="-1">
        <slot />
      </main>
    </div>
    <ToastStack />
    <ConfirmDialog />
  </div>
</template>
