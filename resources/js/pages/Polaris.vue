<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { api, errorMessage } from '@/lib/api'

const places = { Indonesia: [95, -11, 141, 6], Jakarta: [106.68, -6.37, 107, -6.08], Surabaya: [112.58, -7.39, 112.9, -7.12], Makassar: [119.32, -5.24, 119.56, -5.04] }
const place = ref('Indonesia'), project = ref(''), articles = ref([]), selected = ref(null), error = ref(''), busy = ref(false), clock = ref('')
import { state } from '@/lib/state'
const location = ref(''), locationError = ref(''), point = ref(null), basemap = ref('mapnik')
const map = computed(() => {
 const [lat, lon] = point.value || []
 const box = point.value ? [Math.max(-180, lon-.12), Math.max(-85, lat-.08), Math.min(180, lon+.12), Math.min(85, lat+.08)] : places[place.value]
 const params = new URLSearchParams({bbox:box.join(','), layer:basemap.value})
 if (point.value) params.set('marker', `${lat},${lon}`)
 return `https://www.openstreetmap.org/export/embed.html?${params}`
})
function findLocation() {
 locationError.value = ''
 const input = location.value.trim()
 const preset = Object.keys(places).find(name => name.toLowerCase() === input.toLowerCase())
 if (preset) { place.value = preset; point.value = null; return }
 const match = input.match(/^([+-]?\d+(?:\.\d+)?)\s*,\s*([+-]?\d+(?:\.\d+)?)$/)
 const [lat, lon] = match ? match.slice(1).map(Number) : [NaN, NaN]
 if (!(Math.abs(lat) <= 85 && Math.abs(lon) <= 180)) {
  locationError.value = 'Pilih wilayah terdaftar atau masukkan koordinat lintang, bujur (contoh: -6.20, 106.85).'; return
 }
 point.value = [lat, lon]
}
let clockTimer
function tick() { clock.value = new Date().toISOString().slice(11,19) + 'Z' }
function link(value) { try { const url = new URL(value); return url.protocol === 'https:' && !url.username && !url.password ? url.href : null } catch { return null } }
async function load() {
 if (busy.value) return
 busy.value = true; error.value = ''; selected.value = null; articles.value = []
 try { articles.value = (await api.get('/api/discovery/news', {params:{project:project.value || undefined,per_page:25}})).data.results.data }
 catch (e) { error.value = errorMessage(e) }
 finally { busy.value = false }
}
onMounted(() => { tick(); clockTimer = setInterval(tick, 1000); load() })
onBeforeUnmount(() => clearInterval(clockTimer))
</script>

<template>
 <div class="page-heading"><div><div class="eyebrow">PUBLIC INTELLIGENCE / OPERATIONS MAP</div><h1>Polaris<span class="heading-dot">.</span></h1><p class="muted">Peta publik dan berita dari koleksi workspace.</p></div><div class="pill" aria-label="Waktu UTC">{{ clock }}</div></div>
 <div class="panel p-4 mb-4 flex flex-wrap items-center gap-4">
  <form class="flex flex-wrap items-center gap-2" @submit.prevent="findLocation"><label>Lokasi <input v-model="location" placeholder="Jakarta atau -6.20, 106.85" required maxlength="80" /></label><button type="submit" class="teal">Cari lokasi</button></form>
  <label>Basemap <select v-model="basemap"><option value="mapnik">Standar</option><option value="cyclosm">CyclOSM</option></select></label>
  <label>Wilayah <select v-model="place" @change="point = null; locationError = ''"><option v-for="name in Object.keys(places)" :key="name">{{ name }}</option></select></label>
  <label>Proyek berita <select v-model="project" :disabled="busy" @change="load"><option value="">Semua</option><option v-for="p in state.projects" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
  <button type="button" class="teal" :disabled="busy" @click="load">Muat ulang koleksi</button>
 </div>
 <p v-if="locationError" class="error-box mb-4" role="alert">{{ locationError }}</p>
 <div v-if="error" class="error-box mb-4" role="alert">{{ error }}</div>
 <div class="panel mb-4 overflow-hidden"><iframe :src="map" title="Peta wilayah OpenStreetMap" class="w-full block" style="height: 55vh; min-height: 320px" referrerpolicy="no-referrer"></iframe></div>
 <section class="panel p-4" aria-label="Ticker berita"><h2>Berita terpantau</h2><div v-if="articles.length" class="flex gap-5 overflow-x-auto py-3"><button v-for="article in articles" :key="article.id" type="button" class="shrink-0 max-w-xs text-left teal" @click="selected = article">{{ article.title }}</button></div><p v-else-if="!error" class="muted mt-2">{{ busy ? 'Memuat berita…' : 'Belum ada berita tersimpan. Ambil berita melalui Berita Online.' }}</p><div v-if="selected" class="mt-4" aria-live="polite"><strong>{{ selected.title }}</strong><p class="muted">{{ selected.publisher || selected.publisher_domain }}</p><a v-if="link(selected.url)" :href="link(selected.url)" target="_blank" rel="noopener noreferrer" class="teal">Buka sumber</a></div></section>
 <p class="muted text-xs mt-3">Wilayah mengatur tampilan peta saja; berita belum dipetakan ke lokasi. Ticker menampilkan hasil tersimpan, bukan siaran langsung.</p>
</template>
