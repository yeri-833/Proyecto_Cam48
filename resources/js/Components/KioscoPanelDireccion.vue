<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import { useCountUp } from '@/composables/useCountUp';
import AppShell from '@/Layouts/AppShell.vue';

const props = defineProps({
    puedeRegistrarManual: {
        type: Boolean,
        default: false,
    },
    modoLectura: {
        type: String,
        required: true,
    },
    eventoId: {
        type: [String, Number],
        default: '',
    },
    eventosHoy: {
        type: Array,
        default: () => [],
    },
    eventosDisponibles: {
        type: Array,
        default: () => [],
    },
    ultimosRegistros: {
        type: Array,
        default: () => [],
    },
    totalHoy: {
        type: Number,
        default: 0,
    },
    sujetosManual: {
        type: Array,
        default: () => [],
    },
    resumenHoy: {
        type: Object,
        default: null,
    },
    fechaEscolar: {
        type: String,
        default: '',
    },
    fechaLegible: {
        type: String,
        default: '',
    },
    horaActual: {
        type: String,
        default: '',
    },
    sonidoActivo: {
        type: Boolean,
        default: true,
    },
    avisoCamara: {
        type: String,
        default: '',
    },
    procesando: {
        type: Boolean,
        default: false,
    },
    registrandoClave: {
        type: String,
        default: '',
    },
    ultimoResultado: {
        type: Object,
        default: null,
    },
    resultadoKey: {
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
    'cerrar-aviso-camara',
    'procesar-usb',
    'registrar-manual',
    'limpiar-resultado',
    'usb-focus-change',
    'enfocar-usb',
    'update:eventoId',
]);

const inputUsbHid = ref(null);
const inputBusquedaManual = ref(null);
const usbBuffer = ref('');
const busquedaManual = ref('');
const filtroEstadoManual = ref('pendientes'); // 'pendientes' | 'presentes' | 'todos'
const filtroRolManual = ref('Todos');
const filtroGrupoManual = ref('');
const notaManual = ref('');
const mostrarOpcionesAvanzadas = ref(false);
const filtroFeed = ref('todos'); // 'todos' | 'QR' | 'MANUAL'

const totalHoyAnimado = useCountUp(() => props.totalHoy, 340);
const alumnosPresentesAnimado = useCountUp(() => props.resumenHoy?.alumnos_presentes ?? 0, 340);
const alumnosPendientesAnimado = useCountUp(() => props.resumenHoy?.alumnos_pendientes ?? 0, 340);

const eventoIdModel = computed({
    get: () => props.eventoId,
    set: (val) => emit('update:eventoId', val),
});

const gruposDisponibles = computed(() => {
    if (!props.puedeRegistrarManual) return [];
    const set = new Set();
    for (const s of props.sujetosManual) {
        if (s.tipo_sujeto === 'Alumno' && s.grupo) {
            set.add(s.grupo);
        }
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b, 'es'));
});

const conteosPorRol = computed(() => {
    const base = { Todos: 0, Alumno: 0, Tutor: 0, Personal: 0 };
    if (!props.puedeRegistrarManual) return base;
    for (const s of props.sujetosManual) {
        base.Todos += 1;
        if (Object.prototype.hasOwnProperty.call(base, s.tipo_sujeto)) {
            base[s.tipo_sujeto] += 1;
        }
    }
    return base;
});

const sujetosPorRolYGrupo = computed(() => {
    if (!props.puedeRegistrarManual) return [];
    const q = busquedaManual.value.trim().toLowerCase();
    return props.sujetosManual.filter((s) => {
        if (filtroRolManual.value !== 'Todos' && s.tipo_sujeto !== filtroRolManual.value) {
            return false;
        }
        if (filtroGrupoManual.value && s.grupo !== filtroGrupoManual.value) {
            return false;
        }
        if (!q) return true;
        return (
            String(s.nombre || '').toLowerCase().includes(q) ||
            String(s.identificador_qr || '').toLowerCase().includes(q) ||
            String(s.subtitulo || '').toLowerCase().includes(q) ||
            String(s.grupo || '').toLowerCase().includes(q)
        );
    });
});

const conteosEstado = computed(() => {
    let pendientes = 0;
    let presentes = 0;
    for (const s of sujetosPorRolYGrupo.value) {
        if (s.asistio_hoy) {
            presentes += 1;
        } else {
            pendientes += 1;
        }
    }
    return {
        pendientes,
        presentes,
        todos: sujetosPorRolYGrupo.value.length,
    };
});

const sujetosFiltrados = computed(() => {
    const filtrados = sujetosPorRolYGrupo.value.filter((s) => {
        if (filtroEstadoManual.value === 'pendientes') return !s.asistio_hoy;
        if (filtroEstadoManual.value === 'presentes') return Boolean(s.asistio_hoy);
        return true;
    });

    if (filtroEstadoManual.value === 'todos') {
        return [...filtrados]
            .sort((a, b) => Number(Boolean(a.asistio_hoy)) - Number(Boolean(b.asistio_hoy)))
            .slice(0, 60);
    }

    return filtrados.slice(0, 60);
});

const candidatoEnterRapido = computed(() => {
    if (!busquedaManual.value.trim()) return null;
    return sujetosFiltrados.value.find((s) => !s.en_enfriamiento) ?? null;
});

const registrosFeedFiltrados = computed(() => {
    if (filtroFeed.value === 'QR') {
        return props.ultimosRegistros.filter((r) => r.modo === 'QR' || r.modo === 'USB');
    }
    if (filtroFeed.value === 'MANUAL') {
        return props.ultimosRegistros.filter((r) => r.modo === 'MANUAL');
    }
    return props.ultimosRegistros;
});

const porcentajeAlumnosHoy = computed(() => {
    const total = props.resumenHoy?.alumnos_total ?? 0;
    if (total <= 0) return 0;
    return Math.min(100, Math.round(((props.resumenHoy?.alumnos_presentes ?? 0) / total) * 100));
});

const eventoForzadoNombre = computed(() => {
    if (!props.eventoId) return '';
    const encontrado = props.eventosDisponibles.find((e) => String(e.id) === String(props.eventoId));
    return encontrado?.nombre_evento ?? '';
});

