<script setup>
import { computed } from 'vue'
import { DialogRoot, DialogPortal, DialogOverlay, DialogContent, DialogTitle, DialogDescription, DialogClose } from 'reka-ui'
import { X, ExternalLink } from 'lucide-vue-next'
import SentimentBadge from './SentimentBadge.vue'
import { date } from '@/lib/api'
defineProps({ detail: Object })
defineEmits(['close'])
const safeLink = value => { try { const url = new URL(value); return url.protocol === 'https:' ? url.href : null } catch { return null } }
</script>
<template>
  <DialogRoot :open="!!detail" @update:open="value => !value && $emit('close')"><DialogPortal><DialogOverlay class="modal-overlay" /><DialogContent class="modal-content">
    <DialogTitle class="text-xl font-semibold">Detail percakapan</DialogTitle><DialogDescription class="muted mt-1">Konten tersimpan dan metadata analisis.</DialogDescription>
    <DialogClose class="modal-close" aria-label="Tutup"><X :size="20" /></DialogClose>
    <template v-if="detail"><p v-if="detail.mention.is_demo" class="notice my-5">DATA DEMO · Konten sintetis, label manual. Bukan hasil AI.</p>
      <div class="flex justify-between items-center mt-6"><strong>@{{ detail.mention.username || 'Tidak tersedia' }}</strong><SentimentBadge :value="detail.mention.analysis?.sentiment" /></div>
      <p class="mention-text my-5">{{ detail.mention.text || 'Konten tidak tersedia' }}</p>
      <dl class="detail-grid"><dt>Platform</dt><dd>{{ detail.mention.platform }}</dd><dt>Waktu publikasi</dt><dd>{{ date(detail.mention.published_at) }}</dd><dt>Confidence</dt><dd>{{ detail.mention.analysis ? Math.round(detail.mention.analysis.confidence * 100) + '%' : 'Belum dianalisis' }}</dd><dt>Emosi / Topik</dt><dd>{{ detail.mention.analysis?.emotion || 'N/A' }} / {{ detail.mention.analysis?.topic || 'N/A' }}</dd><dt>Model</dt><dd>{{ detail.mention.analysis?.model_version?.version || 'Belum tersedia' }}</dd><dt>Kata kunci</dt><dd>{{ detail.mention.analysis?.keywords?.join(', ') || 'N/A' }}</dd><dt>Ketersediaan</dt><dd>{{ detail.mention.availability_status }}</dd></dl>
      <div class="mt-5 rounded-lg border border-white/10 p-4 text-xs"><p>Sumber koleksi: {{ detail.mention.source_type || 'Tidak tersedia' }}</p><p class="muted mt-2">Penyedia: {{ detail.mention.provenance?.provider || 'Tidak tercatat' }} · Metode: {{ detail.mention.provenance?.method || 'Tidak tercatat' }}</p><p v-if="detail.mention.provenance?.query" class="muted mt-2">Query: {{ detail.mention.provenance.query }}</p></div>
      <p class="eyebrow mt-7 mb-2">POSTINGAN ASAL</p><p class="muted">{{ detail.original_post }}</p>
      <a v-if="safeLink(detail.mention.permalink)" :href="safeLink(detail.mention.permalink)" target="_blank" rel="noopener noreferrer" class="text-emerald-300 flex gap-2 mt-5">Buka sumber <ExternalLink :size="16" /></a><p v-else class="muted text-xs mt-5">Tautan sumber tidak tersedia untuk fixture demo.</p>
      <p class="eyebrow mt-7">KOMENTAR TERKAIT</p><div v-for="comment in detail.related_comments" :key="comment.id" class="related-comment"><span class="muted">@{{ comment.username }}</span><p>{{ comment.text }}</p></div>
    </template>
  </DialogContent></DialogPortal></DialogRoot>
</template>
