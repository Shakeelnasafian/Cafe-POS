<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import Field from '../components/Field.vue';
import { homeFor } from '../router';
import { useAuth } from '../stores/auth';

const auth = useAuth();
const router = useRouter();
const username = ref('');
const password = ref('');
const error = ref('');
const busy = ref(false);
async function submit() {
    busy.value = true;
    error.value = '';
    try {
        await auth.login(username.value.trim(), password.value);
        router.push(homeFor(auth));
    } catch (e) {
        error.value = e.status === 429 ? 'Too many tries. Wait a minute, then try again.' : e.message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div class="grid min-h-dvh place-items-center bg-mango p-4">
        <form class="torn w-full max-w-sm bg-white px-7 pt-8 !pb-10" @submit.prevent="submit">
            <img src="/logo.svg" width="500" height="336" class="mx-auto mb-5 w-52" alt="Watan Cafe" />
            <h1 class="mb-4 text-center">Staff sign in</h1>
            <div class="space-y-4">
                <Field v-model="username" label="Username" autocomplete="username" autocapitalize="none" required autofocus />
                <Field v-model="password" label="Password" type="password" autocomplete="current-password" required />
                <p v-if="error" class="font-semibold text-chilli" role="alert">{{ error }}</p>
                <button class="btn btn-main w-full" :disabled="busy">Sign in</button>
            </div>
        </form>
    </div>
</template>
