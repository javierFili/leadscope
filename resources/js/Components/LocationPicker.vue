<script setup>
/**
 * Map to choose the search centre and radius (Leaflet + OpenStreetMap tiles: no API key, nothing secret in the browser).
 * Click the map or drag the pin to move the centre; the circle shows the area that will be searched.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import 'leaflet/dist/leaflet.css';

const props = defineProps({
    latitude: { type: Number, default: null },
    longitude: { type: Number, default: null },
    radius: { type: Number, default: 3000 },
    height: { type: String, default: '300px' },
});
const emit = defineEmits(['update:latitude', 'update:longitude']);

const el = ref(null);
let L = null;
let map = null;
let marker = null;
let circle = null;

const round = (n) => Math.round(n * 100000) / 100000;

function fit() {
    if (map && circle) map.fitBounds(circle.getBounds(), { padding: [16, 16] });
}
function place(lat, lng, { pan = true } = {}) {
    if (!map || lat === null || lng === null) return;
    const ll = [lat, lng];
    if (!marker) {
        const icon = L.divIcon({ className: 'lp-pin', html: '<span></span>', iconSize: [22, 22], iconAnchor: [11, 11] });
        marker = L.marker(ll, { draggable: true, icon, keyboard: false }).addTo(map);
        marker.on('dragend', () => { const p = marker.getLatLng(); move(p.lat, p.lng); });
        circle = L.circle(ll, { radius: props.radius, color: '#1E3A4C', weight: 2, fillColor: '#8CC63F', fillOpacity: 0.15 }).addTo(map);
    } else {
        marker.setLatLng(ll);
        circle.setLatLng(ll);
    }
    if (pan) fit();
}
function move(lat, lng) {
    emit('update:latitude', round(lat));
    emit('update:longitude', round(lng));
}

onMounted(async () => {
    L = (await import('leaflet')).default;
    map = L.map(el.value, { scrollWheelZoom: true, attributionControl: true }).setView([props.latitude ?? 41.9, props.longitude ?? 12.5], props.latitude !== null ? 12 : 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>' }).addTo(map);
    map.on('click', (e) => move(e.latlng.lat, e.latlng.lng));
    place(props.latitude, props.longitude);
    // The modal animates in: recompute the size once it is visible.
    setTimeout(() => { map?.invalidateSize(); fit(); }, 250);
});
onBeforeUnmount(() => { map?.remove(); map = null; marker = null; circle = null; });

watch(() => [props.latitude, props.longitude], ([lat, lng], [oldLat, oldLng]) => {
    if (lat === null || lng === null) return;
    const jump = oldLat === null || oldLng === null || Math.abs(lat - oldLat) > 0.05 || Math.abs(lng - oldLng) > 0.05;
    place(lat, lng, { pan: jump });
});
watch(() => props.radius, (r) => { if (circle) { circle.setRadius(r); fit(); } });

/** Moves the view without choosing a point (e.g. when the country changes). Removes the current pin. */
function setView(lat, lng, zoom) {
    if (!map) return;
    marker?.remove(); circle?.remove(); marker = null; circle = null;
    map.setView([lat, lng], zoom);
}

defineExpose({ fit, setView });
</script>

<template>
  <div ref="el" class="lp-map" :style="{ height }" />
</template>

<style>
.lp-map { width: 100%; border-radius: .5rem; border: 1px solid var(--bs-border-color); z-index: 0; }
.lp-pin span { display: block; width: 22px; height: 22px; border-radius: 50%; background: #1E3A4C; border: 3px solid #fff; box-shadow: 0 0 0 2px #8CC63F, 0 2px 6px rgba(0,0,0,.35); cursor: grab; }
</style>
