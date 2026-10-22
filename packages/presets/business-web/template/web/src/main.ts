import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import AssetsView from './views/AssetsView.vue';
import AssetDetailView from './views/AssetDetailView.vue';
import AssetFormView from './views/AssetFormView.vue';
import LoginView from './views/LoginView.vue';
const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', redirect: '/assets' },
        { path: '/login', component: LoginView },
        { path: '/assets', component: AssetsView },
        { path: '/assets/new', component: AssetFormView },
        { path: '/assets/:id', component: AssetDetailView },
        { path: '/assets/:id/edit', component: AssetFormView },
    ],
});
createApp(App).use(router).mount('#app');
