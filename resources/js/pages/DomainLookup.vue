<script setup>
import { ref, watch } from 'vue'
import { api, date, errorMessage } from '@/lib/api'
import { state } from '@/lib/state'
import Button from '@/components/ui/button/Button.vue'

const project = ref(''), domain = ref(''), type = ref('A'), history = ref(null), selected = ref(null), error = ref(''), busy = ref(false)
const types = {1:'A', 5:'CNAME', 15:'MX', 2:'NS', 16:'TXT', 28:'AAAA'}
const endpoint = () => `/api/projects/${project.value}/domain-lookups`
async function load(page = 1) {
 if (!project.value || busy.value) return
 busy.value = true; error.value = ''
 try { history.value = (await api.get(endpoint(), {params:{page}})).data }
 catch (e) { error.value = errorMessage(e) }
 finally { busy.value = false }
}
async function lookup() {
 if (!project.value || busy.value) return
 busy.value = true; error.value = ''; selected.value = null
 try { selected.value = (await api.post(endpoint(), {domain:domain.value, type:type.value})).data }
 catch (e) { error.value = errorMessage(e) }
 finally { busy.value = false }
 if (selected.value) await load()
}
watch(project, () => { history.value = null; selected.value = null; error.value = ''; load() })
</script>

<template>
 <div class="page-heading"><div><div class="eyebrow">PUBLIC INTELLIGENCE</div><h1>Lookup Domain<span class="heading-dot">.</span></h1><p class="muted">Periksa catatan DNS publik dan simpan hasilnya di proyek.</p></div></div>
 <p class="notice mb-5">Nama domain dikirim ke Google Public DNS. Hasil adalah cuplikan saat pencarian, bukan verifikasi kepemilikan domain.</p>
 <p v-if="error" class="error-box mb-5" role="alert">{{ error }}</p>
 <form class="panel p-5 flex flex-wrap gap-4 items-end mb-5" @submit.prevent="lookup">
  <label>Proyek<select v-model="project" required :disabled="busy" class="block mt-1"><option disabled value="">Pilih proyek</option><option v-for="p in state.projects" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
  <label>Domain<input v-model.trim="domain" required maxlength="254" placeholder="example.com" :disabled="busy" class="block mt-1" /></label>
  <label>Jenis catatan<select v-model="type" :disabled="busy" class="block mt-1"><option v-for="name in ['A','AAAA','MX','NS','TXT','CNAME']" :key="name">{{ name }}</option></select></label>
  <Button type="submit" :disabled="busy || !project">{{ busy ? 'Memuat…' : 'Cek DNS' }}</Button>
 </form>
 <p v-if="!state.projects.length" class="muted mb-5"><router-link to="/projects" class="teal">Buat proyek</router-link> untuk menyimpan hasil lookup.</p>
 <section v-if="selected" class="panel p-5 mb-5" aria-live="polite">
  <h2>{{ selected.domain }} · {{ selected.type }}</h2><p class="muted text-sm mb-3">{{ date(selected.created_at) }}</p>
  <p v-if="!selected.records.length">{{ selected.dns_status === 3 ? 'Resolver melaporkan nama domain tidak ditemukan (NXDOMAIN).' : 'Tidak ada catatan jawaban untuk pencarian ini.' }}</p>
  <div v-else class="table-scroll"><table><thead><tr><th>Nama</th><th>Jenis</th><th>TTL (detik)</th><th>Nilai</th></tr></thead><tbody><tr v-for="(row, i) in selected.records" :key="i"><td>{{ row.name }}</td><td>{{ types[row.type] || row.type }}</td><td>{{ row.ttl }}</td><td class="break-all">{{ row.data }}</td></tr></tbody></table></div>
 </section>
 <section v-if="history" class="panel p-5"><h2>Riwayat Lookup Proyek</h2><p v-if="!history.data.length" class="muted mt-3">Belum ada lookup tersimpan.</p>
  <ul class="space-y-3 my-4"><li v-for="run in history.data" :key="run.id"><button type="button" class="teal text-left break-all" @click="selected = run">{{ run.domain }} · {{ run.type }} · {{ date(run.created_at) }}</button></li></ul>
  <div v-if="history.last_page > 1" class="pagination"><span>Halaman {{ history.current_page }} / {{ history.last_page }}</span><div><Button :disabled="busy || history.current_page <= 1" @click="load(history.current_page - 1)">Sebelumnya</Button><Button :disabled="busy || history.current_page >= history.last_page" @click="load(history.current_page + 1)">Berikutnya</Button></div></div>
 </section>
</template>
