<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AlertCenter from '@/Components/AlertCenter.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { useAlertas } from '@/composables/useAlertas';
import { mountLoginFluidCanvas } from '@/utils/loginFluidCanvas';
import {
    animateBlurInEnter,
    animateBlurOutLeave,
    animateIconPop,
    animateInlineBanner,
    animateShakeError,
    animateStaggerReveal,
    prefersReducedMotion,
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

const escenas = [
    {
        id: 'familia',
        etiqueta: 'Control en puerta',
        titulo: 'Control escolar seguro para cada familia.',
        descripcion:
            'Registra asistencias QR en segundos y mantén a madres, padres y tutores siempre informados.',
    },
    {
        id: 'credenciales',
        etiqueta: 'Identidad digital',
        titulo: 'Credenciales verificadas en cada acceso.',
        descripcion:
            'Lectura rápida en puerta con firma digital verificable y resguardo estricto de datos escolares.',
    },
    {
        id: 'agenda',
        etiqueta: 'Gestión integral',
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
let carruselIntervalId = null;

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

const seleccionarEscena = (idx) => {
    escenaIndice.value = idx;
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

    if (!prefersReducedMotion()) {
        carruselIntervalId = window.setInterval(() => {
            if (!carruselPausado.value && !document.hidden) {
                escenaIndice.value = (escenaIndice.value + 1) % escenas.length;
            }
        }, 6800);
    }

    if (props.status) {
        alertaExito(props.status, 'Estado de acceso');
    }
});

onUnmounted(() => {
    if (relojIntervalId !== null) {
        window.clearInterval(relojIntervalId);
    }
    if (carruselIntervalId !== null) {
        window.clearInterval(carruselIntervalId);
    }
    limpiarReveal?.();
    limpiarCanvas?.();
});

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) {
            return;
        }
        if (flash.error) {
            alertaError(flash.error, 'Acceso no verificado');
            animateShakeError(formWrapperRef.value);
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

const toggleTheme = () => {
    isDark.value = !isDark.value;
    document.documentElement.classList.toggle('dark', isDark.value);
    localStorage.setItem('theme', isDark.value ? 'dark' : 'light');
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
    form.post('/login', {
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
    <div class="min-h-screen bg-[#FFF8F5] dark:bg-[#15100D] text-[#231A14] dark:text-[#F5EFE4] grid grid-cols-1 lg:grid-cols-2 font-sans transition-colors duration-300">
        <Head title="Acceso al Sistema" />

        <!-- Alertas flotantes animadas por JS (esquina superior derecha libre sobre el lienzo visual) -->
        <AlertCenter position="login" />

        <!-- Mitad izquierda: Minimalista en Papel Amate (estilo CubeFactory / CAM Tonalpouhqui) -->
        <main
            ref="columnaIzquierdaRef"
            class="relative flex flex-col justify-between px-6 sm:px-10 lg:px-14 py-6 sm:py-8 min-h-screen"
        >
            <!-- Encabezado superior: Marca arriba a la izquierda + selector de tema discreto -->
            <header data-login-reveal class="flex items-center justify-between gap-4">
                <div class="inline-flex items-center gap-2.5 min-w-0">
                    <ApplicationLogo
                        variant="horizontal"
                        size="h-9 sm:h-10"
                        alt="CAM #48 Tonalpouhqui"
                    />
                </div>

                <button
                    type="button"
                    class="w-10 h-10 rounded-full bg-[#FFFFFF] dark:bg-[#2B211B] border border-[#E0BFB9] dark:border-white/10 text-[#59413D] dark:text-[#D8C7BF] hover:bg-[#F5EFE4] dark:hover:bg-[#3A2D25] flex items-center justify-center transition-colors cursor-pointer shrink-0"
                    :title="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                    :aria-label="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                    @click="toggleTheme"
                >
                    <span ref="themeIconRef" class="inline-flex items-center justify-center">
                        <AppIcon v-if="!isDark" name="moon" size="w-4 h-4" />
                        <AppIcon v-else name="sun" size="w-4 h-4 text-[#DEA02B]" />
                    </span>
                </button>
            </header>

            <!-- Bloque central del formulario sin caja pesada -->
            <div ref="formWrapperRef" class="w-full max-w-[368px] mx-auto my-auto py-10">
                <div data-login-reveal class="mb-7">
                    <h1 class="font-display font-bold text-[28px] sm:text-[32px] text-[#231A14] dark:text-[#FFF8F5] tracking-[-0.025em] leading-tight">
                        Bienvenido de nuevo
                    </h1>
                    <p class="mt-2 text-sm text-[#59413D] dark:text-[#CBBAB2]">
                        Ingresa tus credenciales institucionales para entrar a FamilyLock.
                    </p>
                </div>

                <Transition :css="false" @enter="alEntrarBanner">
                    <div
                        v-if="status"
                        role="status"
                        class="mb-5 p-3.5 rounded-lg bg-[#E6F8F7] dark:bg-[#006A6A]/25 border border-[#8CDDDD] dark:border-[#67B8B8]/40 text-[#004F50] dark:text-[#9FF1F0] text-xs font-semibold flex items-center gap-2.5"
                    >
                        <AppIcon name="check-circle" size="w-4 h-4 shrink-0" />
                        <span>{{ status }}</span>
                    </div>
                </Transition>

                <form class="space-y-4" @submit.prevent="submit">
                    <div data-login-reveal class="space-y-1.5">
                        <label
                            for="email"
                            class="block text-[13px] font-medium text-[#59413D] dark:text-[#D8C7BF]"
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
                            class="w-full h-[44px] px-3.5 rounded-lg bg-white dark:bg-[#211A16] text-[#231A14] dark:text-[#FFF8F5] text-sm placeholder:text-[#745B56] dark:placeholder:text-[#A7938A] border border-[#E0BFB9] dark:border-white/15 hover:border-[#B9928A] dark:hover:border-white/25 focus:border-[#006A6A] dark:focus:border-[#67B8B8] focus:ring-2 focus:ring-[#006A6A]/15 outline-2 outline-transparent transition-[border-color,box-shadow,background-color] duration-150"
                            :class="form.errors.email ? '!border-[#962315] dark:!border-[#FF8A77] !ring-2 !ring-[#962315]/15' : ''"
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
                            class="block text-[13px] font-medium text-[#59413D] dark:text-[#D8C7BF]"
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
                                class="w-full h-[44px] pl-3.5 pr-11 rounded-lg bg-white dark:bg-[#211A16] text-[#231A14] dark:text-[#FFF8F5] text-sm placeholder:text-[#745B56] dark:placeholder:text-[#A7938A] border border-[#E0BFB9] dark:border-white/15 hover:border-[#B9928A] dark:hover:border-white/25 focus:border-[#006A6A] dark:focus:border-[#67B8B8] focus:ring-2 focus:ring-[#006A6A]/15 outline-2 outline-transparent transition-[border-color,box-shadow,background-color] duration-150"
                                :class="form.errors.password ? '!border-[#962315] dark:!border-[#FF8A77] !ring-2 !ring-[#962315]/15' : ''"
                            />
                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 min-w-[44px] flex items-center justify-center text-[#745B56] hover:text-[#231A14] dark:text-[#CBBAB2] dark:hover:text-[#FFF8F5] cursor-pointer"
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
                                class="w-4 h-4 rounded border-[#E0BFB9] dark:border-white/25 accent-[#006A6A] cursor-pointer"
                            />
                            <span class="text-xs font-medium text-[#59413D] dark:text-[#CBBAB2]">
                                Mantener sesión activa
                            </span>
                        </label>

                        <Link
                            v-if="canResetPassword"
                            href="/forgot-password"
                            class="inline-flex items-center min-h-[44px] text-xs font-semibold text-[#006A6A] hover:text-[#004F50] dark:text-[#9FF1F0] dark:hover:text-white hover:underline transition-colors"
                        >
                            ¿Olvidaste tu contraseña?
                        </Link>
                    </div>

                    <div data-login-reveal class="pt-1">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="w-full h-[46px] rounded-lg bg-[#231A14] hover:bg-[#3A2C23] dark:bg-[#006A6A] dark:hover:bg-[#1F7A7A] active:scale-[0.985] disabled:opacity-60 disabled:cursor-not-allowed text-[#FFF8F5] text-sm font-semibold shadow-sm transition-[background-color,transform,opacity] duration-150 flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <svg
                                v-if="form.processing"
                                class="w-4 h-4 animate-spin shrink-0"
                                viewBox="0 0 24 24"
                                fill="none"
                                aria-hidden="true"
                            >
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.3" stroke-width="2.5" />
                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                            </svg>
                            <span>{{ form.processing ? 'Verificando acceso...' : 'Iniciar sesión' }}</span>
                        </button>
                    </div>
                </form>

                <div data-login-reveal class="mt-6 text-center">
                    <Link
                        href="/privacidad"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-2 text-xs font-medium text-[#59413D] dark:text-[#CBBAB2] hover:text-[#962315] dark:hover:text-[#FFDAD4] transition-colors hover:underline"
                    >
                        <AppIcon name="shield" size="w-3.5 h-3.5" />
                        <span>Políticas de Privacidad</span>
                    </Link>
                </div>
            </div>

            <!-- Pie discreto -->
            <footer data-login-reveal class="flex items-center justify-between text-[11px] text-[#745B56] dark:text-[#A7938A] font-medium">
                <span>Centro de Atención Múltiple #48</span>
                <span class="tabular-nums">FamilyLock v1.4.9</span>
            </footer>
        </main>

        <!-- Mitad derecha: Marco visual enmarcado con Canvas JS fluido Códice y texto editorial abajo a la izquierda -->
        <aside class="hidden lg:block p-3.5 xl:p-5 bg-[#FFF8F5] dark:bg-[#15100D]">
            <div
                ref="panelVisualRef"
                class="relative w-full h-full min-h-[680px] rounded-2xl overflow-hidden bg-[#18120E] border border-[#E0BFB9]/70 dark:border-white/10 shadow-[0_24px_64px_-24px_rgba(35,26,20,0.48)] flex flex-col justify-between p-8 xl:p-10"
                @mouseenter="carruselPausado = true"
                @mouseleave="carruselPausado = false"
            >
                <!-- Lienzo fluido interactivo 60fps (JS Canvas 2D Códice) -->
                <canvas
                    ref="fluidCanvasRef"
                    class="absolute inset-0 w-full h-full block pointer-events-none"
                    aria-hidden="true"
                ></canvas>

                <!-- Barra superior sutil dentro del lienzo -->
                <div class="relative z-10 flex items-center gap-3 text-[11px] font-semibold uppercase tracking-[0.18em] text-[#F5EFE4]/80">
                    <span>CAM #48 · Tonalpouhqui</span>
                    <span class="w-1 h-1 rounded-full bg-[#D99B26]" aria-hidden="true"></span>
                    <span class="tabular-nums text-[#F5EFE4]/70">{{ horaActual || '08:00' }}</span>
                </div>

                <!-- Titular editorial blanco abajo a la izquierda -->
                <div class="relative z-10 max-w-lg mt-auto pt-12">
                    <Transition
                        mode="out-in"
                        :css="false"
                        @enter="alEntrarEscena"
                        @leave="alSalirEscena"
                    >
                        <div :key="escenaActual.id" class="space-y-3">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-[#DEA02B]">
                                {{ escenaActual.etiqueta }}
                            </p>
                            <h2 class="font-display font-bold text-3xl xl:text-[38px] text-[#FFF8F5] tracking-[-0.025em] leading-[1.12]">
                                {{ escenaActual.titulo }}
                            </h2>
                            <p class="text-sm xl:text-[15px] text-[#F5EFE4]/90 leading-relaxed max-w-md">
                                {{ escenaActual.descripcion }}
                            </p>
                        </div>
                    </Transition>

                    <!-- Selector manual de escenas -->
                    <div class="mt-7 flex items-center gap-2" role="tablist" aria-label="Mensajes institucionales">
                        <button
                            v-for="(item, idx) in escenas"
                            :key="item.id"
                            type="button"
                            role="tab"
                            :aria-selected="escenaIndice === idx"
                            :aria-label="`Mostrar mensaje ${idx + 1}: ${item.etiqueta}`"
                            class="h-8 flex items-center cursor-pointer group"
                            @click="seleccionarEscena(idx)"
                        >
                            <span
                                class="block h-1 rounded-full transition-[width,background-color] duration-300"
                                :class="
                                    escenaIndice === idx
                                        ? 'w-10 bg-[#FFF8F5]'
                                        : 'w-5 bg-[#FFF8F5]/30 group-hover:bg-[#FFF8F5]/65'
                                "
                            ></span>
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
</style>
