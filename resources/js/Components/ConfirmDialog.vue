<script setup>
import { TriangleAlert, CircleHelp } from 'lucide-vue-next';
import Modal from './Modal.vue';
import { confirmState, settleConfirm } from '@/composables/useConfirm';
</script>

<template>
  <Modal :open="confirmState.open" :title="confirmState.options.title" :icon="confirmState.options.tone === 'danger' ? TriangleAlert : CircleHelp" :icon-tone="confirmState.options.tone === 'danger' ? 'danger' : 'primary'" @close="settleConfirm(false)">
    <p class="mb-0 text-2">{{ confirmState.options.text }}</p>
    <template #footer>
      <button class="btn btn-white" type="button" @click="settleConfirm(false)">{{ $t('Cancel') }}</button>
      <button class="btn" :class="confirmState.options.tone === 'danger' ? 'btn-danger' : 'btn-primary'" type="button" data-test="confirm-ok" @click="settleConfirm(true)">{{ confirmState.options.confirmLabel }}</button>
    </template>
  </Modal>
</template>
