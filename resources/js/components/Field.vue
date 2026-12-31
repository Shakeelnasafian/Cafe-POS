<script setup>
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps({ label: String, type: { type: String, default: 'text' }, options: [Array, Object], hint: String, error: String });
const model = defineModel();
const id = useId();
</script>
<template>
    <div>
        <label v-if="type === 'checkbox'" class="flex min-h-11 items-center gap-3 font-medium"><input v-model="model" type="checkbox" class="size-5 accent-leaf" v-bind="$attrs" />{{ label }}</label>
        <template v-else>
            <label :for="id" class="label">{{ label }}</label>
            <select v-if="options" :id="id" v-model="model" class="input" :class="error && '!border-chilli'" :aria-invalid="!!error" :aria-describedby="error ? `${id}-error` : null" v-bind="$attrs">
                <template v-if="Array.isArray(options)"><option v-for="o in options" :key="o.id" :value="o.id">{{ o.name }}</option></template>
                <template v-else><option v-for="(name, value) in options" :key="value" :value="value">{{ name }}</option></template>
            </select>
            <input v-else-if="type === 'number'" :id="id" v-model.number="model" type="number" inputmode="decimal" step="any" class="input" v-bind="$attrs" />
            <textarea v-else-if="type === 'textarea'" :id="id" v-model="model" rows="2" class="input" :class="error && '!border-chilli'" :aria-invalid="!!error" :aria-describedby="error ? `${id}-error` : null" v-bind="$attrs" />
            <input v-else :id="id" v-model="model" :type="type" class="input" :class="error && '!border-chilli'" :aria-invalid="!!error" :aria-describedby="error ? `${id}-error` : null" v-bind="$attrs" />
        </template>
        <p v-if="error" :id="`${id}-error`" class="mt-1 text-sm font-semibold text-chilli">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-sm text-soft">{{ hint }}</p>
    </div>
</template>
