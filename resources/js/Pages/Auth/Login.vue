<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AlertCenter from '@/Components/AlertCenter.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import LoginPhotoStack from '@/Components/LoginPhotoStack.vue';
import { useAlertas } from '@/composables/useAlertas';
import { mountLoginFluidCanvas } from '@/utils/loginFluidCanvas';
import {
    animateBlurInEnter,
    animateBlurOutLeave,
    animateIconPop,
    animateInlineBanner,
    animateShakeError,
    animateStaggerReveal,
    animateThemeToggle,
} from '@/utils/motionEngine';

const props = defineProps({
    canResetPassword: {
        type: Boolean,
        default: true,
    },
    status: {
        type: String,
        default: null,
    },
});

const page = usePage();
const { exito: alertaExito, error: alertaError, limpiarAlertas } = useAlertas();

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

const isPasswordVisible = ref(false);
const isDark = ref(false);
const horaActual = ref('');
const accesoConcedido = ref(false);

const escenas = [
    {
        id: 'acceso',
        etiqueta: 'Control diario',
        imagen: '/images/login/slide-1.jpg',
        imagenAlt: 'Acceso principal y patio moderno del CAM #48 Tonalpouhqui',
        titulo: 'Control escolar seguro para cada familia.',
        descripcion:
            'Registra asistencias QR en segundos y mantén a madres, padres y tutores siempre informados.',
    },
    {
        id: 'credenciales',
        etiqueta: 'Identidad digital',
        imagen: '/images/login/slide-2.jpg',
        imagenAlt: 'Credencial inteligente institucional con verificación rápida en recepción',
        titulo: 'Credenciales verificadas en cada acceso.',
        descripcion:
            'Lectura rápida en puerta con firma digital verificable y resguardo estricto de datos escolares.',
    },
    {
        id: 'agenda',
        etiqueta: 'Gestión integral',
        imagen: '/images/login/slide-3.jpg',
        imagenAlt: 'Espacio educativo inclusivo y organizado para la comunidad escolar',
        titulo: 'Agenda, juntas y seguimiento en un solo lugar.',
        descripcion:
            'Organiza el calendario escolar, convocatorias familiares y reportes sin complicaciones.',
    },
];

const escenaIndice = ref(0);
const escenaActual = computed(() => escenas[escenaIndice.value]);
const carruselPausado = ref(false);

const columnaIzquierdaRef = ref(null);
const formWrapperRef = ref(null);
const panelVisualRef = ref(null);
const fluidCanvasRef = ref(null);
const themeIconRef = ref(null);
const passwordIconRef = ref(null);

let limpiarReveal = null;
let limpiarCanvas = null;
let relojIntervalId = null;

const actualizarHora = () => {
    try {
        horaActual.value = new Intl.DateTimeFormat('es-MX', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
            timeZone: 'America/Mexico_City',
        }).format(new Date());
    } catch {
        const ahora = new Date();
        horaActual.value = `${String(ahora.getHours()).padStart(2, '0')}:${String(ahora.getMinutes()).padStart(2, '0')}`;
    }
};

onMounted(() => {
    const saved = localStorage.getItem('theme');
    isDark.value =
        saved === 'dark' ||
        (saved === null && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', isDark.value);

    actualizarHora();
    relojIntervalId = window.setInterval(actualizarHora, 30000);

    const nodos = columnaIzquierdaRef.value?.querySelectorAll('[data-login-reveal]') ?? [];
    limpiarReveal = animateStaggerReveal(nodos, {
        distance: 12,
        duration: 400,
        stagger: 45,
        delay: 20,
    });

    limpiarCanvas = mountLoginFluidCanvas(fluidCanvasRef.value, panelVisualRef.value);

    if (props.status) {
        alertaExito(props.status, 'Estado de acceso');
    }
});

onUnmounted(() => {
    if (relojIntervalId !== null) {
        window.clearInterval(relojIntervalId);
        relojIntervalId = null;
    }
    limpiarReveal?.();
    limpiarCanvas?.();
});

watch(
    () => props.status,
    (nuevoEstado) => {
        if (nuevoEstado) {
            alertaExito(nuevoEstado, 'Estado de acceso');
        }
    }
);

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) {
            return;
        }
        if (flash.error) {
            alertaError(flash.error, 'Sesión');
        }
        if (flash.success) {
            const titulo = String(flash.success).toLowerCase().includes('cerrada')
                ? 'Sesión cerrada'
                : 'Acceso';
            alertaExito(flash.success, titulo);
        }
    },
    { immediate: true, deep: true }
);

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

const togglePasswordVisibility = () => {
    isPasswordVisible.value = !isPasswordVisible.value;
    nextTick(() => {
        animateIconPop(passwordIconRef.value, { rotateDeg: isPasswordVisible.value ? 12 : -12 });
    });
};

