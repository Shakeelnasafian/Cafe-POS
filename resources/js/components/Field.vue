<script setup>
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps({ label: String, type: { type: String, default: 'text' }, options: [Array, Object], hint: String });
const model = defineModel();
const id = useId();
</script>
<template>
    <div>
        <label v-if="type === 'checkbox'" class="flex min-h-11 items-center gap-3 font-medium"><input v-model="model" type="checkbox" class="size-5 accent-leaf" v-bind="$attrs" />{{ label }}</label>
        <template v-else>
            <label :for="id" class="label">{{ label }}</label>
            <select v-if="options" :id="id" v-model="model" class="input" v-bind="$attrs">
                <template v-if="Array.isArray(options)"><option v-for="o in options" :key="o.id" :value="o.id">{{ o.name }}</option></template>
                <template v-else><option v-for="(name, value) in options" :key="value" :value="value">{{ name }}</option></template>
            </select>
            <input v-else-if="type === 'number'" :id="id" v-model.number="model" type="number" inputmode="decimal" step="any" class="input" v-bind="$attrs" />
            <input v-else :id="id" v-model="model" :type="type" class="input" v-bind="$attrs" />
        </template>
        <p v-if="hint" class="mt-1 text-sm text-soft">{{ hint }}</p>
    </div>
</template>
