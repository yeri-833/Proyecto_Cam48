<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import CalendarioEscolar from '@/Components/CalendarioEscolar.vue';
import DashboardAlumnoFichaModal from '@/Components/DashboardAlumnoFichaModal.vue';
import DashboardAlumnoFormModal from '@/Components/DashboardAlumnoFormModal.vue';
import Pagination from '@/Components/Pagination.vue';
import SkeletonLoader from '@/Components/SkeletonLoader.vue';
import SpotlightCard from '@/Components/SpotlightCard.vue';
import { useCountUp } from '@/composables/useCountUp';
import AppShell from '@/Layouts/AppShell.vue';

const props = defineProps({
    stats: {
        type: Object,
        default: () => ({ totalAlumnos: 0, asistenciasHoy: 0, pendientes: 0 }),
    },
    tendenciaAsistencia: {
        type: Object,
        default: () => ({ porcentaje_hoy: 0, promedio_reciente: null, delta_puntos: null, jornadas_base: 0 }),
    },
    alertasOperativas: {
        type: Object,
        default: () => ({
            alumnos_sin_tutor: 0,
            notificaciones_pendientes: 0,
            notificaciones_revision: 0,
            conciliaciones_pendientes: 0,
        }),
    },
    ultimosAccesosHoy: {
        type: Array,
        default: () => [],
    },
    nivelesDisponibles: {
        type: Array,
        default: () => [],
    },
    alumnos: {
        type: Object,
        default: () => ({ data: [], links: [], total: 0 }),
    },
    tutoresDisponibles: {
        type: Array,
        default: () => [],
    },
    proximoEvento: {
        type: Object,
        default: null,
    },
    eventosCalendario: {
        type: Array,
        default: () => [],
    },
    filtros: {
        type: Object,
        default: () => ({ busqueda: '', estado: 'activos', nivel: '', asistencia: 'todos' }),
    },
    permisosPerfil: {
        type: Object,
        required: true,
    },
});

const totalAlumnosAnimado = useCountUp(() => props.stats?.totalAlumnos ?? 0, 320);
const asistenciasHoyAnimado = useCountUp(() => props.stats?.asistenciasHoy ?? 0, 320);
const pendientesAnimado = useCountUp(() => props.stats?.pendientes ?? 0, 320);

const busqueda = ref(props.filtros?.busqueda ?? '');
const estadoFiltro = ref(props.filtros?.estado ?? 'activos');
const nivelFiltro = ref(props.filtros?.nivel ?? '');
const asistenciaFiltro = ref(props.filtros?.asistencia ?? 'todos');
const horaActual = ref('');
const mostrarCalendario = ref(false);
const fechaCalendario = ref('');
const cargandoTabla = ref(false);
const marcandoAsistenciaMatricula = ref('');
const filaResaltadaMatricula = ref('');

// Estado de modales extraídos
const modalFormularioAbierto = ref(false);
const modoEdicion = ref(false);
const alumnoEditando = ref(null);
const matriculaConsulta = ref(null);

let intervaloReloj = null;
let debounceBusqueda = null;
let timerResaltadoFila = null;

const tieneAlertasOperativas = computed(() => {
    const a = props.alertasOperativas;
    if (!a) return false;
    return (
        (a.alumnos_sin_tutor ?? 0) > 0 ||
        (a.notificaciones_revision ?? 0) > 0 ||
        (a.notificaciones_pendientes ?? 0) > 0 ||
        (a.conciliaciones_pendientes ?? 0) > 0
    );
});

const etiquetaAsistenciaFiltro = computed(() => {
    if (asistenciaFiltro.value === 'presentes') return 'Presentes hoy';
    if (asistenciaFiltro.value === 'pendientes') return 'Pendientes hoy';
    if (asistenciaFiltro.value === 'sin_tutor') return 'Sin tutor vinculado';
    return '';
});

const alumnoConsulta = computed(() => {
    if (!matriculaConsulta.value) return null;
    return (props.alumnos?.data ?? []).find((a) => a.matricula === matriculaConsulta.value) ?? null;
});

const actualizarReloj = () => {
    const ahora = new Date();
    horaActual.value = ahora.toLocaleTimeString('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
        timeZone: 'America/Mexico_City',
    });
};

const resaltarFila = (matricula) => {
    if (!matricula) return;
    filaResaltadaMatricula.value = '';
    if (timerResaltadoFila !== null) {
        clearTimeout(timerResaltadoFila);
    }
    requestAnimationFrame(() => {
        filaResaltadaMatricula.value = matricula;
        timerResaltadoFila = setTimeout(() => {
            filaResaltadaMatricula.value = '';
            timerResaltadoFila = null;
        }, 1000);
    });
};

