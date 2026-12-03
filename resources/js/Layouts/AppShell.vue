<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const page = usePage();
const usuario = computed(() => page.props.auth?.user ?? null);
const kioscoBloqueado = computed(() => Boolean(page.props.kioscoBloqueado));
const flashSuccess = computed(() => page.props.flash?.success ?? null);
const flashError = computed(() => page.props.flash?.error ?? null);
const rutaActual = computed(() => page.url.split('?')[0]);

const menuOpen = ref(false);
const isDark = ref(false);
const isNavigating = ref(false);

let removeStart = null;
let removeFinish = null;

onMounted(() => {
    const saved = localStorage.getItem('theme');
    isDark.value =
        saved === 'dark' ||
        (saved === null && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', isDark.value);

    removeStart = router.on('start', () => {
        isNavigating.value = true;
    });
    removeFinish = router.on('finish', () => {
        isNavigating.value = false;
    });
});

onUnmounted(() => {
    if (typeof removeStart === 'function') {
        removeStart();
    }
    if (typeof removeFinish === 'function') {
        removeFinish();
    }
});

const toggleTheme = () => {
    isDark.value = !isDark.value;
    document.documentElement.classList.toggle('dark', isDark.value);
    localStorage.setItem('theme', isDark.value ? 'dark' : 'light');
};

const cerrarSesion = () => {
    menuOpen.value = false;
    router.post('/logout');
};

const esActiva = (ruta) => {
    if (ruta === '/dashboard') {
        return rutaActual.value === '/dashboard';
    }
    return rutaActual.value === ruta || rutaActual.value.startsWith(`${ruta}/`);
};

const navPrincipal = computed(() => {
    if (kioscoBloqueado.value) {
        return [];
    }
    const can = usuario.value?.can ?? {};
    const items = [];
    if (can.dashboard_consultar) {
        items.push({ href: '/dashboard', label: 'Dashboard', icon: 'grid' });
    }
    if (can.personal_consultar && page.props.modules?.personas) {
        items.push({ href: '/personal', label: 'Personal', icon: 'users' });
    }
    if (can.tutores_consultar && page.props.modules?.personas) {
        items.push({ href: '/tutores', label: 'Tutores', icon: 'users' });
    }
    if (can.gestionar_usuarios) {
        items.push({ href: '/register', label: 'Cuentas', icon: 'user-plus' });
    }
    return items;
});

const navOperacion = computed(() => {
    const can = usuario.value?.can ?? {};
    if (kioscoBloqueado.value) {
        return can.kiosco_access ? [{ href: '/kiosco', label: 'Pase de Lista', icon: 'qr' }] : [];
    }
    const items = [];
    if (can.kiosco_access) {
        items.push({ href: '/kiosco', label: 'Pase de Lista', icon: 'qr' });
    }
    if (can.credenciales_generar && page.props.modules?.credenciales) {
        items.push({ href: '/credenciales', label: 'Credenciales', icon: 'id-card' });
    }
    if (can.eventos_consultar && page.props.modules?.eventos) {
        items.push({ href: '/eventos', label: 'Agenda', icon: 'calendar' });
    }
    if (can.historial_consultar && page.props.modules?.historial) {
        items.push({ href: '/historial', label: 'Historial', icon: 'history' });
    }
    if (can.estadisticas_consultar && page.props.modules?.historial) {
        items.push({ href: '/estadisticas', label: 'Estadísticas', icon: 'chart' });
    }
    if (can.expedientes_consultar && page.props.modules?.expedientes) {
        items.push({ href: '/expedientes', label: 'Expedientes', icon: 'folder' });
    }
    if (can.notificaciones_consultar && page.props.modules?.notificaciones) {
        items.push({ href: '/notificaciones', label: 'Notificaciones', icon: 'bell' });
    }
    return items;
});
</script>

<template>
    <div
        class="bg-slate-50 dark:bg-[#0b0f19] text-slate-800 dark:text-slate-100 font-sans flex min-h-screen transition-colors duration-300 relative"
        @keydown.escape="menuOpen = false"
    >
        <!-- Enlace de accesibilidad para teclado -->
        <a
            href="#contenido-principal"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] btn-premium text-xs"
        >
            Saltar al contenido principal
        </a>

        <!-- Fondo ambiental sutil (v1.4.8) -->
        <div class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
            <div class="absolute -top-32 -left-32 w-[45vw] h-[45vw] rounded-full bg-sky-400/[0.07] dark:bg-sky-500/[0.04] blur-[120px]"></div>
            <div class="absolute top-[25%] -right-20 w-[40vw] h-[40vw] rounded-full bg-purple-500/[0.05] dark:bg-purple-600/[0.03] blur-[140px]"></div>
        </div>

        <!-- Scrim móvil -->
        <div
            v-show="menuOpen"
            class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm z-40 md:hidden"
            aria-hidden="true"
            @click="menuOpen = false"
        ></div>

        <!-- Sidebar escritorio (md+) v1.4.8 -->
        <aside
            class="sidebar-shell hidden md:flex w-64 lg:w-72 text-white sticky top-0 h-screen z-30 flex-col shrink-0 self-start"
            aria-label="Navegación principal"
        >
            <div class="px-4 py-4 border-b border-white/[0.08]">
                <Link
                    :href="kioscoBloqueado || !usuario?.can?.dashboard_consultar ? '/kiosco' : '/dashboard'"
                    class="flex items-center justify-start overflow-hidden rounded-2xl p-1"
                    title="FamilyLock CAM #48"
                >
                    <ApplicationLogo
                        variant="horizontal"
                        force-theme="dark"
                        size="h-14 lg:h-16"
                        alt="CAM Tonalpouhqui #48"
                    />
                </Link>
            </div>

            <nav class="flex-1 min-h-0 px-3 py-3 space-y-0.5 custom-scroll overflow-y-auto" aria-label="Menú principal de escritorio">
                <template v-if="navPrincipal.length > 0">
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.18em] px-3 pt-1 pb-2">
                        Principal
                    </p>
                    <Link
                        v-for="item in navPrincipal"
                        :key="item.href"
                        :href="item.href"
                        :aria-current="esActiva(item.href) ? 'page' : undefined"
                        :class="esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link'"
                    >
                        <AppIcon :name="item.icon" size="w-4 h-4" />
                        <span>{{ item.label }}</span>
                    </Link>
                </template>

                <template v-if="navOperacion.length > 0">
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.18em] px-3 pt-4 pb-2">
                        Operación
                    </p>
                    <Link
                        v-for="item in navOperacion"
                        :key="item.href"
                        :href="item.href"
                        :aria-current="esActiva(item.href) ? 'page' : undefined"
                        :class="esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link'"
                    >
                        <AppIcon :name="item.icon" size="w-4 h-4" />
                        <span>{{ item.label }}</span>
                    </Link>
                </template>
            </nav>

            <div v-if="usuario" class="p-3 border-t border-white/[0.08] space-y-2">
                <div class="flex items-center gap-3 p-2 rounded-xl bg-white/[0.04]">
                    <div class="w-9 h-9 rounded-full bg-gradient-to-tr from-sky-500 to-blue-600 flex items-center justify-center font-display font-black text-xs text-white shadow-sm shrink-0 border border-white/20">
                        {{ usuario.name?.charAt(0)?.toUpperCase() || 'U' }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-slate-100 truncate">{{ usuario.name }}</p>
                        <p class="text-[11px] text-slate-400 truncate">{{ usuario.role }}</p>
                    </div>
                </div>
                <button
                    v-if="!kioscoBloqueado"
                    type="button"
                    class="w-full min-h-[44px] flex items-center justify-center gap-2 text-slate-300 hover:text-rose-300 hover:bg-rose-500/15 px-3 rounded-xl transition-all font-semibold text-xs cursor-pointer"
                    @click="cerrarSesion"
                >
                    <AppIcon name="power" size="w-4 h-4" />
                    <span>Cerrar Sesión</span>
                </button>
                <div
                    v-else
                    class="px-3 py-2 rounded-xl bg-amber-500/15 border border-amber-400/25 text-[11px] text-amber-200 font-semibold text-center"
                >
                    Modo kiosco bloqueado
                </div>
            </div>
        </aside>

        <!-- Sidebar móvil (drawer) -->
        <aside
            id="mobile-nav-drawer"
            v-show="menuOpen"
            role="dialog"
            aria-modal="true"
            class="sidebar-shell md:hidden w-72 text-white fixed top-0 left-0 h-screen z-50 flex flex-col"
            aria-label="Menú de navegación móvil"
        >
            <div class="px-4 py-4 border-b border-white/[0.08] flex items-center justify-between gap-2">
                <ApplicationLogo variant="horizontal" force-theme="dark" size="h-11" alt="CAM Tonalpouhqui #48" />
                <button
                    type="button"
                    class="min-w-[44px] min-h-[44px] rounded-xl text-slate-300 hover:text-white hover:bg-white/10 flex items-center justify-center cursor-pointer"
                    aria-label="Cerrar menú"
                    @click="menuOpen = false"
                >
                    <AppIcon name="x" size="w-5 h-5" />
                </button>
            </div>

            <nav class="flex-1 min-h-0 px-3 py-3 space-y-0.5 custom-scroll overflow-y-auto">
                <template v-if="navPrincipal.length > 0">
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.18em] px-3 pt-1 pb-2">
                        Principal
                    </p>
                    <Link
                        v-for="item in navPrincipal"
                        :key="item.href"
                        :href="item.href"
                        :class="esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link'"
                        @click="menuOpen = false"
                    >
                        <AppIcon :name="item.icon" size="w-4 h-4" />
                        <span>{{ item.label }}</span>
                    </Link>
                </template>

                <template v-if="navOperacion.length > 0">
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.18em] px-3 pt-4 pb-2">
                        Operación
                    </p>
                    <Link
                        v-for="item in navOperacion"
                        :key="item.href"
                        :href="item.href"
                        :class="esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link'"
                        @click="menuOpen = false"
                    >
                        <AppIcon :name="item.icon" size="w-4 h-4" />
                        <span>{{ item.label }}</span>
                    </Link>
                </template>
            </nav>

            <div v-if="usuario" class="p-3 border-t border-white/[0.08] space-y-2">
                <div class="flex items-center gap-3 p-2">
                    <div class="w-9 h-9 rounded-full bg-gradient-to-tr from-sky-500 to-blue-600 flex items-center justify-center font-display font-black text-xs text-white shrink-0">
                        {{ usuario.name?.charAt(0)?.toUpperCase() || 'U' }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-slate-100 truncate">{{ usuario.name }}</p>
                        <p class="text-[11px] text-slate-400 truncate">{{ usuario.role }}</p>
                    </div>
                </div>
                <button
                    v-if="!kioscoBloqueado"
                    type="button"
                    class="w-full min-h-[44px] flex items-center justify-center gap-2 text-slate-300 hover:text-rose-300 hover:bg-rose-500/15 px-3 rounded-xl font-semibold text-xs cursor-pointer"
                    @click="cerrarSesion"
                >
                    <AppIcon name="power" size="w-4 h-4" />
                    <span>Cerrar Sesión</span>
                </button>
            </div>
        </aside>

        <!-- Contenido principal -->
        <div class="flex-1 min-w-0 relative z-10 flex flex-col">
            <header class="bg-white/85 dark:bg-slate-900/85 backdrop-blur-2xl border-b border-slate-200/70 dark:border-white/[0.08] py-3 px-4 sm:px-6 md:px-8 flex justify-between items-center sticky top-0 z-30">
                <div class="flex items-center gap-3 min-w-0">
                    <button
                        type="button"
                        class="md:hidden btn-icon"
                        :aria-expanded="menuOpen"
                        aria-controls="mobile-nav-drawer"
                        aria-label="Abrir menú de navegación"
                        @click="menuOpen = !menuOpen"
                    >
                        <AppIcon name="menu" size="w-5 h-5" />
                    </button>

                    <div class="md:hidden">
                        <ApplicationLogo variant="horizontal" size="h-9" alt="CAM Tonalpouhqui #48" />
                    </div>

                    <div class="hidden md:flex flex-col items-start justify-center min-w-0">
                        <p class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-[0.2em] leading-none mb-1">
                            Centro de Atención Múltiple #48
                        </p>
                        <p v-if="usuario" class="text-base font-black text-slate-800 dark:text-white leading-none font-display truncate">
                            {{ usuario.name }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        class="btn-icon"
                        :title="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                        :aria-label="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                        @click="toggleTheme"
                    >
                        <AppIcon v-if="!isDark" name="moon" size="w-4 h-4" />
                        <AppIcon v-else name="sun" size="w-4 h-4 text-amber-400" />
                    </button>

                    <div
                        v-if="usuario"
                        class="hidden sm:flex items-center gap-2 pl-1.5 pr-3 py-1 rounded-full bg-slate-100/90 dark:bg-slate-800/90 border border-slate-200/70 dark:border-white/10"
                    >
                        <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-sky-500 to-blue-600 text-white flex items-center justify-center font-display font-black text-xs">
                            {{ usuario.name?.charAt(0)?.toUpperCase() || 'U' }}
                        </div>
                        <span class="text-xs font-bold text-slate-700 dark:text-slate-200">
                            {{ usuario.role }}
                        </span>
                    </div>

                    <slot name="header-actions" />
                </div>
            </header>

            <main id="contenido-principal" tabindex="-1" class="flex-1 relative outline-none">
                <div
                    v-if="isNavigating"
                    role="status"
                    aria-live="polite"
                    class="fixed top-16 right-6 z-40 px-4 py-2 rounded-xl bg-white/95 dark:bg-slate-800/95 border border-slate-200 dark:border-white/10 shadow-lg text-xs font-bold text-primary"
                >
                    Cargando...
                </div>

                <div v-if="flashSuccess || flashError" class="max-w-7xl mx-auto px-4 sm:px-6 md:px-8 pt-6">
                    <div
                        v-if="flashSuccess"
                        role="status"
                        class="badge-emerald p-4 rounded-2xl border text-sm font-semibold flex items-center gap-3 w-full justify-start normal-case tracking-normal"
                    >
                        <AppIcon name="check-circle" size="w-4 h-4 shrink-0" />
                        <span>{{ flashSuccess }}</span>
                    </div>
                    <div
                        v-if="flashError"
                        role="alert"
                        class="badge-red p-4 rounded-2xl border text-sm font-semibold flex items-center gap-3 w-full justify-start normal-case tracking-normal"
                    >
                        <AppIcon name="shield" size="w-4 h-4 shrink-0" />
                        <span>{{ flashError }}</span>
                    </div>
                </div>

                <slot />
            </main>
        </div>

        <!-- Panel lateral derecho opcional (ej. Calendario Escolar en Dashboard, sin solapar header ni contenido en escritorio) -->
        <slot name="right-panel" />
    </div>
</template>
