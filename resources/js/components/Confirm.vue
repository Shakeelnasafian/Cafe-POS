<script setup>
import Modal from './Modal.vue';
defineProps({ title: String, action: String, busy: Boolean });
const emit = defineEmits(['close', 'yes']);
</script>
<template>
    <Modal :title="title" @close="emit('close')"><slot /><template #footer><button class="btn" @click="emit('close')">Keep it</button><button class="btn btn-bad" :disabled="busy" @click="emit('yes')">{{ action }}</button></template></Modal>
</template>
