<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { openDialogs } from '../lib/ui';
import Icon from './Icon.vue';

defineProps({ title: String, wide: Boolean });
const emit = defineEmits(['close']);
const dialog = ref(null);
// The browser's own dialog handles focus, Escape and screen readers.
onMounted(() => {
    dialog.value.showModal();
    openDialogs.value++;
});
onUnmounted(() => {
    dialog.value?.close();
    openDialogs.value--;
});
</script>
<template>
    <dialog ref="dialog" class="m-0 mt-auto max-h-[92dvh] w-full max-w-none flex-col overflow-hidden rounded-t-2xl bg-white p-0 text-ink backdrop:bg-leaf-deep/60 open:flex sm:m-auto sm:rounded-2xl" :class="wide ? 'sm:max-w-3xl' : 'sm:max-w-lg'" :aria-label="title" @cancel.prevent="emit('close')">
        <header class="flex shrink-0 items-center justify-between gap-3 border-b border-line py-2 pr-2 pl-5">
            <h2 class="truncate">{{ title }}</h2>
            <button type="button" class="btn btn-quiet w-11 !px-0" aria-label="Close" @click="emit('close')"><Icon name="close" /></button>
        </header>
        <div class="min-h-0 overflow-y-auto overscroll-contain p-5"><slot /></div>
        <footer v-if="$slots.footer" class="flex shrink-0 flex-wrap justify-end gap-2 border-t border-line p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]"><slot name="footer" /></footer>
    </dialog>
</template>
