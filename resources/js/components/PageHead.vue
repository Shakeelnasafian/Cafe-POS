<script setup>
defineProps({ title: String });
</script>
<template>
    <header class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1>{{ title }}</h1><div class="flex flex-wrap items-center gap-2"><slot /></div></header>
</template>
