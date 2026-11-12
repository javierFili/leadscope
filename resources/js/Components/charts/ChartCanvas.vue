<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Chart, LineController, LineElement, PointElement, BarController, BarElement, DoughnutController, ArcElement, CategoryScale, LinearScale, Tooltip, Filler, Legend } from 'chart.js';

Chart.register(LineController, LineElement, PointElement, BarController, BarElement, DoughnutController, ArcElement, CategoryScale, LinearScale, Tooltip, Filler, Legend);
Chart.defaults.font.family = '"Inter", system-ui, sans-serif';
Chart.defaults.font.size = 12;
Chart.defaults.color = '#64748B';
Chart.defaults.plugins.tooltip.backgroundColor = '#111827';
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.cornerRadius = 6;

const props = defineProps({ type: { type: String, required: true }, data: { type: Object, required: true }, options: { type: Object, default: () => ({}) }, label: { type: String, default: '' } });
const canvas = ref(null);
let chart = null;

function render() {
    chart?.destroy();
    chart = new Chart(canvas.value, { type: props.type, data: props.data, options: { responsive: true, maintainAspectRatio: false, animation: { duration: 400 }, ...props.options } });
}
onMounted(render);
watch(() => [props.data, props.options], render, { deep: true });
onBeforeUnmount(() => chart?.destroy());
</script>

<template>
  <canvas ref="canvas" role="img" :aria-label="label || $t('Chart')" />
</template>
