<script setup>
import { computed } from 'vue';

const props = defineProps({
    kpis: {
        type: Object,
        required: true,
    },
    graficaDias: {
        type: Array,
        default: () => [],
    },
    graficaRoles: {
        type: Array,
        default: () => [],
    },
    participacionEventos: {
        type: Array,
        default: () => [],
    },
    rankingTutores: {
        type: Array,
        default: () => [],
    },
    periodoLabel: {
        type: String,
        default: 'últimas 7 jornadas con actividad',
    },
    emisorNombre: {
        type: String,
        default: 'Dirección Escolar',
    },
    emisorRol: {
        type: String,
        default: 'Director',
    },
    barChartImg: {
        type: String,
        default: '',
    },
    doughnutChartImg: {
        type: String,
        default: '',
    },
    fechaEmision: {
        type: String,
        default: '',
    },
    folio: {
        type: String,
        default: '',
    },
});

const totalAccesosPeriodo = computed(() =>
    props.graficaDias.reduce((acc, item) => acc + (Number(item.total) || 0), 0)
);

const totalRoles = computed(() =>
    props.graficaRoles.reduce((acc, item) => acc + (Number(item.total) || 0), 0)
);
</script>

<template>
    <article class="hidden print:block bg-white text-slate-900 font-sans">
        <!-- Membrete Oficial CAM #48 -->
        <header class="rounded-xl overflow-hidden border border-slate-200 mb-5 break-inside-avoid">
            <div class="bg-[#102944] text-white px-5 py-4 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3.5">
                    <img
                        src="/isotipo-cam.svg"
                        alt="Escudo CAM #48"
                        class="w-12 h-12 object-contain bg-white rounded-lg p-1 shrink-0"
                    />
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-sky-200">
                            Educación Especial · Nanchital, Veracruz
                        </p>
                        <h1 class="font-display text-lg font-bold tracking-tight text-white leading-tight mt-0.5">
                            Centro de Atención Múltiple #48 "Tonalpouhqui"
                        </h1>
                        <p class="text-[11px] text-slate-200 mt-0.5">
                            Reporte Ejecutivo de Estadísticas y Asistencia Escolar
                        </p>
                    </div>
                </div>

                <div class="text-right shrink-0">
                    <p class="text-[9px] font-semibold uppercase tracking-widest text-sky-200">Folio Institucional</p>
                    <p class="font-mono text-xs font-bold text-white mt-0.5">{{ folio }}</p>
                    <p class="text-[10px] text-slate-200 mt-1">{{ fechaEmision }}</p>
                </div>
            </div>
            <div class="h-1 bg-[#009FE3]"></div>
            <div class="bg-slate-50 px-5 py-2 flex items-center justify-between text-[11px] text-slate-600 border-t border-slate-200">
                <span><strong>Periodo analizado:</strong> {{ periodoLabel }}</span>
                <span><strong>Emitido por:</strong> {{ emisorNombre }} ({{ emisorRol }})</span>
            </div>
        </header>

        <!-- Banda de 4 Indicadores Ejecutivos -->
        <section class="grid grid-cols-4 gap-3 mb-5 break-inside-avoid">
            <div class="rounded-lg border border-slate-200 bg-white p-3">
                <p class="text-[9px] font-bold uppercase tracking-wider text-slate-500">Días con Actividad</p>
                <p class="font-display text-2xl font-bold text-[#102944] tabular-nums mt-1">{{ kpis.diasActivos }}</p>
                <p class="text-[10px] text-slate-500 mt-0.5">Jornadas escolares</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-3">
                <p class="text-[9px] font-bold uppercase tracking-wider text-slate-500">Asistencia Hoy</p>
                <p class="font-display text-2xl font-bold text-[#006894] tabular-nums mt-1">{{ kpis.promedioAsistenciaHoy }}%</p>
                <p class="text-[10px] text-slate-500 mt-0.5">{{ kpis.asistenciasHoy }} de {{ kpis.totalAlumnos }} alumnos</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-3">
                <p class="text-[9px] font-bold uppercase tracking-wider text-slate-500">Accesos Periodo</p>
                <p class="font-display text-2xl font-bold text-emerald-700 tabular-nums mt-1">{{ totalAccesosPeriodo }}</p>
                <p class="text-[10px] text-slate-500 mt-0.5">En {{ graficaDias.length }} jornadas</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-3">
                <p class="text-[9px] font-bold uppercase tracking-wider text-slate-500">Padrón Autorizado</p>
                <p class="font-display text-2xl font-bold text-slate-900 tabular-nums mt-1">{{ totalRoles }}</p>
                <p class="text-[10px] text-slate-500 mt-0.5">{{ kpis.tutoresInactivos }} tutores sin vínculo</p>
            </div>
        </section>

        <!-- Gráficas capturadas en alta resolución -->
        <section
            v-if="barChartImg || doughnutChartImg"
            class="grid grid-cols-12 gap-4 mb-5 break-inside-avoid"
        >
            <div v-if="barChartImg" class="col-span-7 rounded-lg border border-slate-200 bg-white p-3.5">
                <h2 class="font-display text-xs font-bold uppercase tracking-wide text-[#102944] mb-2">
                    Accesos Registrados por Jornada
                </h2>
                <img :src="barChartImg" alt="Gráfica de accesos por jornada" class="w-full h-44 object-contain" />
            </div>
            <div v-if="doughnutChartImg" class="col-span-5 rounded-lg border border-slate-200 bg-white p-3.5">
                <h2 class="font-display text-xs font-bold uppercase tracking-wide text-[#102944] mb-2">
                    Distribución por Rol
                </h2>
                <img :src="doughnutChartImg" alt="Gráfica de distribución por rol" class="w-full h-44 object-contain" />
            </div>
        </section>

        <!-- Tabla de Participación en Juntas y Eventos -->
        <section v-if="participacionEventos.length > 0" class="mb-5 break-inside-avoid">
            <h2 class="font-display text-xs font-bold uppercase tracking-wider text-[#102944] border-b-2 border-[#009FE3] pb-1 mb-2.5">
                Asistencia a Juntas y Eventos Escolares (Familias Únicas)
            </h2>
            <table class="w-full text-left border-collapse text-[11px]">
                <thead>
                    <tr class="bg-[#102944] text-white">
                        <th class="py-1.5 px-2.5 font-semibold">Evento</th>
                        <th class="py-1.5 px-2.5 font-semibold text-center">Fecha</th>
                        <th class="py-1.5 px-2.5 font-semibold text-right">Convocadas</th>
                        <th class="py-1.5 px-2.5 font-semibold text-right">Asistentes</th>
                        <th class="py-1.5 px-2.5 font-semibold text-center">Cumplimiento</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr
                        v-for="(ev, idx) in participacionEventos"
                        :key="ev.id"
                        :class="idx % 2 === 1 ? 'bg-slate-50' : 'bg-white'"
                    >
                        <td class="py-1.5 px-2.5 font-semibold text-slate-900">{{ ev.nombre }}</td>
                        <td class="py-1.5 px-2.5 text-center font-mono text-slate-600">{{ ev.fecha }}</td>
                        <td class="py-1.5 px-2.5 text-right font-mono">{{ ev.convocados }}</td>
                        <td class="py-1.5 px-2.5 text-right font-mono font-semibold">{{ ev.asistentes }}</td>
                        <td class="py-1.5 px-2.5 text-center font-mono font-bold">
                            <span
                                class="inline-block px-2 py-0.5 rounded text-[10px]"
                                :class="
                                    ev.porcentaje >= 80
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : ev.porcentaje >= 50
                                          ? 'bg-amber-100 text-amber-800'
                                          : 'bg-rose-100 text-rose-800'
                                "
                            >
                                {{ ev.porcentaje }}%
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- Tabla de Top Padres Comprometidos -->
        <section class="mb-6">
            <h2 class="font-display text-xs font-bold uppercase tracking-wider text-[#102944] border-b-2 border-[#009FE3] pb-1 mb-2.5">
                Top Padres y Tutores Comprometidos
            </h2>
            <table class="w-full text-left border-collapse text-[11px]">
                <thead>
                    <tr class="bg-[#102944] text-white">
                        <th class="py-1.5 px-2 font-semibold text-center w-12">Lugar</th>
                        <th class="py-1.5 px-2.5 font-semibold">Nombre del Tutor</th>
                        <th class="py-1.5 px-2.5 font-semibold">Contacto</th>
                        <th class="py-1.5 px-2.5 font-semibold">Alumno Vinculado</th>
                        <th class="py-1.5 px-2 font-semibold text-center w-20">Asistencias</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr
                        v-for="(tutor, idx) in rankingTutores"
                        :key="tutor.tutor_id ?? idx"
                        :class="idx % 2 === 1 ? 'bg-slate-50' : 'bg-white'"
                        class="break-inside-avoid"
                    >
                        <td class="py-1.5 px-2 text-center font-mono font-bold text-[#102944]">#{{ idx + 1 }}</td>
                        <td class="py-1.5 px-2.5 font-semibold text-slate-900 uppercase">{{ tutor.nombre_tutor }}</td>
                        <td class="py-1.5 px-2.5 font-mono text-slate-600">{{ tutor.telefono || 'Sin teléfono' }}</td>
                        <td class="py-1.5 px-2.5 text-slate-700 uppercase">{{ tutor.nombre_alumno }}</td>
                        <td class="py-1.5 px-2 text-center font-mono font-bold text-emerald-700">{{ tutor.asistencias }}</td>
                    </tr>
                    <tr v-if="rankingTutores.length === 0">
                        <td colspan="5" class="py-4 text-center text-slate-500">
                            Sin registros de participación de tutores en este periodo.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- Bloque oficial de firmas y pie institucional -->
        <footer class="pt-6 mt-6 border-t border-slate-200 break-inside-avoid">
            <div class="grid grid-cols-2 gap-12 pt-8 pb-4 text-center">
                <div>
                    <div class="border-t border-slate-400 pt-1.5 mx-6">
                        <p class="text-[11px] font-bold text-slate-900">{{ emisorNombre }}</p>
                        <p class="text-[10px] text-slate-500">Elaboró · {{ emisorRol }}</p>
                    </div>
                </div>
                <div>
                    <div class="border-t border-slate-400 pt-1.5 mx-6">
                        <p class="text-[11px] font-bold text-slate-900">Dirección Escolar</p>
                        <p class="text-[10px] text-slate-500">Vo. Bo. · CAM #48 Tonalpouhqui</p>
                    </div>
                </div>
            </div>
            <p class="text-[9px] text-center text-slate-400 mt-3">
                Documento generado por el sistema institucional FamilyLock CAM #48 · Uso interno confidencial · Folio {{ folio }}
            </p>
        </footer>
    </article>
</template>
