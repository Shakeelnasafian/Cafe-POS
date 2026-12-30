import '../css/shop.css';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import Shop from './shop/Shop.vue';

createApp(Shop).use(createPinia()).mount('#shop');