const toggleCalendario = () => {
    mostrarCalendario.value = !mostrarCalendario.value;
    try {
        localStorage.setItem('familylock_dashboard_calendario_v2', mostrarCalendario.value ? '1' : '0');
    } catch {
        // Sin almacenamiento local disponible
    }
};

const manejarEscapeGlobal = (event) => {
    if (event.key !== 'Escape') return;
    if (modalFormularioAbierto.value) {
        modalFormularioAbierto.value = false;
        return;
    }
    if (matriculaConsulta.value) {
        matriculaConsulta.value = null;
    }
};

onMounted(() => {
    try {
        const guardado = localStorage.getItem('familylock_dashboard_calendario_v2');
        if (guardado === '1') {
            mostrarCalendario.value = true;
        }
    } catch {
        // Ignorar
    }
    actualizarReloj();
    intervaloReloj = setInterval(actualizarReloj, 1000);
    window.addEventListener('keydown', manejarEscapeGlobal);
});

onUnmounted(() => {
    window.removeEventListener('keydown', manejarEscapeGlobal);
    if (intervaloReloj) {
        clearInterval(intervaloReloj);
        intervaloReloj = null;
    }
    if (debounceBusqueda) {
        clearTimeout(debounceBusqueda);
        debounceBusqueda = null;
    }
    if (timerResaltadoFila !== null) {
        clearTimeout(timerResaltadoFila);
        timerResaltadoFila = null;
    }
});

const navegarFiltros = () => {
    const query = {};
    if (busqueda.value.trim() !== '') {
        query.busqueda = busqueda.value.trim();
    }
    if (estadoFiltro.value && estadoFiltro.value !== 'activos') {
        query.estado = estadoFiltro.value;
    }
    if (nivelFiltro.value) {
        query.nivel = nivelFiltro.value;
    }
    if (asistenciaFiltro.value && asistenciaFiltro.value !== 'todos') {
        query.asistencia = asistenciaFiltro.value;
    }
    router.get('/dashboard', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            cargandoTabla.value = true;
        },
        onFinish: () => {
            cargandoTabla.value = false;
        },
    });
};

watch(busqueda, () => {
    if (debounceBusqueda) {
        clearTimeout(debounceBusqueda);
    }
    debounceBusqueda = setTimeout(navegarFiltros, 280);
});

watch(nivelFiltro, navegarFiltros);

const cambiarEstadoFiltro = (nuevoEstado) => {
    if (estadoFiltro.value === nuevoEstado) return;
    estadoFiltro.value = nuevoEstado;
    if (nuevoEstado === 'inactivos' && asistenciaFiltro.value !== 'todos') {
        asistenciaFiltro.value = 'todos';
    }
    navegarFiltros();
};

const aplicarFiltroAsistencia = (nuevoModo) => {
    estadoFiltro.value = 'activos';
    asistenciaFiltro.value = asistenciaFiltro.value === nuevoModo ? 'todos' : nuevoModo;
    navegarFiltros();
};

const limpiarTodosLosFiltros = () => {
    busqueda.value = '';
    estadoFiltro.value = 'activos';
    nivelFiltro.value = '';
    asistenciaFiltro.value = 'todos';
    navegarFiltros();
};

const abrirFichaAlumno = (alumno) => {
    matriculaConsulta.value = alumno.matricula;
};

const abrirModalNuevo = () => {
    modoEdicion.value = false;
    alumnoEditando.value = null;
    modalFormularioAbierto.value = true;
};

const abrirModalEditar = (alumno) => {
    matriculaConsulta.value = null;
    modoEdicion.value = true;
    alumnoEditando.value = alumno;
    modalFormularioAbierto.value = true;
};

const alGuardarAlumno = (matricula) => {
    modalFormularioAbierto.value = false;
    resaltarFila(matricula);
};

const registrarAsistenciaManual = (alumno) => {
    if (!alumno.activo || !props.permisosPerfil.asistencia_manual || marcandoAsistenciaMatricula.value) return;
    marcandoAsistenciaMatricula.value = alumno.matricula;
    router.post(
        '/asistencias/manual',
        {
            tipo_sujeto: 'Alumno',
            identificador_qr: alumno.matricula,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resaltarFila(alumno.matricula);
            },
            onFinish: () => {
                marcandoAsistenciaMatricula.value = '';
            },
        }
    );
};

