<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { ArrowLeft, Crosshair, Globe, Layers, Minus, Plus, RefreshCw, Search, X } from 'lucide-vue-next'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { api, errorMessage } from '@/lib/api'
const editions = ref({ WORLD: 'Seluruh dunia', ID: 'Indonesia' }), edition = ref('ID')
const timeZone = 'Asia/Jakarta'
const dayWib = new Intl.DateTimeFormat('sv-SE', {timeZone, year:'numeric', month:'2-digit', day:'2-digit'})
function dateWib(value) { return value ? `${new Date(value).toLocaleString('id-ID', {timeZone})} WIB` : 'Tanggal tidak tersedia' }
import { newsLocation, publicCameraLocations } from '@/lib/worldLocations'
import cameraCatalog from '@/lib/publicCameras.json'

const cameras = publicCameraLocations(cameraCatalog), showCameras = ref(true), showNews = ref(true)

const places = { Indonesia:[-2.5,118,5], Jakarta:[-6.2,106.85,11], Surabaya:[-7.25,112.75,11], Makassar:[-5.14,119.42,11] }
const surface = ref(null), location = ref(''), articles = ref([]), selected = ref(null), error = ref(''), locationError = ref(''), busy = ref(false), clock = ref(''), panel = ref(null), theme = ref('dark'), mapFailed = ref(false)
const sourceColors = ['#67e8f9', '#fda4af', '#fde68a', '#86efac', '#c4b5fd', '#93c5fd', '#fdba74', '#f0abfc']
function sourceColor(item) {
 const source = (item.publisher || item.publisher_domain || '').trim().toLowerCase()
 let hash = 0
 for (const char of source) hash = (Math.imul(31, hash) + char.codePointAt(0)) >>> 0
 return source ? sourceColors[hash % sourceColors.length] : '#cbd5e1'
}
const tileUrl = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'
const attribution = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
const headlines = ref(null), tickerPaused = ref(window.matchMedia('(prefers-reduced-motion: reduce)').matches)
let map, tiles, marker, timer, frame, lastFrame, scrollPosition = 0
const newsLayer = L.layerGroup(), cameraLayer = L.layerGroup(), quakeLayer = L.layerGroup()
const showQuakes = ref(true), quakeStatus = ref('Memuat USGS…')
let quakeRequest
async function loadQuakes() {
 if (quakeRequest) return
 const controller = new AbortController()
 quakeRequest = controller
 try {
  const { data } = await api.get('/api/discovery/world-earthquakes', {signal:controller.signal})
  quakeLayer.clearLayers()
  for (const q of data.items) {
   const detail = document.createElement('div')
   detail.textContent = `USGS · M${q.magnitude} · ${q.place} · Kedalaman: ${q.depth_km ?? '—'} km · ${dateWib(q.time_ms)}`
   L.circleMarker([q.lat,q.lon], {radius:Math.min(16, 3+q.magnitude), color:'#fb7185', fillOpacity:.6}).bindPopup(detail).addTo(quakeLayer)
  }
  quakeStatus.value = `${data.items.length} gempa · USGS · ${new Date(data.fetched_at).toLocaleTimeString('id-ID', {timeZone})} WIB`
 } catch (e) {
  if (!controller.signal.aborted) quakeStatus.value = quakeLayer.getLayers().length ? 'USGS gagal diperbarui · data terakhir' : 'Feed USGS tidak tersedia'
 } finally { quakeRequest = null }
}
function pin(symbol, kind) { return L.divIcon({ className:`world-pin ${kind}`, html:symbol, iconSize:[30,30], iconAnchor:[15,15] }) }
function syncLayers() {
 for (const [layer, visible] of [[newsLayer, showNews.value], [cameraLayer, showCameras.value], [quakeLayer, showQuakes.value]]) {
  if (visible) layer.addTo(map); else layer.remove()
 }
}
function openNews(item) {
 selected.value = item
 const location = newsLocation(item.title)
 if (location) map.setView(location.coordinates, 10)
}
function renderPins() {
 newsLayer.clearLayers()
 const grouped = new Map()
 for (const item of articles.value) {
  const location = newsLocation(item.title)
  if (!location) continue
  if (!grouped.has(location.name)) grouped.set(location.name, {location, items:[]})
  grouped.get(location.name).items.push(item)
 }
 for (const {location, items} of grouped.values()) {
  const list = document.createElement('div')
  const title = document.createElement('strong'); title.textContent = location.name; list.append(title)
  for (const item of items) {
   const button = document.createElement('button'); button.type = 'button'; button.className = 'world-news-popup'; button.textContent = item.title; button.onclick = () => openNews(item); list.append(button)
  }
  L.marker(location.coordinates, {icon:pin('▤', 'news'), title:`Berita: ${location.name}`}).bindPopup(list).addTo(newsLayer)
 }
}
function renderCameras() {
 for (const camera of cameras) {
  const link = document.createElement('a'); link.href = camera.url; link.textContent = camera.name; link.target = '_blank'; link.rel = 'noopener noreferrer'
  L.marker([camera.lat,camera.lon], {icon:pin('📹', 'camera'), title:camera.name}).bindPopup(link).addTo(cameraLayer)
 }
}
function scrollTicker(now) {
 const el = headlines.value
 const elapsed = lastFrame === undefined ? 0 : Math.min(now - lastFrame, 50)
 lastFrame = now
 if (el && !tickerPaused.value && !el.querySelector(':focus-visible')) {
  const end = el.scrollWidth - el.clientWidth
  if (end > 0) {
   if (Math.abs(el.scrollLeft - scrollPosition) > 1) scrollPosition = el.scrollLeft
   scrollPosition = scrollPosition >= end ? 0 : Math.min(end, scrollPosition + elapsed * .04)
   el.scrollLeft = scrollPosition
  }
 }
 frame = requestAnimationFrame(scrollTicker)
}
function tick() { clock.value = new Date().toLocaleTimeString('id-ID', {timeZone, hour12:false}) + ' WIB' }
function switchMap(value) {
 theme.value = value; mapFailed.value = false; tiles?.remove()
 tiles = L.tileLayer(tileUrl, { attribution, maxZoom:19, className:value === 'dark' ? 'world-dark-tiles' : '' }).on('tileerror', () => { mapFailed.value = true }).addTo(map)
}
function home() { marker?.remove(); map.setView([-2.5,115], 4); locationError.value = '' }
function goTo(name) {
 marker?.remove(); locationError.value = ''
 const [lat, lon, zoom] = places[name]
 map.setView([lat, lon], zoom)
}
function findLocation() {
 const input = location.value.trim()
 const name = Object.keys(places).find(key => key.toLowerCase() === input.toLowerCase())
 if (name) return goTo(name)
 const match = input.match(/^([+-]?\d+(?:\.\d+)?)\s*,\s*([+-]?\d+(?:\.\d+)?)$/)
 const [lat, lon] = match ? match.slice(1).map(Number) : [NaN, NaN]
 if (!(Math.abs(lat) <= 85 && Math.abs(lon) <= 180)) { locationError.value = 'Masukkan wilayah terdaftar atau koordinat lintang, bujur.'; return }
 locationError.value = ''; marker?.remove(); map.setView([lat, lon], 11)
 marker = L.circleMarker([lat, lon], { radius:7, color:'#67e8f9', fillOpacity:0.85 }).addTo(map)
}
function href(value) { try { const url = new URL(value); return url.protocol === 'https:' && !url.username && !url.password ? url.href : null } catch { return null } }
function toggle(value) { panel.value = panel.value === value ? null : value }
const today = Date.now()
const keyword = ref(''), from = ref(dayWib.format(today - 6 * 86400000)), to = ref(dayWib.format(today)), total = ref(null)
let activeFilters = { from:from.value, to:to.value }, refreshTimer, request, loadedEdition
function applyFilters() {
 if (busy.value) return
 loadedEdition = null
 activeFilters = { q:keyword.value || undefined, from:from.value || undefined, to:to.value || undefined }
 load()
}
async function load() {
 if (busy.value) return
 const code = edition.value
 if (loadedEdition !== code) { selected.value = null; articles.value = []; total.value = null; renderPins() }
 const controller = new AbortController()
 request = controller
 busy.value = true; error.value = ''
 try {
  const { data } = await api.get('/api/discovery/world-news', { params:{ edition:code, tz:'WIB', ...activeFilters }, signal:controller.signal })
  editions.value = data.editions; articles.value = data.items; total.value = data.total; loadedEdition = code
 } catch (e) {
  if (controller.signal.aborted) return
  if (e.response?.data?.editions) editions.value = e.response.data.editions
  error.value = errorMessage(e)
 }
 finally {
  if (!controller.signal.aborted) { busy.value = false; renderPins() }
 }
}
onMounted(() => { map = L.map(surface.value, { zoomControl:false, minZoom:2, worldCopyJump:true }); home(); switchMap('dark'); renderCameras(); syncLayers(); frame = requestAnimationFrame(scrollTicker); tick(); timer = setInterval(tick, 1000); refreshTimer = setInterval(() => { if (!document.hidden) { load(); loadQuakes() } }, 300000); load(); loadQuakes() })
onBeforeUnmount(() => { clearInterval(timer); clearInterval(refreshTimer); request?.abort(); quakeRequest?.abort(); cancelAnimationFrame(frame); map?.remove() })
</script>

