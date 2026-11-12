<script setup>
defineProps({ rows: { type: Number, default: 5 }, cols: { type: Number, default: 5 } });
</script>

<template>
  <tr v-for="r in rows" :key="r">
    <td v-for="c in cols" :key="c"><div class="skeleton skeleton-text" :style="{ width: `${50 + ((r * c * 17) % 45)}%` }" /></td>
  </tr>
</template>
