import { createRouter, createWebHistory } from 'vue-router';
import { useAuth } from './stores/auth';
import Activity from './pages/Activity.vue';
import Backups from './pages/Backups.vue';
import Dashboard from './pages/Dashboard.vue';
import Deals from './pages/Deals.vue';
import Expenses from './pages/Expenses.vue';
import Inventory from './pages/Inventory.vue';
import Login from './pages/Login.vue';
import Movements from './pages/Movements.vue';
import Orders from './pages/Orders.vue';
import Pos from './pages/Pos.vue';
import Products from './pages/Products.vue';
import Purchases from './pages/Purchases.vue';
import Recipes from './pages/Recipes.vue';
import Reports from './pages/Reports.vue';
import Sales from './pages/Sales.vue';
import Settings from './pages/Settings.vue';
import Suppliers from './pages/Suppliers.vue';
import Users from './pages/Users.vue';

/** One list drives the routes, the menu and who can see what. */
export const pages = [
    { path: '/sell', name: 'Sell', icon: 'sell', component: Pos, can: 'sales.create' },
    { path: '/orders', name: 'Orders', icon: 'truck', component: Orders, can: 'orders.view' },
    { path: '/dashboard', name: 'Dashboard', icon: 'home', component: Dashboard, can: 'dashboard.view' },
    { path: '/sales', name: 'Sales', icon: 'bill', component: Sales, can: 'sales.view' },
    { path: '/inventory', name: 'Inventory', icon: 'box', component: Inventory, can: 'inventory.view', group: 'Stock' },
    { path: '/chicken', name: 'Chicken', icon: 'drum', component: Inventory, props: { chicken: true }, can: 'inventory.view', group: 'Stock' },
    { path: '/movements', name: 'Stock history', icon: 'clock', component: Movements, can: 'inventory.view', group: 'Stock' },
    { path: '/purchases', name: 'Purchases', icon: 'truck', component: Purchases, can: 'purchases.manage', group: 'Stock' },
    { path: '/suppliers', name: 'Suppliers', icon: 'people', component: Suppliers, can: 'purchases.manage', group: 'Stock' },
    { path: '/products', name: 'Products', icon: 'tag', component: Products, can: 'products.manage', group: 'Menu' },
    { path: '/recipes', name: 'Recipes', icon: 'list', component: Recipes, can: 'recipes.manage', group: 'Menu' },
    { path: '/deals', name: 'Deals', icon: 'star', component: Deals, can: 'deals.manage', group: 'Menu' },
    { path: '/expenses', name: 'Expenses', icon: 'cash', component: Expenses, can: 'expenses.manage', group: 'Money' },
    { path: '/reports', name: 'Reports', icon: 'chart', component: Reports, can: 'reports.stock', group: 'Money' },
    { path: '/users', name: 'Users', icon: 'people', component: Users, can: 'users.manage', group: 'System' },
    { path: '/activity', name: 'Activity', icon: 'clock', component: Activity, can: 'activity.view', group: 'System' },
    { path: '/settings', name: 'Settings', icon: 'gear', component: Settings, can: 'settings.manage', group: 'System' },
    { path: '/backups', name: 'Backups', icon: 'save', component: Backups, can: 'backups.manage', group: 'System' },
];

export const homeFor = (auth) => (auth.user?.role === 'cashier' ? '/sell' : pages.find((p) => p.path === '/dashboard' && auth.can(p.can))?.path ?? '/sell');

export const router = createRouter({
    history: createWebHistory('/staff'),
    routes: [
        { path: '/login', component: Login, meta: { public: true } },
        ...pages.map(({ path, component, props, can, name }) => ({ path, component, props, meta: { can, title: name } })),
        { path: '/:rest(.*)*', redirect: () => homeFor(useAuth()) },
    ],
});

router.beforeEach((to) => {
    const auth = useAuth();
    if (!auth.user && !to.meta.public) return '/login';
    if (auth.user && to.path === '/login') return homeFor(auth);
    if (to.meta.can && !auth.can(to.meta.can)) return homeFor(auth);
});
router.afterEach((to) => (document.title = to.meta.title ? `${to.meta.title} | Watan Cafe` : 'Watan Cafe'));