<template>
 <section class="world" aria-label="MataDunia" @keydown.esc="panel = null; selected = null">
  <div ref="surface" class="world-map" aria-label="Peta dunia interaktif"></div>
  <div class="world-top">
   <header class="world-header glass">
    <router-link to="/overview" class="icon" aria-label="Kembali ke workspace"><ArrowLeft :size="17" /></router-link>
    <span class="brand-mark"><Globe :size="18" /></span><h1>MataDunia</h1>
    <form class="news-filters" @submit.prevent="applyFilters">
     <label class="edition">Negara <select v-model="edition" :disabled="busy" @change="load"><option v-for="(label, code) in editions" :key="code" :value="code">{{ label }}</option></select></label>
     <label>Dari <input v-model="from" type="date" :max="to || undefined" :disabled="busy" /></label>
     <label>Sampai <input v-model="to" type="date" :min="from || undefined" :disabled="busy" /></label>
     <label>Kata kunci <input v-model.trim="keyword" type="search" maxlength="150" placeholder="Cari berita…" :disabled="busy" /></label>
     <button type="submit" :disabled="busy">Cari</button>
    </form>
    <span v-if="total !== null" class="news-total" role="status">{{ total.toLocaleString('id-ID') }} berita</span>
    <div class="telemetry"><span><i></i>{{ busy ? 'MEMUAT' : error ? 'SUMBER GAGAL' : 'GOOGLE NEWS' }}</span><time>{{ clock }}</time></div>
   </header>
   <div class="ticker glass" aria-label="Ticker berita online">
    <strong>● BERITA</strong>
    <div ref="headlines" class="headlines"><button v-for="item in articles" :key="item.url" type="button" :style="{ '--source-color': sourceColor(item) }" @click="openNews(item)">{{ item.title }} <small v-if="item.publisher || item.publisher_domain">[{{ item.publisher || item.publisher_domain }}]</small></button><span v-if="!articles.length">{{ busy ? 'Memuat koleksi…' : error || 'Tidak ada berita dari edisi ini.' }}</span></div>
    <button v-if="articles.length" type="button" class="ticker-control" @click="tickerPaused = !tickerPaused">{{ tickerPaused ? 'Jalankan' : 'Jeda' }}</button>
   </div>
   <form class="search glass" @submit.prevent="findLocation"><Search :size="17" /><input v-model="location" list="mata-locations" placeholder="Cari wilayah atau koordinat…" aria-label="Cari wilayah atau koordinat" required maxlength="80" /><datalist id="mata-locations"><option v-for="(_, name) in places" :key="name" :value="name" /></datalist><button type="submit">Cari</button></form>
   <p v-if="locationError" class="map-message glass" role="alert">{{ locationError }}</p>
   <p v-else-if="mapFailed" class="map-message glass" role="status">Sebagian ubin peta gagal dimuat. Coba ganti basemap.</p>
  </div>
  <nav class="world-tools glass" aria-label="Kontrol peta">
   <button type="button" aria-label="Perbesar" @click="map?.zoomIn()"><Plus :size="19" /></button><button type="button" aria-label="Perkecil" @click="map?.zoomOut()"><Minus :size="19" /></button><button type="button" aria-label="Reset posisi peta" @click="home"><Crosshair :size="18" /></button>
  </nav>
  <div class="world-bottom">
   <div v-if="panel" class="world-panel glass">
    <template v-if="panel === 'map'"><h2>Lapisan peta</h2><label class="block"><input v-model="showQuakes" type="checkbox" @change="syncLayers" /> Gempa global (M2,5+ · 7 hari)</label><p role="status">{{ quakeStatus }}</p><label class="block"><input v-model="showNews" type="checkbox" @change="syncLayers" /> Ikon berita</label><label class="block"><input v-model="showCameras" type="checkbox" @change="syncLayers" /> Kamera publik ({{ cameras.length }})</label><button v-if="showCameras && cameras.length" type="button" @click="map?.fitBounds(cameras.map(c => [c.lat, c.lon]), {padding:[40,40], maxZoom:12})">Lihat semua kamera</button><h2>Basemap</h2><button type="button" :aria-pressed="theme === 'dark'" @click="switchMap('dark')">Gelap</button><button type="button" :aria-pressed="theme === 'standard'" @click="switchMap('standard')">Standar</button></template>
    <template v-else><h2>Sumber berita</h2><p>Google News RSS ? {{ editions[edition] }}. Edisi negara menampilkan pilihan berita untuk negara tersebut, bukan lokasi kejadian.</p><p>Pin menunjukkan perkiraan kota dari judul berita.</p></template>
   </div>
   <nav class="world-dock glass" aria-label="Pengaturan MataDunia"><button type="button" :aria-expanded="panel === 'map'" @click="toggle('map')"><Layers :size="16" /> Basemap</button><button type="button" :aria-expanded="panel === 'news'" @click="toggle('news')">Sumber berita</button><button type="button" :disabled="busy" aria-label="Muat ulang berita" @click="load"><RefreshCw :size="16" /></button></nav>
  </div>
  <article v-if="selected" class="world-article glass" aria-live="polite"><button type="button" class="icon close" aria-label="Tutup detail berita" @click="selected = null"><X :size="18" /></button><p>{{ selected.publisher || selected.publisher_domain || 'Penerbit tidak tersedia' }} · {{ dateWib(selected.published_at) }}</p><h2>{{ selected.title }}</h2><p>{{ newsLocation(selected.title) ? `Perkiraan lokasi dari judul: ${newsLocation(selected.title).name}` : 'Lokasi tidak dapat ditentukan dari judul.' }}</p><a v-if="href(selected.url)" :href="href(selected.url)" target="_blank" rel="noopener noreferrer">Buka sumber ↗</a></article>
 </section>
