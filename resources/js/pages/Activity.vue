<script setup>
import { ref, watch } from 'vue';
import DataTable from '../components/DataTable.vue';
import PageHead from '../components/PageHead.vue';
import Pager from '../components/Pager.vue';
import { api } from '../lib/api';
import { useLoad } from '../lib/ui';

const search = ref('');
const page = ref(1);
const list = useLoad(() => api.get('/activity', { search: search.value, page: page.value }));
let wait;
watch(search, () => {
    clearTimeout(wait);
    wait = setTimeout(() => (page.value === 1 ? list.reload() : (page.value = 1)), 300);
});
watch(page, list.reload);
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="User activity"><input v-model="search" type="search" class="input sm:!w-64" placeholder="Search activity" aria-label="Search activity" /></PageHead>
        <DataTable :rows="list.data?.data" :loading="list.loading" :error="list.error" empty="No activity matches." :columns="[{ key: 'description', label: 'What happened' }, { key: 'user', label: 'User' }, { key: 'created_at', label: 'Time', type: 'datetime' }]" @retry="list.reload"><template #user="{ row }">{{ row.user?.name ?? 'System' }}</template></DataTable>
        <Pager v-model="page" :data="list.data" />
    </div>
</template>
