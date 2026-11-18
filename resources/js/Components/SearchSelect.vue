<script setup>
/**
 * Searchable select (Select2-like, no jQuery). Options: [{ value, label, sublabel? }].
 * - `remote(term)` (async) replaces local filtering, e.g. to search thousands of cities.
 * - `allowCustom` lets the user keep the typed text as the value (emits `select` with { value: text, custom: true }).
 */
import { computed, nextTick, ref, watch } from 'vue';
import { Search, X } from 'lucide-vue-next';
import { t } from '@/i18n';

const props = defineProps({
    modelValue: { type: [String, Number, null], default: null },
    options: { type: Array, default: () => [] },
    placeholder: { type: String, default: '' },
    label: { type: String, default: '' }, // shown when the value is not among the options (e.g. remote/custom)
    id: { type: String, default: undefined },
    remote: { type: Function, default: null },
    allowCustom: { type: Boolean, default: false },
    customLabel: { type: String, default: 'Search for “:text”' },
    clearable: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    limit: { type: Number, default: 80 },
});
const emit = defineEmits(['update:modelValue', 'select']);

const open = ref(false);
const term = ref('');
const active = ref(0);
const loading = ref(false);
const remoteOptions = ref([]);
const input = ref(null);
const list = ref(null);
let timer = null;
let seq = 0;

const norm = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const selected = computed(() => props.options.find((o) => o.value === props.modelValue) ?? remoteOptions.value.find((o) => o.value === props.modelValue));
const display = computed(() => selected.value?.label ?? props.label ?? (props.modelValue ?? ''));

const filtered = computed(() => {
    if (props.remote) return remoteOptions.value;
    const q = norm(term.value.trim());
    const items = q ? props.options.filter((o) => norm(o.label).includes(q) || norm(o.sublabel).includes(q) || norm(o.value).includes(q)) : props.options;
    // Prefix matches first
    return q ? [...items].sort((a, b) => Number(!norm(a.label).startsWith(q)) - Number(!norm(b.label).startsWith(q))).slice(0, props.limit) : items.slice(0, props.limit);
});
const showCustom = computed(() => props.allowCustom && term.value.trim().length >= 2 && !filtered.value.some((o) => norm(o.label) === norm(term.value.trim())));
const count = computed(() => filtered.value.length + (showCustom.value ? 1 : 0));

async function runRemote() {
    if (!props.remote) return;
    const mine = ++seq;
    loading.value = true;
    try {
        const res = await props.remote(term.value.trim());
        if (mine === seq) remoteOptions.value = res ?? [];
    } finally {
        if (mine === seq) loading.value = false;
    }
}
watch(term, () => {
    active.value = 0;
    if (props.remote) { clearTimeout(timer); timer = setTimeout(runRemote, 250); }
});

function openList() {
    if (props.disabled || open.value) return;
    open.value = true;
    term.value = '';
    active.value = Math.max(0, filtered.value.findIndex((o) => o.value === props.modelValue));
    if (props.remote) runRemote();
    nextTick(() => input.value?.focus());
}
function close() { open.value = false; }
function choose(option) {
    emit('update:modelValue', option.value);
    emit('select', option);
    close();
}
function chooseCustom() {
    const text = term.value.trim();
    emit('update:modelValue', text);
    emit('select', { value: text, label: text, custom: true });
    close();
}
function clear() {
    emit('update:modelValue', null);
    emit('select', null);
}
function onKey(e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); active.value = (active.value + 1) % Math.max(count.value, 1); scroll(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); active.value = (active.value - 1 + count.value) % Math.max(count.value, 1); scroll(); }
    else if (e.key === 'Enter') {
        e.preventDefault();
        if (active.value < filtered.value.length && filtered.value[active.value]) choose(filtered.value[active.value]);
        else if (showCustom.value) chooseCustom();
    } else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    else if (e.key === 'Tab') close();
}
function scroll() { nextTick(() => list.value?.querySelector('.ss-option.active')?.scrollIntoView({ block: 'nearest' })); }
function onBlur(e) { if (!e.currentTarget.contains(e.relatedTarget)) close(); }

defineExpose({ openList, term, filtered });
</script>

<template>
  <div class="ss" :class="{ open, disabled }" @focusout="onBlur">
    <button :id="id" type="button" class="form-select ss-toggle text-start" :class="{ 'is-invalid': invalid }" :disabled="disabled" aria-haspopup="listbox" :aria-expanded="open" @click="open ? close() : openList()" @keydown.down.prevent="openList">
      <span v-if="display !== ''" class="ss-value">{{ display }}</span>
      <span v-else class="text-3">{{ placeholder }}</span>
    </button>
    <button v-if="clearable && modelValue" type="button" class="ss-clear" :aria-label="t('Clear')" @click.stop="clear"><X /></button>
    <div v-if="open" class="ss-menu" role="listbox">
      <div class="ss-search"><Search /><input ref="input" v-model="term" class="form-control form-control-sm" :placeholder="t('Type to search…')" @keydown="onKey"></div>
      <ul ref="list" class="ss-list">
        <li v-for="(o, i) in filtered" :key="o.value" class="ss-option" :class="{ active: i === active, selected: o.value === modelValue }" role="option" :aria-selected="o.value === modelValue" tabindex="-1" @mousedown.prevent="choose(o)" @mouseenter="active = i">
          <span>{{ o.label }}</span><small v-if="o.sublabel" class="text-2">{{ o.sublabel }}</small>
        </li>
        <li v-if="showCustom" class="ss-option ss-custom" :class="{ active: active === filtered.length }" tabindex="-1" @mousedown.prevent="chooseCustom" @mouseenter="active = filtered.length">
          {{ t(customLabel, { text: term.trim() }) }}
        </li>
        <li v-if="loading" class="ss-empty">{{ t('Searching…') }}</li>
        <li v-else-if="!count" class="ss-empty">{{ t('No results') }}</li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.ss { position: relative; }
.ss-toggle { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; cursor: pointer; }
.ss-clear { position: absolute; right: 2.1rem; top: 50%; transform: translateY(-50%); border: 0; background: transparent; padding: 2px; color: var(--bs-secondary-color); line-height: 0; }
.ss-clear svg { width: 14px; height: 14px; }
.ss-menu { position: absolute; z-index: 1080; left: 0; right: 0; top: calc(100% + 4px); background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: .5rem; box-shadow: 0 10px 30px rgba(15, 23, 42, .15); overflow: hidden; }
.ss-search { position: relative; padding: .5rem; border-bottom: 1px solid var(--bs-border-color); }
.ss-search svg { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); width: 14px; height: 14px; color: var(--bs-secondary-color); }
.ss-search input { padding-left: 1.9rem; }
.ss-list { list-style: none; margin: 0; padding: .25rem 0; max-height: 260px; overflow-y: auto; }
.ss-option { display: flex; justify-content: space-between; gap: .75rem; padding: .45rem .85rem; cursor: pointer; font-size: .875rem; }
.ss-option small { flex-shrink: 0; }
.ss-option.active { background: var(--bs-tertiary-bg, #F1F5F9); }
.ss-option.selected { font-weight: 600; }
.ss-custom { font-style: italic; border-top: 1px dashed var(--bs-border-color); }
.ss-empty { padding: .6rem .85rem; color: var(--bs-secondary-color); font-size: .85rem; }
</style>
