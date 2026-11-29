<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { ImageOff, ExternalLink, LoaderCircle } from 'lucide-vue-next'
import { newsPreview } from '@/lib/newsPreviews'
const props=defineProps({article:Object})
const root=ref(null), image=ref(null), failed=ref(false), loading=ref(false)
const controller=new AbortController()
let observer
function safeLink(value) {try {const u=new URL(value); return u.protocol==='https:' && !u.username && !u.password ? u.href : null} catch {return null}}
const publication=value=>value ? new Date(value).toLocaleString('id-ID',{timeZone:'UTC',day:'numeric',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'})+' UTC' : 'Tanggal tidak tersedia'
async function loadImage() {
 observer?.disconnect(); loading.value=true
 try {const data=await newsPreview(props.article.id,controller.signal); image.value=safeLink(data?.image_url)} catch {image.value=null} finally {loading.value=false}
}
onMounted(()=>{observer=new IntersectionObserver(entries=>{if(entries.some(e=>e.isIntersecting)) loadImage()},{rootMargin:'100px'}); observer.observe(root.value)})
onBeforeUnmount(()=>{observer?.disconnect(); controller.abort()})
</script>
<template>
 <article ref="root" class="gallery-card">
  <div class="gallery-card-image"><img v-if="image && !failed" :src="image" :alt="'Gambar berita: '+article.title" loading="lazy" referrerpolicy="no-referrer" @error="failed=true" /><div v-else class="gallery-image-empty"><LoaderCircle v-if="loading" :size="28" class="animate-spin" /><ImageOff v-else :size="30" /><span>{{ loading ? 'Memuat gambar sumber…' : 'Gambar belum tersedia' }}</span></div><span class="gallery-source">{{ article.publisher || article.publisher_domain || 'Penerbit berita' }}</span></div>
  <div class="gallery-card-body"><p class="gallery-date">{{ publication(article.published_at) }}</p><h2>{{ article.title }}</h2><div class="gallery-card-links"><a v-if="safeLink(article.url)" :href="safeLink(article.url)" target="_blank" rel="noopener noreferrer">Lihat Link <ExternalLink :size="13" /></a></div></div>
 </article>
</template>
