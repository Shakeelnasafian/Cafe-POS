<script setup>
import { ref } from 'vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { toast, useAction, useLoad } from '../lib/ui';

const list = useLoad(() => api.get('/backups'));
const { busy, run } = useAction();
const create = () => run(async () => { await api.post('/backups', null, { timeout: 600000 }); list.reload(); }, 'Backup created');
const upload = (event) => run(async () => {
    const body = new FormData();
    body.append('file', event.target.files[0]);
    event.target.value = '';
    await api.post('/backups/upload', body, { timeout: 600000 });
    list.reload();
}, 'Backup uploaded');
const restoring = ref(null);
const confirm = ref('');
const restore = () => run(async () => {
    const { data } = await api.post(`/backups/${restoring.value.name}/restore`, { confirm: confirm.value }, { timeout: 1800000 });
    restoring.value = null;
    toast(`Restored. The data from before is saved as ${data}`);
    list.reload();
});
const size = (n) => (n > 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.ceil(n / 1024)} KB`);
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Backups"><label class="btn">Upload a backup<input type="file" accept=".zip" class="sr-only" :disabled="busy" @change="upload" /></label><button class="btn btn-main" :disabled="busy" @click="create">Back up now</button></PageHead>
        <p class="mb-4 max-w-prose text-soft">A backup is made every morning. Download one to another computer now and then, so you still have it if the server is lost.</p>
        <DataTable :rows="list.data?.data" :loading="list.loading" :error="list.error" empty="No backups yet." :columns="[{ key: 'name', label: 'Backup' }, { key: 'created_at', label: 'Made', type: 'datetime' }, { key: 'size', label: 'Size' }]" @retry="list.reload"><template #size="{ row }">{{ size(row.size) }}</template><template #actions="{ row }"><button class="btn btn-small" :disabled="busy" @click="run(() => api.download(`/backups/${row.name}`, {}, row.name))">Download</button> <button class="btn btn-small text-chilli" @click="restoring = row; confirm = ''">Restore</button></template></DataTable>
        <Modal v-if="restoring" title="Restore this backup?" @close="restoring = null"><form id="restore" class="space-y-4" @submit.prevent="restore"><p>All data goes back to how it was in <strong>{{ restoring.name }}</strong>. Sales, stock and users added since then are removed. A copy of today's data is saved first.</p><Field v-model="confirm" label="Type RESTORE to confirm" autocomplete="off" required /></form><template #footer><button class="btn" @click="restoring = null">Keep current data</button><button form="restore" class="btn btn-bad" :disabled="busy || confirm !== 'RESTORE'">Restore backup</button></template></Modal>
    </div>
</template>
