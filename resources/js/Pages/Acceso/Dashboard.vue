<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import CalendarioEscolar from '@/Components/CalendarioEscolar.vue';
import Pagination from '@/Components/Pagination.vue';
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
    conciliacionesPendientes: {
        type: Number,
        default: 0,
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
let intervaloReloj = null;
let debounceBusqueda = null;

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

const mostrarCalendario = ref(false);
const fechaCalendario = ref('');
const confirmandoDesvincularId = ref(null);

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
    if (modalAbierto.value) {
        modalAbierto.value = false;
        return;
    }
    if (matriculaConsulta.value) {
        cerrarFichaAlumno();
        return;
    }
    if (mostrarCalendario.value) {
        toggleCalendario();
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

// Modal Alta / Edición
const modalAbierto = ref(false);
const modoEdicion = ref(false);
const matriculaSeleccionada = ref('');

// Modal Consulta (Ficha del Alumno + Vínculos de Tutores)
const matriculaConsulta = ref(null);

const alumnoConsulta = computed(() => {
    if (!matriculaConsulta.value) return null;
    return (props.alumnos?.data ?? []).find((a) => a.matricula === matriculaConsulta.value) ?? null;
});

const formVinculo = useForm({
    tutor_id: '',
    parentesco: 'Madre',
    es_tutor_principal: false,
    autorizado_recoger: true,
});

const abrirFichaAlumno = (alumno) => {
    matriculaConsulta.value = alumno.matricula;
    formVinculo.reset();
    formVinculo.clearErrors();
};

const cerrarFichaAlumno = () => {
    matriculaConsulta.value = null;
    confirmandoDesvincularId.value = null;
};

const vincularTutorDesdeFicha = () => {
    if (!alumnoConsulta.value || !formVinculo.tutor_id) return;

    router.post(
        `/tutores/${formVinculo.tutor_id}/vincular-alumno`,
        {
            matricula_alumno: alumnoConsulta.value.matricula,
            parentesco: formVinculo.parentesco,
            es_tutor_principal: formVinculo.es_tutor_principal,
            autorizado_recoger: formVinculo.autorizado_recoger,
            motivo: 'Vinculación desde ficha del alumno',
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                formVinculo.reset();
            },
        }
    );
};

const desvincularTutorDesdeFicha = (tutorId) => {
    if (!alumnoConsulta.value) return;
    confirmandoDesvincularId.value = null;
    router.delete(
        `/tutores/${tutorId}/desvincular-alumno/${encodeURIComponent(alumnoConsulta.value.matricula)}`,
        { preserveScroll: true }
    );
};

const form = useForm({
    matricula: '',
    nombre: '',
    apellido: '',
    sexo: 'M',
    curp: '',
    fecha_nacimiento: '',
    edad: '',
    nivel_educativo: '',
    grado: '',
    grupo: '',
    discapacidad: '',
    comentarios: '',
    activo: true,
    foto_perfil: null,
    _method: 'post',
});

const abrirModalNuevo = () => {
    modoEdicion.value = false;
    matriculaSeleccionada.value = '';
    form.clearErrors();
    form.reset();
    form.sexo = 'M';
    form.activo = true;
    form.foto_perfil = null;
    form._method = 'post';
    modalAbierto.value = true;
};

const abrirModalEditar = (alumno) => {
    matriculaConsulta.value = null;
    modoEdicion.value = true;
    matriculaSeleccionada.value = alumno.matricula;
    form.clearErrors();
    form.matricula = alumno.matricula;
    form.nombre = alumno.nombre ?? '';
    form.apellido = alumno.apellido ?? '';
    form.sexo = alumno.sexo || 'M';
    form.curp = alumno.curp || '';
    form.fecha_nacimiento = alumno.fecha_nacimiento || '';
    form.edad = alumno.edad !== null && alumno.edad !== undefined ? String(alumno.edad) : '';
    form.nivel_educativo = alumno.nivel_educativo || '';
    form.grado = alumno.grado || '';
    form.grupo = alumno.grupo || '';
    form.discapacidad = alumno.discapacidad || '';
    form.comentarios = alumno.comentarios || '';
    form.activo = Boolean(alumno.activo);
    form.foto_perfil = null;
    form._method = 'put';
    modalAbierto.value = true;
};

const handleFotoChange = (event) => {
    const files = event.target?.files;
    form.foto_perfil = files && files.length > 0 ? files[0] : null;
};

const guardarAlumno = () => {
    const url = modoEdicion.value
        ? `/alumnos/${encodeURIComponent(matriculaSeleccionada.value)}`
        : '/alumnos';

    form.post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            modalAbierto.value = false;
            form.reset('foto_perfil');
        },
    });
};

