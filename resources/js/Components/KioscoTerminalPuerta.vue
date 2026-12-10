<script setup>
import { computed, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { useCountUp } from '@/composables/useCountUp';

const props = defineProps({
    usuario: {
        type: Object,
        default: null,
    },
    kioscoBloqueado: {
        type: Boolean,
        default: false,
    },
    modoLectura: {
        type: String,
        required: true,
    },
    sonidoActivo: {
        type: Boolean,
        default: true,
    },
    avisoCamara: {
        type: String,
        default: '',
    },
    horaActual: {
        type: String,
        default: '',
    },
    horaDigitos: {
        type: String,
        default: '',
    },
    horaMeridiano: {
        type: String,
        default: '',
    },
    fechaLegible: {
        type: String,
        default: '',
    },
    fechaEscolar: {
        type: String,
        default: '',
    },
    totalHoy: {
        type: Number,
        default: 0,
    },
    eventosHoy: {
        type: Array,
        default: () => [],
    },
    procesando: {
        type: Boolean,
        default: false,
    },
    ultimoResultado: {
        type: Object,
        default: null,
    },
    resultadoKey: {
        type: Number,
        default: 0,
    },
    segundosResetVisor: {
        type: Number,
        default: 0,
    },
    usbEnfocado: {
        type: Boolean,
        default: false,
    },
    iniciandoCamara: {
        type: Boolean,
        default: false,
    },
    camaraActiva: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'cambiar-modo',
    'toggle-sonido',
    'toggle-fullscreen',
    'activar-bloqueo',
    'abrir-desbloqueo',
    'solicitar-cerrar-sesion',
    'cerrar-aviso-camara',
    'procesar-usb',
    'limpiar-resultado',
    'usb-focus-change',
    'enfocar-usb',
]);

const inputUsbHid = ref(null);
const usbBuffer = ref('');
const totalHoyAnimado = useCountUp(() => props.totalHoy, 340);

const claseEstadoVisor = computed(() => {
    if (!props.ultimoResultado) return 'kiosk-visor-idle';
    if (props.ultimoResultado.status === 'success') return 'kiosk-visor-success';
    if (props.ultimoResultado.status === 'warning') return 'kiosk-visor-warning';
    return 'kiosk-visor-error';
});

const tituloResultadoVisor = computed(() => {
    if (!props.ultimoResultado) return '';
    if (props.ultimoResultado.status === 'success') return 'Acceso autorizado';
    if (props.ultimoResultado.status === 'warning') return 'Enfriamiento activo';
    return 'Acceso denegado';
});

const etiquetaEstadoLector = computed(() => {
    if (props.ultimoResultado) {
        if (props.ultimoResultado.status === 'success') return 'Acceso registrado';
        if (props.ultimoResultado.status === 'warning') return 'Enfriamiento activo';
        return 'Lectura rechazada';
    }
    if (props.procesando) return 'Validando credencial...';
    return props.usbEnfocado ? 'Lector listo' : 'Toca aquí para enfocar';
});

const codigoErrorFormateado = computed(() => {
    const raw = String(props.ultimoResultado?.codigo || 'qr_invalido')
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
    return raw.startsWith('ERR-') ? raw : `ERR-${raw || 'QR-403'}`;
});

const ambientGlowStyle = computed(() => {
    if (!props.ultimoResultado) {
        return {
            background:
                'radial-gradient(ellipse 60% 55% at 50% 35%, rgba(14, 165, 233, 0.28), transparent 72%)',
        };
    }
    if (props.ultimoResultado.status === 'success') {
        return {
            background:
                'radial-gradient(ellipse 65% 55% at 50% 35%, rgba(16, 185, 129, 0.38), transparent 72%)',
        };
    }
    if (props.ultimoResultado.status === 'warning') {
        return {
            background:
                'radial-gradient(ellipse 65% 55% at 50% 35%, rgba(245, 158, 11, 0.34), transparent 72%)',
        };
    }
    return {
        background:
            'radial-gradient(ellipse 65% 55% at 50% 35%, rgba(244, 63, 94, 0.36), transparent 72%)',
    };
});

const flashWaveStyle = computed(() => {
    if (!props.ultimoResultado) return {};
    if (props.ultimoResultado.status === 'success') {
        return {
            background: 'radial-gradient(circle at 50% 50%, rgba(16, 185, 129, 0.35), transparent 68%)',
        };
    }
    if (props.ultimoResultado.status === 'warning') {
        return {
            background: 'radial-gradient(circle at 50% 50%, rgba(245, 158, 11, 0.32), transparent 68%)',
        };
    }
    return {
        background: 'radial-gradient(circle at 50% 50%, rgba(244, 63, 94, 0.34), transparent 68%)',
    };
});

const enviarBufferUsb = () => {
    const captura = usbBuffer.value.trim();
    usbBuffer.value = '';
    if (captura) {
        emit('procesar-usb', captura);
    }
};

const enfocarUsb = () => {
    inputUsbHid.value?.focus({ preventScroll: true });
};

const limpiarBufferUsb = () => {
    usbBuffer.value = '';
};

defineExpose({
    enfocarUsb,
    limpiarBufferUsb,
});
</script>

<template>
    <div
        class="min-h-screen bg-[#101418] text-[#DFE3E8] font-sans flex flex-col justify-between relative overflow-x-hidden antialiased selection:bg-[#93CCFF] selection:text-[#003351]"
        data-kiosco-layout="operador-terminal"
    >
        <!-- Resplandor ambiental sutil reactivo al resultado del escaneo -->
        <div class="kiosk-ambient-glow !opacity-30" :style="ambientGlowStyle" aria-hidden="true"></div>

        <!-- Cabecera dedicada de terminal (Superficie Container Low) -->
        <header class="w-full border-b border-[#3F4850] bg-[#181C20]/95 backdrop-blur-md sticky top-0 z-30">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-4">
                <!-- Identidad institucional y operador -->
                <div class="flex items-center gap-3.5 min-w-0">
                    <ApplicationLogo
                        variant="isotipo"
                        force-theme="dark"
                        size="w-12 h-12"
                        class="shrink-0 drop-shadow-[0_4px_12px_rgba(0,0,0,0.45)]"
                        alt="Emblema CAM #48 Tonalpouhqui"
                    />
                    <div class="flex flex-col gap-0.5 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-display font-bold text-[15px] sm:text-base text-[#DFE3E8] tracking-tight leading-tight">
                                CAM #48 Tonalpouhqui
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full bg-[#262A2F] border border-[#3F4850] text-[#93CCFF] text-[11px] font-semibold tracking-wide">
                                Terminal de Puerta · Solo QR
                            </span>
                        </div>
                        <p class="text-xs sm:text-[13px] text-[#BFC7D2] truncate">
                            Educación Especial<template v-if="usuario"> · {{ usuario.name }} · {{ usuario.role }}</template>
                        </p>
                    </div>
                </div>

                <!-- Controles de terminal y seguridad ECC -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Selector de modo (solo USB / Cámara) -->
                    <div
                        class="inline-flex items-center p-1 rounded-xl bg-[#1C2024] border border-[#3F4850] gap-1"
                        role="group"
                        aria-label="Modo de lectura"
                    >
                        <button
                            type="button"
                            class="min-h-[40px] px-3.5 py-2 rounded-lg inline-flex items-center justify-center gap-2 text-xs sm:text-[13px] font-semibold transition-[background-color,color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                            :class="
                                modoLectura === 'USB'
                                    ? 'bg-[#93CCFF] text-[#003351] shadow-xs'
                                    : 'bg-transparent text-[#BFC7D2] hover:bg-[#262A2F] hover:text-[#DFE3E8]'
                            "
                            @click="emit('cambiar-modo', 'USB')"
                        >
                            <AppIcon name="barcode" size="w-4 h-4" />
                            <span>Lector USB</span>
                        </button>
                        <button
                            type="button"
                            class="min-h-[40px] px-3.5 py-2 rounded-lg inline-flex items-center justify-center gap-2 text-xs sm:text-[13px] font-semibold transition-[background-color,color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                            :class="
                                modoLectura === 'CAMARA'
                                    ? 'bg-[#93CCFF] text-[#003351] shadow-xs'
                                    : 'bg-transparent text-[#BFC7D2] hover:bg-[#262A2F] hover:text-[#DFE3E8]'
                            "
                            @click="emit('cambiar-modo', 'CAMARA')"
                        >
                            <AppIcon name="camera" size="w-4 h-4" />
                            <span>Cámara Web</span>
                        </button>
                    </div>

                    <!-- Botones utilitarios (>=40px hit area) -->
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            class="w-10 h-10 rounded-lg bg-[#1C2024] text-[#BFC7D2] border border-[#3F4850] hover:bg-[#262A2F] hover:text-[#DFE3E8] flex items-center justify-center transition-[background-color,color,transform] duration-150 active:scale-[0.96] cursor-pointer"
                            :title="sonidoActivo ? 'Silenciar tonos' : 'Activar tonos'"
                            :aria-label="sonidoActivo ? 'Silenciar tonos' : 'Activar tonos'"
                            @click="emit('toggle-sonido')"
                        >
                            <AppIcon :name="sonidoActivo ? 'volume-2' : 'volume-x'" size="w-4 h-4" />
                        </button>

                        <button
                            type="button"
                            class="w-10 h-10 rounded-lg bg-[#1C2024] text-[#BFC7D2] border border-[#3F4850] hover:bg-[#262A2F] hover:text-[#DFE3E8] flex items-center justify-center transition-[background-color,color,transform] duration-150 active:scale-[0.96] cursor-pointer"
                            title="Pantalla completa"
                            aria-label="Pantalla completa"
                            @click="emit('toggle-fullscreen')"
                        >
                            <AppIcon name="expand" size="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Bloqueo ECC / Sesión Operador -->
                    <div class="flex flex-wrap items-center gap-2 sm:pl-2.5 sm:border-l sm:border-[#3F4850]">
                        <template v-if="!kioscoBloqueado">
                            <button
                                type="button"
                                class="min-h-[40px] px-3.5 py-2 rounded-lg bg-[#3D2606] hover:bg-[#4d3008] border border-[#FBBF24]/30 text-[#FDE68A] text-xs font-semibold inline-flex items-center gap-1.5 transition-[background-color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                @click="emit('activar-bloqueo')"
                            >
                                <AppIcon name="lock" size="w-4 h-4 text-[#FBBF24]" />
                                <span class="hidden sm:inline">Bloquear</span>
                            </button>

                            <button
                                type="button"
                                class="min-h-[40px] px-3.5 py-2 rounded-lg bg-[#262A2F] hover:bg-[#31353A] border border-[#3F4850] text-[#FFB4AB] text-xs font-semibold inline-flex items-center gap-1.5 transition-[background-color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                @click="emit('solicitar-cerrar-sesion')"
                            >
                                <AppIcon name="power" size="w-4 h-4" />
                                <span class="hidden sm:inline">Cerrar Sesión</span>
                            </button>
                        </template>

                        <template v-else>
                            <span
                                role="status"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-[#3D2606] text-[#FDE68A] border border-[#FBBF24]/30 text-xs font-semibold"
                            >
                                <AppIcon name="lock" size="w-3.5 h-3.5 text-[#FBBF24]" />
                                <span>Bloqueo ECC activo</span>
                            </span>
                            <button
                                type="button"
                                class="min-h-[40px] px-4 py-2 rounded-lg bg-[#262A2F] hover:bg-[#31353A] border border-[#3F4850] text-[#DFE3E8] text-xs sm:text-[13px] font-semibold inline-flex items-center gap-2 transition-[background-color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                @click="emit('abrir-desbloqueo')"
                            >
                                <AppIcon name="shield" size="w-4 h-4 text-[#93CCFF]" />
                                <span>Desbloquear con contraseña</span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </header>

        <!-- Espacio operativo 12 columnas (5 contexto + 7 visor óptico protagonista) -->
        <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 lg:py-8 flex flex-col justify-center gap-5 relative z-10">
            <!-- Aviso de respaldo si no hay cámara física -->
            <Transition name="toast-slide">
                <div
                    v-if="avisoCamara"
                    role="alert"
                    class="w-full p-3.5 rounded-2xl bg-[#3D2606] border border-[#FBBF24]/35 text-[#FDE68A] text-xs sm:text-sm font-medium flex items-center justify-between gap-3"
                >
                    <span>{{ avisoCamara }}</span>
                    <button
                        type="button"
                        class="w-8 h-8 rounded-lg hover:bg-white/10 text-[#FDE68A] flex items-center justify-center shrink-0 cursor-pointer"
                        aria-label="Ocultar aviso"
                        @click="emit('cerrar-aviso-camara')"
                    >
                        <AppIcon name="x" size="w-4 h-4" />
                    </button>
                </div>
            </Transition>

            <div class="w-full grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-stretch">
                <!-- Columna izquierda (5 cols): Reloj oficial + Métrica diaria + Junta automática -->
                <section class="lg:col-span-5 flex flex-col justify-between gap-5 lg:gap-6">
                    <!-- Tarjeta 1: Reloj oficial y fecha -->
                    <div class="bg-[#181C20] border border-[#3F4850] rounded-3xl p-6 sm:p-8 flex flex-col gap-2">
                        <span class="text-xs font-semibold text-[#BFC7D2] uppercase tracking-[0.12em]">
                            Hora oficial de registro
                        </span>
                        <div class="flex items-baseline gap-2.5 flex-wrap">
                            <h1 class="font-mono font-semibold text-4xl sm:text-5xl xl:text-[58px] text-[#DFE3E8] tracking-[-0.04em] tabular-nums leading-[1.1]">
                                {{ horaDigitos || horaActual }}
                            </h1>
                            <span v-if="horaMeridiano" class="font-mono font-semibold text-xl sm:text-2xl text-[#93CCFF] tracking-wide uppercase">
                                {{ horaMeridiano }}
                            </span>
                        </div>
                        <p class="text-sm sm:text-base text-[#BFC7D2] mt-0.5 text-pretty">
                            {{ fechaLegible || fechaEscolar }}
                        </p>
                    </div>

                    <!-- Tarjeta 2: Métrica de accesos registrados hoy -->
                    <article class="bg-[#181C20] border border-[#3F4850] rounded-3xl p-6 flex items-center justify-between gap-4">
                        <div class="flex items-center gap-4 min-w-0">
                            <div class="w-12 h-12 rounded-2xl bg-[#0B3B2B] text-[#34D399] border border-[#34D399]/20 flex items-center justify-center shrink-0">
                                <AppIcon name="check-circle" size="w-6 h-6" />
                            </div>
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <h2 class="text-xs font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                    Accesos registrados hoy
                                </h2>
                                <p class="text-xs sm:text-sm text-[#BFC7D2]/85">
                                    Entradas validadas en puerta
                                </p>
                            </div>
                        </div>
                        <span
                            role="status"
                            class="inline-flex items-center justify-center min-w-[3.5rem] px-4 py-2 rounded-2xl font-mono font-semibold text-2xl sm:text-[30px] leading-none tabular-nums border shrink-0 transition-[background-color,color,border-color] duration-300"
                            :class="
                                ultimoResultado?.status === 'success'
                                    ? 'bg-[#0B3B2B] text-[#A7F3D0] border-[#34D399]/35'
                                    : 'bg-[#262A2F] text-[#93CCFF] border-[#3F4850]'
                            "
                        >
                            {{ totalHoyAnimado }}
                        </span>
                    </article>

                    <!-- Tarjeta 3: Junta automática programada hoy -->
                    <article class="bg-[#181C20] border border-[#3F4850] rounded-3xl p-6 flex flex-col gap-3 flex-1 justify-center">
                        <header class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2 min-w-0">
                                <AppIcon name="calendar" size="w-4 h-4 text-[#93CCFF] shrink-0" />
                                <h2 class="text-xs font-semibold text-[#BFC7D2] uppercase tracking-[0.1em] truncate">
                                    Junta automática hoy
                                </h2>
                            </div>
                            <span
                                v-if="eventosHoy.length === 1 && eventosHoy[0].fecha_legible"
                                class="px-2.5 py-1 rounded-full bg-[#2D4C66] text-[#9DBCDA] font-mono text-xs font-medium tabular-nums shrink-0"
                            >
                                {{ eventosHoy[0].fecha_legible }}
                            </span>
                            <span
                                v-else-if="eventosHoy.length > 1"
                                class="px-2.5 py-1 rounded-full bg-[#2D4C66] text-[#9DBCDA] font-mono text-xs font-medium tabular-nums shrink-0"
                            >
                                {{ eventosHoy.length }} activas
                            </span>
                            <span
                                v-else
                                class="px-2.5 py-1 rounded-full bg-[#262A2F] text-[#BFC7D2] font-mono text-[11px] font-medium shrink-0"
                            >
                                Automático
                            </span>
                        </header>
                        <div class="flex flex-col gap-1">
                            <p class="font-display font-bold text-base text-[#DFE3E8] leading-snug text-balance">
                                <template v-if="eventosHoy.length === 1">
                                    {{ eventosHoy[0].nombre_evento }}
                                </template>
                                <template v-else-if="eventosHoy.length > 1">
                                    {{ eventosHoy.length }} juntas activas en la jornada escolar
                                </template>
                                <template v-else>
                                    Sin juntas convocadas para hoy
                                </template>
                            </p>
                            <p class="text-xs sm:text-sm text-[#BFC7D2] leading-relaxed text-pretty">
                                La asistencia de padres convocados se registra automáticamente al escanear su credencial.
                            </p>
                        </div>
                    </article>
                </section>

                <!-- Columna derecha (7 cols): Zona focal principal de escaneo QR -->
                <section class="lg:col-span-7 flex">
                    <!-- Visor USB HID -->
                    <article
                        v-show="modoLectura === 'USB'"
                        class="kiosk-terminal-card w-full rounded-3xl p-6 sm:p-8 flex flex-col justify-between gap-6 cursor-pointer min-h-[460px]"
                        :class="claseEstadoVisor"
                        @click="emit('enfocar-usb')"
                    >
                        <div
                            v-if="ultimoResultado"
                            :key="`op-flash-${resultadoKey}`"
                            class="kiosk-flash-wave"
                            :style="flashWaveStyle"
                            aria-hidden="true"
                        ></div>

                        <input
                            id="kiosco-usb-hid"
                            ref="inputUsbHid"
                            v-model="usbBuffer"
                            type="text"
                            autocomplete="off"
                            aria-label="Captura automática de lector USB QR"
                            class="sr-only"
                            :disabled="procesando"
                            @focus="emit('usb-focus-change', true)"
                            @blur="emit('usb-focus-change', false)"
                            @keydown.enter.prevent="enviarBufferUsb"
                        />

                        <!-- Cabecera de tarjeta del escáner -->
                        <header class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-[#3F4850] relative z-10">
                            <div class="flex items-center gap-2.5">
                                <AppIcon
                                    name="qr"
                                    size="w-5 h-5"
                                    :class="
                                        ultimoResultado?.status === 'success'
                                            ? 'text-[#34D399]'
                                            : ultimoResultado?.status === 'warning'
                                              ? 'text-[#FBBF24]'
                                              : ultimoResultado?.status === 'error'
                                                ? 'text-[#FFB4AB]'
                                                : 'text-[#93CCFF]'
                                    "
                                />
                                <h2 class="font-display font-bold text-base text-[#DFE3E8]">
                                    Lector USB automático
                                </h2>
                            </div>

                            <span
                                role="status"
                                class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold border transition-[background-color,color,border-color] duration-200"
                                :class="
                                    ultimoResultado?.status === 'success'
                                        ? 'bg-[#0B3B2B] text-[#A7F3D0] border-[#34D399]/30'
                                        : ultimoResultado?.status === 'warning'
                                          ? 'bg-[#3D2606] text-[#FDE68A] border-[#FBBF24]/30'
                                          : ultimoResultado?.status === 'error'
                                            ? 'bg-[#93000A] text-[#FFDAD6] border-[#FFB4AB]/35'
                                            : procesando
                                              ? 'bg-[#2D4C66] text-[#93CCFF] border-[#93CCFF]/30'
                                              : usbEnfocado
                                                ? 'bg-[#0B3B2B] text-[#A7F3D0] border-[#34D399]/30'
                                                : 'bg-[#262A2F] text-[#BFC7D2] border-[#3F4850]'
                                "
                            >
                                <span
                                    class="w-2 h-2 rounded-full"
                                    :class="
                                        ultimoResultado?.status === 'success'
                                            ? 'bg-[#34D399]'
                                            : ultimoResultado?.status === 'warning'
                                              ? 'bg-[#FBBF24]'
                                              : ultimoResultado?.status === 'error'
                                                ? 'bg-[#FFB4AB]'
                                                : procesando
                                                  ? 'bg-[#93CCFF] animate-pulse'
                                                  : usbEnfocado
                                                    ? 'bg-[#34D399]'
                                                    : 'bg-[#89929B]'
                                    "
                                    aria-hidden="true"
                                ></span>
                                <span>{{ etiquetaEstadoLector }}</span>
                            </span>
                        </header>

                        <!-- Escenario central: Retícula arquitectónica QR o Ficha de resultado -->
                        <div class="flex-1 flex flex-col items-center justify-center py-4 relative z-10">
                            <Transition name="kiosk-state" mode="out-in">
                                <div v-if="!ultimoResultado" key="op-idle" class="flex flex-col items-center text-center gap-6">
                                    <div class="relative w-44 h-44 rounded-3xl bg-[#181C20] border border-[#3F4850] flex items-center justify-center">
                                        <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring !rounded-[28px]" aria-hidden="true"></span>
                                        <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring kiosk-sonar-ring-delayed !rounded-[28px]" aria-hidden="true"></span>

                                        <span class="kiosk-reticle-corner top-3 left-3 border-t-2 border-l-2 border-[#93CCFF]"></span>
                                        <span class="kiosk-reticle-corner top-3 right-3 border-t-2 border-r-2 border-[#93CCFF]"></span>
                                        <span class="kiosk-reticle-corner bottom-3 left-3 border-b-2 border-l-2 border-[#93CCFF]"></span>
                                        <span class="kiosk-reticle-corner bottom-3 right-3 border-b-2 border-r-2 border-[#93CCFF]"></span>

                                        <div class="kiosk-qr-orb w-24 h-24 rounded-2xl bg-[#262A2F] border border-[#3F4850]/80 text-[#93CCFF] flex items-center justify-center">
                                            <svg
                                                v-if="procesando"
                                                class="w-11 h-11 animate-spin text-[#93CCFF]"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                aria-hidden="true"
                                            >
                                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="2.5" />
                                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                                            </svg>
                                            <AppIcon v-else name="qr" size="w-12 h-12" />
                                            <div v-if="usbEnfocado && !procesando" class="kiosk-qr-laser" aria-hidden="true"></div>
                                        </div>
                                    </div>

                                    <div class="flex flex-col items-center gap-2 max-w-md">
                                        <h2 class="font-display font-bold text-2xl sm:text-[30px] text-[#DFE3E8] tracking-[-0.02em] leading-tight text-balance">
                                            {{ procesando ? 'Validando credencial...' : 'Pase su credencial QR' }}
                                        </h2>
                                        <p class="text-sm sm:text-base text-[#BFC7D2] leading-relaxed text-pretty">
                                            Acerque el código QR al lector óptico. Las juntas convocadas a padres se detectan automáticamente al escanear.
                                        </p>
                                    </div>
                                </div>

                                <div
                                    v-else
                                    :key="`op-res-${resultadoKey}`"
                                    role="status"
                                    class="w-full kiosk-pop-in flex flex-col items-center gap-5"
                                >
                                    <div class="flex flex-col items-center text-center gap-3">
                                        <div class="relative">
                                            <div
                                                class="kiosk-badge-pop w-20 h-20 rounded-2xl border flex items-center justify-center overflow-hidden"
                                                :class="
                                                    ultimoResultado.status === 'success'
                                                        ? 'bg-[#0B3B2B] border-[#34D399]/40 text-[#34D399]'
                                                        : ultimoResultado.status === 'warning'
                                                          ? 'bg-[#3D2606] border-[#FBBF24]/40 text-[#FBBF24]'
                                                          : 'bg-[#93000A]/80 border-[#FFB4AB]/45 text-[#FFB4AB]'
                                                "
                                            >
                                                <svg
                                                    v-if="ultimoResultado.status === 'success'"
                                                    class="w-11 h-11"
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="2.4"
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    aria-hidden="true"
                                                >
                                                    <circle cx="12" cy="12" r="9.5" stroke-opacity="0.28" />
                                                    <path class="kiosk-check-path" d="M8 12.5l2.8 2.8L16.5 9.5" />
                                                </svg>
                                                <AppIcon v-else-if="ultimoResultado.status === 'warning'" name="alert-triangle" size="w-10 h-10" />
                                                <AppIcon v-else name="x-circle" size="w-10 h-10" />
                                            </div>

                                            <img
                                                v-if="ultimoResultado.foto_url"
                                                :src="ultimoResultado.foto_url"
                                                :alt="ultimoResultado.persona || 'Titular'"
                                                class="absolute -bottom-2 -right-3 w-10 h-10 rounded-xl object-cover border-2 border-[#1C2024] outline outline-1 -outline-offset-1 outline-white/15 shadow-md"
                                            />
                                        </div>

                                        <div class="flex flex-col items-center gap-1">
                                            <h2 class="kiosk-stagger-1 font-display font-bold text-2xl sm:text-[30px] text-[#DFE3E8] tracking-[-0.02em] leading-tight text-balance">
                                                {{ tituloResultadoVisor }}
                                            </h2>
                                            <p class="kiosk-stagger-2 text-sm sm:text-base text-[#BFC7D2] text-pretty max-w-md">
                                                {{
                                                    ultimoResultado.status === 'error'
                                                        ? 'No fue posible validar la credencial QR presentada.'
                                                        : ultimoResultado.msg || 'Credencial verificada correctamente en puerta.'
                                                }}
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Cuadrícula diagnóstica específica para Error / Acceso denegado -->
                                    <template v-if="ultimoResultado.status === 'error'">
                                        <div class="kiosk-stagger-3 w-full bg-[#181C20] border border-[#3F4850] rounded-2xl p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-left">
                                            <div class="sm:col-span-2 flex flex-col gap-1 min-w-0">
                                                <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                    Motivo del rechazo
                                                </span>
                                                <span class="font-display font-bold text-base text-[#FFB4AB] leading-snug break-words">
                                                    {{ ultimoResultado.msg || 'Firma digital inválida o credencial fuera de vigencia' }}
                                                </span>
                                                <span class="text-xs sm:text-[13px] text-[#BFC7D2] text-pretty">
                                                    <template v-if="ultimoResultado.persona">
                                                        Titular detectado: {{ ultimoResultado.persona }}<template v-if="ultimoResultado.identificador"> (Folio {{ ultimoResultado.identificador }})</template>.
                                                    </template>
                                                    <template v-else>
                                                        El código leído no coincide con una credencial activa del padrón escolar.
                                                    </template>
                                                </span>
                                            </div>

                                            <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                    Hora del intento
                                                </span>
                                                <span class="font-mono font-medium text-base text-[#DFE3E8] tabular-nums">
                                                    {{ ultimoResultado.hora || horaActual }}
                                                </span>
                                            </div>

                                            <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                    Código de error
                                                </span>
                                                <span class="font-mono font-medium text-base text-[#DFE3E8] tabular-nums">
                                                    {{ codigoErrorFormateado }}
                                                </span>
                                            </div>
                                        </div>

                                        <div class="kiosk-stagger-4 w-full bg-[#3D2606] border border-[#FBBF24]/30 rounded-2xl p-4 flex items-start gap-3 text-left">
                                            <AppIcon name="alert-triangle" size="w-5 h-5 text-[#FBBF24] shrink-0 mt-0.5" />
                                            <div class="flex flex-col gap-0.5 min-w-0">
                                                <span class="font-display font-bold text-sm sm:text-[15px] text-[#FDE68A]">
                                                    Acción recomendada para el visitante
                                                </span>
                                                <p class="text-xs sm:text-[13px] text-[#FDE68A]/90 text-pretty">
                                                    Acuda con el personal de Dirección en puerta para verificar su credencial o autorizar el acceso con contraseña.
                                                </p>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- Cuadrícula 2x2 de datos de la credencial (Éxito / Enfriamiento) -->
                                    <template v-else>
                                        <div
                                            v-if="ultimoResultado.persona || ultimoResultado.identificador || ultimoResultado.hora"
                                            class="kiosk-stagger-3 w-full bg-[#181C20] border border-[#3F4850] rounded-2xl p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-left"
                                        >
                                            <div class="flex flex-col gap-0.5 min-w-0">
                                                <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                    {{ ultimoResultado.rol || 'Titular verificado' }}
                                                </span>
                                                <span class="font-display font-bold text-base text-[#DFE3E8] leading-snug break-words">
                                                    {{ ultimoResultado.persona || 'Sin titular asociado' }}
                                                </span>
                                                <span class="text-xs sm:text-[13px] text-[#BFC7D2]">
                                                    Padrón institucional CAM #48
                                                </span>
                                            </div>

                                            <div class="flex flex-col gap-0.5 min-w-0">
                                                <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                    Credencial verificada
                                                </span>
                                                <span class="font-mono font-semibold text-base text-[#DFE3E8] tabular-nums">
                                                    {{ ultimoResultado.identificador ? `Folio ${ultimoResultado.identificador}` : 'Validación óptica' }}
                                                </span>
                                                <span class="text-xs sm:text-[13px] text-[#BFC7D2]">
                                                    Firma digital HMAC · {{ ultimoResultado.rol || 'Acceso escolar' }}
                                                </span>
                                            </div>

                                            <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                    Hora de entrada
                                                </span>
                                                <span class="font-mono font-medium text-base text-[#DFE3E8] tabular-nums">
                                                    {{ ultimoResultado.hora || horaActual }}
                                                </span>
                                            </div>

                                            <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                    Estado de enfriamiento
                                                </span>
                                                <span
                                                    class="text-sm sm:text-base font-semibold"
                                                    :class="
                                                        ultimoResultado.status === 'success'
                                                            ? 'text-[#34D399]'
                                                            : 'text-[#FBBF24]'
                                                    "
                                                >
                                                    {{
                                                        ultimoResultado.status === 'success'
                                                            ? 'Activo por 5 min'
                                                            : 'Lectura reciente (espera 5 min)'
                                                    }}
                                                </span>
                                            </div>
                                        </div>

                                        <div
                                            v-if="ultimoResultado.evento_nombre"
                                            class="kiosk-stagger-4 w-full bg-[#2D4C66] border border-[#93CCFF]/30 rounded-2xl p-4 flex items-start gap-3 text-left"
                                        >
                                            <AppIcon name="calendar" size="w-5 h-5 text-[#93CCFF] shrink-0 mt-0.5" />
                                            <div class="flex flex-col gap-0.5 min-w-0">
                                                <span class="font-display font-bold text-sm sm:text-[15px] text-[#DFE3E8]">
                                                    Junta convocada detectada automáticamente
                                                </span>
                                                <p class="text-xs sm:text-[13px] text-[#BFC7D2] text-pretty">
                                                    Asistencia confirmada para {{ ultimoResultado.evento_nombre }}.
                                                </p>
                                            </div>
                                        </div>
                                    </template>

                                    <div class="w-full h-1 rounded-full bg-[#262A2F] overflow-hidden">
                                        <div
                                            class="h-full kiosk-progress-bar rounded-full"
                                            :style="{ animationDuration: '3850ms' }"
                                            :class="
                                                ultimoResultado.status === 'success'
                                                    ? 'bg-[#34D399]'
                                                    : ultimoResultado.status === 'warning'
                                                      ? 'bg-[#FBBF24]'
                                                      : 'bg-[#FFB4AB]'
                                            "
                                        ></div>
                                    </div>
                                </div>
                            </Transition>
                        </div>

                        <!-- Pie de tarjeta del escáner -->
                        <footer class="pt-4 border-t border-[#3F4850] flex flex-wrap items-center justify-between gap-3 relative z-10">
                            <div class="flex items-center gap-2 text-xs font-medium text-[#BFC7D2]">
                                <AppIcon
                                    name="shield"
                                    size="w-4 h-4 shrink-0"
                                    :class="
                                        ultimoResultado?.status === 'success'
                                            ? 'text-[#34D399]'
                                            : ultimoResultado?.status === 'warning'
                                              ? 'text-[#FBBF24]'
                                              : ultimoResultado?.status === 'error'
                                                ? 'text-[#FFB4AB]'
                                                : 'text-[#93CCFF]'
                                    "
                                />
                                <span>
                                    {{
                                        ultimoResultado?.status === 'error'
                                            ? 'Verificación digital CAM #48 · Registro bloqueado'
                                            : 'Verificación digital CAM #48 · Enfriamiento 5 min'
                                    }}
                                </span>
                            </div>
                            <button
                                v-if="ultimoResultado"
                                type="button"
                                class="font-mono text-xs font-medium text-[#93CCFF] hover:text-white tabular-nums cursor-pointer transition-colors"
                                @click.stop="emit('limpiar-resultado')"
                            >
                                {{
                                    ultimoResultado.status === 'error'
                                        ? `Listo para reintentar en ${segundosResetVisor || 1} s`
                                        : `Listo para siguiente lectura en ${segundosResetVisor || 1} s`
                                }}
                            </button>
                            <span v-else class="font-mono text-xs text-[#BFC7D2]">
                                Puerto óptico activo
                            </span>
                        </footer>
                    </article>

                    <!-- Visor Cámara Web -->
                    <article
                        v-if="modoLectura === 'CAMARA'"
                        class="kiosk-terminal-card w-full rounded-3xl p-6 sm:p-8 flex flex-col justify-between gap-5 min-h-[460px]"
                        :class="claseEstadoVisor"
                    >
                        <header class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-[#3F4850]">
                            <div class="flex items-center gap-2.5">
                                <AppIcon name="camera" size="w-5 h-5 text-[#93CCFF]" />
                                <h2 class="font-display font-bold text-base text-[#DFE3E8]">
                                    Cámara Web integrada
                                </h2>
                            </div>
                            <span
                                v-if="iniciandoCamara"
                                class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#2D4C66] text-[#93CCFF] text-xs font-semibold"
                            >
                                Iniciando cámara...
                            </span>
                            <span
                                v-else-if="camaraActiva"
                                class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#0B3B2B] text-[#A7F3D0] border border-[#34D399]/30 text-xs font-semibold"
                            >
                                <span class="w-2 h-2 rounded-full bg-[#34D399]"></span>
                                Cámara activa
                            </span>
                        </header>

                        <div class="rounded-2xl overflow-hidden bg-[#101418] border border-[#3F4850] flex-1 min-h-[300px] relative flex items-center justify-center">
                            <div id="kiosco-lector-camara" class="w-full"></div>
                            <div v-if="camaraActiva" class="kiosk-scan-beam"></div>

                            <Transition name="kiosk-state">
                                <div
                                    v-if="ultimoResultado"
                                    :key="`op-cam-${resultadoKey}`"
                                    role="status"
                                    class="absolute inset-x-3 bottom-3 p-4 rounded-2xl bg-[#181C20]/95 backdrop-blur-md border text-xs sm:text-sm font-semibold"
                                    :class="
                                        ultimoResultado.status === 'success'
                                            ? 'border-[#34D399] text-[#A7F3D0]'
                                            : ultimoResultado.status === 'warning'
                                              ? 'border-[#FBBF24] text-[#FDE68A]'
                                              : 'border-[#FFB4AB] text-[#FFDAD6]'
                                    "
                                >
                                    <p class="font-display font-bold uppercase">{{ ultimoResultado.persona || tituloResultadoVisor }}</p>
                                    <p class="mt-0.5 font-normal opacity-95">{{ ultimoResultado.msg }}</p>
                                </div>
                            </Transition>
                        </div>

                        <footer class="pt-4 border-t border-[#3F4850] flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-2 text-xs font-medium text-[#BFC7D2]">
                                <AppIcon name="shield" size="w-4 h-4 text-[#93CCFF] shrink-0" />
                                <span>Enfoque el código QR al centro del encuadre</span>
                            </div>
                            <span class="font-mono text-xs text-[#BFC7D2]">Lectura óptica en vivo</span>
                        </footer>
                    </article>
                </section>
            </div>
        </main>

        <!-- Pie inferior institucional -->
        <footer class="w-full border-t border-[#3F4850] bg-[#181C20] relative z-10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs sm:text-[13px] text-[#BFC7D2]">
                    CAM #48 Tonalpouhqui · Terminal Exclusiva de Operador (Sin registro manual)
                </p>
                <span class="font-mono text-xs text-[#BFC7D2] tabular-nums">
                    Día escolar {{ fechaEscolar }}
                </span>
            </div>
        </footer>
    </div>
</template>
