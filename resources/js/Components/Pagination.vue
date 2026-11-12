<script setup>
import { computed } from 'vue';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

const props = defineProps({ meta: { type: Object, required: true } });
const emit = defineEmits(['change']);

const pages = computed(() => {
    const { current_page: cur, last_page: last } = props.meta;
    const out = [];
    for (let p = Math.max(1, cur - 2); p <= Math.min(last, cur + 2); p++) out.push(p);
    return out;
});
</script>

<template>
  <div class="pagination-bar">
    <span class="fs-xs text-2">
      <template v-if="meta.total">{{ $t('Showing :from–:to of :total', { from: meta.from, to: meta.to, total: meta.total }) }}</template>
      <template v-else>{{ $t('No results') }}</template>
    </span>
    <div v-if="meta.last_page > 1" class="pager">
      <button class="icon-btn sm" :disabled="meta.current_page <= 1" :aria-label="$t('Previous page')" @click="emit('change', meta.current_page - 1)"><ChevronLeft /></button>
      <button v-for="p in pages" :key="p" class="num" :class="{ active: p === meta.current_page }" @click="emit('change', p)">{{ p }}</button>
      <button class="icon-btn sm" :disabled="meta.current_page >= meta.last_page" :aria-label="$t('Next page')" @click="emit('change', meta.current_page + 1)"><ChevronRight /></button>
    </div>
  </div>
</template>
