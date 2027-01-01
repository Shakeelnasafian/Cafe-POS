<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { photosOf, priceOf } from './menu';

/** The whole menu at once. Phones get the sections as pictures; wider screens also get the items of one section. */
const props = defineProps({ sections: Array, current: String });
const emit = defineEmits(['close', 'section', 'item']);
const panel = ref(null);
const shown = ref(props.current ?? props.sections[0].id);
const section = computed(() => props.sections.find((s) => s.id === shown.value) ?? props.sections[0]);
const face = (s) => photosOf(s.items[0])[0];

// A short wait, so that moving the mouse across the list towards the items does not switch section.
let timer;
const hover = (id) => {
    clearTimeout(timer);
    timer = setTimeout(() => (shown.value = id), 120);
};
const stay = () => clearTimeout(timer);
const onKey = (e) => e.key === 'Escape' && !document.querySelector('dialog[open]') && emit('close');
onMounted(() => {
    window.addEventListener('keydown', onKey);
    panel.value.focus({ preventScroll: true });
});
onUnmounted(() => {
    stay();
    window.removeEventListener('keydown', onKey);
});
</script>
<template>
    <div class="absolute inset-x-0 top-full h-dvh bg-leaf-deep/60" @click.self="emit('close')">
        <div id="all-menu" ref="panel" tabindex="-1" role="region" aria-label="Full menu" class="max-h-[calc(100dvh-8.5rem)] overflow-y-auto overscroll-contain bg-white outline-none">
            <ul class="grid grid-cols-3 gap-x-3 gap-y-4 p-4 sm:grid-cols-4 md:hidden">
                <li v-for="s in sections" :key="s.id">
                    <button class="block w-full text-center" @click="emit('section', s.id)"><img v-if="face(s)" :src="face(s)" alt="" class="aspect-square w-full rounded-xl object-cover" /><span v-else class="block aspect-square w-full rounded-xl bg-mango-soft"></span><span class="mt-1.5 block leading-tight font-semibold">{{ s.name }}</span></button>
                </li>
            </ul>
            <div class="mx-auto hidden max-w-6xl md:flex">
                <ul class="w-56 shrink-0 border-r border-line py-3 pl-4">
                    <li v-for="s in sections" :key="s.id"><button class="flex min-h-10 w-full items-center rounded-l-lg px-3 text-left font-semibold aria-[current]:bg-mango" :aria-current="section.id === s.id ? 'true' : null" @mouseenter="hover(s.id)" @mouseleave="stay" @click="stay(); shown = s.id">{{ s.name }}</button></li>
                </ul>
                <div class="min-w-0 flex-1 px-6 py-5">
                    <div class="flex items-center justify-between gap-4"><h2 class="text-2xl leading-none">{{ section.name }}</h2><button class="min-h-11 font-semibold underline" @click="emit('section', section.id)">Go to {{ section.name }}</button></div>
                    <ul class="mt-2 grid grid-cols-2 gap-x-6 lg:grid-cols-3">
                        <li v-for="i in section.items" :key="i.id"><button class="flex w-full items-center gap-3 rounded-lg p-1.5 text-left hover:bg-mango-soft" @click="emit('item', i)"><span v-if="photosOf(i).length" class="flex size-14 shrink-0 gap-px overflow-hidden rounded-lg bg-mango-soft"><img v-for="(src, n) in photosOf(i).slice(0, 2)" :key="n" :src="src" alt="" class="h-full min-w-0 flex-1 object-cover" /></span><span class="min-w-0"><span class="block leading-tight font-semibold">{{ i.name }}</span><span class="text-sm text-soft">{{ priceOf(i) }}</span></span></button></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</template>
