<script setup>
import { ref } from 'vue';
import DataTable from '../components/DataTable.vue';
import Field from '../components/Field.vue';
import Modal from '../components/Modal.vue';
import PageHead from '../components/PageHead.vue';
import { api } from '../lib/api';
import { ROLES } from '../lib/format';
import { useAction, useLoad } from '../lib/ui';

const list = useLoad(() => api.get('/users'));
const { busy, run } = useAction();
const form = ref(null);
const does = { admin: 'Everything, including users and backups.', manager: 'Everything except selling, users and backups.', cashier: 'Sells and reprints bills. Cannot see costs or profit.', inventory_manager: 'Stock, recipes, purchases, suppliers and stock reports.' };
const save = () => run(async () => {
    const f = { ...form.value, password: form.value.password || null };
    await (f.id ? api.put(`/users/${f.id}`, f) : api.post('/users', f));
    form.value = null;
    list.reload();
}, 'User saved');
</script>
<template>
    <div class="p-4 lg:p-6">
        <PageHead title="Users"><button class="btn btn-main" @click="form = { name: '', username: '', password: '', role: 'cashier', is_active: true }">Add user</button></PageHead>
        <DataTable :rows="list.data?.data" :loading="list.loading" :error="list.error" clickable :columns="[{ key: 'name', label: 'Name' }, { key: 'username', label: 'Username' }, { key: 'role', label: 'Role' }, { key: 'last_login_at', label: 'Last signed in', type: 'datetime' }, { key: 'state', label: 'Status' }]" @open="form = { ...$event, password: '' }" @retry="list.reload"><template #role="{ row }">{{ ROLES[row.role] }}</template><template #state="{ row }"><span class="tag" :class="row.is_active ? 'bg-leaf-soft text-leaf' : 'bg-line'">{{ row.is_active ? 'Active' : 'Switched off' }}</span></template></DataTable>
        <Modal v-if="form" :title="form.id ? form.name : 'Add user'" @close="form = null">
            <form id="user" class="space-y-4" @submit.prevent="save"><Field v-model="form.name" label="Name" maxlength="100" required /><Field v-model="form.username" label="Username" autocapitalize="none" autocomplete="off" pattern="[A-Za-z0-9._\-]+" hint="Letters, numbers, dots and dashes" required /><Field v-model="form.password" :label="form.id ? 'New password (leave empty to keep)' : 'Password'" type="password" autocomplete="new-password" minlength="8" :required="!form.id" hint="8 characters or more" /><Field v-model="form.role" label="Role" :options="ROLES" :hint="does[form.role]" /><Field v-model="form.is_active" type="checkbox" label="Can sign in" /></form>
            <template #footer><button form="user" class="btn btn-main" :disabled="busy">Save user</button></template>
        </Modal>
    </div>
</template>