const formatearFechaEvento = (valor) => {
    if (!valor) return '';
    const d = new Date(valor);
    if (Number.isNaN(d.getTime())) return valor;
    return d.toLocaleDateString('es-MX', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <div>
        <Head title="Panel de Control" />

        <AppShell>
            <template #header-actions>
                <button
                    v-if="!mostrarCalendario"
                    type="button"
                    class="inline-flex items-center justify-center min-w-[38px] min-h-[38px] md:w-9 md:h-9 rounded-lg bg-white dark:bg-white/[0.04] border border-slate-200/80 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/[0.08] hover:text-slate-900 dark:hover:text-white transition-colors cursor-pointer"
                    title="Mostrar calendario escolar"
                    aria-label="Mostrar calendario escolar"
                    aria-expanded="false"
                    @click="toggleCalendario"
                >
                    <AppIcon name="calendar" size="w-4 h-4" />
                </button>
            </template>

            <div class="p-5 sm:p-6 md:p-8 max-w-7xl mx-auto">
                <!-- Encabezado limpio (estilo Attio / Stripe) -->
                <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 class="font-display font-bold text-xl sm:text-2xl text-slate-950 dark:text-white tracking-tight leading-tight text-balance">
                            Panel de Control
                        </h1>
                        <p class="text-slate-500 dark:text-slate-400 text-xs font-normal mt-0.5 tabular-nums">
                            CAM #48 · {{ horaActual }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                        <button
                            v-if="permisosPerfil.alumnos_crear"
                            type="button"
                            class="btn-secondary text-xs min-h-[40px] py-2 px-3.5"
                            @click="abrirModalNuevo"
                        >
                            <AppIcon name="plus" size="w-4 h-4" />
                            <span>Nuevo Alumno</span>
                        </button>

                        <Link
                            v-if="permisosPerfil.kiosco_access"
                            href="/kiosco"
                            class="btn-premium text-xs min-h-[40px] py-2 px-3.5"
                        >
                            <AppIcon name="list-checks" size="w-4 h-4" />
                            <span>Pase de Lista</span>
                        </Link>
                    </div>
                </div>

                <!-- Tira unificada de métricas + progreso visual + pie operativo con SpotlightCard -->
                <SpotlightCard
                    as="section"
                    aria-label="Resumen operativo del día"
                    class="rounded-xl border border-slate-200/90 dark:border-white/[0.08] bg-white dark:bg-[#141A26] overflow-hidden mb-6"
                >
                    <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-slate-200/80 dark:divide-white/[0.07]">
                        <button
                            type="button"
                            :aria-pressed="asistenciaFiltro === 'todos' && estadoFiltro === 'activos'"
                            class="relative p-5 text-left transition-colors hover:bg-slate-50/70 dark:hover:bg-white/[0.02] cursor-pointer flex flex-col justify-between"
                            :class="asistenciaFiltro === 'todos' && estadoFiltro === 'activos' ? 'bg-sky-50/35 dark:bg-sky-500/[0.04]' : ''"
                            @click="estadoFiltro = 'activos'; asistenciaFiltro = 'todos'; navegarFiltros()"
                        >
                            <div class="flex items-center justify-between gap-2 w-full">
                                <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    Alumnos activos
                                </span>
                                <AppIcon name="graduation" size="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" />
                            </div>
                            <span class="mt-2 font-display text-3xl font-bold text-slate-950 dark:text-white tracking-tight tabular-nums leading-none">
                                {{ totalAlumnosAnimado }}
                            </span>
                            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
                                Matrícula escolar vigente
                            </p>
                            <span
                                v-if="asistenciaFiltro === 'todos' && estadoFiltro === 'activos'"
                                class="absolute bottom-0 inset-x-0 h-[2px] bg-[#006894] dark:bg-sky-400"
                                aria-hidden="true"
                            ></span>
                        </button>

                        <button
                            type="button"
                            :aria-pressed="asistenciaFiltro === 'presentes'"
                            class="relative p-5 text-left transition-colors hover:bg-slate-50/70 dark:hover:bg-white/[0.02] cursor-pointer flex flex-col justify-between"
                            :class="asistenciaFiltro === 'presentes' ? 'bg-emerald-50/35 dark:bg-emerald-500/[0.04]' : ''"
                            @click="aplicarFiltroAsistencia('presentes')"
                        >
                            <div class="flex items-center justify-between gap-2 w-full">
                                <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    Asistencias hoy
                                </span>
                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[11px] font-semibold tabular-nums">
                                    {{ tendenciaAsistencia.porcentaje_hoy }}%
                                </span>
                            </div>
                            <div class="mt-2 flex items-baseline gap-2">
                                <span class="font-display text-3xl font-bold text-slate-950 dark:text-white tracking-tight tabular-nums leading-none">
                                    {{ asistenciasHoyAnimado }}
                                </span>
                                <span class="text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                                    <template v-if="tendenciaAsistencia.delta_puntos !== null">
                                        <span :class="tendenciaAsistencia.delta_puntos >= 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                                            {{ tendenciaAsistencia.delta_puntos >= 0 ? '+' : '' }}{{ tendenciaAsistencia.delta_puntos }} pts vs prom.
                                        </span>
                                    </template>
                                    <span v-else>Ver presentes</span>
                                </span>
                            </div>
                            <div class="w-full h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 mt-3 overflow-hidden" aria-hidden="true">
                                <div
                                    class="h-full rounded-full bg-emerald-500 dark:bg-emerald-400 transition-[width] duration-500"
                                    :style="{ width: `${Math.min(100, Math.max(0, Number(tendenciaAsistencia.porcentaje_hoy) || 0))}%` }"
                                ></div>
                            </div>
                            <span
                                v-if="asistenciaFiltro === 'presentes'"
                                class="absolute bottom-0 inset-x-0 h-[2px] bg-emerald-600 dark:bg-emerald-400"
                                aria-hidden="true"
                            ></span>
                        </button>

                        <button
                            type="button"
                            :aria-pressed="asistenciaFiltro === 'pendientes'"
                            class="relative p-5 text-left transition-colors hover:bg-slate-50/70 dark:hover:bg-white/[0.02] cursor-pointer flex flex-col justify-between"
                            :class="asistenciaFiltro === 'pendientes' ? 'bg-amber-50/35 dark:bg-amber-500/[0.04]' : ''"
                            @click="aplicarFiltroAsistencia('pendientes')"
                        >
                            <div class="flex items-center justify-between gap-2 w-full">
                                <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    Pendientes hoy
                                </span>
                                <AppIcon name="clock" size="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" />
                            </div>
                            <span class="mt-2 font-display text-3xl font-bold text-slate-950 dark:text-white tracking-tight tabular-nums leading-none">
                                {{ pendientesAnimado }}
                            </span>
                            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400 inline-flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0" aria-hidden="true"></span>
                                <span>Sin escaneo registrado</span>
                            </p>
                            <span
                                v-if="asistenciaFiltro === 'pendientes'"
                                class="absolute bottom-0 inset-x-0 h-[2px] bg-amber-500 dark:bg-amber-400"
                                aria-hidden="true"
                            ></span>
                        </button>
                    </div>

                    <!-- Pie operativo integrado en la misma tarjeta -->
                    <div
                        v-if="proximoEvento || tieneAlertasOperativas"
                        class="border-t border-slate-100 dark:border-white/[0.06] bg-slate-50/70 dark:bg-white/[0.02] px-5 py-2.5 flex flex-wrap items-center justify-between gap-2.5 text-xs"
                    >
                        <Link
                            v-if="proximoEvento"
                            href="/eventos"
                            class="inline-flex flex-wrap items-center gap-2 text-slate-700 dark:text-slate-200 hover:text-[#006894] dark:hover:text-sky-300 transition-colors min-w-0"
                        >
                            <AppIcon name="calendar" size="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0" />
                            <span class="font-semibold text-slate-900 dark:text-white">{{ proximoEvento.nombre_evento }}</span>
                            <span class="text-slate-500 dark:text-slate-400 tabular-nums">{{ proximoEvento.fecha_legible || formatearFechaEvento(proximoEvento.fecha_hora) }}</span>
                            <span
                                v-if="(proximoEvento.convocados_count ?? 0) > 0"
                                class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[11px] font-semibold tabular-nums"
                            >
                                {{ proximoEvento.asistentes_count }}/{{ proximoEvento.convocados_count }} convocados
                            </span>
                        </Link>

                        <div v-if="tieneAlertasOperativas" class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="(alertasOperativas.alumnos_sin_tutor ?? 0) > 0"
                                type="button"
                                class="px-2.5 py-1 rounded-md bg-amber-50 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 text-[11px] font-semibold text-amber-800 dark:text-amber-300 hover:border-amber-400 cursor-pointer transition-colors"
                                @click="aplicarFiltroAsistencia('sin_tutor')"
                            >
                                {{ alertasOperativas.alumnos_sin_tutor }} sin tutor
                            </button>

                            <Link
                                v-if="permisosPerfil.notificaciones_consultar && (alertasOperativas.notificaciones_revision ?? 0) > 0"
                                href="/notificaciones?estado=incierto_revision"
                                class="px-2.5 py-1 rounded-md bg-amber-50 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 text-[11px] font-semibold text-amber-800 dark:text-amber-300 hover:border-amber-400 transition-colors"
                            >
                                {{ alertasOperativas.notificaciones_revision }} notif. por revisar
                            </Link>

                            <Link
                                v-if="permisosPerfil.notificaciones_consultar && (alertasOperativas.notificaciones_pendientes ?? 0) > 0"
                                href="/notificaciones?estado=pendiente"
                                class="px-2.5 py-1 rounded-md bg-sky-50 dark:bg-sky-500/15 border border-sky-200/80 dark:border-sky-500/30 text-[11px] font-semibold text-sky-800 dark:text-sky-300 hover:border-sky-400 transition-colors"
                            >
                                {{ alertasOperativas.notificaciones_pendientes }} notif. pendientes
                            </Link>

                            <span
                                v-if="(alertasOperativas.conciliaciones_pendientes ?? 0) > 0"
                                class="px-2.5 py-1 rounded-md bg-amber-50 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 text-[11px] font-semibold text-amber-800 dark:text-amber-300"
                            >
                                {{ alertasOperativas.conciliaciones_pendientes }} conciliación(es)
                            </span>
                        </div>
                    </div>
                </SpotlightCard>

                <!-- Padrón de Alumnos: Barra de filtros directa + tabla limpia -->
                <div class="space-y-4">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="flex items-center gap-2">
                                <h2 class="font-display text-base font-semibold text-slate-900 dark:text-white">
                                    Alumnos
                                </h2>
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.06] text-xs font-semibold text-slate-600 dark:text-slate-300 tabular-nums">
                                    {{ alumnos.total ?? alumnos.data.length }}
                                </span>
                            </div>

                            <div class="segmented-track" role="group" aria-label="Estado de matrícula">
                                <button
                                    type="button"
                                    :class="estadoFiltro === 'activos' ? 'segmented-item segmented-item-active' : 'segmented-item'"
                                    @click="cambiarEstadoFiltro('activos')"
                                >
                                    Activos
                                </button>
                                <button
                                    type="button"
                                    :class="estadoFiltro === 'inactivos' ? 'segmented-item segmented-item-active' : 'segmented-item'"
                                    @click="cambiarEstadoFiltro('inactivos')"
                                >
                                    Inactivos
                                </button>
                                <button
                                    type="button"
                                    :class="estadoFiltro === 'todos' ? 'segmented-item segmented-item-active' : 'segmented-item'"
                                    @click="cambiarEstadoFiltro('todos')"
                                >
                                    Todos
                                </button>
                            </div>

                            <span
                                v-if="etiquetaAsistenciaFiltro"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-sky-50 dark:bg-sky-500/15 border border-sky-200/80 dark:border-sky-500/30 text-sky-800 dark:text-sky-200 text-xs font-semibold"
                            >
                                <span>{{ etiquetaAsistenciaFiltro }}</span>
                                <button
                                    type="button"
                                    class="hover:text-sky-950 dark:hover:text-white cursor-pointer"
                                    aria-label="Quitar filtro de asistencia"
                                    @click="asistenciaFiltro = 'todos'; navegarFiltros()"
                                >
                                    ×
                                </button>
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <select
                                v-if="nivelesDisponibles.length > 0"
                                v-model="nivelFiltro"
                                aria-label="Filtrar por nivel educativo"
                                class="input-premium !min-h-[38px] !py-1.5 text-xs"
                            >
                                <option value="">Todos los niveles</option>
                                <option v-for="n in nivelesDisponibles" :key="n" :value="n">
                                    {{ n }}
                                </option>
                            </select>

                            <div class="relative w-full sm:w-64">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                    <AppIcon name="search" size="w-3.5 h-3.5" />
                                </span>
                                <input
                                    v-model="busqueda"
                                    type="search"
                                    aria-label="Buscar alumno por nombre o matrícula"
                                    placeholder="Buscar alumno o matrícula..."
                                    class="input-premium w-full !min-h-[38px] !pl-8 !pr-8 !py-1.5 text-xs"
                                />
                                <button
                                    v-if="busqueda"
                                    type="button"
                                    class="absolute inset-y-0 right-0 px-2.5 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                    aria-label="Limpiar búsqueda"
                                    @click="busqueda = ''"
                                >
                                    <AppIcon name="x" size="w-3.5 h-3.5" />
                                </button>
                            </div>

                            <button
                                v-if="busqueda || nivelFiltro || asistenciaFiltro !== 'todos' || estadoFiltro !== 'activos'"
                                type="button"
                                class="text-xs font-semibold text-[#006894] dark:text-sky-400 hover:underline cursor-pointer px-1"
                                @click="limpiarTodosLosFiltros"
                            >
                                Limpiar
                            </button>
                        </div>
                    </div>

                    <section class="rounded-xl border border-slate-200/90 dark:border-white/[0.08] bg-white dark:bg-[#141A26] overflow-hidden">
                        <!-- Vista tabla escritorio -->
                        <div class="hidden md:block overflow-x-auto">
                            <table class="table-premium">
                                <thead>
                                    <tr>
                                        <th>Matrícula</th>
                                        <th>Nombre Completo</th>
                                        <th>Nivel / Grupo</th>
                                        <th>Estado y Asistencia</th>
                                        <th>Tutor</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <TransitionGroup name="list-row" tag="tbody">
                                    <tr
                                        v-for="alumno in alumnos.data"
                                        :key="alumno.matricula"
                                        :class="filaResaltadaMatricula === alumno.matricula ? 'row-flash-success' : ''"
                                    >
                                        <td>
                                            <span class="inline-block whitespace-nowrap font-mono font-bold text-sky-700 dark:text-sky-400 text-xs bg-sky-50 dark:bg-sky-500/10 px-2.5 py-1 rounded-md border border-sky-200/60 dark:border-sky-500/20">
                                                {{ alumno.matricula }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="flex items-center gap-3">
                                                <div class="w-9 h-9 rounded-full overflow-hidden bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center shrink-0">
                                                    <img
                                                        v-if="alumno.foto_url"
                                                        :src="alumno.foto_url"
                                                        :alt="`Foto de ${alumno.nombre_completo}`"
                                                        class="w-full h-full object-cover photo-framed rounded-full"
                                                    />
                                                    <span v-else class="text-xs font-bold text-slate-500 uppercase">
                                                        {{ alumno.nombre?.charAt(0) || 'A' }}
                                                    </span>
                                                </div>
                                                <div>
                                                    <p class="font-bold text-slate-800 dark:text-slate-100 text-xs uppercase leading-tight">
                                                        {{ alumno.nombre_completo }}
                                                    </p>
                                                    <p v-if="alumno.discapacidad" class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                                        {{ alumno.discapacidad }}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-slate">
                                                {{ alumno.nivel_educativo || 'Sin definir' }}
                                            </span>
                                            <p v-if="alumno.grado || alumno.grupo" class="text-[11px] font-semibold text-slate-600 dark:text-slate-300 mt-1">
                                                {{ alumno.grado }}<template v-if="alumno.grado && !Number.isNaN(Number(alumno.grado))">°</template> {{ alumno.grupo }}
                                            </p>
                                        </td>
                                        <td>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span :class="alumno.activo ? 'badge badge-blue' : 'badge badge-slate'">
                                                    {{ alumno.activo ? 'Activo' : 'Inactivo' }}
                                                </span>
                                                <span v-if="alumno.activo && alumno.asistio_hoy" class="badge badge-emerald tabular-nums">
                                                    Hoy {{ alumno.hora_asistencia_hoy ? alumno.hora_asistencia_hoy.slice(0, 5) : '' }}
                                                </span>
                                                <span v-else-if="alumno.activo" class="badge badge-amber">
                                                    Pendiente
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="text-xs text-slate-600 dark:text-slate-300 font-medium">
                                                {{ alumno.tutor }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="flex items-center justify-center gap-1.5">
                                                <button
                                                    type="button"
                                                    class="btn-icon"
                                                    :aria-label="`Consultar ficha de ${alumno.nombre_completo}`"
                                                    title="Consultar ficha y vínculos"
                                                    @click="abrirFichaAlumno(alumno)"
                                                >
                                                    <AppIcon name="eye" size="w-4 h-4" />
                                                </button>
                                                <button
                                                    v-if="permisosPerfil.asistencia_manual"
                                                    type="button"
                                                    :disabled="!alumno.activo || marcandoAsistenciaMatricula === alumno.matricula"
                                                    :aria-busy="marcandoAsistenciaMatricula === alumno.matricula ? 'true' : undefined"
                                                    :class="alumno.asistio_hoy ? 'badge badge-emerald' : 'btn-icon'"
                                                    :title="!alumno.activo ? 'Alumno inactivo' : alumno.asistio_hoy ? 'Asistencia registrada hoy' : 'Registrar asistencia manual (Solo Admin)'"
                                                    :aria-label="alumno.asistio_hoy ? `Asistencia registrada para ${alumno.nombre_completo}` : `Registrar asistencia manual para ${alumno.nombre_completo}`"
                                                    @click="registrarAsistenciaManual(alumno)"
                                                >
                                                    <svg
                                                        v-if="marcandoAsistenciaMatricula === alumno.matricula"
                                                        class="w-4 h-4 animate-spin text-[#006894] dark:text-sky-400"
                                                        viewBox="0 0 24 24"
                                                        fill="none"
                                                        aria-hidden="true"
                                                    >
                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3.2" />
                                                        <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                                    </svg>
                                                    <AppIcon v-else name="check-circle" size="w-4 h-4" />
                                                    <span v-if="alumno.asistio_hoy">Hoy</span>
                                                </button>
                                                <button
                                                    v-if="permisosPerfil.alumnos_actualizar"
                                                    type="button"
                                                    class="btn-icon"
                                                    :aria-label="`Editar expediente de ${alumno.nombre_completo}`"
                                                    title="Editar expediente"
                                                    @click="abrirModalEditar(alumno)"
                                                >
                                                    <AppIcon name="edit" size="w-4 h-4" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>

                                    <tr v-if="alumnos.data.length === 0" key="empty-alumnos">
                                        <td colspan="6" class="py-12 text-center">
                                            <p class="text-slate-700 dark:text-slate-300 font-bold text-base">
                                                No se encontraron alumnos
                                            </p>
                                            <p class="text-slate-500 dark:text-slate-400 text-xs mt-1">
                                                Prueba con otro término de búsqueda, cambia el filtro de estado o registra un nuevo alumno.
                                            </p>
                                        </td>
                                    </tr>
                                </TransitionGroup>
                            </table>
                            <SkeletonLoader :show="cargandoTabla" variant="table" :rows="3" :delay-ms="150" />
                        </div>

                        <!-- Vista tarjetas móvil (< md) sin desbordamiento horizontal -->
                        <div v-auto-animate class="md:hidden divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                            <article
                                v-for="alumno in alumnos.data"
                                :key="alumno.matricula"
                                class="p-4 space-y-3"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div class="w-10 h-10 rounded-full overflow-hidden bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center shrink-0">
                                            <img
                                                v-if="alumno.foto_url"
                                                :src="alumno.foto_url"
                                                :alt="`Foto de ${alumno.nombre_completo}`"
                                                class="w-full h-full object-cover photo-framed rounded-full"
                                            />
                                            <span v-else class="text-xs font-bold text-slate-500 uppercase">
                                                {{ alumno.nombre?.charAt(0) || 'A' }}
                                            </span>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-mono font-bold text-sky-700 dark:text-sky-400 text-[11px] bg-sky-50 dark:bg-sky-500/10 px-2 py-0.5 rounded border border-sky-200/60 dark:border-sky-500/20">
                                                    {{ alumno.matricula }}
                                                </span>
                                                <span :class="alumno.activo ? 'badge badge-blue text-[10px]' : 'badge badge-slate text-[10px]'">
                                                    {{ alumno.activo ? 'Activo' : 'Inactivo' }}
                                                </span>
                                                <span v-if="alumno.activo && alumno.asistio_hoy" class="badge badge-emerald text-[10px]">
                                                    Hoy
                                                </span>
                                                <span v-else-if="alumno.activo" class="badge badge-amber text-[10px]">
                                                    Pendiente
                                                </span>
                                            </div>
                                            <p class="font-bold text-slate-800 dark:text-slate-100 text-sm uppercase mt-1 break-words">
                                                {{ alumno.nombre_completo }}
                                            </p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button
                                            type="button"
                                            class="btn-icon shrink-0"
                                            :aria-label="`Consultar ${alumno.nombre_completo}`"
                                            @click="abrirFichaAlumno(alumno)"
                                        >
                                            <AppIcon name="eye" size="w-4 h-4" />
                                        </button>
                                        <button
                                            v-if="permisosPerfil.asistencia_manual"
                                            type="button"
                                            :disabled="!alumno.activo || marcandoAsistenciaMatricula === alumno.matricula"
                                            :class="alumno.asistio_hoy ? 'badge badge-emerald' : 'btn-icon shrink-0'"
                                            :aria-label="alumno.asistio_hoy ? `Asistencia registrada para ${alumno.nombre_completo}` : `Marcar presente a ${alumno.nombre_completo}`"
                                            @click="registrarAsistenciaManual(alumno)"
                                        >
                                            <AppIcon name="check-circle" size="w-4 h-4" />
                                            <span v-if="alumno.asistio_hoy">Hoy</span>
                                        </button>
                                        <button
                                            v-if="permisosPerfil.alumnos_actualizar"
                                            type="button"
                                            class="btn-icon shrink-0"
                                            :aria-label="`Editar ${alumno.nombre_completo}`"
                                            @click="abrirModalEditar(alumno)"
                                        >
                                            <AppIcon name="edit" size="w-4 h-4" />
                                        </button>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-2 text-xs text-slate-600 dark:text-slate-300">
                                    <div>
                                        <span class="block text-[10px] uppercase font-bold text-slate-400">Nivel y Grupo</span>
                                        <span>{{ alumno.nivel_educativo || 'Sin definir' }} · {{ alumno.grado || '' }} {{ alumno.grupo || '' }}</span>
                                    </div>
                                    <div>
                                        <span class="block text-[10px] uppercase font-bold text-slate-400">Tutor principal</span>
                                        <span class="truncate block">{{ alumno.tutor }}</span>
                                    </div>
                                </div>
                            </article>

                            <div v-if="alumnos.data.length === 0" class="p-8 text-center">
                                <p class="text-slate-700 dark:text-slate-300 font-bold text-sm">
                                    No se encontraron alumnos
                                </p>
                                <p class="text-slate-500 dark:text-slate-400 text-xs mt-1">
                                    Prueba con otro término o cambia el filtro de estado.
                                </p>
                            </div>
                        </div>

                        <div v-if="alumnos.links && alumnos.links.length > 3" class="p-4 border-t border-slate-200/70 dark:border-white/[0.08] bg-slate-50/30 dark:bg-slate-900/20">
                            <Pagination :links="alumnos.links" />
                        </div>
                    </section>

                    <!-- Pulso compacto debajo del padrón: últimos 5 accesos hoy -->
                    <section v-if="ultimosAccesosHoy.length > 0" class="rounded-xl border border-slate-200/90 dark:border-white/[0.08] bg-white dark:bg-[#141A26] p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <h2 class="font-display font-semibold text-sm text-slate-900 dark:text-white inline-flex items-center gap-2">
                                <AppIcon name="history" size="w-4 h-4 text-[#006894] dark:text-sky-400" />
                                <span>Últimos accesos hoy</span>
                            </h2>
                            <Link href="/historial" class="text-xs font-semibold text-[#006894] dark:text-sky-400 hover:underline inline-flex items-center gap-1">
                                <span>Ver historial</span>
                                <AppIcon name="arrow-right" size="w-3.5 h-3.5" />
                            </Link>
                        </div>
                        <div class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                            <div
                                v-for="acceso in ultimosAccesosHoy"
                                :key="acceso.id"
                                class="py-2.5 flex items-center justify-between gap-3 text-xs"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.06] text-[10px] font-semibold text-slate-600 dark:text-slate-300 shrink-0">
                                        {{ acceso.rol }}
                                    </span>
                                    <span class="font-semibold text-slate-800 dark:text-slate-100 uppercase truncate">
                                        {{ acceso.persona }}
                                    </span>
                                    <span v-if="acceso.evento_nombre" class="hidden sm:inline text-[11px] font-medium text-emerald-700 dark:text-emerald-400 truncate">
                                        · Junta: {{ acceso.evento_nombre }}
                                    </span>
                                </div>
                                <span class="font-mono font-semibold text-emerald-600 dark:text-emerald-400 shrink-0 tabular-nums">
                                    {{ acceso.hora }}
                                </span>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Panel lateral derecho flotante (sin comprimir tabla en 1440px, acoplable solo en 2xl+) -->
            <template #right-panel>
                <Transition name="backdrop-fade">
                    <div
                        v-if="mostrarCalendario"
                        class="fixed inset-0 bg-slate-950/35 backdrop-blur-[1px] z-30 2xl:hidden"
                        @click="toggleCalendario"
                    ></div>
                </Transition>

                <Transition name="drawer-right">
                    <div
                        v-if="mostrarCalendario"
                        class="fixed inset-y-2.5 right-2.5 z-40 2xl:static 2xl:z-20 2xl:sticky 2xl:top-2.5 2xl:h-[calc(100vh-1.25rem)] 2xl:my-2.5 2xl:mr-2.5 w-[336px] max-w-[calc(100vw-1.25rem)] shrink-0 rounded-2xl bg-white dark:bg-[#101520] border border-slate-200/90 dark:border-white/10 shadow-2xl 2xl:shadow-none overflow-y-auto custom-scroll flex flex-col justify-between"
                        role="complementary"
                        aria-label="Calendario Escolar"
                    >
                        <CalendarioEscolar
                            :eventos="eventosCalendario"
                            :fecha-seleccionada="fechaCalendario"
                            :mostrar-boton-ocultar="true"
                            :panel-lateral="true"
                            @select-date="fechaCalendario = $event"
                            @create-on-date="router.visit('/eventos')"
                            @hide="toggleCalendario"
                        />
                        <div class="p-4 border-t border-slate-100 dark:border-white/[0.08]">
                            <Link href="/eventos" class="btn-ghost w-full text-xs">
                                <AppIcon name="calendar" size="w-4 h-4" />
                                <span>Abrir agenda completa</span>
                            </Link>
                        </div>
                    </div>
                </Transition>
            </template>
        </AppShell>

        <DashboardAlumnoFichaModal
            :alumno="alumnoConsulta"
            :tutores-disponibles="tutoresDisponibles"
            :permisos-perfil="permisosPerfil"
            @close="matriculaConsulta = null"
            @edit="abrirModalEditar"
        />

        <DashboardAlumnoFormModal
            :show="modalFormularioAbierto"
            :modo-edicion="modoEdicion"
            :alumno="alumnoEditando"
            @close="modalFormularioAbierto = false"
            @saved="alGuardarAlumno"
        />
    </div>
</template>
