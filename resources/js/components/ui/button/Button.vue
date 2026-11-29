<script setup>
import { Primitive } from 'reka-ui'
import { cva } from 'class-variance-authority'
import { cn } from '@/lib/utils'
defineProps({ as: { default: 'button' }, variant: { default: 'default' }, size: { default: 'default' }, class: { default: '' } })
const variants = cva('inline-flex items-center justify-center gap-2 rounded-lg text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 disabled:pointer-events-none disabled:opacity-45', {
 variants: { variant: { default: 'bg-emerald-400 text-slate-950 hover:bg-emerald-300', outline: 'border border-white/10 bg-white/[.025] text-slate-200 hover:bg-white/[.07]', ghost: 'text-slate-400 hover:bg-white/5 hover:text-white' }, size: { default: 'h-10 px-4', sm: 'h-8 px-3 text-xs', icon: 'h-9 w-9' } }, defaultVariants: { variant: 'default', size: 'default' }
})
</script>
<template><Primitive :as="as" :class="cn(variants({ variant, size }), $props.class)"><slot /></Primitive></template>
