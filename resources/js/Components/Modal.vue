<script setup>
import { onBeforeUnmount, watch } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
    open: Boolean,
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    size: { type: String, default: '' }, // '', 'lg', 'xl'
    icon: { type: [Object, Function], default: null },
    iconTone: { type: String, default: 'primary' },
});
const emit = defineEmits(['close']);

function onKey(e) { if (e.key === 'Escape' && props.open) emit('close'); }
watch(() => props.open, (v) => {
    document.body.classList.toggle('modal-open', v);
    if (v) document.addEventListener('keydown', onKey); else document.removeEventListener('keydown', onKey);
}, { immediate: true });
onBeforeUnmount(() => { document.removeEventListener('keydown', onKey); document.body.classList.remove('modal-open'); });
</script>

<template>
  <Teleport to="body">
    <template v-if="open">
      <div class="modal ls-open" tabindex="-1" role="dialog" aria-modal="true" @mousedown.self="emit('close')">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" :class="size ? `modal-${size}` : ''">
          <div class="modal-content">
            <div class="modal-header">
              <div>
                <div v-if="icon" class="modal-icon" :class="`badge-soft-${iconTone}`"><component :is="icon" /></div>
                <h5 class="modal-title">{{ title }}</h5>
                <div v-if="subtitle" class="modal-subtitle">{{ subtitle }}</div>
              </div>
              <button type="button" class="icon-btn sm" :aria-label="$t('Close')" @click="emit('close')"><X /></button>
            </div>
            <div class="modal-body"><slot /></div>
            <div v-if="$slots.footer" class="modal-footer"><slot name="footer" /></div>
          </div>
        </div>
      </div>
      <div class="modal-backdrop show" />
    </template>
  </Teleport>
</template>