</template>

<style scoped>
.world :deep(.world-pin){display:grid;place-items:center;border:1px solid #0f172a;border-radius:50%;background:#fbbf24;color:#0f172a;font-size:18px}.world :deep(.world-pin.camera){background:#67e8f9}.world :deep(.world-news-popup){display:block;text-align:left;padding:5px 0;color:#075985}

.world :deep(.world-dark-tiles){filter:invert(1) hue-rotate(180deg) brightness(.78) saturate(.65)}
.world .world-header{display:grid;grid-template-columns:auto auto minmax(0,1fr) auto;gap:8px 10px}.world-header .telemetry{grid-row:1;grid-column:4;justify-self:end}.world-header .edition{grid-column:1/-1;max-width:none;margin:0;background:none}.world-header .news-filters{grid-column:1/-1;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:end;gap:8px}.world-header label{display:grid;gap:4px;min-width:0;color:#b4c2d3}.world-header label input,.world-header label select,.news-filters button{box-sizing:border-box;min-width:0;width:100%;height:38px;border:1px solid #334155;border-radius:6px;background:#101925;color:#e2e8f0;color-scheme:dark;padding:0 8px}.news-filters button{color:#67e8f9}.news-total{grid-column:1/-1;color:#67e8f9;white-space:nowrap}
@media(min-width:680px){.world-header .news-filters{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) minmax(0,1fr) minmax(0,1.4fr) auto}.world-header .edition{grid-column:auto}.news-filters button{padding-inline:14px}.news-total{justify-self:end}}

.headlines{flex:1;min-width:0}.ticker-control{flex:none;color:#67e8f9;padding:5px 8px}.world-header .edition{margin-left:auto;min-width:0;max-width:44%;background:#101925;color:inherit}.world-header .telemetry{margin-left:0}

.world{position:fixed;inset:0;z-index:60;isolation:isolate;background:#10151c;color:#e2e8f0;font:13px/1.45 ui-monospace,monospace}
.world-map{position:absolute;inset:0;z-index:0;background:#10151c}.glass{background:#0b1119f2;border:1px solid #334155;border-radius:8px;box-shadow:0 8px 25px #0005}.world-top{position:absolute;inset:12px 12px auto;display:grid;gap:8px;pointer-events:none}.world-top>*{pointer-events:auto}.world-header,.ticker,.search,.telemetry,.world-dock{display:flex;align-items:center;gap:10px}.world-header{padding:8px 12px}.world-header h1{font-size:19px;font-weight:750;text-transform:uppercase;letter-spacing:.15em;margin:0}.brand-mark,.world-article a,.world-panel [aria-pressed=true]{color:#67e8f9}.telemetry{margin-left:auto;color:#b4c2d3;white-space:nowrap}.telemetry i{display:inline-block;width:6px;height:6px;background:#67e8f9;border-radius:50%;margin-right:5px}.icon{display:inline-grid;place-items:center;width:28px;height:28px}.ticker{overflow:hidden;padding:0 10px}.ticker strong{color:#fda4af;white-space:nowrap}.headlines{display:flex;overflow:hidden;white-space:nowrap;padding:8px 0}.world .headlines button{flex:none;padding:0 14px;color:var(--source-color)}.headlines button+button{border-inline-start:1px solid #506078}.world .headlines button:hover{text-decoration:underline}.headlines small{color:inherit}.world-panel p,.world-article p{color:#a5b4c7}.search{width:min(380px,100%);padding:6px 10px}.search input{min-width:0;flex:1;background:transparent;color:inherit;border:0;padding:6px 0}.search button{color:#67e8f9}.map-message{width:max-content;max-width:100%;padding:8px 12px;color:#fde68a}.world-tools{position:absolute;top:50%;right:12px;display:grid;transform:translateY(-50%)}.world-tools button{padding:9px}.world-tools button+button{border-top:1px solid #334155}.world-bottom{position:absolute;bottom:28px;left:12px;display:grid;gap:8px}.world-dock button,.world-panel button{display:inline-flex;align-items:center;gap:6px;padding:9px}.world-panel,.world-article{padding:12px}.world-panel h2{margin-bottom:6px}.world-panel select{background:#101925;color:inherit;max-width:100%}.world-panel p{margin-top:6px}.world-article{position:absolute;right:62px;bottom:28px;width:min(370px,calc(100% - 80px));padding-right:36px}.world-article h2{margin:8px 0;font-size:15px}.close{position:absolute;top:5px;right:5px}.world button:hover,.world a:hover{color:#67e8f9}.world :focus-visible{outline:2px solid #67e8f9;outline-offset:1px}.world :deep(.leaflet-control-attribution),.world :deep(.leaflet-control-attribution a){background:#0b1119;color:#cbd5e1}
@media(max-width:540px){.world-header h1{font-size:15px}.telemetry span{display:none}.world-article{bottom:82px;right:12px;width:calc(100% - 24px)}.world-tools{right:8px}.world-panel{max-width:calc(100vw - 24px)}}
</style>
