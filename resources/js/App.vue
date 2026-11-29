<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Activity, LayoutDashboard, FolderKanban, Search, Instagram, AtSign, MessagesSquare, MessageSquareText, ChartNoAxesCombined, Hash, TrendingUp, Users, Bell, FileText, Plug, Settings, ChevronDown, PanelLeftClose, PanelLeftOpen, LogOut, ArrowUpRight, ShieldCheck, LoaderCircle, Command, ArrowRight, Globe, Newspaper, Flame } from 'lucide-vue-next'
import Button from '@/components/ui/button/Button.vue'
import { api, csrf, errorMessage } from '@/lib/api'
import { state } from '@/lib/state'
const router = useRouter(), route = useRoute()
const ready = ref(false), busy = ref(false), error = ref(''), register = ref(false), collapsed = ref(false), search = ref('')
const form = ref({ name: '', username: '', email: '', password: '', password_confirmation: '' })
const nav = [
 ['WORKSPACE', [['overview','Overview',LayoutDashboard],['projects','Monitoring Projects',FolderKanban]]],
 ['PUBLIC DISCOVERY', [['social-media','Social Media',Globe],['berita-online','Berita Online',Newspaper],['hot-topik','Hot Topik',Flame],['lookup-domain','Lookup Domain',Globe],['matadunia','MataDunia',Globe]]],
 ['ANALITIK', [['sentiment','Sentiment Analysis',ChartNoAxesCombined],['hashtags','Hashtag Intelligence',Hash],['alerts','Alerts',Bell],['reports','Reports',FileText]]],
 ['PENGATURAN', [['integrations','Sumber Data',Plug],['settings','Settings',Settings]]],
]
const title = computed(() => nav.flatMap(group => group[1]).find(item => route.path === '/' + item[0])?.[1] || 'Workspace')
async function initialize() {
 try { state.user = (await api.get('/api/user')).data; await loadWorkspace() } catch (e) { if (e.response?.status !== 401) error.value = errorMessage(e) } finally { ready.value = true }
}
async function loadWorkspace() {
 const [projects, system] = await Promise.all([api.get('/api/projects'), api.get('/api/system')]); state.projects = projects.data; state.demo = system.data.demo
}
async function authenticate() {
 busy.value = true; error.value = ''
 try { await csrf(); state.user = (await api.post(register.value ? '/register' : '/login', form.value)).data; form.value.password = ''; form.value.password_confirmation = ''; await loadWorkspace() } catch(e) { error.value = errorMessage(e) } finally { busy.value = false }
}
async function logout() { try { await api.post('/api/logout'); state.user = null; state.projects = []; state.filters = { project: '', platform: '', from: '', to: '', q: '' } } catch(e) { error.value = errorMessage(e) } }
function globalSearch() { state.filters.q = search.value; router.push({path:'/social-media',query:{q:search.value,search:Date.now()}}) }
onMounted(initialize)
</script>
<template>
 <div v-if="!ready" class="loading-screen"><Activity class="text-emerald-300 animate-pulse" :size="36" /><p>Menyiapkan workspace…</p></div>
 <div v-else-if="!state.user" class="auth-layout">
  <div class="auth-story"><div class="brand"><span class="brand-icon"><Activity /></span><span>social<span class="text-emerald-300">intelligence</span><small>PUBLIC LISTENING</small></span></div>
   <span class="pill mt-20"><i class="status-dot"></i> SOCIAL MEDIA & ONLINE NEWS</span><h1>Listen closer.<br>Understand<br><span>the conversation.</span></h1><p>Pahami percakapan publik melalui data, konteks, dan bukti yang dapat ditinjau.</p><div class="auth-grid"><span><ShieldCheck /> Official API architecture</span><span><ChartNoAxesCombined /> Evidence-driven analytics</span></div><small class="muted">PUBLIC SOCIAL LISTENING · SOCIAL INTELLIGENCE</small>
  </div>
  <div class="auth-form"><div class="w-full max-w-sm"><span class="eyebrow">YOUR INTELLIGENCE WORKSPACE</span><h2 class="text-3xl font-semibold mt-3 mb-2">{{ register ? 'Buat akun baru' : 'Selamat datang kembali' }}</h2><p class="muted mb-8">{{ register ? 'Mulai dengan workspace pribadi yang kosong.' : 'Masuk untuk membuka dashboard analitik Anda.' }}</p>
   <div v-if="error" class="error-box mb-5" role="alert">{{ error }}</div>
   <form @submit.prevent="authenticate" class="space-y-5"><label v-if="register">Nama lengkap<input v-model="form.name" required autocomplete="name" maxlength="100" /></label><label>Username<input v-model="form.username" required autocomplete="username" placeholder="Masukkan username" maxlength="50" autocapitalize="none" spellcheck="false" /></label><label v-if="register">Email kontak<input v-model="form.email" type="email" required autocomplete="email" placeholder="nama@organisasi.id" /></label><label>Kata sandi<input v-model="form.password" type="password" required :autocomplete="register ? 'new-password' : 'current-password'" /></label><template v-if="register"><p class="muted text-xs">Minimal 12 karakter, huruf besar, huruf kecil, dan angka.</p><label>Konfirmasi kata sandi<input v-model="form.password_confirmation" type="password" required autocomplete="new-password" /></label></template><Button class="w-full" :disabled="busy"><LoaderCircle v-if="busy" class="animate-spin" :size="17" />{{ register ? 'Buat akun' : 'Masuk ke workspace' }}<ArrowRight :size="17" /></Button></form>
   <button class="text-sm text-slate-400 mt-6 hover:text-white" @click="register = !register; error = ''">{{ register ? 'Sudah punya akun? Masuk' : 'Belum punya akun? Daftar' }}</button>
   <p class="muted text-xs mt-10 border-t border-white/10 pt-5">Telusuri percakapan publik, berita lintas penerbit, dan topik yang ramai pada sumber terpantau.</p>
  </div></div>
 </div>
 <main v-else-if="route.meta.newsFullscreen" class="news-fullscreen-shell"><router-view /></main>
 <div v-else class="app-layout" :class="{ collapsed }">
  <aside class="sidebar"><router-link to="/overview" class="brand"><span class="brand-icon"><Activity :size="23" /></span><span v-if="!collapsed">social<span class="text-emerald-300">intelligence</span><small>PUBLIC LISTENING</small></span></router-link>
   <div v-if="!collapsed" class="workspace-tag"><span class="workspace-avatar">SI</span><div>Intelligence Workspace<small>Personal workspace</small></div><ChevronDown :size="14" /></div>
   <nav><div v-for="[group, items] in nav" :key="group" class="nav-group"><p v-if="!collapsed" class="nav-label">{{ group }}</p><router-link v-for="[path,label,icon] in items" :key="path" :to="'/' + path" :title="label" class="nav-link"><component :is="icon" :size="17" /><span v-if="!collapsed">{{ label }}</span><span v-if="path === 'overview' && !collapsed" class="nav-active-dot"></span></router-link></div></nav>
   <div class="sidebar-bottom"><div v-if="!collapsed" class="dev-state"><span class="status-dot"></span>{{ state.demo ? 'Demo environment' : 'Real data workspace' }}<small>Public Social Listening</small></div><div class="user-card"><span class="user-avatar">{{ state.user.name.slice(0,2).toUpperCase() }}</span><div v-if="!collapsed" class="flex-1 min-w-0"><strong>{{ state.user.name }}</strong><small>{{ state.user.role?.name || 'analyst' }}</small></div><button aria-label="Keluar" title="Keluar" @click="logout"><LogOut :size="17" /></button></div></div>
  </aside>
  <div class="app-main"><header class="topbar"><div class="flex items-center gap-4"><Button variant="ghost" size="icon" :aria-label="collapsed ? 'Buka sidebar' : 'Tutup sidebar'" @click="collapsed = !collapsed"><PanelLeftOpen v-if="collapsed" :size="18" /><PanelLeftClose v-else :size="18" /></Button><span class="breadcrumb">Workspace <span>/</span> <b>{{ title }}</b></span></div><div class="flex items-center gap-5"><form @submit.prevent="globalSearch" class="global-search"><Search :size="16" /><input v-model="search" aria-label="Cari media sosial" placeholder="Cari percakapan…" /><kbd>↵</kbd></form><span v-if="state.demo" class="demo-badge">DEMO DATA</span><router-link to="/alerts" class="notification-icon" aria-label="Buka notifikasi"><Bell :size="19" /><i></i></router-link></div></header>
   <div v-if="error" class="error-box m-5" role="alert">{{ error }}</div><main class="content"><router-view /></main><footer>Social Intelligence <span>Public Listening · {{ state.demo ? 'Synthetic development dataset' : 'Data API & dataset bersumber' }}</span></footer>
  </div>
 </div>
</template>