const registrarAsistenciaManual = (alumno) => {
    if (!alumno.activo || !props.permisosPerfil.asistencia_manual) return;
    router.post(
        '/asistencias/manual',
        {
            tipo_sujeto: 'Alumno',
            identificador_qr: alumno.matricula,
        },
        { preserveScroll: true }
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
                    class="btn-icon"
                    title="Mostrar calendario escolar"
                    aria-label="Mostrar calendario escolar"
                    aria-expanded="false"
                    @click="toggleCalendario"
                >
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M8 6 4 10l4 4" />
                        <path d="M12 7h8" />
                        <path d="M12 12h8" />
                        <path d="M4 17h16" />
                    </svg>
                </button>
            </template>

            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto">
                <!-- Encabezado limpio: Título + Reloj + 1 CTA principal -->
                <div class="mb-6 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4">
                    <div>
                        <h1 class="font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tracking-tight leading-tight text-balance">
                            Panel de <span class="text-gradient-primary">Control</span>
                        </h1>
                        <p class="text-slate-500 dark:text-slate-400 text-xs sm:text-sm font-medium mt-1">
                            Centro de Atención Múltiple #48 · Resumen de Actividad Escolar
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 self-start sm:self-auto">
                        <div class="bg-white/90 dark:bg-[#2B211B]/85 px-3.5 py-2 rounded-2xl border border-[#E0BFB9]/80 dark:border-white/10 flex items-center gap-2.5">
                            <AppIcon name="clock" size="w-4 h-4 text-[#006A6A] dark:text-[#9FF1F0]" />
                            <span class="text-xs sm:text-sm font-black text-[#231A14] dark:text-[#FFF8F5] font-mono tracking-tight tabular-nums">
                                {{ horaActual }}
                            </span>
                        </div>

                        <Link
                            v-if="permisosPerfil.kiosco_access"
                            href="/kiosco"
                            class="btn-premium text-xs min-h-[40px] py-2 px-4"
                        >
                            <AppIcon name="list-checks" size="w-4 h-4" />
                            <span>Pase de Lista</span>
                        </Link>
                    </div>
                </div>

                <!-- Tarjetas KPI clickeables + comparativo semanal -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-5">
                    <button
                        type="button"
                        :aria-pressed="asistenciaFiltro === 'todos' && estadoFiltro === 'activos'"
                        class="kpi-card group text-left w-full cursor-pointer transition-[border-color,transform] active:scale-[0.99]"
                        :class="asistenciaFiltro === 'todos' && estadoFiltro === 'activos' ? 'ring-2 ring-[#006A6A]/35 border-[#1F7A7A] dark:border-[#67B8B8]/60' : ''"
                        @click="estadoFiltro = 'activos'; asistenciaFiltro = 'todos'; navegarFiltros()"
                    >
                        <div class="flex-1 min-w-0 pr-3">
                            <p class="text-xs font-semibold text-[#59413D] dark:text-[#CBBAB2] tracking-wide uppercase">
                                Alumnos Activos
                            </p>
                            <span class="kpi-number block text-[#006A6A] dark:text-[#9FF1F0] tabular-nums">
                                {{ totalAlumnosAnimado }}
                            </span>
                            <p class="text-xs font-semibold text-[#004F50] dark:text-[#9FF1F0] mt-1.5">
                                Matrícula escolar
                            </p>
                        </div>
                        <div class="kpi-icon bg-[#E6F8F7] dark:bg-[#006A6A]/25 text-[#006A6A] dark:text-[#9FF1F0] border border-[#9FF1F0] dark:border-[#67B8B8]/30">
                            <AppIcon name="graduation" size="w-6 h-6" />
                        </div>
                    </button>

                    <button
                        type="button"
                        :aria-pressed="asistenciaFiltro === 'presentes'"
                        class="kpi-card group text-left w-full cursor-pointer transition-[border-color,transform] active:scale-[0.99]"
                        :class="asistenciaFiltro === 'presentes' ? 'ring-2 ring-emerald-500/40 border-emerald-400 dark:border-emerald-500/60' : ''"
                        @click="aplicarFiltroAsistencia('presentes')"
                    >
                        <div class="flex-1 min-w-0 pr-3">
                            <p class="text-xs font-semibold text-slate-600 dark:text-slate-300 tracking-wide uppercase">
                                Asistencias Hoy
                            </p>
                            <div class="flex items-baseline gap-2">
                                <span class="kpi-number block text-emerald-600 dark:text-emerald-400 tabular-nums">
                                    {{ asistenciasHoyAnimado }}
                                </span>
                                <span class="text-sm font-black text-emerald-700 dark:text-emerald-300 tabular-nums">
                                    {{ tendenciaAsistencia.porcentaje_hoy }}%
                                </span>
                            </div>
                            <p class="text-xs font-semibold mt-1.5 tabular-nums">
                                <template v-if="tendenciaAsistencia.delta_puntos !== null">
                                    <span :class="tendenciaAsistencia.delta_puntos >= 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                                        {{ tendenciaAsistencia.delta_puntos >= 0 ? '+' : '' }}{{ tendenciaAsistencia.delta_puntos }} pts vs prom. ({{ tendenciaAsistencia.promedio_reciente }}%)
                                    </span>
                                </template>
                                <span v-else class="text-emerald-700 dark:text-emerald-300">
                                    Ver presentes hoy
                                </span>
                            </p>
                        </div>
                        <div class="kpi-icon bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-500/25">
                            <AppIcon name="qr" size="w-6 h-6" />
                        </div>
                    </button>

                    <button
                        type="button"
                        :aria-pressed="asistenciaFiltro === 'pendientes'"
                        class="kpi-card group text-left w-full cursor-pointer transition-[border-color,transform] active:scale-[0.99]"
                        :class="asistenciaFiltro === 'pendientes' ? 'ring-2 ring-amber-500/40 border-amber-400 dark:border-amber-500/60' : ''"
                        @click="aplicarFiltroAsistencia('pendientes')"
                    >
                        <div class="flex-1 min-w-0 pr-3">
                            <p class="text-xs font-semibold text-slate-600 dark:text-slate-300 tracking-wide uppercase">
                                Pendientes Hoy
                            </p>
                            <span class="kpi-number block text-amber-600 dark:text-amber-400 tabular-nums">
                                {{ pendientesAnimado }}
                            </span>
                            <p class="text-xs font-semibold text-amber-700 dark:text-amber-300 mt-1.5">
                                Sin escaneo registrado
                            </p>
                        </div>
                        <div class="kpi-icon bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-100 dark:border-amber-500/25">
                            <AppIcon name="clock" size="w-6 h-6" />
                        </div>
                    </button>
                </div>

                <!-- Franja única compacta: próxima junta + avisos operativos (solo si existen) -->
                <div
                    v-if="proximoEvento || tieneAlertasOperativas"
                    class="mb-6 px-4 py-3 rounded-2xl bg-white/85 dark:bg-slate-900/65 border border-slate-200/80 dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3 text-xs"
                >
                    <Link
                        v-if="proximoEvento"
                        href="/eventos"
                        class="inline-flex flex-wrap items-center gap-2 text-[#231A14] dark:text-[#F5EFE4] hover:text-[#006A6A] dark:hover:text-[#9FF1F0] transition-colors min-w-0"
                    >
                        <AppIcon name="calendar" size="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" />
                        <span class="font-bold text-slate-900 dark:text-white">{{ proximoEvento.nombre_evento }}</span>
                        <span class="text-slate-500 dark:text-slate-400 tabular-nums">{{ proximoEvento.fecha_legible || formatearFechaEvento(proximoEvento.fecha_hora) }}</span>
                        <span
                            v-if="(proximoEvento.convocados_count ?? 0) > 0"
                            class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold tabular-nums"
                        >
                            {{ proximoEvento.asistentes_count }}/{{ proximoEvento.convocados_count }} convocados
                        </span>
                    </Link>

                    <div v-if="tieneAlertasOperativas" class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="(alertasOperativas.alumnos_sin_tutor ?? 0) > 0"
                            type="button"
                            class="px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-[11px] font-bold text-amber-800 dark:text-amber-300 hover:border-amber-400 cursor-pointer transition-colors"
                            @click="aplicarFiltroAsistencia('sin_tutor')"
                        >
                            {{ alertasOperativas.alumnos_sin_tutor }} sin tutor
                        </button>

                        <Link
                            v-if="permisosPerfil.notificaciones_consultar && (alertasOperativas.notificaciones_revision ?? 0) > 0"
                            href="/notificaciones?estado=incierto_revision"
                            class="px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-[11px] font-bold text-amber-800 dark:text-amber-300 hover:border-amber-400 transition-colors"
                        >
                            {{ alertasOperativas.notificaciones_revision }} notif. por revisar
                        </Link>

                        <Link
                            v-if="permisosPerfil.notificaciones_consultar && (alertasOperativas.notificaciones_pendientes ?? 0) > 0"
                            href="/notificaciones?estado=pendiente"
                            class="px-2.5 py-1 rounded-lg bg-[#E6F8F7] dark:bg-[#006A6A]/25 border border-[#8CDDDD] dark:border-[#67B8B8]/35 text-[11px] font-bold text-[#004F50] dark:text-[#9FF1F0] hover:border-[#1F7A7A] transition-colors"
                        >
                            {{ alertasOperativas.notificaciones_pendientes }} notif. pendientes
                        </Link>

                        <span
                            v-if="(alertasOperativas.conciliaciones_pendientes ?? 0) > 0"
                            class="px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-[11px] font-bold text-amber-800 dark:text-amber-300"
                        >
                            {{ alertasOperativas.conciliaciones_pendientes }} conciliación(es)
                        </span>
                    </div>
                </div>

                <!-- Padrón de Alumnos -->
                <div class="space-y-6">
                    <section class="premium-card-static overflow-hidden">
                    <div class="p-5 sm:p-6 border-b border-slate-200/70 dark:border-white/[0.08] flex flex-col gap-4 bg-slate-50/50 dark:bg-slate-900/40">
                        <div class="flex flex-col md:flex-row justify-between items-stretch md:items-center gap-4">
                            <div class="flex flex-wrap items-center justify-between md:justify-start gap-3">
                                <div class="flex items-center gap-3">
                                    <h2 class="font-display text-xl font-black text-slate-900 dark:text-white">
                                        Alumnos
                                    </h2>
                                    <span class="badge badge-blue tabular-nums">
                                        {{ alumnos.total ?? alumnos.data.length }} registros
                                    </span>
                                </div>

                                <button
                                    v-if="permisosPerfil.alumnos_crear"
                                    type="button"
                                    class="btn-premium shrink-0"
                                    @click="abrirModalNuevo"
                                >
                                    <AppIcon name="plus" size="w-4 h-4" />
                                    <span>Nuevo Alumno</span>
                                </button>
                            </div>

                            <div class="relative w-full md:w-80">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <AppIcon name="search" size="w-4 h-4" />
                                </span>
                                <input
                                    v-model="busqueda"
                                    type="search"
                                    aria-label="Buscar alumno por nombre o matrícula"
                                    placeholder="Buscar por nombre o matrícula..."
                                    class="input-premium w-full pl-10 pr-9 py-2.5 text-xs"
                                />
                                <button
                                    v-if="busqueda"
                                    type="button"
                                    class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                    aria-label="Limpiar búsqueda"
                                    @click="busqueda = ''"
                                >
                                    <AppIcon name="x" size="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <!-- Filtros de estado, nivel educativo y asistencia hoy -->
                        <div class="flex flex-wrap items-center justify-between gap-2.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    :class="estadoFiltro === 'activos' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                    @click="cambiarEstadoFiltro('activos')"
                                >
                                    Activos
                                </button>
                                <button
                                    type="button"
                                    :class="estadoFiltro === 'inactivos' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                    @click="cambiarEstadoFiltro('inactivos')"
                                >
                                    Inactivos
                                </button>
                                <button
                                    type="button"
                                    :class="estadoFiltro === 'todos' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                    @click="cambiarEstadoFiltro('todos')"
                                >
                                    Todos
                                </button>

                                <span
                                    v-if="etiquetaAsistenciaFiltro"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#9FF1F0]/70 dark:bg-[#006A6A]/35 text-[#002020] dark:text-[#9FF1F0] text-xs font-bold"
                                >
                                    <span>{{ etiquetaAsistenciaFiltro }}</span>
                                    <button
                                        type="button"
                                        class="hover:text-[#231A14] dark:hover:text-white cursor-pointer"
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
                                    class="input-premium py-2 text-xs min-h-[38px]"
                                >
                                    <option value="">Todos los niveles</option>
                                    <option v-for="n in nivelesDisponibles" :key="n" :value="n">
                                        {{ n }}
                                    </option>
                                </select>

                                <button
                                    v-if="busqueda || nivelFiltro || asistenciaFiltro !== 'todos' || estadoFiltro !== 'activos'"
                                    type="button"
                                    class="text-xs font-bold text-[#006A6A] dark:text-[#9FF1F0] hover:underline cursor-pointer"
                                    @click="limpiarTodosLosFiltros"
                                >
                                    Limpiar filtros
                                </button>
                            </div>
                        </div>
                    </div>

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
                            <tbody>
                                <tr v-for="alumno in alumnos.data" :key="alumno.matricula">
                                    <td>
                                        <span class="inline-block whitespace-nowrap font-mono font-bold text-[#004F50] dark:text-[#9FF1F0] text-xs bg-[#E6F8F7] dark:bg-[#006A6A]/25 px-2.5 py-1 rounded-md border border-[#8CDDDD]/80 dark:border-[#67B8B8]/30">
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
                                                    class="w-full h-full object-cover"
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
                                                :disabled="!alumno.activo"
                                                :class="alumno.asistio_hoy ? 'badge badge-emerald' : 'btn-icon'"
                                                :title="!alumno.activo ? 'Alumno inactivo' : alumno.asistio_hoy ? 'Asistencia registrada hoy' : 'Registrar asistencia manual (Solo Admin)'"
                                                :aria-label="alumno.asistio_hoy ? `Asistencia registrada para ${alumno.nombre_completo}` : `Registrar asistencia manual para ${alumno.nombre_completo}`"
                                                @click="registrarAsistenciaManual(alumno)"
                                            >
                                                <AppIcon name="check-circle" size="w-4 h-4" />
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

                                <tr v-if="alumnos.data.length === 0">
                                    <td colspan="6" class="py-12 text-center">
                                        <p class="text-slate-700 dark:text-slate-300 font-bold text-base">
                                            No se encontraron alumnos
                                        </p>
                                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-1">
                                            Prueba con otro término de búsqueda, cambia el filtro de estado o registra un nuevo alumno.
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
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
                                            class="w-full h-full object-cover"
                                        />
                                        <span v-else class="text-xs font-bold text-slate-500 uppercase">
                                            {{ alumno.nombre?.charAt(0) || 'A' }}
                                        </span>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-mono font-bold text-[#004F50] dark:text-[#9FF1F0] text-[11px] bg-[#E6F8F7] dark:bg-[#006A6A]/25 px-2 py-0.5 rounded border border-[#8CDDDD]/80 dark:border-[#67B8B8]/30">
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

                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        class="btn-icon"
                                        :aria-label="`Consultar ficha de ${alumno.nombre_completo}`"
                                        @click="abrirFichaAlumno(alumno)"
                                    >
                                        <AppIcon name="eye" size="w-4 h-4" />
                                    </button>
                                    <button
                                        v-if="permisosPerfil.asistencia_manual"
                                        type="button"
                                        :disabled="!alumno.activo"
                                        :class="alumno.asistio_hoy ? 'badge badge-emerald min-h-[44px] px-2.5' : 'btn-icon'"
                                        :aria-label="alumno.asistio_hoy ? `Asistencia registrada para ${alumno.nombre_completo}` : `Registrar asistencia manual para ${alumno.nombre_completo}`"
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
                <section v-if="ultimosAccesosHoy.length > 0" class="mt-6 premium-card-static p-4 sm:p-5">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h2 class="font-display font-black text-sm text-[#231A14] dark:text-[#FFF8F5] inline-flex items-center gap-2">
                            <AppIcon name="history" size="w-4 h-4 text-[#006A6A] dark:text-[#9FF1F0]" />
                            <span>Últimos accesos hoy</span>
                        </h2>
                        <Link href="/historial" class="text-xs font-bold text-[#006A6A] dark:text-[#9FF1F0] hover:underline inline-flex items-center gap-1">
                            <span>Ver historial</span>
                            <AppIcon name="arrow-right" size="w-3.5 h-3.5" />
                        </Link>
                    </div>
                        <div class="divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                            <div
                                v-for="acceso in ultimosAccesosHoy"
                                :key="acceso.id"
                                class="py-2.5 flex items-center justify-between gap-3 text-xs"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-[10px] font-bold text-slate-600 dark:text-slate-300 shrink-0">
                                        {{ acceso.rol }}
                                    </span>
                                    <span class="font-bold text-slate-800 dark:text-slate-100 uppercase truncate">
                                        {{ acceso.persona }}
                                    </span>
                                    <span v-if="acceso.evento_nombre" class="hidden sm:inline text-[11px] font-semibold text-emerald-700 dark:text-emerald-400 truncate">
                                        · Junta: {{ acceso.evento_nombre }}
                                    </span>
                                </div>
                                <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 shrink-0 tabular-nums">
                                    {{ acceso.hora }}
                                </span>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Panel lateral derecho a altura completa sin solapar header ni tabla en escritorio -->
            <template #right-panel>
                <div
                    v-if="mostrarCalendario"
                    class="fixed inset-0 bg-slate-950/35 backdrop-blur-[1px] z-30 xl:hidden"
                    @click="toggleCalendario"
                ></div>

                <Transition name="drawer-right">
                    <div
                        v-if="mostrarCalendario"
                        class="fixed inset-y-0 right-0 z-40 xl:static xl:z-20 xl:sticky xl:top-0 xl:h-screen w-[300px] max-w-[90vw] shrink-0 bg-slate-50/95 dark:bg-slate-950/95 border-l border-slate-200/80 dark:border-white/10 shadow-2xl xl:shadow-none overflow-y-auto custom-scroll flex flex-col justify-between"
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
                        <div class="p-4 border-t border-slate-200/70 dark:border-white/[0.08]">
                            <Link href="/eventos" class="btn-ghost w-full text-xs">
                                <AppIcon name="calendar" size="w-4 h-4" />
                                <span>Abrir agenda completa</span>
                            </Link>
                        </div>
                    </div>
                </Transition>
            </template>
        </AppShell>

        <!-- Modal Consulta: Ficha del Alumno y Vínculo de Tutores -->
        <div
            v-if="alumnoConsulta"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Ficha de consulta del alumno"
        >
            <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="cerrarFichaAlumno"></div>

            <div class="relative w-full max-w-2xl bg-[#FFFDFB] dark:bg-[#1F1814] rounded-3xl shadow-2xl border border-[#E0BFB9]/80 dark:border-white/10 overflow-hidden z-10 max-h-[92vh] flex flex-col">
                <div class="h-1.5 w-full bg-gradient-to-r from-[#B83B2A] via-[#D99B26] to-[#006A6A]"></div>

                <div class="p-5 sm:p-6 border-b border-[#E0BFB9]/60 dark:border-white/[0.08] flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-12 h-12 rounded-2xl overflow-hidden bg-[#F5EFE4] dark:bg-[#2B211B] border border-[#E0BFB9] dark:border-white/15 flex items-center justify-center shrink-0">
                            <img
                                v-if="alumnoConsulta.foto_url"
                                :src="alumnoConsulta.foto_url"
                                :alt="`Foto de ${alumnoConsulta.nombre_completo}`"
                                class="w-full h-full object-cover"
                            />
                            <span v-else class="font-display font-black text-base text-[#006A6A] dark:text-[#9FF1F0]">
                                {{ alumnoConsulta.nombre?.charAt(0) || 'A' }}
                            </span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-display font-black text-lg text-[#231A14] dark:text-[#FFF8F5] uppercase truncate">
                                {{ alumnoConsulta.nombre_completo }}
                            </h3>
                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                <span class="font-mono text-xs font-bold text-[#006A6A] dark:text-[#9FF1F0]">
                                    Matrícula: {{ alumnoConsulta.matricula }}
                                </span>
                                <span :class="alumnoConsulta.activo ? 'badge badge-blue text-[10px]' : 'badge badge-slate text-[10px]'">
                                    {{ alumnoConsulta.activo ? 'Activo' : 'Inactivo' }}
                                </span>
                                <span v-if="alumnoConsulta.activo && alumnoConsulta.asistio_hoy" class="badge badge-emerald text-[10px]">
                                    Asistió hoy ({{ alumnoConsulta.hora_asistencia_hoy }})
                                </span>
                                <span v-else-if="alumnoConsulta.activo" class="badge badge-amber text-[10px]">
                                    Pendiente hoy
                                </span>
                            </div>
                        </div>
                    </div>

                    <button type="button" class="btn-icon shrink-0" aria-label="Cerrar ficha" @click="cerrarFichaAlumno">
                        <AppIcon name="x" size="w-5 h-5" />
                    </button>
                </div>

                <div class="p-5 sm:p-6 overflow-y-auto custom-scroll flex-1 space-y-5">
                    <!-- Datos académicos y personales -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-400">Nivel / Grado / Grupo</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 mt-0.5 block">
                                {{ alumnoConsulta.nivel_educativo || 'Sin definir' }}
                                <template v-if="alumnoConsulta.grado || alumnoConsulta.grupo">
                                    · {{ alumnoConsulta.grado }} {{ alumnoConsulta.grupo }}
                                </template>
                            </span>
                        </div>
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-400">CURP / Sexo / Edad</span>
                            <span class="font-mono font-bold text-slate-800 dark:text-slate-100 mt-0.5 block">
                                {{ alumnoConsulta.curp || 'Sin CURP' }} · {{ alumnoConsulta.sexo }}
                                <template v-if="alumnoConsulta.edad !== null && alumnoConsulta.edad !== undefined">
                                    · {{ alumnoConsulta.edad }} años
                                </template>
                            </span>
                        </div>
                        <div class="sm:col-span-2 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-400">Diagnóstico / Observaciones</span>
                            <span class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5 block">
                                {{ alumnoConsulta.discapacidad || 'Sin diagnóstico registrado' }}
                            </span>
                            <p v-if="alumnoConsulta.comentarios" class="text-slate-500 dark:text-slate-400 mt-1">
                                {{ alumnoConsulta.comentarios }}
                            </p>
                        </div>

                        <div class="sm:col-span-2 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300">Última asistencia</span>
                            <span class="font-mono font-bold text-slate-800 dark:text-slate-100 mt-0.5 block tabular-nums">
                                <template v-if="alumnoConsulta.asistio_hoy">
                                    Hoy · {{ alumnoConsulta.hora_asistencia_hoy }}
                                </template>
                                <template v-else-if="alumnoConsulta.ultima_asistencia">
                                    {{ alumnoConsulta.ultima_asistencia }}
                                </template>
                                <template v-else>Sin registros aún</template>
                            </span>
                        </div>
                    </div>

                    <!-- Tutores vinculados -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h4 class="font-display font-black text-sm text-[#231A14] dark:text-[#FFF8F5]">
                                Tutores vinculados ({{ (alumnoConsulta.tutores ?? []).length }})
                            </h4>
                            <Link href="/tutores" class="text-xs font-bold text-[#006A6A] dark:text-[#9FF1F0] hover:underline">
                                Ir a directorio de tutores
                            </Link>
                        </div>

                        <div v-if="(alumnoConsulta.tutores ?? []).length > 0" class="space-y-2">
                            <div
                                v-for="t in alumnoConsulta.tutores"
                                :key="t.id"
                                class="p-3 rounded-2xl border border-slate-200/70 dark:border-white/10 bg-white dark:bg-slate-800/50 flex items-center justify-between gap-3"
                            >
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-xs text-slate-800 dark:text-slate-100 uppercase">
                                            {{ t.nombre_completo }}
                                        </span>
                                        <span v-if="t.es_tutor_principal" class="badge badge-blue text-[10px]">Principal</span>
                                        <span class="badge badge-slate text-[10px]">{{ t.parentesco }}</span>
                                    </div>
                                    <p class="text-[11px] font-mono text-slate-600 dark:text-slate-300 mt-0.5">
                                        {{ t.telefono || 'Sin teléfono' }} · {{ t.autorizado_recoger ? 'Autorizado a recoger' : 'Solo contacto' }}
                                    </p>
                                </div>
                                <div v-if="permisosPerfil.tutores_actualizar" class="flex items-center gap-1.5 shrink-0">
                                    <template v-if="confirmandoDesvincularId === t.id">
                                        <button
                                            type="button"
                                            class="btn-danger text-xs min-h-[38px] px-2.5 py-1"
                                            @click="desvincularTutorDesdeFicha(t.id)"
                                        >
                                            Quitar
                                        </button>
                                        <button
                                            type="button"
                                            class="btn-ghost text-xs min-h-[38px] px-2.5 py-1"
                                            @click="confirmandoDesvincularId = null"
                                        >
                                            No
                                        </button>
                                    </template>
                                    <button
                                        v-else
                                        type="button"
                                        class="btn-icon shrink-0 text-rose-600 dark:text-rose-400"
                                        :aria-label="`Desvincular a ${t.nombre_completo}`"
                                        title="Desvincular tutor"
                                        @click="confirmandoDesvincularId = t.id"
                                    >
                                        <AppIcon name="unlink" size="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>
                        <p v-else class="text-xs text-slate-600 dark:text-slate-300">
                            Este alumno aún no tiene tutores vinculados.
                        </p>

                        <!-- Vincular tutor existente sin fusionar personas -->
                        <form
                            v-if="permisosPerfil.tutores_actualizar && tutoresDisponibles.length > 0"
                            class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-white/10 space-y-3"
                            @submit.prevent="vincularTutorDesdeFicha"
                        >
                            <p class="text-xs font-bold text-[#231A14] dark:text-[#FFF8F5] flex items-center gap-1.5">
                                <AppIcon name="link" size="w-3.5 h-3.5 text-[#006A6A] dark:text-[#9FF1F0]" />
                                <span>Vincular tutor registrado</span>
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <select
                                    v-model="formVinculo.tutor_id"
                                    aria-label="Seleccionar tutor para vincular"
                                    class="input-premium text-xs"
                                    required
                                >
                                    <option value="">Selecciona tutor...</option>
                                    <option v-for="td in tutoresDisponibles" :key="td.id" :value="td.id">
                                        {{ td.nombre_completo }} ({{ td.telefono || 'Sin tel.' }})
                                    </option>
                                </select>
                                <input
                                    v-model="formVinculo.parentesco"
                                    type="text"
                                    aria-label="Parentesco del tutor"
                                    class="input-premium text-xs"
                                    placeholder="Parentesco (Ej. Madre, Padre)"
                                />
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-4 text-xs text-slate-600 dark:text-slate-300">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                        <input v-model="formVinculo.es_tutor_principal" type="checkbox" class="rounded border-slate-300" />
                                        <span>Tutor principal</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                        <input v-model="formVinculo.autorizado_recoger" type="checkbox" class="rounded border-slate-300" />
                                        <span>Autorizado a recoger</span>
                                    </label>
                                </div>
                                <button type="submit" class="btn-secondary text-xs py-1.5">
                                    Guardar vínculo
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Accesos rápidos autorizados (únicos y con filtros exactos) -->
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200/70 dark:border-white/[0.08]">
                        <div class="flex flex-wrap gap-2">
                            <Link
                                v-if="permisosPerfil.credenciales_generar && alumnoConsulta.activo"
                                :href="`/credenciales?filtro=alumnos&busqueda=${encodeURIComponent(alumnoConsulta.matricula)}`"
                                class="btn-secondary text-xs"
                            >
                                <AppIcon name="id-card" size="w-4 h-4" />
                                <span>Credencial QR</span>
                            </Link>
                            <Link
                                v-if="permisosPerfil.expedientes_consultar"
                                :href="`/expedientes?busqueda=${encodeURIComponent(alumnoConsulta.matricula)}`"
                                class="btn-secondary text-xs"
                            >
                                <AppIcon name="folder" size="w-4 h-4" />
                                <span>Expedientes privados ({{ alumnoConsulta.expedientes_count ?? 0 }})</span>
                            </Link>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                v-if="permisosPerfil.alumnos_actualizar"
                                type="button"
                                class="btn-premium text-xs"
                                @click="abrirModalEditar(alumnoConsulta)"
                            >
                                <AppIcon name="edit" size="w-4 h-4" />
                                <span>Editar</span>
                            </button>
                            <button type="button" class="btn-ghost text-xs" @click="cerrarFichaAlumno">
                                Cerrar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Registrar / Editar Alumno -->
        <div
            v-if="modalAbierto"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            :aria-label="modoEdicion ? 'Editar expediente de alumno' : 'Registrar nuevo alumno'"
        >
            <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="modalAbierto = false"></div>

            <div class="relative w-full max-w-2xl bg-[#FFFDFB] dark:bg-[#1F1814] rounded-3xl shadow-2xl border border-[#E0BFB9]/80 dark:border-white/10 overflow-hidden z-10 max-h-[90vh] flex flex-col">
                <div class="h-1.5 w-full bg-gradient-to-r from-[#B83B2A] via-[#D99B26] to-[#006A6A]"></div>

                <div class="p-5 sm:p-6 border-b border-[#E0BFB9]/60 dark:border-white/[0.08] flex justify-between items-center bg-[#F5EFE4]/50 dark:bg-[#2B211B]/50 shrink-0">
                    <div>
                        <h3 class="font-display font-black text-lg text-[#231A14] dark:text-[#FFF8F5]">
                            {{ modoEdicion ? 'Editar Expediente de Alumno' : 'Registrar Nuevo Alumno' }}
                        </h3>
                        <p v-if="modoEdicion" class="text-xs text-[#006A6A] dark:text-[#9FF1F0] font-mono font-bold mt-0.5">
                            Matrícula: {{ matriculaSeleccionada }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="btn-icon"
                        aria-label="Cerrar ventana"
                        @click="modalAbierto = false"
                    >
                        <AppIcon name="x" size="w-5 h-5" />
                    </button>
                </div>

                <form class="p-5 sm:p-6 overflow-y-auto custom-scroll flex-1 space-y-4" @submit.prevent="guardarAlumno">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div v-if="!modoEdicion">
                            <label for="alumno-matricula" class="field-label">Matrícula *</label>
                            <input
                                id="alumno-matricula"
                                v-model="form.matricula"
                                type="text"
                                class="input-premium w-full font-mono"
                                placeholder="Ej. 001-PRI"
                                required
                            />
                            <p v-if="form.errors.matricula" class="field-error">{{ form.errors.matricula }}</p>
                        </div>

                        <div v-else>
                            <label for="alumno-activo" class="field-label">Estado en el padrón</label>
                            <select id="alumno-activo" v-model="form.activo" class="input-premium w-full">
                                <option :value="true">Activo (habilitado para asistencia y QR)</option>
                                <option :value="false">Inactivo / Baja (excluido de asistencia)</option>
                            </select>
                        </div>

                        <div>
                            <label for="alumno-nombre" class="field-label">Nombres *</label>
                            <input
                                id="alumno-nombre"
                                v-model="form.nombre"
                                type="text"
                                class="input-premium w-full uppercase"
                                placeholder="Ej. MATEO"
                                required
                            />
                            <p v-if="form.errors.nombre" class="field-error">{{ form.errors.nombre }}</p>
                        </div>

                        <div>
                            <label for="alumno-apellido" class="field-label">Apellidos *</label>
                            <input
                                id="alumno-apellido"
                                v-model="form.apellido"
                                type="text"
                                class="input-premium w-full uppercase"
                                placeholder="Ej. LÓPEZ RIVERA"
                                required
                            />
                            <p v-if="form.errors.apellido" class="field-error">{{ form.errors.apellido }}</p>
                        </div>

                        <div>
                            <label for="alumno-curp" class="field-label">CURP</label>
                            <input
                                id="alumno-curp"
                                v-model="form.curp"
                                type="text"
                                maxlength="18"
                                class="input-premium w-full uppercase font-mono"
                                placeholder="18 caracteres"
                            />
                            <p v-if="form.errors.curp" class="field-error">{{ form.errors.curp }}</p>
                        </div>

                        <div>
                            <label for="alumno-sexo" class="field-label">Sexo</label>
                            <select id="alumno-sexo" v-model="form.sexo" class="input-premium w-full">
                                <option value="M">Masculino</option>
                                <option value="F">Femenino</option>
                            </select>
                        </div>

                        <div>
                            <label for="alumno-nivel" class="field-label">Nivel Educativo</label>
                            <select id="alumno-nivel" v-model="form.nivel_educativo" class="input-premium w-full">
                                <option value="">Seleccione nivel...</option>
                                <option value="Preescolar">Preescolar</option>
                                <option value="Primaria">Primaria</option>
                                <option value="Secundaria">Secundaria</option>
                                <option value="Formación Laboral">Formación Laboral</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label for="alumno-grado" class="field-label">Grado</label>
                                <input id="alumno-grado" v-model="form.grado" type="text" class="input-premium w-full" placeholder="Ej. 1, 2" />
                            </div>
                            <div>
                                <label for="alumno-grupo" class="field-label">Grupo</label>
                                <input id="alumno-grupo" v-model="form.grupo" type="text" class="input-premium w-full uppercase" placeholder="Ej. A, B" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label for="alumno-nacimiento" class="field-label">Nacimiento</label>
                                <input id="alumno-nacimiento" v-model="form.fecha_nacimiento" type="date" class="input-premium w-full" />
                            </div>
                            <div>
                                <label for="alumno-edad" class="field-label">Edad</label>
                                <input id="alumno-edad" v-model="form.edad" type="number" min="0" max="99" class="input-premium w-full" placeholder="Años" />
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="alumno-discapacidad" class="field-label">Discapacidad / Diagnóstico</label>
                            <input
                                id="alumno-discapacidad"
                                v-model="form.discapacidad"
                                type="text"
                                class="input-premium w-full"
                                placeholder="Ej. Autismo, Motriz, Intelectual..."
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label for="alumno-comentarios" class="field-label">Observaciones</label>
                            <textarea
                                id="alumno-comentarios"
                                v-model="form.comentarios"
                                rows="2"
                                class="input-premium w-full resize-none"
                                placeholder="Notas pedagógicas o de atención..."
                            ></textarea>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="alumno-foto" class="field-label">Fotografía privada del alumno (JPG/PNG/WEBP, máx. 2 MB)</label>
                            <input
                                id="alumno-foto"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="input-premium w-full file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#E6F8F7] file:text-[#004F50] cursor-pointer"
                                @change="handleFotoChange"
                            />
                            <p v-if="form.errors.foto_perfil" class="field-error">{{ form.errors.foto_perfil }}</p>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-3">
                        <button type="button" class="btn-ghost" @click="modalAbierto = false">
                            Cancelar
                        </button>
                        <button type="submit" :disabled="form.processing" class="btn-premium">
                            <span>{{ form.processing ? 'Guardando...' : modoEdicion ? 'Guardar Cambios' : 'Registrar Alumno' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
