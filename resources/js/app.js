import { autoAnimatePlugin } from '@formkit/auto-animate/vue';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';

const appName = import.meta.env.VITE_APP_NAME || 'FamilyLock CAM #48';

createInertiaApp({
    title: (title) => {
        if (!title) return appName;
        return title.includes('FamilyLock') ? title : `${title} · ${appName}`;
    },
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
        const page = pages[`./Pages/${name}.vue`];
        if (!page) {
            throw new Error(`Página Inertia no encontrada: ${name}`);
        }
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(autoAnimatePlugin)
            .mount(el);
    },
    progress: {
        delay: 140,
        color: '#009FE3',
        includeCSS: true,
        showSpinner: false,
    },
});
