<script setup>
defineProps({ data: Object });
const page = defineModel();
</script>
<template>
    <nav v-if="data?.last_page > 1" class="mt-4 flex items-center justify-center gap-3" aria-label="Pages">
        <button class="btn btn-small" :disabled="page <= 1" @click="page--">Newer</button>
        <span class="text-sm">Page {{ data.current_page }} of {{ data.last_page }}</span>
        <button class="btn btn-small" :disabled="page >= data.last_page" @click="page++">Older</button>
    </nav>
</template>