const alEntrarBanner = (el, done) => animateInlineBanner(el, done);
const alEntrarEscena = (el, done) => animateBlurInEnter(el, done);
const alSalirEscena = (el, done) => animateBlurOutLeave(el, done);

const submit = () => {
    limpiarAlertas();
    accesoConcedido.value = false;
    form.post('/login', {
        onSuccess: () => {
            accesoConcedido.value = true;
        },
        onError: (errores) => {
            animateShakeError(formWrapperRef.value);
            const primerMensaje =
                errores.email ||
                errores.password ||
                'Las credenciales no coinciden con ninguna cuenta registrada.';
            alertaError(primerMensaje, 'No se pudo iniciar sesión');
        },
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <div class="min-h-screen bg-white dark:bg-[#0b0f19] text-slate-800 dark:text-slate-100 grid grid-cols-1 lg:grid-cols-2 font-sans transition-colors duration-300">
        <Head title="Acceso al Sistema" />

        <!-- Alertas flotantes animadas -->
        <AlertCenter position="login" />

        <!-- Mitad izquierda: Minimalista institucional -->
        <main
            ref="columnaIzquierdaRef"
            class="relative flex flex-col justify-between px-6 sm:px-10 lg:px-14 py-6 sm:py-8 min-h-screen"
        >
            <header data-login-reveal class="flex items-center justify-between gap-4">
                <div class="inline-flex items-center gap-3 min-w-0">
                    <ApplicationLogo
                        variant="isotipo"
                        size="w-12 h-12 sm:w-[52px] sm:h-[52px]"
                        class="shrink-0 drop-shadow-[0_2px_8px_rgba(16,41,68,0.16)]"
                        alt="Emblema CAM #48 Tonalpouhqui"
                    />
                    <div class="flex flex-col min-w-0 leading-tight">
                        <span class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#007BB0] dark:text-sky-400">
                            Centro de Atención Múltiple #48
                        </span>
                        <span class="font-display font-bold text-lg sm:text-[19px] text-[#102944] dark:text-white tracking-[-0.02em]">
                            Tonalpouhqui
                        </span>
                        <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                            Educación Especial
                        </span>
                    </div>
                </div>

                <button
                    type="button"
                    class="w-10 h-10 rounded-full bg-slate-50 dark:bg-slate-800/80 border border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700/80 flex items-center justify-center transition-colors cursor-pointer shrink-0"
                    :title="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                    :aria-label="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                    @click="toggleTheme"
                >
                    <span ref="themeIconRef" class="inline-flex items-center justify-center">
                        <AppIcon v-if="!isDark" name="moon" size="w-4 h-4" />
                        <AppIcon v-else name="sun" size="w-4 h-4 text-amber-400" />
                    </span>
                </button>
            </header>

            <div ref="formWrapperRef" class="w-full max-w-[368px] mx-auto my-auto py-10">
                <div data-login-reveal class="mb-7">
                    <h1 class="font-display font-semibold text-2xl sm:text-[28px] text-slate-900 dark:text-white tracking-[-0.02em] leading-tight">
                        Bienvenido de nuevo
                    </h1>
                    <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">
                        Ingresa tus credenciales institucionales para entrar a FamilyLock.
                    </p>
                </div>

                <Transition :css="false" @enter="alEntrarBanner">
                    <div
                        v-if="status"
                        role="status"
                        class="mb-5 p-3.5 rounded-lg bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/35 text-emerald-800 dark:text-emerald-300 text-xs font-semibold flex items-center gap-2.5"
                    >
                        <AppIcon name="check-circle" size="w-4 h-4 shrink-0" />
                        <span>{{ status }}</span>
                    </div>
                </Transition>

                <form class="space-y-4" @submit.prevent="submit">
                    <div data-login-reveal class="space-y-1.5">
                        <label
                            for="email"
                            class="block text-[13px] font-medium text-slate-700 dark:text-slate-300"
                        >
                            Correo electrónico
                        </label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="usuario@cam48.local"
                            :aria-invalid="Boolean(form.errors.email)"
                            class="w-full h-[44px] px-3.5 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-50 text-sm placeholder:text-slate-400 dark:placeholder:text-slate-500 border border-slate-300 dark:border-white/15 hover:border-slate-400 dark:hover:border-white/25 focus:border-[#009FE3] dark:focus:border-sky-400 focus:ring-2 focus:ring-[#009FE3]/15 outline-2 outline-transparent transition-[border-color,box-shadow,background-color] duration-150"
                            :class="form.errors.email ? '!border-rose-500 dark:!border-rose-400 !ring-2 !ring-rose-500/15' : ''"
                        />
                        <Transition :css="false" @enter="alEntrarBanner">
                            <p v-if="form.errors.email" role="alert" class="field-error !mt-1">
                                {{ form.errors.email }}
                            </p>
                        </Transition>
                    </div>

                    <div data-login-reveal class="space-y-1.5">
                        <label
                            for="password"
                            class="block text-[13px] font-medium text-slate-700 dark:text-slate-300"
                        >
                            Contraseña
                        </label>
                        <div class="relative">
                            <input
                                id="password"
                                v-model="form.password"
                                :type="isPasswordVisible ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                placeholder="Ingresa tu contraseña"
                                :aria-invalid="Boolean(form.errors.password)"
                                class="w-full h-[44px] pl-3.5 pr-11 rounded-lg bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-50 text-sm placeholder:text-slate-400 dark:placeholder:text-slate-500 border border-slate-300 dark:border-white/15 hover:border-slate-400 dark:hover:border-white/25 focus:border-[#009FE3] dark:focus:border-sky-400 focus:ring-2 focus:ring-[#009FE3]/15 outline-2 outline-transparent transition-[border-color,box-shadow,background-color] duration-150"
                                :class="form.errors.password ? '!border-rose-500 dark:!border-rose-400 !ring-2 !ring-rose-500/15' : ''"
                            />
                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 min-w-[44px] flex items-center justify-center text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white cursor-pointer"
                                :aria-label="isPasswordVisible ? 'Ocultar contraseña' : 'Ver contraseña'"
                                :aria-pressed="isPasswordVisible"
                                @click="togglePasswordVisibility"
                            >
                                <span ref="passwordIconRef" class="inline-flex items-center justify-center">
                                    <AppIcon :name="isPasswordVisible ? 'eye-off' : 'eye'" size="w-4 h-4" />
                                </span>
                            </button>
                        </div>
                        <Transition :css="false" @enter="alEntrarBanner">
                            <p v-if="form.errors.password" role="alert" class="field-error !mt-1">
                                {{ form.errors.password }}
                            </p>
                        </Transition>
                    </div>

                    <div data-login-reveal class="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                        <label class="inline-flex items-center min-h-[44px] gap-2 cursor-pointer select-none">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="w-4 h-4 rounded border-slate-300 dark:border-white/25 accent-[#007BB0] cursor-pointer"
                            />
                            <span class="text-xs font-medium text-slate-600 dark:text-slate-400">
                                Mantener sesión activa
                            </span>
                        </label>

                        <Link
                            v-if="canResetPassword"
                            href="/forgot-password"
                            class="inline-flex items-center min-h-[44px] text-xs font-semibold text-[#006894] hover:text-[#004D6F] dark:text-sky-400 dark:hover:text-sky-300 hover:underline transition-colors"
                        >
                            ¿Olvidaste tu contraseña?
                        </Link>
                    </div>

                    <div data-login-reveal class="pt-1">
                        <button
                            type="submit"
                            :disabled="form.processing || accesoConcedido"
                            :aria-busy="form.processing ? 'true' : undefined"
                            class="w-full h-[46px] rounded-lg active:scale-[0.985] disabled:cursor-not-allowed text-white text-sm font-semibold shadow-sm transition-[background-color,transform,opacity] duration-200 flex items-center justify-center gap-2 cursor-pointer overflow-hidden"
                            :class="
                                accesoConcedido
                                    ? 'bg-emerald-600'
                                    : 'bg-[#102944] hover:bg-[#0b1d31] dark:bg-[#007BB0] dark:hover:bg-[#009FE3] disabled:opacity-80'
                            "
                        >
                            <Transition name="btn-state" mode="out-in">
                                <span
                                    v-if="accesoConcedido"
                                    key="ok"
                                    class="inline-flex items-center justify-center gap-2"
                                >
                                    <svg
                                        class="w-4 h-4 shrink-0"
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
                                    <span>Acceso concedido</span>
                                </span>
                                <span
                                    v-else-if="form.processing"
                                    key="loading"
                                    class="inline-flex items-center justify-center gap-2"
                                >
                                    <svg
                                        class="w-4 h-4 animate-spin shrink-0"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        aria-hidden="true"
                                    >
                                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.3" stroke-width="2.5" />
                                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                                    </svg>
                                    <span>Verificando acceso...</span>
                                </span>
                                <span
                                    v-else
                                    key="idle"
                                    class="inline-flex items-center justify-center gap-2"
                                >
                                    <span>Iniciar sesión</span>
                                </span>
                            </Transition>
                        </button>
                    </div>
                </form>

                <div data-login-reveal class="mt-6 text-center">
                    <Link
                        href="/privacidad"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-2 text-xs font-medium text-slate-500 dark:text-slate-400 hover:text-[#006894] dark:hover:text-sky-300 transition-colors hover:underline"
                    >
                        <AppIcon name="shield" size="w-3.5 h-3.5" />
                        <span>Políticas de Privacidad</span>
                    </Link>
                </div>
            </div>

            <footer data-login-reveal class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                <span>Centro de Atención Múltiple #48</span>
                <span class="tabular-nums">FamilyLock v1.5.0</span>
            </footer>
        </main>

        <!-- Mitad derecha: Carrusel full-bleed de imágenes locales + texto editorial limpio -->
        <aside class="hidden lg:block p-3.5 xl:p-5 bg-white dark:bg-[#0b0f19]">
            <div
                ref="panelVisualRef"
                class="relative w-full h-full min-h-[680px] rounded-2xl overflow-hidden bg-[#071326] border border-slate-200/80 dark:border-white/10 shadow-[0_24px_64px_-24px_rgba(16,41,68,0.45)] flex flex-col justify-between p-8 xl:p-10"
                @mouseenter="carruselPausado = true"
                @mouseleave="carruselPausado = false"
            >
                <!-- Fondo fluido de respaldo si falta alguna imagen -->
                <canvas
                    ref="fluidCanvasRef"
                    class="absolute inset-0 w-full h-full block pointer-events-none"
                    aria-hidden="true"
                ></canvas>

                <!-- Imágenes full-bleed deslizables ocupando todo el panel -->
                <LoginPhotoStack
                    v-model="escenaIndice"
                    :slides="escenas"
                    :paused="carruselPausado"
                    :autoplay-ms="5600"
                />

                <!-- Encabezado discreto superior -->
                <div class="relative z-10 flex items-center gap-3 text-[11px] font-semibold uppercase tracking-[0.18em] text-white/85 pointer-events-none">
                    <span>CAM #48 · Tonalpouhqui</span>
                    <span class="w-1 h-1 rounded-full bg-sky-400" aria-hidden="true"></span>
                    <span class="tabular-nums text-white/75">{{ horaActual || '08:00' }}</span>
                </div>

                <!-- Texto editorial + barritas de progreso abajo a la izquierda -->
                <div class="relative z-10 max-w-lg mt-auto pt-12 pointer-events-none">
                    <Transition
                        mode="out-in"
                        :css="false"
                        @enter="alEntrarEscena"
                        @leave="alSalirEscena"
                    >
                        <div :key="escenaActual.id" class="space-y-3">
                            <h2 class="font-display font-semibold text-2xl xl:text-[34px] text-white tracking-[-0.02em] leading-[1.14] drop-shadow-[0_2px_12px_rgba(7,19,38,0.45)]">
                                {{ escenaActual.titulo }}
                            </h2>
                            <p class="text-sm xl:text-[15px] text-slate-100/90 leading-relaxed max-w-md drop-shadow-[0_1px_8px_rgba(7,19,38,0.45)]">
                                {{ escenaActual.descripcion }}
                            </p>
                        </div>
                    </Transition>

                    <div
                        class="mt-7 flex items-center gap-2 pointer-events-auto"
                        role="tablist"
                        aria-label="Imágenes institucionales"
                    >
                        <button
                            v-for="(item, idx) in escenas"
                            :key="item.id"
                            type="button"
                            role="tab"
                            :aria-selected="escenaIndice === idx"
                            :aria-label="`Mostrar imagen ${idx + 1}: ${item.etiqueta}`"
                            class="h-8 flex items-center cursor-pointer group"
                            @click="escenaIndice = idx"
                        >
                            <span
                                class="relative block h-1 rounded-full overflow-hidden transition-[width,background-color] duration-300"
                                :class="
                                    escenaIndice === idx
                                        ? 'w-12 bg-white/30'
                                        : 'w-5 bg-white/30 group-hover:bg-white/65'
                                "
                            >
                                <span
                                    v-if="escenaIndice === idx"
                                    :key="`bar-${escenaIndice}`"
                                    class="login-progress-fill absolute inset-0 rounded-full bg-white origin-left"
                                    :class="carruselPausado ? 'login-progress-paused' : ''"
                                ></span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</template>

<style scoped>
input::-ms-reveal,
input::-ms-clear {
    display: none;
}

.login-progress-fill {
    animation: loginProgressFill 5600ms linear forwards;
}

.login-progress-paused {
    animation-play-state: paused;
}

@keyframes loginProgressFill {
    from {
        transform: scaleX(0);
    }
    to {
        transform: scaleX(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .login-progress-fill {
        animation: none;
        transform: scaleX(1);
    }
}
</style>
