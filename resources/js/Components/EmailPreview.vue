<script setup>
import { computed } from 'vue';
import { FileText, Monitor, Smartphone } from 'lucide-vue-next';
import { renderVariables, sanitizeHtml } from '@/utils/sanitize';
import { fmtBytes } from '@/utils/format';

const props = defineProps({
    subject: { type: String, default: '' },
    body: { type: String, default: '' },
    to: { type: String, default: '' },
    cc: { type: Array, default: () => [] },
    sender: { type: Object, default: () => ({}) },
    variables: { type: Object, default: () => ({}) },
    attachments: { type: Array, default: () => [] },
    device: { type: String, default: 'desktop' },
});
const emit = defineEmits(['update:device']);
const html = computed(() => renderVariables(sanitizeHtml(props.body), props.variables));
const subjectText = computed(() => props.subject.replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (m, k) => props.variables?.[k] ?? m));
</script>

<template>
  <div class="card preview-card">
    <div class="card-header"><div class="card-title">{{ $t('Live preview') }}</div>
      <div class="segmented"><button :class="{ active: device === 'desktop' }" @click="emit('update:device', 'desktop')"><Monitor />{{ $t('Desktop') }}</button><button :class="{ active: device === 'mobile' }" @click="emit('update:device', 'mobile')"><Smartphone />{{ $t('Mobile') }}</button></div></div>
    <div class="preview-stage" :class="{ mobile: device === 'mobile' }">
      <div class="mail">
        <div class="mail-head">
          <div class="mail-subject" data-test="preview-subject">{{ subjectText || $t('(no subject)') }}</div>
          <div class="mail-from">
            <span class="avatar sm">{{ (sender.name || '?').slice(0, 2).toUpperCase() }}</span>
            <div class="flex-grow-1 min-w-0"><strong>{{ sender.name || $t('Sender') }}</strong> <span class="text-2">&lt;{{ sender.email || $t(':var not set', { var: 'MAIL_FROM_ADDRESS' }) }}&gt;</span>
              <div class="text-2 fs-xs">{{ $t('To:') }} {{ to || '—' }}<template v-if="cc.length"> · {{ $t('Cc:') }} {{ cc.join(', ') }}</template></div></div>
            <span class="mail-date fs-xs text-2">{{ $t('now') }}</span>
          </div>
        </div>
        <div class="mail-body" data-test="preview-body" v-html="html" />
        <div v-if="attachments.length" class="mail-attach d-flex flex-wrap gap-2">
          <div v-for="a in attachments" :key="a.id" class="attach"><FileText /><div><strong>{{ a.filename }}</strong><small>PDF · {{ fmtBytes(a.size) }}</small></div></div>
        </div>
        <div class="px-4 pb-3 fs-2xs text-3">{{ sender.company || $t('Sender company') }} · {{ $t('An unsubscribe link is added automatically to every sent email.') }}</div>
      </div>
    </div>
  </div>
</template>
