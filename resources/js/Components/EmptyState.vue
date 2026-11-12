<script setup>
defineProps({
    icon: { type: [Object, Function], default: null },
    title: { type: String, required: true },
    text: { type: String, default: '' },
    error: Boolean,
});
</script>

<template>
  <div class="empty" :class="{ error }">
    <div v-if="icon" class="empty-icon"><component :is="icon" /></div>
    <h3>{{ title }}</h3>
    <p v-if="text">{{ text }}</p>
    <div v-if="$slots.default" class="mt-2 d-flex gap-2 flex-wrap justify-content-center"><slot /></div>
  </div>
</template>
