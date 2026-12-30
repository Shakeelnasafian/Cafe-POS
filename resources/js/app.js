import '../css/app.css';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import App from './App.vue';
import { keepAppOffline } from './lib/offline';
import { router } from './router';

createApp(App).use(createPinia()).use(router).mount('#app');
keepAppOffline();
