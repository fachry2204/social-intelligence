<script setup>defineProps({ value: String })</script>
<template><span class="sentiment" :class="(value || 'UNANALYZED').toLowerCase()"><i></i>{{ value || 'UNANALYZED' }}</span></template>
