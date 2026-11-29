<script setup>
import { computed, onMounted, ref } from 'vue'
import { FolderKanban, Plus, ArrowUpRight, Upload, Search, Pause, Pencil, RefreshCw, Info } from 'lucide-vue-next'
import { useRouter } from 'vue-router'
import { api, date, errorMessage, number } from '@/lib/api'
import { state } from '@/lib/state'
import Button from './ui/button/Button.vue'

const props = defineProps({ projects: Array })
const emit = defineEmits(['refresh'])
const router = useRouter(), sources = ref(null), busy = ref(false), error = ref(''), message = ref(''), editing = ref(false), editId = ref(null)
const jobs = ref([]), selected = ref(null), file = ref(null), provider = ref(''), fileInput = ref(null)
const today = () => new Date().toLocaleDateString('en-CA')
const empty = () => ({ name: '', description: '', platforms: ['instagram', 'facebook', 'threads', 'tiktok', 'x'], status: 'active', starts_at: today(), ends_at: '', keywords: '', hashtags: '', exclusions: '', public_accounts: '', match_mode: 'any', auto_collect: false, collection_interval_minutes: 60 })
const form = ref(empty())
const selectedProject = computed(() => props.projects.find(p => p.id === selected.value))
const split = value => value.split(/[,\n]/).map(s => s.trim()).filter(Boolean)
function edit(project = null) {
 editId.value = project?.id || null
 form.value = project ? { ...empty(), ...project, starts_at: project.starts_at.slice(0,10), ends_at: project.ends_at?.slice(0,10) || '', keywords: project.keywords.map(k => k.value).join('\n'), hashtags: project.hashtags.map(k => k.value).join('\n'), exclusions: project.exclusions.map(k => k.value).join('\n'), public_accounts: (project.public_accounts || []).join('\n') } : empty()
 editing.value = true; error.value = ''; message.value = ''
}
async function save() {
 busy.value = true; error.value = ''; message.value = ''
 try {
  const payload = { ...form.value, ends_at: form.value.ends_at || null }
  for (const key of ['keywords', 'hashtags', 'exclusions', 'public_accounts']) payload[key] = split(form.value[key])
  await (editId.value ? api.patch(`/api/projects/${editId.value}`, payload) : api.post('/api/projects', payload))
  editing.value = false; message.value = 'Proyek isu disimpan. Tambahkan data melalui kolektor publik atau impor CSV.'; emit('refresh')
 } catch(e) { error.value = errorMessage(e) } finally { busy.value = false }
}
async function showJobs(project) {
 selected.value = project.id; error.value = ''
 try { jobs.value = (await api.get(`/api/projects/${project.id}/collections`)).data } catch(e) { error.value = errorMessage(e) }
}
async function collect(project) {
 busy.value = true; error.value = ''; message.value = ''
 try { message.value = (await api.post(`/api/projects/${project.id}/collect`)).data.message; await showJobs(project); emit('refresh') }
 catch(e) { error.value = errorMessage(e) } finally { busy.value = false }
}
async function importCsv() {
 if (!file.value || !selected.value) return
 busy.value = true; error.value = ''; message.value = ''
 try {
  const payload = new FormData(); payload.append('file', file.value); payload.append('source_name', provider.value)
  const { data } = await api.post(`/api/projects/${selected.value}/import`, payload)
  message.value = `Impor: ${data.inserted} ditambahkan, ${data.duplicates} duplikat, ${data.excluded} di luar aturan proyek.`
  file.value = null; if(fileInput.value) fileInput.value.value = ''; emit('refresh'); await showJobs({id:selected.value})
 } catch(e) { error.value = errorMessage(e) } finally { busy.value = false }
}
function view(project) { state.filters.project = project.id; router.push({path:'/social-media',query:{project:project.id}}) }
onMounted(async () => { try { sources.value = (await api.get('/api/public-sources')).data } catch(e) { error.value = errorMessage(e) } })
</script>
<template>
 <div class="notice mb-5"><Info :size="18" class="shrink-0" /><p>Monitoring isu lintas akun publik. Keyword, hashtag, dan akun target menentukan relevansi. Cakupan mengikuti sumber data yang tersedia; hasil tidak mewakili seluruh platform.</p></div>
 <div v-if="error" class="error-box mb-5" role="alert">{{ error }}</div>
 <div v-if="message" class="success-box mb-5" role="status">{{ message }}</div>
 <section class="panel p-6 mb-6 public-listening-form">
  <div class="flex justify-between gap-4 items-center flex-wrap"><div><h2 class="text-lg">Public Listening Projects</h2><p class="muted text-sm mt-2">Pantau isu dan percakapan dari berbagai akun, tanpa membuat proyek dari akun sendiri.</p></div><Button @click="edit()"><Plus :size="16" />Buat proyek isu</Button></div>
  <div v-if="sources" class="two-col mt-6">
   <div v-for="(source,platform) in sources.platforms" :key="platform" class="rounded-lg border border-white/10 p-4"><h3 class="capitalize">{{ platform }} · {{ source.method }} <span class="pill ml-2">{{ source.ready ? 'Siap' : 'Perlu akses sumber' }}</span></h3><p class="muted text-xs mt-3">{{ source.limitation }}</p><p class="muted text-xs mt-2">Kredensial: {{ source.credential_ready ? 'siap' : 'belum siap' }} · Persetujuan akses publik: {{ source.approval_configured ? 'dikonfigurasi operator' : 'belum dikonfigurasi' }}</p><p v-if="source.last_probe" class="text-amber-300 text-xs mt-3">Uji API {{ date(source.last_probe.checked_at) }}: {{ source.last_probe.reason }} · kode {{ source.last_probe.provider_code || 'tidak tersedia' }}</p></div>
  </div>
  <p class="muted text-xs mt-4">Impor CSV tersedia untuk dataset publik dari penyedia eksternal atau hasil riset Anda. Akun target menyaring data yang masuk; fitur ini tidak mengunduh semua postingan akun secara otomatis.</p>
 </section>
 <section v-if="editing" class="panel p-6 mb-6 public-listening-form">
  <h2 class="text-lg mb-5">{{ editId ? 'Edit proyek isu' : 'Proyek isu baru' }}</h2>
  <form @submit.prevent="save" class="space-y-5">
   <div class="two-col"><label>Nama isu<input v-model="form.name" required maxlength="150" placeholder="Misalnya: Transportasi Jakarta" /></label><label>Status<select v-model="form.status"><option value="active">Aktif</option><option value="paused">Dijeda</option></select></label></div>
   <label>Deskripsi<textarea v-model="form.description" rows="2" maxlength="2000" /></label>
   <div class="flex gap-6"><label v-for="platform in ['instagram','facebook','threads','tiktok','x']" :key="platform" class="flex gap-2 items-center capitalize"><input v-model="form.platforms" type="checkbox" :value="platform" class="!w-auto" />{{ platform }}</label></div>
   <div class="two-col"><label>Keyword / frasa<textarea v-model="form.keywords" rows="3" placeholder="transportasi publik&#10;kemacetan" /><small class="muted">Satu per baris atau pisahkan koma; maksimal 10.</small></label><label>Hashtag<textarea v-model="form.hashtags" rows="3" placeholder="jakarta&#10;transportasi" /><small class="muted">Maksimal 10; pencarian publik Instagram menggunakan hashtag.</small></label></div>
   <div class="two-col"><label>Kata pengecualian<textarea v-model="form.exclusions" rows="2" placeholder="promo, giveaway" /></label><label>Akun publik target (opsional)<textarea v-model="form.public_accounts" rows="2" placeholder="username1, username2" /></label></div>
   <div class="two-col"><label>Gabungkan aturan<select v-model="form.match_mode"><option value="any">Salah satu cocok (OR)</option><option value="all">Semua cocok (AND)</option></select><small class="muted">Pengecualian selalu membuang konten. Akun target adalah satu kelompok aturan.</small></label><label>Interval koleksi (menit)<input v-model.number="form.collection_interval_minutes" type="number" min="15" max="1440" required /></label></div>
   <div class="two-col"><label>Awal periode konten<input v-model="form.starts_at" type="date" required /></label><label>Akhir periode (opsional)<input v-model="form.ends_at" type="date" /></label></div>
   <label class="flex gap-2 items-center"><input v-model="form.auto_collect" type="checkbox" class="!w-auto" />Koleksi terjadwal ketika sumber siap dan scheduler berjalan</label>
   <p class="muted text-xs">Periode menyaring konten yang diterima; sumber API tidak menjamin arsip historis lengkap. Perubahan aturan berlaku untuk koleksi berikutnya, data lama tetap tersimpan.</p>
   <div class="flex gap-3"><Button :disabled="busy">Simpan proyek</Button><Button type="button" variant="outline" @click="editing=false">Batal</Button></div>
  </form>
 </section>
 <div class="project-grid">
  <article v-for="p in projects" :key="p.id" class="panel project-card">
   <div class="flex justify-between"><span class="project-icon"><FolderKanban :size="22" /></span><span class="pill">{{ p.is_demo ? 'Demo · ' : '' }}{{ p.status }}</span></div>
   <h2 class="mt-5 text-lg">{{ p.name }}</h2><p class="teal text-xs mt-2">{{ p.monitoring_mode === 'public_listening' ? 'Percakapan publik lintas akun' : 'Koleksi akun sendiri / proyek lama' }}</p><p class="muted text-sm mt-3">{{ p.description }}</p>
   <div class="keyword-chips"><span v-for="k in p.keywords" :key="'k'+k.id">{{ k.value }}</span><span v-for="h in p.hashtags" :key="'h'+h.id">#{{ h.value }}</span></div>
   <dl class="detail-grid"><dt>Platform</dt><dd>{{ p.platforms.join(' · ') }}</dd><dt>Postingan tersimpan</dt><dd>{{ number(p.posts_count) }}</dd><dt>Koleksi terakhir</dt><dd>{{ date(p.last_successful_collection_at) }}</dd><dt>Otomatis</dt><dd>{{ p.auto_collect ? `${p.collection_interval_minutes} menit · perlu scheduler` : 'Manual' }}</dd></dl>
   <div class="flex flex-wrap gap-2 mt-5"><Button variant="outline" @click="view(p)">Percakapan <ArrowUpRight :size="14" /></Button><template v-if="p.monitoring_mode==='public_listening'"><Button variant="outline" :disabled="busy" @click="edit(p)"><Pencil :size="14" />Edit</Button><Button :disabled="busy" @click="collect(p)"><Search :size="14" />Koleksi publik</Button><Button variant="outline" @click="showJobs(p)"><Upload :size="14" />Data & status</Button></template></div>
  </article>
  <div v-if="!projects.length" class="panel empty-state"><FolderKanban :size="32" /><h3>Mulai dari isu yang ingin dipantau</h3><p>Buat proyek dengan keyword atau hashtag, kemudian pilih sumber koleksi atau impor dataset publik.</p></div>
 </div>
 <section v-if="selectedProject" class="panel p-6 mt-6 public-listening-form">
  <div class="flex justify-between gap-4"><h2 class="text-lg">Data & status · {{ selectedProject.name }}</h2><Button variant="outline" @click="showJobs(selectedProject)"><RefreshCw :size="14" />Refresh</Button></div>
  <form @submit.prevent="importCsv" class="space-y-4 my-6"><h3>Impor dataset publik CSV</h3><p class="muted text-xs">UTF-8, koma sebagai pemisah, maksimal 2 MB / 1.000 baris. Simpan waktu dalam ISO 8601 dengan zona waktu. Cantumkan URL postingan asli. Impor tidak menguji status publik konten secara langsung.</p><a class="teal text-sm" href="/api/public-import-template" download>Unduh template CSV</a><div class="two-col"><label>Nama sumber / penyedia<input v-model="provider" required maxlength="150" placeholder="Nama penyedia data atau riset" /></label><label>File CSV<input ref="fileInput" type="file" accept=".csv,text/csv" required @change="file=$event.target.files[0]" /></label></div><Button :disabled="busy || !file"><Upload :size="15" />Impor dan cocokkan aturan proyek</Button></form>
  <div class="table-scroll"><table><thead><tr><th>SUMBER / QUERY</th><th>STATUS</th><th>DITAMBAHKAN</th><th>CAKUPAN</th></tr></thead><tbody><tr v-for="job in jobs" :key="job.id"><td>{{ job.platform }} · {{ job.coverage?.query || job.coverage?.provider || '—' }}</td><td>{{ job.status }}</td><td>{{ job.records_collected }}</td><td class="text-xs">{{ job.coverage?.error || job.coverage?.stop_reason || job.coverage?.scope }}<br />{{ job.pages_collected }} halaman · komentar {{ job.coverage?.comments || 'tidak tersedia' }}</td></tr><tr v-if="!jobs.length"><td colspan="4" class="empty-inline">Belum ada koleksi. Nol hasil belum berarti tidak ada percakapan.</td></tr></tbody></table></div>
 </section>
</template>
