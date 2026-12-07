<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import BeadDownloadButton from '@/Components/BeadDownloadButton.vue';
import Pagination from '@/Components/Pagination.vue';
import SkeletonLoader from '@/Components/SkeletonLoader.vue';
import { useCountUp } from '@/composables/useCountUp';
import AppShell from '@/Layouts/AppShell.vue';

const props = defineProps({
    registros: {
        type: Object,
        required: true,
    },
    fechaFiltro: {
        type: String,
        required: true,
    },
    busquedaActual: {
        type: String,
        default: '',
    },
    rolActual: {
        type: String,
        default: 'Todos',
    },
    estadisticas: {
        type: Object,
        required: true,
    },
    puedeVerPersonal: {
        type: Boolean,
        default: false,
    },
});

const fecha = ref(props.fechaFiltro);
const busqueda = ref(props.busquedaActual);
const rol = ref(props.rolActual);
const cargandoHistorial = ref(false);
let debounce = null;

onUnmounted(() => {
    if (debounce) clearTimeout(debounce);
});

const totalAnimado = useCountUp(() => props.estadisticas?.total ?? 0, 300);
const alumnosAnimado = useCountUp(() => props.estadisticas?.Alumno ?? 0, 300);
const tutoresAnimado = useCountUp(() => props.estadisticas?.Tutor ?? 0, 300);
const personalAnimado = useCountUp(() => props.estadisticas?.Personal ?? 0, 300);

const fechaIsoLocal = (diasDesfase = 0) => {
    const base = new Date();
    base.setDate(base.getDate() + diasDesfase);
    const partes = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'America/Mexico_City',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(base);
    return partes;
};

const hoyIso = computed(() => fechaIsoLocal(0));
const ayerIso = computed(() => fechaIsoLocal(-1));

const moverFecha = (dias) => {
    const [anio, mes, dia] = String(fecha.value || hoyIso.value)
        .split('-')
        .map(Number);
    const d = new Date(Date.UTC(anio, (mes || 1) - 1, dia || 1));
    d.setUTCDate(d.getUTCDate() + dias);
    fecha.value = d.toISOString().slice(0, 10);
};

const fechaLegible = computed(() => {
    if (!fecha.value) return '';
    const [anio, mes, dia] = String(fecha.value).split('-').map(Number);
    if (!anio || !mes || !dia) return fecha.value;
    const d = new Date(anio, mes - 1, dia, 12, 0, 0);
    const texto = d.toLocaleDateString('es-MX', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
    return texto.charAt(0).toUpperCase() + texto.slice(1);
});

const aplicarFiltros = () => {
    router.get(
        '/historial',
        {
            fecha: fecha.value,
            rol: rol.value,
            ...(busqueda.value.trim() !== '' ? { busqueda: busqueda.value.trim() } : {}),
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                cargandoHistorial.value = true;
            },
            onFinish: () => {
                cargandoHistorial.value = false;
            },
        }
    );
};

watch([fecha, rol], aplicarFiltros);
watch(busqueda, () => {
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(aplicarFiltros, 280);
});

const limpiarFiltros = () => {
    fecha.value = hoyIso.value;
    rol.value = 'Todos';
    busqueda.value = '';
};

const opcionesRol = computed(() =>
    props.puedeVerPersonal ? ['Todos', 'Alumno', 'Tutor', 'Personal'] : ['Todos', 'Alumno', 'Tutor']
);

const badgeRol = (tipo) => {
    if (tipo === 'Alumno') return 'badge badge-blue';
    if (tipo === 'Tutor') return 'badge badge-amber';
    return 'badge badge-slate';
};

const urlExportarCsv = () => {
    const params = new URLSearchParams({
        fecha: fecha.value,
        rol: rol.value,
    });
    if (busqueda.value.trim() !== '') {
        params.set('busqueda', busqueda.value.trim());
    }
    return `/historial/exportar-csv?${params.toString()}`;
};
</script>

