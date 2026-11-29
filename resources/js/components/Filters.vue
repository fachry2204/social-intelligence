<script setup>
import { state } from '@/lib/state'
import { SlidersHorizontal, RotateCcw } from 'lucide-vue-next'
import Button from './ui/button/Button.vue'
defineProps({ keyword: { type: Boolean, default: false } })
const emit = defineEmits(['apply'])
function reset() { state.filters = { project: '', platform: '', from: '', to: '', q: '' }; emit('apply') }
</script>
<template><form class="filters" @submit.prevent="$emit('apply')"><SlidersHorizontal class="filter-icon" :size="17" /><select v-model="state.filters.project" aria-label="Filter proyek"><option value="">Semua proyek</option><option v-for="p in state.projects" :key="p.id" :value="p.id">{{ p.name }}</option></select><select v-model="state.filters.platform" aria-label="Filter platform"><option value="">Semua platform</option><option value="instagram">Instagram</option><option value="threads">Threads</option><option value="facebook">Facebook</option><option value="tiktok">TikTok</option><option value="x">X</option></select><div class="date-range"><input v-model="state.filters.from" type="date" aria-label="Tanggal mulai" /><span>—</span><input v-model="state.filters.to" type="date" aria-label="Tanggal akhir" /></div><input v-if="keyword" v-model="state.filters.q" placeholder="Keyword atau username…" aria-label="Filter kata kunci" class="filter-keyword" /><Button size="sm" variant="outline">Terapkan</Button><Button type="button" variant="ghost" size="icon" aria-label="Reset filter" @click="reset"><RotateCcw :size="14" /></Button></form></template>
