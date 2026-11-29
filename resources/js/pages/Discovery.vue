<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Globe, Newspaper, Flame, Search, RefreshCw, ExternalLink, Info, ArrowRight, ChevronLeft, ChevronRight, LoaderCircle, Maximize2 } from 'lucide-vue-next'
import { api, date, errorMessage, number } from '@/lib/api'
import { state } from '@/lib/state'
import Button from '@/components/ui/button/Button.vue'
import MentionDetail from '@/components/MentionDetail.vue'

const props = defineProps({ section: String })
const route = useRoute(), router = useRouter()
const platforms = ['instagram','facebook','threads','tiktok','x']
const labels = { instagram:'Instagram', facebook:'Facebook', threads:'Threads', tiktok:'TikTok', x:'X' }
const headings = { social:['Social Media','Cari sumber publik dan telusuri hasil tersimpan dari Instagram, Facebook, Threads, TikTok, dan X.'], news:['Berita Online','Temukan berita terbaru dari berbagai penerbit dalam indeks berita.'], hot:['Hot Topik','Pembahasan teratas pada media sosial publik dan berita online yang terpantau.'] }
const heading = computed(() => headings[props.section])
const q = ref(String(route.query.q || '')), platform = ref(''), project = ref(String(route.query.project || ''))
const result = ref(null), busy = ref(false), error = ref(''), notice = ref(''), page = ref(1), detail = ref(null)
const searchReport = ref(null)
const newsKeywords = computed(() => state.projects.find(p => String(p.id) === String(project.value))?.keywords || [])
function changeNewsProject() {
 stopNewsPolling(); newsRun.value=null; page.value=1; q.value=''; result.value=null; load()
}
const utcDay = value => new Date(value).toISOString().slice(0,10)
const newsFrom = ref(String(route.query.from || utcDay(Date.now()-30*86400000))), newsTo = ref(String(route.query.to || utcDay(Date.now())))
const newsRun = ref(null), newsPerPage = ref(25), newsHistory = ref([])
async function openNewsRun(run) {
 stopNewsPolling(); page.value=1; error.value=''
 const token=newsToken
 try {
  const {data}=await api.get(`/api/discovery/news/collections/${run.id}`)
  if(token!==newsToken) return
  newsRun.value=data; newsFrom.value=data.from; newsTo.value=data.to; q.value=data.query || ''
  await load()
  if(token===newsToken && ['queued','running'].includes(data.status)) pollNews(token)
 } catch(e) { if(token===newsToken) error.value=errorMessage(e) }
}
let newsTimer, newsToken = 0
function stopNewsPolling() { newsToken++; clearTimeout(newsTimer) }
const newsStatusLabels = {queued:'Diantrikan',running:'Mengambil berita',completed:'Selesai sesuai hasil sumber',partial:'Hasil parsial',paused:'Terhenti — dapat dilanjutkan'}
const fullDate = value => value ? new Date(value).toLocaleString('id-ID',{timeZone:'UTC',year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'}) : 'Tidak tersedia'
function newsParams() { return {q:newsRun.value?.query ?? q.value,from:newsRun.value?.from || newsFrom.value,to:newsRun.value?.to || newsTo.value,collection:newsRun.value?.id,project:project.value || undefined,page:page.value,per_page:newsPerPage.value} }
async function pollNews(token) {
 if(token!==newsToken || props.section!=='news' || !newsRun.value) return
 const id=newsRun.value.id, currentPage=page.value
 try {
  const statusResponse=await api.get(`/api/discovery/news/collections/${id}`)
  if(token!==newsToken) return
  const resultsResponse=await api.get('/api/discovery/news',{params:newsParams()})
  if(token!==newsToken) return
  newsRun.value=statusResponse.data
  if(page.value===currentPage) result.value=resultsResponse.data
  if(['queued','running'].includes(newsRun.value.status)) newsTimer=setTimeout(()=>pollNews(token),3000)
 } catch(e) { if(token===newsToken) error.value='Status koleksi belum dapat diperbarui. Proses di server tetap berjalan; coba Refresh.' }
}
const newsErrorLabels={news_network_error:'Koneksi ke Google News terputus atau melewati batas waktu. Klik Lanjutkan pengambilan untuk mencoba lagi.',news_provider_unavailable:'Sumber berita sedang tidak tersedia. Coba lanjutkan beberapa saat lagi.',queue_unavailable:'Antrean belum tersedia. Periksa queue worker.',worker_failure:'Worker terhenti saat mengambil berita. Koleksi dapat dilanjutkan.'}
async function resumeNews() {
 busy.value=true; error.value=''; stopNewsPolling()
 try { newsRun.value=(await api.post(`/api/discovery/news/collections/${newsRun.value.id}/resume`)).data; newsTimer=setTimeout(()=>pollNews(newsToken),1000) }
 catch(e) { error.value=errorMessage(e) } finally { busy.value=false }
}
let searchRun = 0, pollTimer
const statusLabels = {blocked:'Belum dapat dicari',queued:'Diantrikan',running:'Mengambil data',completed:'Selesai',partial:'Hasil terbatas',failed:'Gagal',ready:'Siap'}
function cancelSearch() { searchRun++; clearTimeout(pollTimer); searchReport.value = null }
let generation = 0
const safeLink = value => { try { const url = new URL(value); return url.protocol === 'https:' && !url.username && !url.password ? url.href : null } catch { return null } }
const destinations = computed(() => {
 const query = encodeURIComponent(q.value.trim())
 return [
  { platform:'instagram',url:`https://www.instagram.com/explore/search/keyword/?q=${query}` },
  { platform:'facebook',url:`https://www.facebook.com/search/posts/?q=${query}` },
  { platform:'threads',url:`https://www.threads.com/search?q=${query}` },
  { platform:'tiktok',url:`https://www.tiktok.com/search?q=${query}` },
  { platform:'x',url:`https://x.com/search?q=${query}&f=live` },
 ].filter(item => !platform.value || item.platform === platform.value)
})
async function load(refresh = false, fixedParams = null) {
 const current = ++generation; busy.value = true; error.value = ''; notice.value = ''
 try {
  if (props.section !== 'social' && refresh) {
   try {
    if(props.section==='news') { stopNewsPolling(); newsRun.value=null }
    const response = await api.post('/api/discovery/news/refresh', props.section==='news' ? {q:q.value,from:newsFrom.value,to:newsTo.value,project:project.value || undefined} : {q:''})
    if (current === generation) {
     if(response.data.collection) { newsRun.value=response.data.collection; notice.value=response.data.message }
     else notice.value = `${response.data.count} tautan berita ditemukan. Cache sumber maksimal 5 menit.`
    }
   } catch(e) { if(current === generation) error.value = errorMessage(e) }
  }
  const endpoint = {social:'social',news:'news',hot:'hot'}[props.section]
  const params = fixedParams || (props.section === 'hot' ? {} : props.section==='news' ? newsParams() : { q:q.value, platform:platform.value || undefined, project:project.value || undefined, page:page.value })
  const response = await api.get(`/api/discovery/${endpoint}`, {params})
  if(current === generation) result.value = response.data
  if(current===generation && props.section==='news') {
   const {data}=await api.get('/api/discovery/news/collections',{params:{project:project.value || undefined}})
   if(current===generation) newsHistory.value=data.data
  }
  if(current===generation && refresh && props.section==='news' && ['queued','running'].includes(newsRun.value?.status)) newsTimer=setTimeout(()=>pollNews(newsToken),1000)
 } catch(e) { if(current === generation) error.value = errorMessage(e) } finally { if(current === generation) busy.value = false }
}
async function search() {
 page.value = 1; result.value = null
 if(props.section !== 'social') { load(props.section === 'news'); return }
 cancelSearch(); const run = searchRun; busy.value = true; error.value = ''
 const filters = {q:q.value.trim(), platform:platform.value || undefined, project:project.value || undefined, page:1}
 try {
  const {data} = await api.post('/api/discovery/social/search', filters)
  if(run !== searchRun || props.section !== 'social') return
  searchReport.value = {...data, searched_at:new Date().toISOString()}
  await load(false, filters)
  if(run === searchRun && data.status === 'queued') pollTimer = setTimeout(() => pollCollections(run, data.collection_ids, data.project_id, filters, 0), 1500)
 } catch(e) { if(run === searchRun) { error.value = errorMessage(e); busy.value=false } }
}
async function pollCollections(run, ids, projectId, filters, attempt) {
 if(run !== searchRun || props.section !== 'social') return
 try {
  const [jobsResponse, resultsResponse] = await Promise.all([api.get(`/api/projects/${projectId}/collections`), api.get('/api/discovery/social',{params:filters})])
  if(run !== searchRun || !searchReport.value) return
  const jobs = jobsResponse.data.filter(job => ids.includes(job.id))
  if(page.value===1 && q.value.trim()===filters.q && (platform.value || undefined)===filters.platform && (project.value || undefined)===filters.project) result.value = resultsResponse.data
  for(const job of jobs) {
   const reason = job.status==='failed' ? `Koleksi gagal: ${job.coverage?.error || 'periksa status sumber'}.` : job.status==='partial' ? `${job.records_collected} postingan ditambahkan; hasil terbatas oleh sumber atau batas halaman.` : job.status==='completed' ? `${job.records_collected} postingan ditambahkan dari hasil sumber. Aturan proyek tetap diterapkan.` : 'Worker sedang memproses query publik.'
   searchReport.value.platforms[job.platform] = {status:job.status,reason}
  }
  const pending = jobs.length < ids.length || jobs.some(job => ['queued','running'].includes(job.status))
  if(!pending) searchReport.value.status = jobs.every(job => job.status==='failed') ? 'failed' : jobs.some(job => ['failed','partial'].includes(job.status)) ? 'partial' : 'completed'
  if(pending && attempt < 39) pollTimer=setTimeout(() => pollCollections(run,ids,projectId,filters,attempt+1),3000)
  else searchReport.value.message = pending ? 'Koleksi masih diproses. Periksa Data & status pada Monitoring Projects untuk melanjutkan pemantauan.' : 'Pemeriksaan sumber selesai. Lihat status per platform dan hasil dataset di bawah.'
 } catch(e) { if(run === searchRun) error.value='Status koleksi belum dapat diperbarui. Periksa Monitoring Projects; jangan menganggap hasil sudah lengkap.' }
}
function scrollPlatformSearch() { document.getElementById('public-platform-search')?.scrollIntoView({behavior:'smooth',block:'start'}) }
function changePlatform(value) { cancelSearch(); platform.value = value; page.value = 1; load() }
async function open(item) { try { detail.value = (await api.get(`/api/mentions/post/${item.id}`)).data } catch(e) { error.value = errorMessage(e) } }
function searchTopic(topic, section) { router.push({path: section === 'news' ? '/berita-online' : '/social-media', query:{q:topic}}) }
watch(() => [props.section, route.query.q, route.query.project, route.query.search, route.query.collection], () => { cancelSearch(); stopNewsPolling(); newsRun.value=null; q.value = String(route.query.q || ''); project.value = String(route.query.project || ''); platform.value=''; page.value=1; result.value=null; if(props.section==='news' && /^\d+$/.test(String(route.query.collection || ''))) openNewsRun({id:Number(route.query.collection)}); else if(props.section==='social' && q.value.trim()) search(); else load(props.section==='hot' || (props.section==='news' && !!q.value.trim())) })
watch(() => state.refresh, () => { cancelSearch(); q.value = String(route.query.q || ''); page.value=1; load() })
onBeforeUnmount(() => { cancelSearch(); stopNewsPolling(); generation++ })
onMounted(() => { if(props.section==='news' && /^\d+$/.test(String(route.query.collection || ''))) openNewsRun({id:Number(route.query.collection)}); else if(props.section==='social' && q.value.trim()) search(); else load(props.section==='hot' || (props.section==='news' && !!q.value.trim())) })
</script>
<template>
 <div class="page-heading"><div><div class="eyebrow">PUBLIC INTELLIGENCE / {{ section.toUpperCase() }}</div><h1>{{ heading[0] }}<span class="heading-dot">.</span></h1><p class="muted">{{ heading[1] }}</p></div><div class="flex items-center gap-3 flex-wrap"><router-link v-if="section==='news'" :to="{path:'/berita-online/fullscreen',query:{...route.query,q:newsRun?.query ?? q,from:newsRun?.from || newsFrom,to:newsRun?.to || newsTo,collection:newsRun?.id || undefined,project:project || undefined}}" class="discovery-external"><Maximize2 :size="15" />Full Screen</router-link><Button v-if="section==='news' && newsRun?.status==='paused'" :disabled="busy" @click="resumeNews">Lanjutkan pengambilan</Button><Button variant="outline" :disabled="busy" @click="load(section!=='social')"><RefreshCw :size="15" :class="{'animate-spin':busy}" />{{ section==='social' ? 'Refresh' : 'Perbarui berita' }}</Button></div></div>
 <div v-if="error" class="error-box mb-5" role="alert">{{ error }}</div><div v-if="notice" class="success-box mb-5" role="status">{{ notice }}</div>
 <div v-if="busy" class="notice mb-5" role="status"><LoaderCircle class="animate-spin shrink-0" :size="18" />{{ section==='social' ? 'Mencari dataset publik…' : 'Mengambil berita dan memperbarui hasil…' }}</div>
 <form v-if="section!=='hot'" class="discovery-search panel p-5 mb-5" @submit.prevent="search"><Search :size="20" class="teal shrink-0" /><select v-if="section==='news' && project" v-model="q" :disabled="busy" aria-label="Keyword proyek"><option value="">Keyword pertama proyek</option><option v-for="keyword in newsKeywords" :key="keyword.id" :value="keyword.value">{{ keyword.value }}</option></select><input v-else v-model="q" :disabled="busy" :required="section==='social'" maxlength="200" :placeholder="section==='news' ? 'Cari isu, tokoh, peristiwa, atau judul berita…' : 'Cari keyword, hashtag, atau akun publik…'" :aria-label="section==='news' ? 'Pencarian berita online' : 'Pencarian social media'" /><select v-if="section==='social'" v-model="project" :disabled="busy" @change="cancelSearch()" aria-label="Proyek publik"><option value="">Semua proyek publik</option><option v-for="p in state.projects" :key="p.id" :value="p.id">{{ p.name }}</option></select><template v-if="section==='news'"><select v-model="project" :disabled="busy" @change="changeNewsProject" aria-label="Proyek berita"><option value="">Semua berita</option><option v-for="p in state.projects" :key="p.id" :value="p.id">{{ p.name }}</option></select><label class="text-xs muted">Dari tanggal (UTC)<input v-model="newsFrom" :disabled="busy" required type="date" aria-label="Tanggal publikasi mulai" class="block mt-1" /></label><label class="text-xs muted">Sampai tanggal (UTC)<input v-model="newsTo" :disabled="busy" required type="date" :min="newsFrom" aria-label="Tanggal publikasi akhir" class="block mt-1" /></label></template><Button :disabled="busy"><LoaderCircle v-if="busy" :size="15" class="animate-spin" />{{ section==='news' ? 'Ambil Berita' : 'Cari' }}</Button></form>
 <template v-if="section==='social'">
  <div class="notice mb-5"><Info :size="18" /><p>Hubungkan kredensial melalui <router-link to="/settings" class="teal">Settings → Login Meta & akses API</router-link>. Status token dan persetujuan pencarian publik ditampilkan di sana.</p></div>
  <section v-if="searchReport" class="panel p-5 mb-5" role="status" aria-live="polite">
   <div class="flex gap-3 items-start"><Search :size="20" class="teal shrink-0" /><div><h2 class="text-lg">Pencarian “{{ searchReport.query }}”</h2><p class="mt-2 text-sm" :class="['not_started','failed','partial'].includes(searchReport.status) ? 'text-amber-300' : 'teal'">{{ searchReport.message }}</p><p class="muted text-xs mt-2">{{ result ? number(result.results.total) : 'Memeriksa' }} hasil pada dataset tersimpan · {{ date(searchReport.searched_at) }}</p></div></div>
   <div class="two-col mt-4"><div v-for="(source,p) in searchReport.platforms" :key="p" class="rounded-lg border border-white/10 p-4"><div class="flex justify-between gap-3"><strong>{{ labels[p] }}</strong><span class="text-xs" :class="['blocked','failed'].includes(source.status) ? 'text-amber-300' : 'teal'">{{ statusLabels[source.status] || source.status }}</span></div><p class="muted text-xs mt-2 leading-5">{{ source.reason }}</p></div></div>
   <div class="flex flex-wrap gap-4 mt-4 text-xs"><router-link to="/projects" class="teal">Atur sumber & impor data publik →</router-link><button v-if="result && !result.results.total" class="teal" @click="scrollPlatformSearch">Buka pencarian pada situs platform ↓</button></div>
  </section>
  <div class="platform-tabs mb-5"><button :disabled="busy" :class="{active:!platform}" @click="changePlatform('')">Semua Social Media</button><button v-for="p in platforms" :disabled="busy" :key="p" :class="{active:platform===p}" @click="changePlatform(p)">{{ labels[p] }}</button></div>
  <section id="public-platform-search" class="panel p-5 mb-5"><div class="flex gap-3"><Globe :size="20" class="teal shrink-0" /><div><h2>Pencarian langsung di platform</h2><p class="muted text-xs mt-2">Buka hasil pencarian publik pada platform yang dipilih. Platform dapat meminta login; hasil eksternal tidak otomatis disimpan ke aplikasi.</p></div></div><div class="flex flex-wrap gap-3 mt-4"><a v-for="item in destinations" :key="item.platform" :href="q.trim() ? item.url : undefined" :aria-disabled="!q.trim()" :class="{'opacity-40 pointer-events-none':!q.trim()}" target="_blank" rel="noopener noreferrer" class="discovery-external">Cari di {{ labels[item.platform] }}<ExternalLink :size="13" /></a></div><p v-if="!q.trim()" class="muted text-xs mt-3">Masukkan keyword untuk membuka pencarian platform.</p></section>
  <div v-if="result" class="notice mb-5"><Info :size="17" class="shrink-0" /><div>{{ result.scope }}<router-link to="/projects" class="teal block mt-2">Kelola kolektor & impor dataset publik →</router-link></div></div>
  <section v-if="result" class="panel"><div class="panel-heading"><div><h2>Hasil publik terpantau</h2><p>{{ number(result.results.total) }} postingan dalam dataset · {{ platform ? labels[platform] : '5 platform' }}</p></div></div><article v-for="item in result.results.data" :key="item.id" class="discovery-result"><div class="flex justify-between gap-4"><span class="pill">{{ labels[item.platform] }}</span><span class="muted text-xs">{{ date(item.published_at) }}</span></div><button class="text-left mt-4 leading-7" @click="open(item)">{{ item.text?.slice(0,450) || 'Konten tidak tersedia' }}</button><div class="flex justify-between items-center gap-3 mt-4 flex-wrap"><span class="muted text-xs">{{ item.username ? '@'+item.username : 'Penulis tidak disediakan sumber' }} · {{ item.provenance?.provider || item.source_type }}</span><a v-if="safeLink(item.permalink)" :href="safeLink(item.permalink)" target="_blank" rel="noopener noreferrer" class="teal text-xs inline-flex gap-2">Buka sumber <ExternalLink :size="13" /></a></div></article><div v-if="!result.results.data.length" class="empty-state"><Globe :size="35" /><h3>Belum ada hasil publik pada dataset</h3><p>Gunakan pencarian langsung di platform atau tambahkan data melalui proyek publik. Data akun sendiri tidak disertakan.</p></div><div class="pagination"><span>Halaman {{ result.results.current_page }} / {{ result.results.last_page }}</span><div><Button variant="outline" size="icon" aria-label="Hasil sosial sebelumnya" :disabled="busy || page<=1" @click="page--;load()"><ChevronLeft :size="16" /></Button><Button variant="outline" size="icon" aria-label="Hasil sosial berikutnya" :disabled="busy || page>=result.results.last_page" @click="page++;load()"><ChevronRight :size="16" /></Button></div></div></section>
  <details v-if="result" class="panel p-5 mt-5"><summary class="cursor-pointer">Cakupan sumber per platform</summary><div class="space-y-4 mt-4"><p v-for="(source,p) in result.sources" :key="p" class="muted text-xs"><strong>{{ labels[p] }}</strong> · {{ source.ready ? 'Kolektor dikonfigurasi' : 'Kolektor langsung belum siap' }}. {{ source.limitation }}</p></div></details>
 </template>
 <template v-else-if="section==='news'">
  <details v-if="newsHistory.length" class="panel p-5 mb-5"><summary class="cursor-pointer">Riwayat koleksi berita · 10 terbaru</summary><ul class="space-y-3 mt-4"><li v-for="run in newsHistory" :key="run.id"><button type="button" class="teal text-left" :disabled="busy" @click="openNewsRun(run)">#{{ run.id }} · {{ run.query || 'Semua topik' }} · {{ run.from }} — {{ run.to }}</button></li></ul></details>
  <div v-if="result" class="metrics-grid">
   <div class="metric-card"><div class="metric-label">Total Berita Diambil <Newspaper :size="17" /></div><strong>{{ number(result.metrics.total_articles) }}</strong><p class="muted">Tautan unik pada hasil dan rentang terpilih</p></div>
   <div class="metric-card"><div class="metric-label">Penerbit <Globe :size="17" /></div><strong>{{ number(result.metrics.publishers) }}</strong><p class="muted">Domain penerbit pada hasil</p></div>
   <div class="metric-card"><div class="metric-label">Rentang Publikasi</div><strong class="!text-sm">{{ newsRun?.from || newsFrom }} — {{ newsRun?.to || newsTo }}</strong><p class="muted">Tanggal publikasi · UTC</p></div>
   <div class="metric-card"><div class="metric-label">Permintaan Diproses <RefreshCw :size="17" /></div><strong>{{ newsRun?.requests_completed || 0 }}</strong><p class="muted">{{ newsRun ? newsStatusLabels[newsRun.status] : 'Data tersimpan' }}</p></div>
  </div>
  <section v-if="result" class="news-results-panel"><div class="panel-heading"><div><h2>Tabel Berita Online</h2><p>{{ number(result.results.total) }} hasil · {{ result.results.from || 0 }}–{{ result.results.to || 0 }} ditampilkan</p></div><select v-model.number="newsPerPage" aria-label="Jumlah berita per halaman" @change="page=1;load()"><option :value="25">25 per halaman</option><option :value="50">50 per halaman</option><option :value="100">100 per halaman</option></select></div>
   <div class="table-scroll news-card-table"><table><thead><tr><th>NO.</th><th>JUDUL BERITA</th><th>PENERBIT</th><th>TANGGAL PUBLIKASI (UTC)</th><th>DIAMBIL (UTC)</th><th>TAUTAN</th></tr></thead><tbody><tr v-for="(article,index) in result.results.data" :key="article.id"><td class="news-card-number" data-label="No."><span>{{ (result.results.from || 1)+index }}</span></td><td class="news-card-title" data-label="Judul berita"><strong>{{ article.title }}</strong></td><td data-label="Penerbit"><span class="news-publisher-badge">{{ article.publisher || article.publisher_domain || 'Tidak tersedia' }}</span></td><td class="news-card-date muted" data-label="Publikasi (UTC)">{{ fullDate(article.published_at) }}</td><td class="news-card-date muted" data-label="Diambil (UTC)">{{ fullDate(article.collected_at) }}</td><td class="news-card-actions" data-label="Tautan"><div class="flex flex-col items-start gap-2"><a v-if="safeLink(article.url)" :href="safeLink(article.url)" target="_blank" rel="noopener noreferrer" class="discovery-external whitespace-nowrap">Lihat Link <ExternalLink :size="13" /></a><span v-else class="muted">Tidak tersedia</span></div></td></tr><tr v-if="!result.results.data.length"><td colspan="6"><div class="empty-state"><Newspaper :size="30" /><h3>{{ ['queued','running'].includes(newsRun?.status) ? 'Pengambilan sedang berjalan' : 'Belum ada berita pada rentang ini' }}</h3><p>Hasil akan muncul saat koleksi diproses. Periksa keyword, tanggal, dan status sumber.</p></div></td></tr></tbody></table></div>
   <div class="pagination"><span>Halaman {{ result.results.current_page }} / {{ result.results.last_page }} · {{ number(result.results.total) }} berita</span><div><Button variant="outline" size="icon" aria-label="Berita sebelumnya" :disabled="busy || page<=1" @click="page--;load()"><ChevronLeft :size="16" /></Button><Button variant="outline" size="icon" aria-label="Berita berikutnya" :disabled="busy || page>=result.results.last_page" @click="page++;load()"><ChevronRight :size="16" /></Button></div></div>
  </section>
 </template>
 <template v-else-if="section==='hot' && result">
  <div class="metrics-grid"><div class="metric-card"><div class="metric-label">Jendela Hot Topik <Flame :size="17" /></div><strong>24<small> jam</small></strong><p class="muted">Dibandingkan 24 jam sebelumnya</p></div><div class="metric-card"><div class="metric-label">Dokumen sosial · 48 jam <Globe :size="17" /></div><strong>{{ number(result.coverage.social_documents_48h) }}</strong><p class="muted">Postingan publik unik terpantau</p></div><div class="metric-card"><div class="metric-label">Berita · 48 jam <Newspaper :size="17" /></div><strong>{{ number(result.coverage.news_documents_48h) }}</strong><p class="muted">Artikel terpantau lintas penerbit</p></div><div class="metric-card"><div class="metric-label">Kandidat topik <Flame :size="17" /></div><strong>{{ result.topics.length }}</strong><p class="muted">Minimal muncul pada 2 dokumen</p></div></div>
  <div class="notice mb-5"><Info :size="18" class="shrink-0" /><p>Peringkat dihitung dari data terpantau, bukan seluruh internet. Kandidat topik menggunakan kata yang sering muncul; belum memakai pengelompokan isu AI. Terakhir dihitung {{ date(result.generated_at) }}.</p></div>
  <div class="hot-topic-grid"><article v-for="(topic,index) in result.topics" :key="topic.topic" class="panel p-6"><div class="flex justify-between gap-3 items-center"><span class="eyebrow">TOP {{ String(index+1).padStart(2,'0') }}</span><span v-if="topic.cross_channel" class="pill teal">Social + Berita</span><span v-else class="pill">{{ topic.social_mentions ? 'Social Media' : 'Berita Online' }}</span></div><h2 class="text-2xl mt-5 capitalize">{{ topic.topic }}</h2><div class="flex gap-5 flex-wrap my-5"><span><strong class="teal text-xl">{{ topic.mentions }}</strong> <small class="muted">dokumen / 24 jam</small></span><span class="muted text-xs">{{ topic.source_count }} sumber · {{ topic.social_mentions }} sosial · {{ topic.news_mentions }} berita</span></div><p class="muted text-xs">{{ topic.change_percent===null ? 'Belum ada dokumen pada periode pembanding.' : `${topic.change_percent>0?'+':''}${topic.change_percent}% dibandingkan 24 jam sebelumnya (${topic.previous_mentions} dokumen).` }}</p><div class="border-t border-white/10 mt-5 pt-4 space-y-3"><a v-for="(evidence,i) in topic.evidence" :key="i" :href="safeLink(evidence.url) || undefined" target="_blank" rel="noopener noreferrer" class="block text-xs leading-5 hover:text-emerald-300"><span class="muted">{{ evidence.source }} · </span>{{ evidence.title }} <ExternalLink v-if="safeLink(evidence.url)" :size="11" class="inline" /></a></div><div class="flex gap-4 mt-5 text-xs teal"><button @click="searchTopic(topic.topic,'social')">Telusuri sosial →</button><button @click="searchTopic(topic.topic,'news')">Telusuri berita →</button></div></article></div>
  <div v-if="!result.topics.length" class="panel empty-state"><Flame :size="35" /><h3>Data belum cukup untuk merangking topik</h3><p>Perbarui berita atau koleksi data sosial publik. Setiap kandidat perlu minimal dua dokumen dalam 24 jam terakhir.</p></div>
  <details class="panel p-5 mt-5"><summary class="cursor-pointer">Metode & batas cakupan</summary><p class="muted text-xs mt-4 leading-6">{{ result.coverage.method }} Maksimal {{ result.coverage.social_limit }} postingan sosial dan {{ result.coverage.news_limit }} berita dalam 48 jam. Berita terakhir diambil {{ date(result.coverage.latest_news_collection) }}.</p></details>
 </template>
 <MentionDetail :detail="detail" @close="detail=null" />
</template>

<style scoped>
.news-results-panel{margin-top:24px}.news-results-panel>.panel-heading{padding:22px 24px;background:#101c2a;border:1px solid #ffffff0e;border-radius:14px}.news-card-table{padding:0 4px}.news-card-table table{border-collapse:separate;border-spacing:0 14px;width:100%}.news-card-table th{background:transparent;border:0;padding:14px 20px 2px;font-size:10px;letter-spacing:.1em;color:#829bb7}.news-card-table tbody tr{filter:drop-shadow(0 5px 9px #00000020)}.news-card-table td{padding:24px 20px;background:linear-gradient(180deg,#132131,#101b29);border-top:1px solid #ffffff12;border-bottom:1px solid #ffffff0c;vertical-align:middle;transition:border-color .15s}.news-card-table td:first-child{border-left:1px solid #ffffff12;border-radius:14px 0 0 14px}.news-card-table td:last-child{border-right:1px solid #ffffff12;border-radius:0 14px 14px 0}.news-card-table tbody tr:hover td{border-top-color:#38d9a944;border-bottom-color:#38d9a92b}.news-card-title{min-width:240px;width:38%}.news-card-table tbody td:nth-child(3){min-width:150px}.news-card-title strong{display:block;color:#d8e7f7;font-size:14px;font-weight:500;line-height:1.85;overflow-wrap:anywhere}.news-card-number span{display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;border-radius:10px;background:#38d9a90c;color:#5ee2bd;border:1px solid #38d9a91c;font-size:12px}.news-publisher-badge{display:inline-block;font-size:12px;line-height:1.6;padding:6px 10px;border-radius:8px;border:1px solid #ffffff10;background:#0b1522;color:#a9c2df;max-width:170px;overflow-wrap:anywhere}.news-card-date{white-space:nowrap;font-size:12px;font-variant-numeric:tabular-nums}.news-card-actions .discovery-external{min-height:42px;font-size:12px;padding:10px 13px}.news-results-panel>.pagination{padding:20px 24px;border:1px solid #ffffff0e;border-radius:14px;background:#101c2a}
@media(max-width:900px){.news-card-table{overflow:visible;padding:0}.news-card-table table,.news-card-table tbody{display:block;min-width:0;width:100%}.news-card-table thead{display:none}.news-card-table tbody tr{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:18px 16px;margin-top:16px;padding:20px;background:linear-gradient(135deg,#142333,#101b29);border:1px solid #ffffff12;border-radius:14px;box-shadow:0 6px 20px #0002;filter:none}.news-card-table td,.news-card-table td:first-child,.news-card-table td:last-child{padding:0;border:0;border-radius:0;background:none;min-width:0;white-space:normal}.news-card-table td::before{content:attr(data-label);display:block;color:#7890ab;font-size:10px;letter-spacing:.06em;text-transform:uppercase;margin-bottom:8px}.news-card-table .news-card-number{grid-column:1/-1}.news-card-table .news-card-number::before,.news-card-table .news-card-title::before,.news-card-table .news-card-actions::before{display:none}.news-card-table tbody td:nth-child(3){min-width:0}.news-card-table .news-card-title{grid-column:1/-1;width:auto;min-width:0}.news-card-table .news-card-title strong{font-size:15px;line-height:1.75}.news-card-table .news-card-actions{grid-column:1/-1;border-top:1px solid #ffffff0e;padding-top:16px}.news-card-actions>div{flex-direction:row;flex-wrap:wrap}.news-card-table td[colspan]{grid-column:1/-1}.news-results-panel>.panel-heading{padding:18px;gap:16px;flex-wrap:wrap}.news-results-panel>.pagination{padding:18px;flex-wrap:wrap;gap:12px}}
@media(prefers-reduced-motion:reduce){.news-card-table td{transition:none}}
</style>