<template>
    <div>
        <Head title="Historial de Asistencias" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Historial de Asistencias
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            {{ fechaLegible }} · Consulta por jornada escolar y exportación CSV.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                        <Link href="/estadisticas" class="btn-ghost text-xs">
                            <AppIcon name="chart-bar" size="w-4 h-4" />
                            <span>Estadísticas</span>
                        </Link>
                        <BeadDownloadButton
                            :href="urlExportarCsv()"
                            :filename="`historial_asistencias_${fecha}.csv`"
                            label="Exportar CSV"
                            done-label="CSV listo"
                            accent="emerald"
                            size="sm"
                        />
                    </div>
                </div>

                <!-- Tarjetas KPI interactivas (filtran por perfil con 1 clic) -->
                <div :class="puedeVerPersonal ? 'grid grid-cols-2 lg:grid-cols-4 gap-4' : 'grid grid-cols-1 sm:grid-cols-3 gap-4'">
                    <button
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="rol === 'Todos' ? 'ring-2 ring-sky-500/40 border-sky-400 dark:border-sky-500/60' : 'hover:border-sky-300 dark:hover:border-sky-500/40'"
                        @click="rol = 'Todos'"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total del día</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-sky-600 dark:text-sky-400 tabular-nums mt-1">
                            {{ totalAnimado }}
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Ver todos los perfiles</p>
                    </button>

                    <button
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="rol === 'Alumno' ? 'ring-2 ring-emerald-500/40 border-emerald-400 dark:border-emerald-500/60' : 'hover:border-emerald-300 dark:hover:border-emerald-500/40'"
                        @click="rol = 'Alumno'"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Alumnos</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-emerald-600 dark:text-emerald-400 tabular-nums mt-1">
                            {{ alumnosAnimado }}
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Filtrar alumnos</p>
                    </button>

                    <button
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="rol === 'Tutor' ? 'ring-2 ring-amber-500/40 border-amber-400 dark:border-amber-500/60' : 'hover:border-amber-300 dark:hover:border-amber-500/40'"
                        @click="rol = 'Tutor'"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tutores</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-amber-600 dark:text-amber-400 tabular-nums mt-1">
                            {{ tutoresAnimado }}
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Filtrar tutores y juntas</p>
                    </button>

                    <button
                        v-if="puedeVerPersonal"
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="rol === 'Personal' ? 'ring-2 ring-slate-500/40 border-slate-400 dark:border-slate-500/60' : 'hover:border-slate-300 dark:hover:border-slate-500/40'"
                        @click="rol = 'Personal'"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Personal</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-slate-800 dark:text-slate-200 tabular-nums mt-1">
                            {{ personalAnimado }}
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Filtrar personal</p>
                    </button>
                </div>

                <section class="premium-card-static overflow-hidden">
                    <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] space-y-3 bg-slate-50/60 dark:bg-slate-900/40">
                        <div class="flex flex-col lg:flex-row gap-3 lg:items-center justify-between">
                            <!-- Navegación rápida de fecha -->
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="inline-flex items-center rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800/80 p-1">
                                    <button
                                        type="button"
                                        class="min-w-[36px] min-h-[36px] rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 font-bold cursor-pointer transition-colors"
                                        aria-label="Día anterior"
                                        title="Día anterior"
                                        @click="moverFecha(-1)"
                                    >
                                        ‹
                                    </button>
                                    <input
                                        v-model="fecha"
                                        type="date"
                                        aria-label="Fecha escolar"
                                        class="bg-transparent border-0 px-2 py-1 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:outline-none tabular-nums"
                                    />
                                    <button
                                        type="button"
                                        class="min-w-[36px] min-h-[36px] rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 font-bold cursor-pointer transition-colors"
                                        aria-label="Día siguiente"
                                        title="Día siguiente"
                                        @click="moverFecha(1)"
                                    >
                                        ›
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    :class="fecha === hoyIso ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                    @click="fecha = hoyIso"
                                >
                                    Hoy
                                </button>
                                <button
                                    type="button"
                                    :class="fecha === ayerIso ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                    @click="fecha = ayerIso"
                                >
                                    Ayer
                                </button>
                            </div>

                            <!-- Buscador con botón limpiar -->
                            <div class="relative w-full lg:w-80">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <AppIcon name="search" size="w-4 h-4" />
                                </span>
                                <input
                                    v-model="busqueda"
                                    type="search"
                                    aria-label="Buscar en historial por nombre o ID"
                                    placeholder="Buscar por nombre o ID..."
                                    class="input-premium w-full pl-10 pr-9 py-2 text-xs"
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

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-for="opcion in opcionesRol"
                                    :key="opcion"
                                    type="button"
                                    :class="rol === opcion ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                    @click="rol = opcion"
                                >
                                    {{ opcion === 'Todos' ? 'Todos' : opcion === 'Alumno' ? 'Alumnos' : opcion === 'Tutor' ? 'Tutores' : 'Personal' }}
                                </button>
                            </div>

                            <span class="text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                                {{ registros.total ?? registros.data.length }} registros mostrados
                            </span>
                        </div>
                    </div>

                    <div class="hidden md:block overflow-x-auto">
                        <table class="table-premium">
                            <thead>
                                <tr>
                                    <th>Hora</th>
                                    <th>Rol</th>
                                    <th>Identificador</th>
                                    <th>Persona</th>
                                    <th>Modo</th>
                                    <th>Detalle / Junta</th>
                                </tr>
                            </thead>
                            <TransitionGroup name="list-row" tag="tbody">
                                <tr v-for="reg in registros.data" :key="reg.id">
                                    <td class="font-mono font-bold text-xs text-emerald-700 dark:text-emerald-400 tabular-nums">
                                        {{ reg.hora_escolar }}
                                    </td>
                                    <td>
                                        <span :class="badgeRol(reg.rol)">
                                            {{ reg.rol }}
                                        </span>
                                    </td>
                                    <td class="font-mono text-xs text-sky-700 dark:text-sky-400 font-bold">
                                        {{ reg.identificador }}
                                    </td>
                                    <td class="font-bold text-xs uppercase text-slate-800 dark:text-slate-100">
                                        {{ reg.nombre_completo }}
                                    </td>
                                    <td>
                                        <span
                                            class="px-2 py-0.5 rounded-md text-[10px] font-bold"
                                            :class="
                                                reg.modo_registro === 'MANUAL'
                                                    ? 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'
                                                    : 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                            "
                                        >
                                            {{ reg.modo_registro }}
                                        </span>
                                    </td>
                                    <td class="text-xs text-slate-600 dark:text-slate-300">
                                        <span
                                            v-if="reg.evento"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-semibold text-[11px]"
                                        >
                                            <AppIcon name="calendar" size="w-3 h-3" />
                                            <span>{{ reg.evento }}</span>
                                        </span>
                                        <span v-else>{{ reg.alumno_relacionado || 'Pase diario' }}</span>
                                    </td>
                                </tr>
                                <tr v-if="registros.data.length === 0" key="empty-historial">
                                    <td colspan="6" class="py-12 text-center">
                                        <p class="font-bold text-sm text-slate-700 dark:text-slate-200">
                                            Sin asistencias para esta fecha y filtros
                                        </p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                            Prueba cambiando de día escolar o restableciendo los filtros.
                                        </p>
                                        <div class="mt-4 flex justify-center gap-2">
                                            <button
                                                v-if="fecha !== hoyIso || rol !== 'Todos' || busqueda.trim() !== ''"
                                                type="button"
                                                class="btn-ghost text-xs"
                                                @click="limpiarFiltros"
                                            >
                                                Ir a hoy y limpiar filtros
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </TransitionGroup>
                        </table>
                        <SkeletonLoader :show="cargandoHistorial" variant="table" :rows="4" :delay-ms="150" />
                    </div>

                    <div v-auto-animate class="md:hidden divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <article v-for="reg in registros.data" :key="reg.id" class="p-4 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <span :class="badgeRol(reg.rol)">{{ reg.rol }}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-[10px] font-bold text-slate-600 dark:text-slate-300">
                                        {{ reg.modo_registro }}
                                    </span>
                                </div>
                                <span class="font-mono text-xs font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">
                                    {{ reg.hora_escolar }}
                                </span>
                            </div>
                            <p class="font-bold text-sm uppercase text-slate-900 dark:text-white">{{ reg.nombre_completo }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                ID: <span class="font-mono font-bold text-sky-700 dark:text-sky-400">{{ reg.identificador }}</span>
                                <template v-if="reg.evento"> · Junta: <strong class="text-emerald-700 dark:text-emerald-300">{{ reg.evento }}</strong></template>
                                <template v-else-if="reg.alumno_relacionado"> · {{ reg.alumno_relacionado }}</template>
                            </p>
                        </article>

                        <div v-if="registros.data.length === 0" class="p-8 text-center space-y-3">
                            <p class="text-sm font-bold text-slate-700 dark:text-slate-200">
                                Sin asistencias para esta fecha
                            </p>
                            <button
                                v-if="fecha !== hoyIso || rol !== 'Todos' || busqueda.trim() !== ''"
                                type="button"
                                class="btn-ghost text-xs"
                                @click="limpiarFiltros"
                            >
                                Ir a hoy y limpiar filtros
                            </button>
                        </div>
                    </div>

                    <div v-if="registros.links && registros.links.length > 3" class="p-4 border-t border-slate-200/70 dark:border-white/[0.08]">
                        <Pagination :links="registros.links" />
                    </div>
                </section>
            </div>
        </AppShell>
    </div>
</template>
