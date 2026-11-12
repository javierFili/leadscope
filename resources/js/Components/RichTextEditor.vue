<script setup>
import { onMounted, ref, watch } from 'vue';
import { Bold, Italic, Underline, List, ListOrdered, Link as LinkIcon, Unlink, Undo2, Redo2, Eraser } from 'lucide-vue-next';
import { sanitizeHtml } from '@/utils/sanitize';
import { t } from '@/i18n';

const props = defineProps({ modelValue: { type: String, default: '' }, disabled: Boolean, label: { type: String, default: '' } });
const emit = defineEmits(['update:modelValue']);
const el = ref(null);
const active = ref({});

onMounted(() => { el.value.innerHTML = sanitizeHtml(props.modelValue || '<p></p>'); });
// External changes (AI apply, version restore) replace the content; typing does not loop back.
watch(() => props.modelValue, (v) => {
    if (el.value && v !== el.value.innerHTML) el.value.innerHTML = sanitizeHtml(v || '<p></p>');
});

function emitChange() { emit('update:modelValue', el.value.innerHTML); refreshState(); }
function exec(command, value = null) {
    if (props.disabled) return;
    el.value.focus();
    document.execCommand(command, false, value);
    emitChange();
}
function addLink() {
    const url = window.prompt(t('Link URL (https://…)'));
    if (!url) return;
    if (!/^(https?:\/\/|mailto:)/i.test(url)) { window.alert(t('Only http(s) and mailto links are allowed.')); return; }
    exec('createLink', url);
}
function onPaste(e) {
    e.preventDefault();
    const html = e.clipboardData.getData('text/html');
    const text = e.clipboardData.getData('text/plain');
    document.execCommand(html ? 'insertHTML' : 'insertText', false, html ? sanitizeHtml(html) : text);
    emitChange();
}
function refreshState() {
    try {
        active.value = { bold: document.queryCommandState('bold'), italic: document.queryCommandState('italic'), underline: document.queryCommandState('underline'), ul: document.queryCommandState('insertUnorderedList'), ol: document.queryCommandState('insertOrderedList') };
    } catch { active.value = {}; }
}
function insertHtml(html) { exec('insertHTML', sanitizeHtml(html)); }
defineExpose({ insertHtml, exec, el });

const TOOLS = [
    ['bold', Bold, 'Bold (Ctrl+B)', () => exec('bold')], ['italic', Italic, 'Italic (Ctrl+I)', () => exec('italic')], ['underline', Underline, 'Underline', () => exec('underline')], null,
    ['ul', List, 'Bulleted list', () => exec('insertUnorderedList')], ['ol', ListOrdered, 'Numbered list', () => exec('insertOrderedList')], null,
    ['link', LinkIcon, 'Insert link', addLink], ['unlink', Unlink, 'Remove link', () => exec('unlink')], ['clear', Eraser, 'Clear formatting', () => exec('removeFormat')], null,
    ['undo', Undo2, 'Undo (Ctrl+Z)', () => exec('undo')], ['redo', Redo2, 'Redo (Ctrl+Y)', () => exec('redo')],
];
</script>

<template>
  <div>
    <div class="editor-toolbar" role="toolbar" :aria-label="$t(':label formatting', { label: label || $t('Email body') })">
      <template v-for="(tool, i) in TOOLS" :key="i">
        <span v-if="!tool" class="tb-sep" />
        <button v-else type="button" class="tb-btn" :class="{ active: active[tool[0]] }" :title="$t(tool[2])" :aria-label="$t(tool[2])" :data-cmd="tool[0]" :disabled="disabled" @mousedown.prevent @click="tool[3]"><component :is="tool[1]" /></button>
      </template>
      <span class="ms-auto"><slot name="toolbar-end" /></span>
    </div>
    <div ref="el" class="rich-editor" :contenteditable="!disabled" role="textbox" aria-multiline="true" :aria-label="label || $t('Email body')" data-test="editor"
         @input="emitChange" @keyup="refreshState" @mouseup="refreshState" @paste="onPaste" />
  </div>
</template>
