<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
import * as echarts from 'echarts/core'
import { LineChart, PieChart, BarChart, GraphChart } from 'echarts/charts'
import { GridComponent, TooltipComponent, LegendComponent, AriaComponent } from 'echarts/components'
import { CanvasRenderer } from 'echarts/renderers'
echarts.use([LineChart, PieChart, BarChart, GraphChart, GridComponent, TooltipComponent, LegendComponent, AriaComponent, CanvasRenderer])
const props = defineProps({ option: Object, label: String, height: { default: '270px' } })
const root = ref(null)
let chart, observer
function render() { if (chart) chart.setOption({ backgroundColor: 'transparent', color: ['#38d9a9','#f17885','#8899b5','#b59bf6','#f0bc6b','#4b5d74'], textStyle: { fontFamily: 'Segoe UI, sans-serif', color: '#8e9bb0' }, aria: { enabled: true }, ...props.option }, true) }
onMounted(() => { chart = echarts.init(root.value); render(); observer = new ResizeObserver(() => chart.resize()); observer.observe(root.value) })
watch(() => props.option, render, { deep: true })
onBeforeUnmount(() => { observer?.disconnect(); chart?.dispose() })
</script>
<template><div ref="root" role="img" :aria-label="label" :style="{ height, width: '100%' }"></div></template>
