<script setup>
import { CircleCheck, CircleX, TriangleAlert, Info, X } from 'lucide-vue-next';
import { toastState, dismiss } from '@/composables/useToast';

const icons = { success: CircleCheck, error: CircleX, warning: TriangleAlert, info: Info };
</script>

<template>
  <div class="toast-stack" aria-live="polite">
    <TransitionGroup name="toast">
      <div v-for="t in toastState.items" :key="t.id" class="ls-toast" :class="t.type" role="status">
        <span class="toast-icon"><component :is="icons[t.type]" /></span>
        <div class="flex-grow-1 min-w-0">
          <div class="toast-title">{{ t.title }}</div>
          <div v-if="t.message" class="toast-msg">{{ t.message }}</div>
        </div>
        <button class="icon-btn sm" :aria-label="$t('Dismiss')" @click="dismiss(t.id)"><X /></button>
      </div>
    </TransitionGroup>
  </div>
</template>
