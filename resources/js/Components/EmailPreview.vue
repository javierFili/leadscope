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
    branding: { type: Object, default: () => ({}) },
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
        <div class="mail-branded" :style="{ '--brand': branding.color || '#1E3A4C', '--accent': branding.accent || '#8CC63F' }">
          <div class="mail-brand-bar" />
          <div class="mail-brand-head">
            <img v-if="branding.logo_url" :src="branding.logo_url" :alt="branding.company" class="mail-logo">
            <span class="mail-wordmark">{{ branding.company || sender.company }}</span>
          </div>
          <div class="mail-body" data-test="preview-body" v-html="html" />
          <div v-if="branding.team || branding.email || branding.phone" class="mail-contact" data-test="preview-contact">
            <strong v-if="branding.team">{{ branding.team }}</strong>
            <div><a v-if="branding.email" :href="`mailto:${branding.email}`">{{ branding.email }}</a><span v-if="branding.email && branding.phone" class="sep"> · </span><span v-if="branding.phone">{{ branding.phone }}</span></div>
            <div v-if="branding.website"><a :href="/^https?:\/\//i.test(branding.website) ? branding.website : `https://${branding.website}`" target="_blank" rel="noopener">{{ branding.website.replace(/^https?:\/\//i, '') }}</a></div>
          </div>
        </div>
        <div v-if="attachments.length" class="mail-attach d-flex flex-wrap gap-2">
          <div v-for="a in attachments" :key="a.id" class="attach"><FileText /><div><strong>{{ a.filename }}</strong><small>PDF · {{ fmtBytes(a.size) }}</small></div></div>
        </div>
        <div class="px-4 pb-3 fs-2xs text-3">{{ sender.company || $t('Sender company') }} · {{ $t('An unsubscribe link is added automatically to every sent email.') }}</div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.mail-branded { margin: 12px 16px 16px; border: 1px solid var(--bs-border-color, #E2E8F0); border-radius: 10px; overflow: hidden; background: #fff; color: #1F2937; }
.mail-brand-bar { height: 5px; background: var(--accent); }
.mail-brand-head { padding: 16px 24px 12px; border-bottom: 1px solid #EEF2F6; display: flex; align-items: center; gap: 12px; }
.mail-logo { height: 40px; width: 40px; display: block; }
.mail-wordmark { font-size: 20px; font-weight: 700; color: var(--brand); letter-spacing: -0.3px; }
.mail-contact { margin: 4px 24px 22px; padding-left: 12px; border-left: 3px solid var(--accent); font-size: 13px; line-height: 1.6; color: #334155; }
.mail-contact strong { color: #0F172A; }
.mail-contact a { color: var(--brand); text-decoration: none; }
.mail-contact .sep { color: #94A3B8; }
</style>
