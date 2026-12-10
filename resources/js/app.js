import { autoAnimatePlugin } from '@formkit/auto-animate/vue';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';

const appName = import.meta.env.VITE_APP_NAME || 'FamilyLock CAM #48';
const pages = import.meta.glob('./Pages/**/*.vue');

// Recuperación segura si un despliegue actualiza hashes de chunks en pestañas abiertas todo el día (Kiosco/Secretaría)
window.addEventListener('vite:preloadError', () => {
    const clave = 'familylock_preload_reload_at';
    const ahora = Date.now();
    try {
        const ultimo = Number(sessionStorage.getItem(clave) || '0');
        if (ahora - ultimo < 10_000) {
            return;
        }
        sessionStorage.setItem(clave, String(ahora));
    } catch {
        // Sin sessionStorage disponible
    }
    window.location.reload();
});

createInertiaApp({
    title: (title) => {
        if (!title) return appName;
        return title.includes('FamilyLock') ? title : `${title} · ${appName}`;
    },
    resolve: (name) => {
        const loader = pages[`./Pages/${name}.vue`];
        if (!loader) {
            throw new Error(`Página Inertia no encontrada: ${name}`);
        }
        return loader();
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
