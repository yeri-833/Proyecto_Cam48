<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AlertCenter from '@/Components/AlertCenter.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useAlertas } from '@/composables/useAlertas';
import { animateIconPop, animatePageEnter, animateStaggerReveal, animateThemeToggle } from '@/utils/motionEngine';

const page = usePage();
const { exito: alertaExito, error: alertaError, info: alertaInfo, limpiarAlertas } = useAlertas();
const usuario = computed(() => page.props.auth?.user ?? null);
const kioscoBloqueado = computed(() => Boolean(page.props.kioscoBloqueado));
const rutaActual = computed(() => page.url.split('?')[0]);

const menuOpen = ref(false);
const modalCerrarSesion = ref(false);
const cerrandoSesion = ref(false);
const isDark = ref(false);
const isNavigating = ref(false);
const showNavProgress = ref(false);
const sidebarCollapsed = ref(false);
const themeIconRef = ref(null);
const mainContentRef = ref(null);
const desktopNavRef = ref(null);
const activeIndicator = ref({ visible: false, top: 0, height: 22 });
const sidebarTooltip = ref({ show: false, label: '', hint: '', top: 0, left: 0 });

const actualizarIndicadorActivo = () => {
    nextTick(() => {
        const navEl = desktopNavRef.value;
        if (!navEl) {
            activeIndicator.value.visible = false;
            return;
        }
        const activo = navEl.querySelector('[aria-current="page"]');
        if (!activo) {
            activeIndicator.value.visible = false;
            return;
        }
        const altura = Math.max(18, Math.round(activo.offsetHeight * 0.52));
        activeIndicator.value = {
            visible: true,
            top: activo.offsetTop + Math.round((activo.offsetHeight - altura) / 2),
            height: altura,
        };
    });
};

const mostrarTooltipSidebar = (event, label, hint = '', forzar = false) => {
    if (!forzar && !sidebarCollapsed.value) {
        return;
    }
    const target = event?.currentTarget;
    if (!target || typeof target.getBoundingClientRect !== 'function') {
        return;
    }
    const rect = target.getBoundingClientRect();
    sidebarTooltip.value = {
        show: true,
        label,
        hint,
        top: Math.round(rect.top + rect.height / 2),
        left: Math.round(rect.right + 12),
    };
};

const ocultarTooltipSidebar = () => {
    sidebarTooltip.value.show = false;
};

let removeStart = null;
let removeFinish = null;
let navProgressTimer = null;
let welcomePillTimer = null;
let ultimoFlashKey = '';
const welcomePill = ref({ show: false, message: '' });

const cerrarWelcomePill = () => {
    welcomePill.value.show = false;
    if (welcomePillTimer !== null) {
        window.clearTimeout(welcomePillTimer);
        welcomePillTimer = null;
    }
};

const pausarWelcomePill = () => {
    if (welcomePillTimer !== null) {
        window.clearTimeout(welcomePillTimer);
        welcomePillTimer = null;
    }
};

const reanudarWelcomePill = () => {
    if (!welcomePill.value.show) return;
    pausarWelcomePill();
    welcomePillTimer = window.setTimeout(() => {
        welcomePill.value.show = false;
        welcomePillTimer = null;
    }, 2400);
};

const mostrarBienvenidaSesion = (mensaje) => {
    pausarWelcomePill();
    welcomePill.value = { show: true, message: mensaje };
    welcomePillTimer = window.setTimeout(() => {
        welcomePill.value.show = false;
        welcomePillTimer = null;
    }, 3800);

    nextTick(() => {
        const secciones = mainContentRef.value?.querySelectorAll('section, article.kpi-card') ?? [];
        if (secciones.length > 0) {
            animateStaggerReveal(Array.from(secciones).slice(0, 6), {
                distance: 10,
                duration: 340,
                stagger: 45,
                scaleFrom: 0.99,
            });
        }
    });
};

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) {
            return;
        }
        const clave = JSON.stringify([flash.success ?? null, flash.error ?? null, flash.status ?? null]);
        if (clave === ultimoFlashKey && clave === '[null,null,null]') {
            return;
        }
        ultimoFlashKey = clave;

        if (flash.success) {
            if (String(flash.success).startsWith('Sesión iniciada')) {
                mostrarBienvenidaSesion(flash.success);
            } else {
                alertaExito(flash.success, 'Operación completada');
            }
        }
        if (flash.error) {
            alertaError(flash.error, 'No se pudo completar');
        }
        if (flash.status) {
            alertaInfo(flash.status, 'Estado del sistema');
        }
    },
    { immediate: true, deep: true }
);

