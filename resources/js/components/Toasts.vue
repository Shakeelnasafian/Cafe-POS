<script setup>
import { nextTick, ref, watch } from 'vue';
import { openDialogs, toasts } from '../lib/ui';

/**
 * Short messages. An open window (Modal) covers everything on the page whatever its z-index, so this is a popover:
 * the browser puts whichever opened last on top. It is reopened for every new message and every new window.
 */
const box = ref(null);
watch([() => toasts.at(-1)?.id, openDialogs], async () => {
    await nextTick();
    // Browsers from before 2024 may not know popovers. The message then shows as it always did.
    if (!box.value?.showPopover) return;
    if (box.value.matches(':popover-open')) box.value.hidePopover();
    if (toasts.length) box.value.showPopover();
});
</script>
<template>
    <div ref="box" popover="manual" class="pointer-events-none fixed z-50 m-0 flex h-auto w-full max-w-none flex-col items-center gap-2 overflow-visible border-0 bg-transparent p-0 px-4" role="status" aria-live="polite">
        <p v-for="t in toasts" :key="t.id" class="max-w-md rounded-lg px-4 py-3 font-semibold text-white shadow-lg" :class="t.kind === 'bad' ? 'bg-chilli' : 'bg-leaf-deep'">{{ t.message }}</p>
    </div>
</template>
