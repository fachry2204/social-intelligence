<script setup>
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { Instagram, AtSign, Check, Info } from 'lucide-vue-next'
import { api, errorMessage, date } from '@/lib/api'
import Button from './ui/button/Button.vue'
defineProps({ data: Object, busy: Boolean, compact: Boolean })
const route=useRoute(), working=ref(false), error=ref('')
async function connect(platform) {
 working.value=true; error.value=''
 try { const response=await api.post(`/api/connections/${platform}/authorize`); window.location.assign(response.data.url) }
 catch(e) { error.value=errorMessage(e); working.value=false }
}
const failureMessage = () => {
 const reasons={instagram_no_assigned_assets:'Token valid, tetapi tidak ada aset Instagram yang dibagikan. Pilih portofolio bisnis dan akun profesional yang benar.',instagram_selected_asset_unavailable:'Aset Instagram tidak cocok dengan ID akun yang dikonfigurasi.',permission_denied:'Meta menolak izin. Periksa permission dan akses aset.',network_error:'Server tidak dapat menghubungi Meta.',token_expired:'Token atau kode login kedaluwarsa. Mulai login kembali.',invalid_token:'Token tidak valid untuk aplikasi ini.'}
 const code=String(route.query.provider_code || '')
 return (reasons[route.query.reason] || 'Login gagal. Periksa konfigurasi, callback HTTPS dan akses aset di Meta Developer.')+(/^\d+$/.test(code) ? ` Kode Meta: ${code}.` : '')
}
</script>
<template>
 <div v-if="route.query.oauth" class="notice mb-5" role="status">{{ route.query.oauth==='connected' ? 'OAuth tersambung. Periksa status izin koleksi publik di bawah.' : route.query.oauth==='denied' ? 'Otorisasi dibatalkan.' : failureMessage() }}</div>
 <div v-if="error" class="error-box mb-5" role="alert">{{ error }}</div>
 <div class="notice mb-5"><Info :size="18" /><p>Login menghasilkan kredensial API sesuai izin yang Anda berikan. Akses postingan publik memerlukan persetujuan Meta secara terpisah.</p></div>
 <div class="two-col"><article v-for="platform in ['instagram','threads']" :key="platform" class="panel p-7">
  <span class="integration-logo" :class="platform"><Instagram v-if="platform==='instagram'" :size="32" /><AtSign v-else :size="32" /></span>
  <h2 class="text-xl mt-6">{{ platform==='instagram' ? 'Meta / Instagram' : 'Threads' }}</h2>
  <ul class="space-y-3 my-6 text-xs"><li v-for="[key,label] in [['client_id_configured','App ID'],['client_secret_configured','App Secret'],['https_ready','Callback HTTPS'],...(data.platforms?.[platform]?.login_mode==='unified' ? [['config_id_configured','Configuration ID'],['instagram_account_id_configured','ID aset Instagram']] : [])]" :key="key" class="flex gap-2 items-start"><Check v-if="data.platforms?.[platform]?.[key]" :size="14" class="teal shrink-0" /><Info v-else :size="14" class="text-amber-300 shrink-0" /><span>{{ label }} — {{ data.platforms?.[platform]?.[key] ? 'Siap' : 'Belum siap' }}</span></li></ul>
  <Button v-if="data.can_manage" :disabled="working || busy || !data.platforms?.[platform]?.ready" @click="connect(platform)">{{ data.connections.some(c => c.platform===platform) ? 'Login ulang' : 'Login' }} {{ platform==='instagram' ? 'Meta / Instagram' : 'Threads' }}</Button>
  <p v-else class="muted text-xs">Login hanya dapat dilakukan administrator workspace.</p>
  <div class="mt-5 text-xs space-y-3"><p :class="data.public_sources?.[platform]?.credential_ready ? 'teal' : 'muted'">Kredensial koleksi publik: {{ data.public_sources?.[platform]?.credential_ready ? 'Tersedia' : 'Belum tersedia / izin token belum sesuai' }}</p><p :class="data.public_sources?.[platform]?.approval_configured ? 'teal' : 'text-amber-300'">Persetujuan akses publik: {{ data.public_sources?.[platform]?.approval_configured ? 'Dikonfigurasi oleh administrator' : 'Belum dikonfigurasi — lengkapi App Review Meta' }}</p><p class="muted leading-5">{{ data.public_sources?.[platform]?.limitation }}</p><p v-if="data.public_sources?.[platform]?.last_probe" class="muted">Pemeriksaan API terakhir: {{ data.public_sources[platform].last_probe.reason }} · {{ date(data.public_sources[platform].last_probe.checked_at) }}</p><p class="muted break-all">Callback: {{ data.platforms?.[platform]?.redirect_uri || 'Belum dikonfigurasi' }}</p></div>
 </article></div>
 <section class="panel p-6 mt-6"><h2>Langkah mengaktifkan koleksi publik</h2><ol class="list-decimal pl-5 space-y-3 text-sm muted mt-4"><li>Lengkapi App ID, App Secret dan callback HTTPS pada konfigurasi server. Untuk Meta / Instagram, cocokkan Configuration ID dan ID aset Instagram.</li><li>Login melalui tombol di atas dan izinkan aset serta permission yang diperlukan. Token disimpan terenkripsi di server.</li><li>Ajukan Instagram Public Content Access untuk hashtag, atau threads_keyword_search untuk pencarian Threads. Setelah disetujui Meta, administrator mengonfigurasi akses publik dan login ulang untuk izin baru.</li><li>Buat proyek publik dengan hashtag Instagram atau keyword Threads, lalu mulai koleksi.</li></ol><div class="flex flex-wrap gap-4 mt-5 text-sm"><a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener noreferrer" class="teal">Buka Meta Developer ↗</a><a href="/api/integration-guide" target="_blank" rel="noopener noreferrer" class="teal">Panduan konfigurasi lokal ↗</a><router-link to="/projects" class="teal">Buka proyek monitoring →</router-link></div><p class="muted text-xs mt-4">Login Meta tidak menyediakan akses ke TikTok atau X. Kolektor Facebook publik belum tersedia pada aplikasi ini.</p></section>
 <section class="panel mt-6"><div class="panel-heading"><h2>Kredensial sumber tersimpan</h2></div><div v-if="!data.connections.length" class="empty-inline">Belum ada kredensial sumber.</div><article v-for="c in data.connections" :key="c.id" class="alert-row"><div><h3>{{ c.platform }} · @{{ c.username }}</h3><p class="muted text-xs mt-2">Status: {{ c.status }} · Token: {{ c.token_status==='valid' ? 'Tersedia, belum kedaluwarsa secara lokal' : c.token_status==='expired' ? 'Kedaluwarsa — login ulang' : 'Belum tersedia' }}</p><p class="muted text-xs mt-2">Izin: {{ c.permissions?.join(', ') || 'Belum terverifikasi' }}</p></div></article></section>
</template>