const tieneOpcionesActivas = computed(() => Boolean(props.eventoId || notaManual.value.trim()));

watch(filtroRolManual, (nuevoRol) => {
    if (nuevoRol !== 'Todos' && nuevoRol !== 'Alumno') {
        filtroGrupoManual.value = '';
    }
});

const claseEstadoVisor = computed(() => {
    if (!props.ultimoResultado) return 'kiosk-visor-idle';
    if (props.ultimoResultado.status === 'success') return 'kiosk-visor-success';
    if (props.ultimoResultado.status === 'warning') return 'kiosk-visor-warning';
    return 'kiosk-visor-error';
});

const colorEsquinasVisor = computed(() => {
    if (!props.ultimoResultado) return 'border-sky-400';
    if (props.ultimoResultado.status === 'success') return 'border-emerald-400';
    if (props.ultimoResultado.status === 'warning') return 'border-amber-400';
    return 'border-rose-400';
});

const tituloResultadoVisor = computed(() => {
    if (!props.ultimoResultado) return '';
    if (props.ultimoResultado.status === 'success') return 'Acceso autorizado';
    if (props.ultimoResultado.status === 'warning') return 'Enfriamiento activo';
    return 'Acceso denegado';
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

const ringAvatarResultado = computed(() => {
    if (!props.ultimoResultado) return 'border-white/20';
    if (props.ultimoResultado.status === 'success') {
        return 'border-emerald-400/80 ring-4 ring-emerald-500/20';
    }
    if (props.ultimoResultado.status === 'warning') {
        return 'border-amber-400/80 ring-4 ring-amber-500/20';
    }
    return 'border-rose-400/80 ring-4 ring-rose-500/20';
});

const claveSujeto = (sujeto) => `${sujeto.tipo_sujeto}-${sujeto.identificador_qr}`;

const enviarBufferUsb = () => {
    const captura = usbBuffer.value.trim();
    usbBuffer.value = '';
    if (captura) {
        emit('procesar-usb', captura);
    }
};

const solicitarRegistroManual = (sujeto, limpiarBusquedaAlExito = false) => {
    emit('registrar-manual', {
        sujeto,
        nota: notaManual.value.trim() || null,
        limpiarBusquedaAlExito,
    });
};

const confirmarEnterRapido = () => {
    if (candidatoEnterRapido.value) {
        solicitarRegistroManual(candidatoEnterRapido.value, true);
    }
};

const aplicarAtajoResumen = (rol, estado) => {
    if (!props.puedeRegistrarManual) return;
    if (props.modoLectura !== 'MANUAL') {
        emit('cambiar-modo', 'MANUAL');
    }
    filtroRolManual.value = rol;
    filtroEstadoManual.value = estado;
    if (rol !== 'Todos' && rol !== 'Alumno') {
        filtroGrupoManual.value = '';
    }
};

const enfocarUsb = () => {
    inputUsbHid.value?.focus({ preventScroll: true });
};

const limpiarBufferUsb = () => {
    usbBuffer.value = '';
};

const alExitoManual = (limpiarBusqueda) => {
    notaManual.value = '';
    if (limpiarBusqueda) {
        busquedaManual.value = '';
        nextTick(() => {
            inputBusquedaManual.value?.focus({ preventScroll: true });
        });
    }
};

defineExpose({
    enfocarUsb,
    limpiarBufferUsb,
    alExitoManual,
});
</script>

<template>
    <AppShell>
        <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6" data-kiosco-layout="admin-panel">
            <!-- Cabecera operativa con selector claro de modo -->
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                <div>
                    <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                        Pase de Lista
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span>Dirección · {{ fechaLegible || fechaEscolar }}</span>
                        <span v-if="horaActual" class="font-mono font-bold text-sky-700 dark:text-sky-400 tabular-nums">
                            {{ horaActual }}
                        </span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <div
                        class="inline-flex flex-wrap p-1 rounded-2xl bg-slate-200/80 dark:bg-slate-800/90 border border-slate-300/60 dark:border-white/10 text-xs font-bold"
                        role="tablist"
                        aria-label="Modo de pase de lista"
                    >
                        <button
                            v-if="puedeRegistrarManual"
                            type="button"
                            role="tab"
                            :aria-selected="modoLectura === 'MANUAL'"
                            class="min-h-[40px] px-3.5 py-2 rounded-xl inline-flex items-center gap-1.5 transition-[background-color,color,transform] active:scale-[0.98] cursor-pointer"
                            :class="
                                modoLectura === 'MANUAL'
                                    ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                            "
                            @click="emit('cambiar-modo', 'MANUAL')"
                        >
                            <AppIcon name="list-checks" size="w-4 h-4" />
                            <span>Lista rápida</span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="modoLectura === 'USB'"
                            class="min-h-[40px] px-3.5 py-2 rounded-xl inline-flex items-center gap-1.5 transition-[background-color,color,transform] active:scale-[0.98] cursor-pointer"
                            :class="
                                modoLectura === 'USB'
                                    ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                            "
                            @click="emit('cambiar-modo', 'USB')"
                        >
                            <AppIcon name="barcode" size="w-4 h-4" />
                            <span>Visor QR (USB)</span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="modoLectura === 'CAMARA'"
                            class="min-h-[40px] px-3.5 py-2 rounded-xl inline-flex items-center gap-1.5 transition-[background-color,color,transform] active:scale-[0.98] cursor-pointer"
                            :class="
                                modoLectura === 'CAMARA'
                                    ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                            "
                            @click="emit('cambiar-modo', 'CAMARA')"
                        >
                            <AppIcon name="camera" size="w-4 h-4" />
                            <span>Cámara Web</span>
                        </button>
                    </div>

                    <button
                        type="button"
                        class="btn-icon"
                        :title="sonidoActivo ? 'Silenciar tonos de confirmación' : 'Activar tonos de confirmación'"
                        :aria-label="sonidoActivo ? 'Silenciar tonos de confirmación' : 'Activar tonos de confirmación'"
                        @click="emit('toggle-sonido')"
                    >
                        <AppIcon :name="sonidoActivo ? 'volume-2' : 'volume-x'" size="w-4 h-4" />
                    </button>

                    <button
                        type="button"
                        class="btn-icon"
                        title="Alternar pantalla completa"
                        aria-label="Alternar pantalla completa"
                        @click="emit('toggle-fullscreen')"
                    >
                        <AppIcon name="expand" size="w-4 h-4" />
                    </button>

                    <button
                        type="button"
                        class="btn-secondary text-xs"
                        @click="emit('activar-bloqueo')"
                    >
                        <AppIcon name="lock" size="w-4 h-4" />
                        <span>Modo kiosco</span>
                    </button>
                </div>
            </div>

            <!-- Franja de resumen interactiva del día escolar -->
            <div v-if="resumenHoy" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <button
                    type="button"
                    class="premium-card-static p-4 sm:p-5 text-left transition-[border-color,transform] hover:border-sky-300 dark:hover:border-sky-500/40 active:scale-[0.99] cursor-pointer group"
                    @click="aplicarAtajoResumen('Alumno', 'pendientes')"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Alumnos hoy
                            </p>
                            <div class="mt-1 flex items-baseline gap-2">
                                <span class="font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tabular-nums">
                                    {{ alumnosPresentesAnimado }}
                                    <span class="text-base font-bold text-slate-400 dark:text-slate-500">/ {{ resumenHoy.alumnos_total }}</span>
                                </span>
                                <span class="text-xs font-extrabold text-emerald-600 dark:text-emerald-400 tabular-nums">
                                    {{ porcentajeAlumnosHoy }}%
                                </span>
                            </div>
                        </div>
                        <div class="w-10 h-10 rounded-xl bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                            <AppIcon name="graduation" size="w-5 h-5" />
                        </div>
                    </div>
                    <div class="mt-3 h-1.5 w-full rounded-full bg-slate-200/80 dark:bg-slate-800 overflow-hidden">
                        <div
                            class="h-full rounded-full bg-emerald-500 transition-[width] duration-300"
                            :style="{ width: `${porcentajeAlumnosHoy}%` }"
                        ></div>
                    </div>
                    <p class="mt-2 text-xs font-semibold text-slate-500 dark:text-slate-400 group-hover:text-sky-700 dark:group-hover:text-sky-300 transition-colors">
                        <template v-if="resumenHoy.alumnos_pendientes > 0">
                            {{ alumnosPendientesAnimado }} pendientes por pasar lista
                        </template>
                        <template v-else>
                            Todos los alumnos activos ya pasaron lista
                        </template>
                    </p>
                </button>

                <button
                    type="button"
                    class="premium-card-static p-4 sm:p-5 text-left transition-[border-color,transform] hover:border-emerald-300 dark:hover:border-emerald-500/40 active:scale-[0.99] cursor-pointer group"
                    @click="aplicarAtajoResumen('Todos', 'presentes')"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Registros del día
                            </p>
                            <p class="mt-1 font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tabular-nums">
                                {{ totalHoyAnimado }}
                            </p>
                        </div>
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                            <AppIcon name="check-circle" size="w-5 h-5" />
                        </div>
                    </div>
                    <p class="mt-4 text-xs font-medium text-slate-500 dark:text-slate-400 tabular-nums">
                        {{ resumenHoy.alumnos_presentes }} alumnos · {{ resumenHoy.tutores_presentes }} tutores · {{ resumenHoy.personal_presente }} personal
                    </p>
                </button>

                <button
                    type="button"
                    class="premium-card-static p-4 sm:p-5 text-left transition-[border-color,transform] active:scale-[0.99]"
                    :class="
                        eventosHoy.length > 0
                            ? 'hover:border-sky-300 dark:hover:border-sky-500/40 cursor-pointer group'
                            : 'cursor-default'
                    "
                    :disabled="eventosHoy.length === 0"
                    @click="eventosHoy.length > 0 && aplicarAtajoResumen('Tutor', 'pendientes')"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                {{ eventosHoy.length > 0 ? 'Junta activa hoy (QR automático)' : 'Agenda escolar hoy' }}
                            </p>
                            <p
                                v-if="eventosHoy.length > 0"
                                class="mt-1 font-display font-black text-base sm:text-lg text-slate-900 dark:text-white leading-snug truncate"
                            >
                                {{ eventosHoy[0].nombre_evento }}
                            </p>
                            <p v-else class="mt-1 font-display font-bold text-base text-slate-700 dark:text-slate-300">
                                Jornada regular
                            </p>
                        </div>
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                            :class="
                                eventosHoy.length > 0
                                    ? 'bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-400'
                                    : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
                            "
                        >
                            <AppIcon name="calendar" size="w-5 h-5" />
                        </div>
                    </div>
                    <p v-if="eventosHoy.length > 0" class="mt-3 text-xs font-semibold text-sky-700 dark:text-sky-300 tabular-nums">
                        {{ eventosHoy[0].asistentes_count }} / {{ eventosHoy[0].convocados_count }} convocados · {{ eventosHoy[0].fecha_legible }}
                        <span v-if="eventosHoy.length > 1" class="text-slate-500 dark:text-slate-400 font-normal">
                            (+{{ eventosHoy.length - 1 }} más)
                        </span>
                    </p>
                    <p v-else class="mt-3 text-xs text-slate-500 dark:text-slate-400">
                        Sin juntas de padres programadas para hoy
                    </p>
                </button>
            </div>

            <Transition name="toast-slide">
                <div
                    v-if="avisoCamara"
                    role="alert"
                    class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 text-amber-800 dark:text-amber-300 text-xs font-semibold flex items-center justify-between gap-3"
                >
                    <span>{{ avisoCamara }}</span>
                    <button type="button" class="btn-icon shrink-0" aria-label="Ocultar aviso" @click="emit('cerrar-aviso-camara')">
                        <AppIcon name="x" size="w-4 h-4" />
                    </button>
                </div>
            </Transition>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- Columna principal: Lista rápida o Visor QR / Cámara -->
                <section class="lg:col-span-7 space-y-5">
                    <!-- MODO 1: LISTA RÁPIDA EN 1 CLIC -->
                    <div
                        v-if="modoLectura === 'MANUAL' && puedeRegistrarManual"
                        class="premium-card-static overflow-hidden"
                        data-admin-mode="lista-rapida"
                    >
                        <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] bg-slate-50/70 dark:bg-slate-900/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="inline-flex p-1 rounded-xl bg-slate-200/75 dark:bg-slate-800/90 text-xs font-bold self-start">
                                <button
                                    type="button"
                                    class="min-h-[38px] px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                                    :class="
                                        filtroEstadoManual === 'pendientes'
                                            ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                            : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                    "
                                    @click="filtroEstadoManual = 'pendientes'"
                                >
                                    <span>Pendientes</span>
                                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono tabular-nums bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300">
                                        {{ conteosEstado.pendientes }}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    class="min-h-[38px] px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                                    :class="
                                        filtroEstadoManual === 'presentes'
                                            ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                            : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                    "
                                    @click="filtroEstadoManual = 'presentes'"
                                >
                                    <span>Presentes</span>
                                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono tabular-nums bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300">
                                        {{ conteosEstado.presentes }}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    class="min-h-[38px] px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                                    :class="
                                        filtroEstadoManual === 'todos'
                                            ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                            : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                    "
                                    @click="filtroEstadoManual = 'todos'"
                                >
                                    <span>Todos</span>
                                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono tabular-nums bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                                        {{ conteosEstado.todos }}
                                    </span>
                                </button>
                            </div>

                            <span
                                class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-500 dark:text-slate-400"
                                title="Puedes escanear una credencial QR con lector USB en cualquier momento sin cambiar de pestaña"
                            >
                                <AppIcon name="barcode" size="w-3.5 h-3.5 text-sky-600 dark:text-sky-400" />
                                <span>Lector USB activo en segundo plano</span>
                            </span>
                        </div>

                        <div class="p-4 sm:p-5 space-y-3.5 border-b border-slate-200/70 dark:border-white/[0.08]">
                            <div class="flex flex-col sm:flex-row gap-2.5">
                                <div class="relative flex-1">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                        <AppIcon name="search" size="w-4 h-4" />
                                    </span>
                                    <input
                                        ref="inputBusquedaManual"
                                        v-model="busquedaManual"
                                        type="search"
                                        aria-label="Buscar persona para pase de lista"
                                        :aria-describedby="candidatoEnterRapido ? 'kiosco-enter-hint' : undefined"
                                        placeholder="Buscar por nombre, matrícula, ID o grupo..."
                                        class="input-premium w-full pl-10 pr-9 text-sm"
                                        @keydown.enter.prevent="confirmarEnterRapido"
                                    />
                                    <button
                                        v-if="busquedaManual"
                                        type="button"
                                        class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                        aria-label="Limpiar búsqueda"
                                        @click="busquedaManual = ''"
                                    >
                                        <AppIcon name="x" size="w-4 h-4" />
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    class="min-h-[44px] px-3.5 rounded-xl border text-xs font-bold inline-flex items-center justify-center gap-1.5 shrink-0 transition-colors cursor-pointer"
                                    :class="
                                        mostrarOpcionesAvanzadas || tieneOpcionesActivas
                                            ? 'bg-sky-50 dark:bg-sky-500/15 border-sky-300 dark:border-sky-500/40 text-sky-800 dark:text-sky-200'
                                            : 'bg-white dark:bg-slate-800/80 border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:border-slate-300 dark:hover:border-white/20'
                                    "
                                    :aria-expanded="mostrarOpcionesAvanzadas"
                                    @click="mostrarOpcionesAvanzadas = !mostrarOpcionesAvanzadas"
                                >
                                    <AppIcon name="sliders" size="w-4 h-4" />
                                    <span>Opciones</span>
                                </button>
                            </div>

                            <p
                                v-if="candidatoEnterRapido"
                                id="kiosco-enter-hint"
                                class="text-[11px] font-medium text-sky-700 dark:text-sky-300 flex items-center gap-1.5"
                            >
                                <kbd class="px-1.5 py-0.5 rounded bg-sky-100 dark:bg-sky-500/20 font-mono text-[10px] font-bold">Enter</kbd>
                                <span class="truncate">Marcar presente a {{ candidatoEnterRapido.nombre }}</span>
                            </p>

                            <div class="flex flex-wrap items-center justify-between gap-2.5">
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="rol in ['Todos', 'Alumno', 'Tutor', 'Personal']"
                                        :key="rol"
                                        type="button"
                                        :aria-pressed="filtroRolManual === rol"
                                        :class="filtroRolManual === rol ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                        @click="filtroRolManual = rol"
                                    >
                                        <span>{{ rol === 'Todos' ? 'Todos' : rol === 'Alumno' ? 'Alumnos' : rol === 'Tutor' ? 'Tutores' : 'Personal' }}</span>
                                        <span class="font-mono text-[11px] tabular-nums ml-1">({{ conteosPorRol[rol] }})</span>
                                    </button>
                                </div>

                                <select
                                    v-if="gruposDisponibles.length > 1 && (filtroRolManual === 'Todos' || filtroRolManual === 'Alumno')"
                                    v-model="filtroGrupoManual"
                                    aria-label="Filtrar por nivel y grupo"
                                    class="input-premium py-2 text-xs min-h-[38px] max-w-full sm:max-w-[200px]"
                                >
                                    <option value="">Todos los grupos</option>
                                    <option v-for="grupo in gruposDisponibles" :key="grupo" :value="grupo">
                                        {{ grupo }}
                                    </option>
                                </select>
                            </div>

                            <div
                                v-if="!mostrarOpcionesAvanzadas && tieneOpcionesActivas"
                                class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl bg-sky-50/80 dark:bg-sky-500/10 border border-sky-200/80 dark:border-sky-500/25 text-xs text-sky-900 dark:text-sky-200"
                            >
                                <div class="flex flex-wrap items-center gap-2 min-w-0">
                                    <span v-if="eventoForzadoNombre" class="font-bold truncate">
                                        Junta forzada: {{ eventoForzadoNombre }}
                                    </span>
                                    <span v-if="notaManual.trim()" class="truncate opacity-85">
                                        Nota: "{{ notaManual.trim() }}"
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    class="text-sky-700 dark:text-sky-300 font-bold underline text-[11px] cursor-pointer shrink-0"
                                    @click="eventoIdModel = ''; notaManual = ''"
                                >
                                    Restablecer
                                </button>
                            </div>

                            <Transition name="toast-slide">
                                <div
                                    v-if="mostrarOpcionesAvanzadas"
                                    class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200/80 dark:border-white/[0.08]"
                                >
                                    <div>
                                        <label for="kiosco-evento" class="field-label mb-1">Vinculación con junta</label>
                                        <select id="kiosco-evento" v-model="eventoIdModel" class="input-premium w-full text-xs">
                                            <option value="">Detección automática según convocatoria del tutor (recomendado)</option>
                                            <option v-for="ev in eventosDisponibles" :key="ev.id" :value="ev.id">
                                                Forzar evento: {{ ev.nombre_evento }} ({{ ev.fecha_legible }})
                                            </option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="kiosco-nota-manual" class="field-label mb-1">Observación (opcional)</label>
                                        <input
                                            id="kiosco-nota-manual"
                                            v-model="notaManual"
                                            type="text"
                                            maxlength="255"
                                            placeholder="Ej. Llegada con justificante..."
                                            class="input-premium w-full text-xs"
                                        />
                                    </div>
                                </div>
                            </Transition>

                            <Transition name="toast-slide">
                                <div
                                    v-if="ultimoResultado"
                                    :key="`man-${resultadoKey}`"
                                    role="status"
                                    class="p-3.5 rounded-2xl border flex items-start justify-between gap-3"
                                    :class="
                                        ultimoResultado.status === 'success'
                                            ? 'bg-emerald-50 dark:bg-emerald-500/15 border-emerald-200 dark:border-emerald-500/35 text-emerald-900 dark:text-emerald-200'
                                            : ultimoResultado.status === 'warning'
                                              ? 'bg-amber-50 dark:bg-amber-500/15 border-amber-200 dark:border-amber-500/35 text-amber-900 dark:text-amber-200'
                                              : 'bg-rose-50 dark:bg-rose-500/15 border-rose-200 dark:border-rose-500/35 text-rose-900 dark:text-rose-200'
                                    "
                                >
                                    <div class="flex items-start gap-3 min-w-0">
                                        <div
                                            class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 mt-0.5"
                                            :class="
                                                ultimoResultado.status === 'success'
                                                    ? 'bg-emerald-500 text-white'
                                                    : ultimoResultado.status === 'warning'
                                                      ? 'bg-amber-500 text-slate-950'
                                                      : 'bg-rose-500 text-white'
                                            "
                                        >
                                            <AppIcon
                                                :name="ultimoResultado.status === 'success' ? 'check-circle' : ultimoResultado.status === 'warning' ? 'alert-triangle' : 'x'"
                                                size="w-5 h-5"
                                            />
                                        </div>
                                        <div class="min-w-0 text-xs">
                                            <p class="font-extrabold uppercase tracking-wide">
                                                {{ ultimoResultado.persona || tituloResultadoVisor }}
                                                <span v-if="ultimoResultado.hora" class="font-mono font-bold opacity-80 ml-1 tabular-nums">
                                                    · {{ ultimoResultado.hora }}
                                                </span>
                                            </p>
                                            <p class="font-medium mt-0.5 opacity-95">{{ ultimoResultado.msg }}</p>
                                            <span
                                                v-if="ultimoResultado.evento_nombre"
                                                class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-600/15 dark:bg-emerald-400/20 text-[11px] font-bold"
                                            >
                                                Junta: {{ ultimoResultado.evento_nombre }}
                                            </span>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="p-1.5 rounded-lg opacity-70 hover:opacity-100 cursor-pointer shrink-0"
                                        aria-label="Cerrar aviso de asistencia"
                                        @click="emit('limpiar-resultado')"
                                    >
                                        <AppIcon name="x" size="w-4 h-4" />
                                    </button>
                                </div>
                            </Transition>
                        </div>

                        <!-- Lista de personas con estado visual real hoy -->
                        <div
                            v-auto-animate
                            class="divide-y divide-slate-200/70 dark:divide-white/[0.06] max-h-[470px] overflow-y-auto custom-scroll"
                        >
                            <div
                                v-for="sujeto in sujetosFiltrados"
                                :key="claveSujeto(sujeto)"
                                class="p-3.5 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-colors hover:bg-slate-50/90 dark:hover:bg-slate-800/40"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <div
                                        class="w-11 h-11 rounded-xl overflow-hidden shrink-0 flex items-center justify-center ring-1 ring-black/10 dark:ring-white/10"
                                        :class="
                                            sujeto.foto_url
                                                ? 'bg-slate-100 dark:bg-slate-800'
                                                : sujeto.tipo_sujeto === 'Alumno'
                                                  ? 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                                  : sujeto.tipo_sujeto === 'Tutor'
                                                    ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                                    : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'
                                        "
                                    >
                                        <img
                                            v-if="sujeto.foto_url"
                                            :src="sujeto.foto_url"
                                            :alt="sujeto.nombre"
                                            class="w-full h-full object-cover"
                                        />
                                        <span v-else class="font-display font-black text-sm">
                                            {{ sujeto.nombre?.charAt(0)?.toUpperCase() || 'P' }}
                                        </span>
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <p class="font-bold text-sm text-slate-900 dark:text-white uppercase truncate">
                                                {{ sujeto.nombre }}
                                            </p>
                                        </div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400">
                                            <span class="font-mono font-bold text-sky-700 dark:text-sky-400">
                                                {{ sujeto.identificador_qr }}
                                            </span>
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold text-[10px]">
                                                {{ sujeto.tipo_sujeto }}
                                            </span>
                                            <span class="truncate">{{ sujeto.grupo || sujeto.subtitulo }}</span>
                                        </div>
                                        <p
                                            v-if="sujeto.convocado_hoy_evento && !sujeto.asistio_hoy"
                                            class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 text-[10px] font-bold"
                                        >
                                            <AppIcon name="calendar" size="w-3 h-3" />
                                            <span class="truncate">Convocado: {{ sujeto.convocado_hoy_evento }}</span>
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center justify-end gap-2 shrink-0 sm:pl-2">
                                    <template v-if="!sujeto.asistio_hoy">
                                        <button
                                            type="button"
                                            class="btn-premium text-xs min-h-[40px] py-2 px-4 active:scale-[0.97]"
                                            :disabled="procesando"
                                            @click="solicitarRegistroManual(sujeto)"
                                        >
                                            <AppIcon name="check-circle" size="w-4 h-4" />
                                            <span>{{ registrandoClave === claveSujeto(sujeto) ? 'Guardando...' : 'Presente' }}</span>
                                        </button>
                                    </template>

                                    <template v-else>
                                        <div class="text-right">
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-bold tabular-nums">
                                                <AppIcon name="check-circle" size="w-3.5 h-3.5" />
                                                <span>Presente · {{ sujeto.ultima_hora_hoy }}</span>
                                            </span>
                                            <p class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400">
                                                {{ sujeto.ultimo_modo_hoy }}
                                                <template v-if="sujeto.ultimo_evento_hoy"> · {{ sujeto.ultimo_evento_hoy }}</template>
                                                <template v-else-if="sujeto.en_enfriamiento"> · Enfriamiento 5 min</template>
                                            </p>
                                        </div>
                                        <button
                                            v-if="!sujeto.en_enfriamiento"
                                            type="button"
                                            class="btn-ghost text-[11px] min-h-[38px] px-2.5 py-1.5 active:scale-[0.97]"
                                            :disabled="procesando"
                                            title="Registrar un nuevo pase para esta persona"
                                            @click="solicitarRegistroManual(sujeto)"
                                        >
                                            <AppIcon name="plus" size="w-3.5 h-3.5" />
                                            <span>Otro pase</span>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <div v-if="sujetosFiltrados.length === 0" class="p-8 text-center space-y-3">
                                <template v-if="filtroEstadoManual === 'pendientes' && conteosEstado.presentes > 0 && !busquedaManual.trim()">
                                    <div class="w-12 h-12 rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mx-auto">
                                        <AppIcon name="check-circle" size="w-6 h-6" />
                                    </div>
                                    <div>
                                        <p class="font-display font-bold text-sm text-slate-900 dark:text-white">
                                            Pase de lista completado
                                        </p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                            Todas las personas de este filtro ya tienen asistencia registrada hoy.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn-ghost text-xs min-h-[40px]"
                                        @click="filtroEstadoManual = 'presentes'"
                                    >
                                        Ver presentes ({{ conteosEstado.presentes }})
                                    </button>
                                </template>

                                <template v-else>
                                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                        No se encontraron personas activas con ese criterio.
                                    </p>
                                    <button
                                        v-if="busquedaManual || filtroGrupoManual || filtroRolManual !== 'Todos'"
                                        type="button"
                                        class="btn-ghost text-xs min-h-[40px]"
                                        @click="busquedaManual = ''; filtroGrupoManual = ''; filtroRolManual = 'Todos'; filtroEstadoManual = 'todos'"
                                    >
                                        Limpiar filtros
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- MODO 2 & 3: VISOR QR (USB) Y CÁMARA WEB -->
                    <template v-else>
                        <div class="premium-card-static p-4 sm:p-5">
                            <label for="kiosco-evento" class="field-label">Vinculación con juntas y eventos</label>
                            <select id="kiosco-evento" v-model="eventoIdModel" class="input-premium w-full">
                                <option value="">Detección automática según convocatoria del tutor (recomendado)</option>
                                <option v-for="ev in eventosDisponibles" :key="ev.id" :value="ev.id">
                                    Forzar evento: {{ ev.nombre_evento }} ({{ ev.fecha_legible }})
                                </option>
                            </select>
                        </div>

                        <!-- Visor USB HID para Dirección -->
                        <div
                            v-show="modoLectura === 'USB'"
                            class="kiosk-visor p-6 sm:p-8 min-h-[360px] flex flex-col justify-between cursor-pointer"
                            :class="claseEstadoVisor"
                            @click="emit('enfocar-usb')"
                        >
                            <div class="kiosk-reticle-corner top-3 left-3 border-t-2 border-l-2" :class="colorEsquinasVisor"></div>
                            <div class="kiosk-reticle-corner top-3 right-3 border-t-2 border-r-2" :class="colorEsquinasVisor"></div>
                            <div class="kiosk-reticle-corner bottom-3 left-3 border-b-2 border-l-2" :class="colorEsquinasVisor"></div>
                            <div class="kiosk-reticle-corner bottom-3 right-3 border-b-2 border-r-2" :class="colorEsquinasVisor"></div>
                            <div
                                v-if="ultimoResultado"
                                :key="`adm-flash-${resultadoKey}`"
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

                            <div class="flex items-center justify-between gap-2 text-xs text-slate-300 relative z-10">
                                <span class="inline-flex items-center gap-2 font-bold uppercase tracking-wider text-[11px]">
                                    <AppIcon name="barcode" size="w-4 h-4 text-sky-400" />
                                    <span>Captura USB automática</span>
                                </span>
                                <span
                                    class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border"
                                    :class="
                                        procesando
                                            ? 'bg-sky-500/20 text-sky-200 border-sky-400/40'
                                            : usbEnfocado
                                              ? 'bg-emerald-500/15 text-emerald-300 border-emerald-400/35'
                                              : 'bg-white/10 text-slate-300 border-white/15'
                                    "
                                >
                                    {{ procesando ? 'Validando firma...' : usbEnfocado ? 'Lector listo' : 'Clic para activar lector' }}
                                </span>
                            </div>

                            <div class="my-6 flex-1 flex items-center justify-center relative z-10">
                                <Transition name="kiosk-state" mode="out-in">
                                    <div v-if="!ultimoResultado" key="adm-idle" class="text-center space-y-4 max-w-md mx-auto">
                                        <div class="relative w-20 h-20 mx-auto flex items-center justify-center">
                                            <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring" aria-hidden="true"></span>
                                            <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring kiosk-sonar-ring-delayed" aria-hidden="true"></span>
                                            <div class="kiosk-qr-orb w-20 h-20 rounded-3xl bg-sky-500/15 border border-sky-400/35 text-sky-300 flex items-center justify-center">
                                                <svg
                                                    v-if="procesando"
                                                    class="w-9 h-9 animate-spin text-sky-300"
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    aria-hidden="true"
                                                >
                                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="2.5" />
                                                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                                                </svg>
                                                <AppIcon v-else name="qr" size="w-10 h-10" />
                                                <div v-if="usbEnfocado && !procesando" class="kiosk-qr-laser" aria-hidden="true"></div>
                                            </div>
                                        </div>
                                        <div>
                                            <h2 class="font-display font-black text-2xl sm:text-3xl text-white tracking-tight">
                                                {{ procesando ? 'Validando firma...' : 'Acerque su credencial QR' }}
                                            </h2>
                                            <p class="text-xs sm:text-sm text-slate-300 mt-2 leading-relaxed">
                                                El lector óptico USB registra automáticamente la entrada y detecta las juntas convocadas a padres.
                                            </p>
                                        </div>
                                    </div>

                                    <div
                                        v-else
                                        :key="`adm-res-${resultadoKey}`"
                                        role="status"
                                        class="w-full max-w-lg mx-auto kiosk-pop-in space-y-4"
                                    >
                                        <div class="flex flex-col sm:flex-row items-center gap-4 text-center sm:text-left">
                                            <div class="relative shrink-0">
                                                <div
                                                    class="w-20 h-20 rounded-2xl overflow-hidden bg-slate-800 border-2 flex items-center justify-center transition-all"
                                                    :class="ringAvatarResultado"
                                                >
                                                    <img
                                                        v-if="ultimoResultado.foto_url"
                                                        :src="ultimoResultado.foto_url"
                                                        :alt="ultimoResultado.persona || 'Titular'"
                                                        class="w-full h-full object-cover"
                                                    />
                                                    <span v-else class="font-display font-black text-2xl text-sky-300">
                                                        {{ ultimoResultado.persona?.charAt(0)?.toUpperCase() || '!' }}
                                                    </span>
                                                </div>

                                                <span
                                                    class="kiosk-badge-pop absolute -bottom-2 -right-2 w-8 h-8 rounded-full flex items-center justify-center border-2 border-[#0b1628] shadow-md"
                                                    :class="
                                                        ultimoResultado.status === 'success'
                                                            ? 'bg-emerald-500 text-white'
                                                            : ultimoResultado.status === 'warning'
                                                              ? 'bg-amber-500 text-slate-950'
                                                              : 'bg-rose-500 text-white'
                                                    "
                                                >
                                                    <svg
                                                        v-if="ultimoResultado.status === 'success'"
                                                        class="w-4 h-4"
                                                        viewBox="0 0 24 24"
                                                        fill="none"
                                                        stroke="currentColor"
                                                        stroke-width="3"
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        aria-hidden="true"
                                                    >
                                                        <path class="kiosk-check-path" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    <AppIcon v-else-if="ultimoResultado.status === 'warning'" name="alert-triangle" size="w-4 h-4" />
                                                    <AppIcon v-else name="x" size="w-4 h-4" />
                                                </span>
                                            </div>

                                            <div class="min-w-0 flex-1 space-y-1">
                                                <p
                                                    class="kiosk-stagger-1 text-[11px] font-black uppercase tracking-widest"
                                                    :class="
                                                        ultimoResultado.status === 'success'
                                                            ? 'text-emerald-300'
                                                            : ultimoResultado.status === 'warning'
                                                              ? 'text-amber-300'
                                                              : 'text-rose-300'
                                                    "
                                                >
                                                    {{ tituloResultadoVisor }}
                                                </p>
                                                <h2
                                                    v-if="ultimoResultado.persona"
                                                    class="kiosk-stagger-2 font-display font-black text-xl sm:text-2xl text-white uppercase leading-tight break-words"
                                                >
                                                    {{ ultimoResultado.persona }}
                                                </h2>
                                                <p class="kiosk-stagger-3 text-xs sm:text-sm text-slate-200 font-medium">
                                                    {{ ultimoResultado.msg }}
                                                </p>
                                                <div
                                                    v-if="ultimoResultado.rol || ultimoResultado.identificador || ultimoResultado.hora || ultimoResultado.evento_nombre"
                                                    class="kiosk-stagger-4 pt-1 flex flex-wrap items-center justify-center sm:justify-start gap-2 text-[11px] font-mono text-slate-300"
                                                >
                                                    <span v-if="ultimoResultado.rol" class="px-2 py-0.5 rounded bg-white/10">
                                                        {{ ultimoResultado.rol }}
                                                    </span>
                                                    <span v-if="ultimoResultado.identificador" class="px-2 py-0.5 rounded bg-sky-500/20 text-sky-200">
                                                        ID: {{ ultimoResultado.identificador }}
                                                    </span>
                                                    <span v-if="ultimoResultado.hora" class="tabular-nums text-emerald-300 font-bold">
                                                        {{ ultimoResultado.hora }}
                                                    </span>
                                                    <span
                                                        v-if="ultimoResultado.evento_nombre"
                                                        class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-200 border border-emerald-400/30 font-sans font-bold"
                                                    >
                                                        Junta: {{ ultimoResultado.evento_nombre }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="w-full h-1 rounded-full bg-white/10 overflow-hidden">
                                            <div
                                                class="h-full kiosk-progress-bar"
                                                :class="
                                                    ultimoResultado.status === 'success'
                                                        ? 'bg-emerald-400'
                                                        : ultimoResultado.status === 'warning'
                                                          ? 'bg-amber-400'
                                                          : 'bg-rose-400'
                                                "
                                            ></div>
                                        </div>
                                    </div>
                                </Transition>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-white/10 text-[11px] text-slate-400 relative z-10">
                                <span>Enfriamiento activo de 5 min por persona · Ceros iniciales preservados</span>
                                <button
                                    v-if="ultimoResultado"
                                    type="button"
                                    class="text-sky-300 hover:text-white font-bold underline cursor-pointer"
                                    @click.stop="emit('limpiar-resultado')"
                                >
                                    Listo para siguiente
                                </button>
                            </div>
                        </div>

                        <!-- Cámara Web para Dirección -->
                        <div v-if="modoLectura === 'CAMARA'" class="kiosk-visor p-5 space-y-3" :class="claseEstadoVisor">
                            <div class="flex items-center justify-between text-xs font-bold text-slate-200">
                                <span class="inline-flex items-center gap-2">
                                    <AppIcon name="camera" size="w-4 h-4 text-sky-400" />
                                    <span>Escáner por cámara web (enfoque el QR al centro)</span>
                                </span>
                                <span v-if="iniciandoCamara" class="text-sky-300">Iniciando cámara...</span>
                                <span v-else-if="camaraActiva" class="text-emerald-300">Cámara activa</span>
                            </div>

                            <div class="rounded-2xl overflow-hidden bg-slate-950 border border-white/15 min-h-[300px] relative flex items-center justify-center">
                                <div id="kiosco-lector-camara" class="w-full"></div>
                                <div v-if="camaraActiva" class="kiosk-scan-beam"></div>

                                <Transition name="kiosk-state">
                                    <div
                                        v-if="ultimoResultado"
                                        :key="`adm-cam-${resultadoKey}`"
                                        role="status"
                                        class="absolute inset-x-3 bottom-3 p-3.5 rounded-2xl bg-slate-950/92 border text-xs font-semibold"
                                        :class="
                                            ultimoResultado.status === 'success'
                                                ? 'border-emerald-400 text-emerald-200'
                                                : ultimoResultado.status === 'warning'
                                                  ? 'border-amber-400 text-amber-200'
                                                  : 'border-rose-400 text-rose-200'
                                        "
                                    >
                                        <p class="font-black uppercase">{{ ultimoResultado.persona || tituloResultadoVisor }}</p>
                                        <p class="mt-0.5 opacity-95">{{ ultimoResultado.msg }}</p>
                                        <p v-if="ultimoResultado.evento_nombre" class="mt-1 text-emerald-300 font-bold">
                                            Junta: {{ ultimoResultado.evento_nombre }}
                                        </p>
                                    </div>
                                </Transition>
                            </div>
                        </div>
                    </template>
                </section>

                <!-- Feed en vivo exclusivo para Dirección -->
                <section class="lg:col-span-5 premium-card-static overflow-hidden flex flex-col">
                    <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] bg-slate-50/70 dark:bg-slate-900/40 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="font-display font-black text-base text-slate-900 dark:text-white">
                                    Actividad de hoy
                                </h2>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                    Últimos registros verificados en tiempo real
                                </p>
                            </div>
                            <Link
                                href="/historial"
                                class="text-xs font-bold text-sky-700 dark:text-sky-400 hover:underline inline-flex items-center gap-1 shrink-0"
                            >
                                <span>Historial</span>
                                <AppIcon name="arrow-right" size="w-3.5 h-3.5" />
                            </Link>
                        </div>

                        <div class="inline-flex p-0.5 rounded-xl bg-slate-200/75 dark:bg-slate-800/90 text-[11px] font-bold">
                            <button
                                type="button"
                                class="min-h-[34px] px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                :class="filtroFeed === 'todos' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                @click="filtroFeed = 'todos'"
                            >
                                Todos ({{ ultimosRegistros.length }})
                            </button>
                            <button
                                type="button"
                                class="min-h-[34px] px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                :class="filtroFeed === 'QR' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                @click="filtroFeed = 'QR'"
                            >
                                QR / USB
                            </button>
                            <button
                                type="button"
                                class="min-h-[34px] px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                :class="filtroFeed === 'MANUAL' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                @click="filtroFeed = 'MANUAL'"
                            >
                                Manual
                            </button>
                        </div>
                    </div>

                    <div
                        v-auto-animate
                        class="divide-y divide-slate-200/70 dark:divide-white/[0.06] flex-1 overflow-y-auto custom-scroll max-h-[540px]"
                    >
                        <div
                            v-for="reg in registrosFeedFiltrados"
                            :key="reg.id"
                            class="p-4 flex items-center justify-between gap-3"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-800 ring-1 ring-black/10 dark:ring-white/10 flex items-center justify-center shrink-0">
                                    <img
                                        v-if="reg.foto_url"
                                        :src="reg.foto_url"
                                        :alt="reg.persona"
                                        class="w-full h-full object-cover"
                                    />
                                    <span v-else class="font-display font-black text-xs text-sky-600 dark:text-sky-400">
                                        {{ reg.persona?.charAt(0)?.toUpperCase() || 'A' }}
                                    </span>
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-800 dark:text-slate-100 text-xs uppercase truncate">
                                        {{ reg.persona }}
                                    </p>
                                    <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                        <span>{{ reg.rol }}</span>
                                        <span class="font-mono">{{ reg.identificador }}</span>
                                        <span
                                            class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                                            :class="
                                                reg.modo === 'MANUAL'
                                                    ? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'
                                                    : 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                            "
                                        >
                                            {{ reg.modo }}
                                        </span>
                                    </div>
                                    <p v-if="reg.evento_nombre" class="text-[10px] font-bold text-emerald-700 dark:text-emerald-400 truncate mt-0.5">
                                        Junta: {{ reg.evento_nombre }}
                                    </p>
                                </div>
                            </div>
                            <span class="font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400 shrink-0 tabular-nums">
                                {{ reg.hora }}
                            </span>
                        </div>

                        <div v-if="registrosFeedFiltrados.length === 0" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                            <template v-if="ultimosRegistros.length === 0">
                                Aún no se registran asistencias en el día escolar actual.
                            </template>
                            <template v-else>
                                Sin registros de este tipo hoy.
                            </template>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AppShell>
</template>