watch(
    () => page.props.errors,
    (errores) => {
        if (!errores || typeof errores !== 'object') {
            return;
        }
        const mensajes = Object.values(errores).filter((v) => typeof v === 'string' && v.trim().length > 0);
        if (mensajes.length > 0) {
            const resumen =
                mensajes.length === 1
                    ? mensajes[0]
                    : `${mensajes[0]} (+${mensajes.length - 1} observación${mensajes.length - 1 === 1 ? '' : 'es'})`;
            alertaError(resumen, 'Revisa los datos del formulario');
        }
    },
    { deep: true }
);

const onGlobalKeydown = (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'b' && !e.shiftKey && !e.altKey) {
        const activeTag = document.activeElement?.tagName;
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(activeTag) || document.activeElement?.isContentEditable) {
            return;
        }
        e.preventDefault();
        toggleSidebar();
    }
};

onMounted(() => {
    const saved = localStorage.getItem('theme');
    isDark.value =
        saved === 'dark' ||
        (saved === null && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', isDark.value);

    sidebarCollapsed.value = localStorage.getItem('sidebar_collapsed') === '1';
    window.addEventListener('keydown', onGlobalKeydown);
    actualizarIndicadorActivo();

    removeStart = router.on('start', () => {
        isNavigating.value = true;
        if (navProgressTimer !== null) {
            window.clearTimeout(navProgressTimer);
        }
        navProgressTimer = window.setTimeout(() => {
            if (isNavigating.value) {
                showNavProgress.value = true;
            }
            navProgressTimer = null;
        }, 140);
    });
    removeFinish = router.on('finish', () => {
        isNavigating.value = false;
        if (navProgressTimer !== null) {
            window.clearTimeout(navProgressTimer);
            navProgressTimer = null;
        }
        showNavProgress.value = false;
    });
});

watch(
    () => page.component,
    () => {
        nextTick(() => {
            animatePageEnter(mainContentRef.value);
            actualizarIndicadorActivo();
        });
    }
);

watch([rutaActual, sidebarCollapsed], () => {
    ocultarTooltipSidebar();
    actualizarIndicadorActivo();
    window.setTimeout(actualizarIndicadorActivo, 270);
});

onUnmounted(() => {
    window.removeEventListener('keydown', onGlobalKeydown);
    if (navProgressTimer !== null) {
        window.clearTimeout(navProgressTimer);
        navProgressTimer = null;
    }
    pausarWelcomePill();
    if (typeof removeStart === 'function') {
        removeStart();
    }
    if (typeof removeFinish === 'function') {
        removeFinish();
    }
});

const toggleSidebar = () => {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    localStorage.setItem('sidebar_collapsed', sidebarCollapsed.value ? '1' : '0');
};

const toggleTheme = (event) => {
    animateThemeToggle(event, () => {
        isDark.value = !isDark.value;
        document.documentElement.classList.toggle('dark', isDark.value);
        localStorage.setItem('theme', isDark.value ? 'dark' : 'light');
    });
    nextTick(() => {
        animateIconPop(themeIconRef.value, { rotateDeg: isDark.value ? -28 : 28 });
    });
};

const solicitarCerrarSesion = () => {
    menuOpen.value = false;
    modalCerrarSesion.value = true;
};

const confirmarCerrarSesion = () => {
    if (cerrandoSesion.value) return;
    cerrandoSesion.value = true;
    limpiarAlertas();
    router.post('/logout', {}, {
        onFinish: () => {
            cerrandoSesion.value = false;
            modalCerrarSesion.value = false;
        },
    });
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
        class="bg-[#f3f5f8] dark:bg-[#090c12] text-slate-800 dark:text-slate-100 font-sans flex min-h-screen transition-colors duration-200 relative"
        @keydown.escape="menuOpen = false"
    >
        <!-- Enlace de accesibilidad para teclado -->
        <a
            href="#contenido-principal"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] btn-premium text-xs"
        >
            Saltar al contenido principal
        </a>

        <!-- Scrim móvil -->
        <Transition name="backdrop-fade">
            <div
                v-if="menuOpen"
                class="fixed inset-0 bg-slate-950/50 backdrop-blur-xs z-40 md:hidden"
                aria-hidden="true"
                @click="menuOpen = false"
            ></div>
        </Transition>

        <!-- Sidebar flotante Glassy V15 colapsable (md+) -->
        <div class="hidden md:flex sticky top-0 h-screen py-2.5 pl-2.5 pr-1 z-30 shrink-0 self-start">
            <div class="relative flex h-full">
                <aside
                    :class="sidebarCollapsed ? 'w-[68px] rounded-[34px]' : 'w-[252px] rounded-2xl'"
                    class="sidebar-shell-glass flex flex-col h-full overflow-hidden"
                    aria-label="Navegación principal"
                >
                    <div
                        class="flex items-center shrink-0 transition-[padding] duration-200 border-b border-slate-200/60 dark:border-white/[0.06]"
                        :class="sidebarCollapsed ? 'justify-center px-2 py-3' : 'px-3.5 py-3.5'"
                    >
                        <Link
                            :href="kioscoBloqueado || !usuario?.can?.dashboard_consultar ? '/kiosco' : '/dashboard'"
                            class="flex items-center gap-3 overflow-hidden rounded-xl p-1 transition-transform duration-200 hover:scale-[1.02] active:scale-[0.98] min-w-0"
                            aria-label="CAM #48 Tonalpouhqui — Inicio"
                            @mouseenter="mostrarTooltipSidebar($event, 'CAM #48 Tonalpouhqui', 'Inicio')"
                            @mouseleave="ocultarTooltipSidebar"
                            @focus="mostrarTooltipSidebar($event, 'CAM #48 Tonalpouhqui', 'Inicio')"
                            @blur="ocultarTooltipSidebar"
                        >
                            <ApplicationLogo
                                variant="isotipo"
                                :size="sidebarCollapsed ? 'w-11 h-11' : 'w-12 h-12'"
                                class="shrink-0 drop-shadow-[0_2px_6px_rgba(16,41,68,0.16)]"
                                alt="Emblema CAM #48 Tonalpouhqui"
                            />
                            <div
                                v-if="!sidebarCollapsed"
                                class="flex flex-col min-w-0 leading-tight"
                            >
                                <span class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#007BB0] dark:text-sky-400">
                                    CAM #48
                                </span>
                                <span class="font-display font-bold text-[16px] text-[#102944] dark:text-white tracking-[-0.02em] truncate">
                                    Tonalpouhqui
                                </span>
                                <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                    Educación Especial
                                </span>
                            </div>
                        </Link>
                    </div>

                    <nav
                        ref="desktopNavRef"
                        class="relative flex-1 min-h-0 py-2 space-y-1 custom-scroll overflow-y-auto overflow-x-hidden"
                        :class="sidebarCollapsed ? 'px-2' : 'px-2.5'"
                        aria-label="Menú principal de escritorio"
                        @scroll="ocultarTooltipSidebar"
                    >
                        <span
                            v-show="activeIndicator.visible && !sidebarCollapsed"
                            class="sidebar-active-indicator"
                            :style="{
                                transform: `translate3d(0, ${activeIndicator.top}px, 0)`,
                                height: `${activeIndicator.height}px`,
                            }"
                            aria-hidden="true"
                        ></span>

                        <template v-if="navPrincipal.length > 0">
                            <p
                                class="text-[11px] font-medium text-slate-400 dark:text-slate-500 px-2.5 overflow-hidden transition-[opacity,max-height,padding] duration-200"
                                :class="sidebarCollapsed ? 'max-h-0 opacity-0 py-0' : 'max-h-6 opacity-100 pt-1 pb-1'"
                                :aria-hidden="sidebarCollapsed ? 'true' : undefined"
                            >
                                Principal
                            </p>
                            <Link
                                v-for="item in navPrincipal"
                                :key="item.href"
                                :href="item.href"
                                :aria-label="item.label"
                                :aria-current="esActiva(item.href) ? 'page' : undefined"
                                :class="[
                                    esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link',
                                    sidebarCollapsed ? 'justify-center !px-0 !w-10 !h-10 mx-auto !rounded-full !gap-0' : '',
                                ]"
                                @mouseenter="mostrarTooltipSidebar($event, item.label)"
                                @mouseleave="ocultarTooltipSidebar"
                                @focus="mostrarTooltipSidebar($event, item.label)"
                                @blur="ocultarTooltipSidebar"
                            >
                                <AppIcon :name="item.icon" size="sidebar-icon w-4 h-4 shrink-0" />
                                <span
                                    class="sidebar-label truncate"
                                    :class="sidebarCollapsed ? 'max-w-0 opacity-0 -translate-x-2' : 'max-w-[165px] opacity-100 translate-x-0'"
                                >
                                    {{ item.label }}
                                </span>
                            </Link>
                        </template>

                        <template v-if="navOperacion.length > 0">
                            <p
                                v-if="!sidebarCollapsed"
                                class="text-[11px] font-medium text-slate-400 dark:text-slate-500 px-2.5 pt-3.5 pb-1"
                            >
                                Operación
                            </p>
                            <div
                                v-else
                                class="my-2 mx-2.5 border-t border-slate-200/80 dark:border-white/[0.08]"
                                aria-hidden="true"
                            ></div>
                            <Link
                                v-for="item in navOperacion"
                                :key="item.href"
                                :href="item.href"
                                :aria-label="item.label"
                                :aria-current="esActiva(item.href) ? 'page' : undefined"
                                :class="[
                                    esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link',
                                    sidebarCollapsed ? 'justify-center !px-0 !w-10 !h-10 mx-auto !rounded-full !gap-0' : '',
                                ]"
                                @mouseenter="mostrarTooltipSidebar($event, item.label)"
                                @mouseleave="ocultarTooltipSidebar"
                                @focus="mostrarTooltipSidebar($event, item.label)"
                                @blur="ocultarTooltipSidebar"
                            >
                                <AppIcon :name="item.icon" size="sidebar-icon w-4 h-4 shrink-0" />
                                <span
                                    class="sidebar-label truncate"
                                    :class="sidebarCollapsed ? 'max-w-0 opacity-0 -translate-x-2' : 'max-w-[165px] opacity-100 translate-x-0'"
                                >
                                    {{ item.label }}
                                </span>
                            </Link>
                        </template>
                    </nav>

                    <div
                        v-if="usuario"
                        class="p-2.5 border-t border-slate-200/70 dark:border-white/[0.07] space-y-1.5 shrink-0"
                    >
                        <div
                            class="flex items-center rounded-xl transition-[padding,background-color,border-color] duration-200"
                            :class="
                                sidebarCollapsed
                                    ? 'justify-center p-1 gap-0'
                                    : 'gap-2.5 p-2 bg-slate-50/90 dark:bg-white/[0.04] border border-slate-200/60 dark:border-white/[0.06]'
                            "
                            @mouseenter="mostrarTooltipSidebar($event, usuario.name, usuario.role)"
                            @mouseleave="ocultarTooltipSidebar"
                        >
                            <div class="relative shrink-0">
                                <div class="w-8 h-8 rounded-full bg-[#006894] flex items-center justify-center font-display font-semibold text-xs text-white shadow-xs">
                                    {{ usuario.name?.charAt(0)?.toUpperCase() || 'U' }}
                                </div>
                                <span
                                    class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-emerald-500 ring-2 ring-white dark:ring-[#111724]"
                                    aria-hidden="true"
                                ></span>
                            </div>
                            <div
                                class="sidebar-label min-w-0 flex-1"
                                :class="sidebarCollapsed ? 'max-w-0 opacity-0 -translate-x-2' : 'max-w-[160px] opacity-100 translate-x-0'"
                            >
                                <p class="text-xs font-semibold text-slate-900 dark:text-slate-100 truncate">{{ usuario.name }}</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ usuario.role }}</p>
                            </div>
                        </div>
                        <button
                            v-if="!kioscoBloqueado"
                            type="button"
                            aria-label="Cerrar Sesión"
                            class="w-full min-h-[38px] flex items-center text-slate-600 dark:text-slate-400 hover:text-rose-700 dark:hover:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-500/15 transition-[background-color,color,transform,border-radius] duration-150 active:scale-[0.97] font-medium text-xs cursor-pointer"
                            :class="sidebarCollapsed ? 'justify-center !w-10 !h-10 mx-auto rounded-full px-0 gap-0' : 'gap-2 px-2.5 rounded-xl'"
                            @click="solicitarCerrarSesion"
                            @mouseenter="mostrarTooltipSidebar($event, 'Cerrar Sesión')"
                            @mouseleave="ocultarTooltipSidebar"
                            @focus="mostrarTooltipSidebar($event, 'Cerrar Sesión')"
                            @blur="ocultarTooltipSidebar"
                        >
                            <AppIcon name="power" size="w-4 h-4 shrink-0" />
                            <span
                                class="sidebar-label"
                                :class="sidebarCollapsed ? 'max-w-0 opacity-0 -translate-x-2' : 'max-w-[140px] opacity-100 translate-x-0'"
                            >
                                Cerrar Sesión
                            </span>
                        </button>
                        <div
                            v-else-if="!sidebarCollapsed"
                            class="px-2.5 py-2 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-400/25 text-[11px] text-amber-800 dark:text-amber-200 font-semibold text-center"
                        >
                            Modo kiosco bloqueado
                        </div>
                    </div>
                </aside>

                <!-- Botón circular en el borde (Glassy V15) con flecha giratoria y tooltip -->
                <button
                    type="button"
                    class="sidebar-edge-toggle"
                    :aria-expanded="!sidebarCollapsed"
                    :aria-label="sidebarCollapsed ? 'Expandir barra lateral' : 'Contraer barra lateral'"
                    @click="toggleSidebar"
                    @mouseenter="mostrarTooltipSidebar($event, sidebarCollapsed ? 'Expandir' : 'Contraer', 'Ctrl+B', true)"
                    @mouseleave="ocultarTooltipSidebar"
                    @focus="mostrarTooltipSidebar($event, sidebarCollapsed ? 'Expandir' : 'Contraer', 'Ctrl+B', true)"
                    @blur="ocultarTooltipSidebar"
                >
                    <svg
                        class="w-3.5 h-3.5 transition-transform duration-200"
                        :class="sidebarCollapsed ? 'rotate-0' : 'rotate-180'"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2.4"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M9 18l6-6-6-6" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Sidebar móvil (drawer) -->
        <Transition name="drawer-left">
            <aside
                id="mobile-nav-drawer"
                v-if="menuOpen"
                role="dialog"
                aria-modal="true"
                class="sidebar-shell md:hidden w-72 text-slate-800 dark:text-slate-100 border-r border-slate-200/80 dark:border-white/[0.08] shadow-2xl fixed top-0 left-0 h-screen z-50 flex flex-col"
                aria-label="Menú de navegación móvil"
            >
            <div class="px-4 py-3.5 border-b border-slate-200/80 dark:border-white/[0.08] flex items-center justify-between gap-2">
                <div class="flex items-center gap-3 min-w-0">
                    <ApplicationLogo
                        variant="isotipo"
                        size="w-11 h-11"
                        class="shrink-0 drop-shadow-[0_2px_6px_rgba(16,41,68,0.16)]"
                        alt="Emblema CAM #48 Tonalpouhqui"
                    />
                    <div class="flex flex-col min-w-0 leading-tight">
                        <span class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#007BB0] dark:text-sky-400">
                            CAM #48
                        </span>
                        <span class="font-display font-bold text-[15px] text-[#102944] dark:text-white tracking-[-0.02em] truncate">
                            Tonalpouhqui
                        </span>
                        <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate">
                            Educación Especial
                        </span>
                    </div>
                </div>
                <button
                    type="button"
                    class="min-w-[44px] min-h-[44px] rounded-lg text-slate-500 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-200/70 dark:hover:bg-white/10 flex items-center justify-center cursor-pointer"
                    aria-label="Cerrar menú"
                    @click="menuOpen = false"
                >
                    <AppIcon name="x" size="w-5 h-5" />
                </button>
            </div>

            <nav class="flex-1 min-h-0 px-3 py-3 space-y-0.5 custom-scroll overflow-y-auto">
                <template v-if="navPrincipal.length > 0">
                    <p class="text-[11px] font-medium text-slate-400 dark:text-slate-500 px-2.5 pt-1 pb-1.5">
                        Principal
                    </p>
                    <Link
                        v-for="item in navPrincipal"
                        :key="item.href"
                        :href="item.href"
                        :class="esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link'"
                        @click="menuOpen = false"
                    >
                        <AppIcon :name="item.icon" size="w-4 h-4 shrink-0" />
                        <span>{{ item.label }}</span>
                    </Link>
                </template>

                <template v-if="navOperacion.length > 0">
                    <p class="text-[11px] font-medium text-slate-400 dark:text-slate-500 px-2.5 pt-4 pb-1.5">
                        Operación
                    </p>
                    <Link
                        v-for="item in navOperacion"
                        :key="item.href"
                        :href="item.href"
                        :class="esActiva(item.href) ? 'sidebar-link-active' : 'sidebar-link'"
                        @click="menuOpen = false"
                    >
                        <AppIcon :name="item.icon" size="w-4 h-4 shrink-0" />
                        <span>{{ item.label }}</span>
                    </Link>
                </template>
            </nav>

            <div v-if="usuario" class="p-3 border-t border-slate-200/80 dark:border-white/[0.08] space-y-2">
                <div class="flex items-center gap-3 p-2 rounded-lg bg-white/80 dark:bg-white/[0.04] border border-slate-200/60 dark:border-white/[0.06]">
                    <div class="w-8 h-8 rounded-full bg-[#006894] flex items-center justify-center font-display font-semibold text-xs text-white shrink-0">
                        {{ usuario.name?.charAt(0)?.toUpperCase() || 'U' }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-slate-900 dark:text-slate-100 truncate">{{ usuario.name }}</p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ usuario.role }}</p>
                    </div>
                </div>
                <button
                    v-if="!kioscoBloqueado"
                    type="button"
                    class="w-full min-h-[44px] flex items-center justify-center gap-2 text-slate-600 dark:text-slate-300 hover:text-rose-700 dark:hover:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-500/15 px-3 rounded-lg transition-colors font-medium text-xs cursor-pointer"
                    @click="solicitarCerrarSesion"
                >
                    <AppIcon name="power" size="w-4 h-4" />
                    <span>Cerrar Sesión</span>
                </button>
            </div>
        </aside>
        </Transition>

        <!-- Área principal como hoja flotante Inset -->
        <div class="flex-1 min-w-0 md:p-2.5 md:pl-2 flex relative z-10">
            <div class="app-inset-sheet relative flex-1 min-w-0 flex flex-col overflow-x-clip">
                <Transition name="backdrop-fade">
                    <div
                        v-if="showNavProgress"
                        class="inset-nav-bar"
                        role="progressbar"
                        aria-label="Cargando módulo"
                    >
                        <div class="inset-nav-bar-fill"></div>
                    </div>
                </Transition>
                <header class="h-14 px-4 sm:px-6 border-b border-slate-100 dark:border-white/[0.06] flex items-center justify-between gap-3 sticky top-0 z-20 bg-white/90 dark:bg-[#101520]/90 backdrop-blur-md md:rounded-t-2xl">
                    <div class="flex items-center gap-2.5 min-w-0">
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
                            <ApplicationLogo variant="horizontal" size="h-8" alt="CAM Tonalpouhqui #48" />
                        </div>

                        <div class="hidden md:flex items-center min-w-0">
                            <p class="text-[13px] font-medium text-slate-700 dark:text-slate-200 truncate">
                                <span class="text-slate-400 dark:text-slate-500">CAM #48</span><span v-if="usuario" class="text-slate-300 dark:text-slate-600 mx-1.5">/</span><span v-if="usuario" class="font-semibold text-slate-900 dark:text-white">{{ usuario.name }}</span>
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            class="inline-flex items-center justify-center min-w-[38px] min-h-[38px] md:w-9 md:h-9 rounded-lg bg-white dark:bg-white/[0.04] border border-slate-200/80 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/[0.08] hover:text-slate-900 dark:hover:text-white transition-colors cursor-pointer"
                            :title="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                            :aria-label="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                            @click="toggleTheme"
                        >
                            <span ref="themeIconRef" class="inline-flex items-center justify-center">
                                <AppIcon v-if="!isDark" name="moon" size="w-4 h-4" />
                                <AppIcon v-else name="sun" size="w-4 h-4 text-amber-400" />
                            </span>
                        </button>

                        <div
                            v-if="usuario"
                            class="hidden sm:flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100/90 dark:bg-white/[0.06] border border-slate-200/70 dark:border-white/[0.08]"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-[#006894] dark:bg-sky-400" aria-hidden="true"></span>
                            <span class="text-xs font-medium text-slate-700 dark:text-slate-200">
                                {{ usuario.role }}
                            </span>
                        </div>

                        <slot name="header-actions" />
                    </div>
                </header>

                <main id="contenido-principal" ref="mainContentRef" tabindex="-1" class="flex-1 outline-none">
                    <slot />
                </main>
            </div>
        </div>

        <!-- Panel lateral derecho opcional (ej. Calendario Escolar) -->
        <slot name="right-panel" />

        <ConfirmDialog
            :show="modalCerrarSesion"
            title="¿Cerrar sesión?"
            description="Se cerrará tu sesión actual en FamilyLock CAM #48 y deberás volver a ingresar tus credenciales."
            confirm-text="Sí, cerrar sesión"
            cancel-text="Cancelar"
            loading-text="Cerrando..."
            :loading="cerrandoSesion"
            :user-name="usuario?.name || ''"
            :user-role="usuario?.role || ''"
            variant="danger"
            icon="power"
            @confirm="confirmarCerrarSesion"
            @cancel="modalCerrarSesion = false"
        />

        <!-- Cápsula dinámica de bienvenida al iniciar sesión -->
        <Teleport to="body">
            <Transition name="welcome-pill">
                <div
                    v-if="welcomePill.show && usuario"
                    role="status"
                    aria-live="polite"
                    class="fixed top-4 left-1/2 -translate-x-1/2 z-[75] max-w-[calc(100vw-2rem)] no-print"
                    @mouseenter="pausarWelcomePill"
                    @mouseleave="reanudarWelcomePill"
                >
                    <div class="flex items-center gap-3 pl-2.5 pr-3 py-2 rounded-full bg-slate-900/94 dark:bg-[#161E2E]/96 text-white backdrop-blur-xl border border-white/15 shadow-[0_16px_40px_-10px_rgba(2,6,23,0.55)]">
                        <div class="w-8 h-8 rounded-full bg-emerald-500/20 border border-emerald-400/40 flex items-center justify-center shrink-0">
                            <svg
                                class="w-4 h-4 text-emerald-400"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.6"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M5 13l4 4L19 7" class="action-check-path" />
                            </svg>
                        </div>
                        <div class="min-w-0 pr-1">
                            <p class="font-display text-xs font-semibold leading-tight text-white truncate">
                                Bienvenido, {{ usuario.name }}
                            </p>
                            <p class="text-[11px] text-slate-300 leading-tight mt-0.5 truncate">
                                Sesión iniciada · {{ usuario.role }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="w-7 h-7 rounded-full flex items-center justify-center text-slate-400 hover:text-white hover:bg-white/10 transition-colors cursor-pointer shrink-0"
                            aria-label="Cerrar saludo de bienvenida"
                            @click="cerrarWelcomePill"
                        >
                            <AppIcon name="x" size="w-3.5 h-3.5" />
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <Teleport to="body">
            <Transition name="sidebar-tooltip-pop">
                <div
                    v-if="sidebarTooltip.show"
                    role="tooltip"
                    class="sidebar-floating-tooltip"
                    :style="{ top: `${sidebarTooltip.top}px`, left: `${sidebarTooltip.left}px` }"
                >
                    <p class="text-xs font-semibold leading-tight whitespace-nowrap">
                        {{ sidebarTooltip.label }}
                    </p>
                    <p
                        v-if="sidebarTooltip.hint"
                        class="text-[10px] font-medium text-slate-300 leading-tight mt-0.5 whitespace-nowrap"
                    >
                        {{ sidebarTooltip.hint }}
                    </p>
                </div>
            </Transition>
        </Teleport>

        <AlertCenter />
    </div>
</template>
