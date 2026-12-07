<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    ArcElement,
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    Title,
    Tooltip,
} from 'chart.js';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { Bar, Doughnut } from 'vue-chartjs';
import AppIcon from '@/Components/AppIcon.vue';
import BeadDownloadButton from '@/Components/BeadDownloadButton.vue';
import ReporteEjecutivoPrint from '@/Components/ReporteEjecutivoPrint.vue';
import SpotlightCard from '@/Components/SpotlightCard.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { prefersReducedMotion } from '@/utils/motionEngine';
import { capturarGraficaConFondoBlanco, generarExcelEjecutivo } from '@/utils/reportesEstadisticas';

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale, ArcElement);

const props = defineProps({
    kpis: {
        type: Object,
        default: () => ({
            diasActivos: 0,
            promedioAsistenciaHoy: 0,
            tutoresInactivos: 0,
            totalAlumnos: 0,
            asistenciasHoy: 0,
            totalRegistros: 0,
        }),
    },
    graficaDias: {
        type: Array,
        default: () => [],
    },
    graficaRoles: {
        type: Array,
        default: () => [],
    },
    rankingTutores: {
        type: Array,
        default: () => [],
    },
    participacionEventos: {
        type: Array,
        default: () => [],
    },
    filtros: {
        type: Object,
        default: () => ({ periodo: '7d' }),
    },
    puedeVerPersonal: {
        type: Boolean,
        default: false,
    },
});

const isDark = ref(false);
const exportandoExcel = ref(false);
const errorExcel = ref('');
const busquedaRanking = ref('');

let themeObserver = null;

onMounted(() => {
    isDark.value = document.documentElement.classList.contains('dark');
    themeObserver = new MutationObserver(() => {
        isDark.value = document.documentElement.classList.contains('dark');
    });
    themeObserver.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class'],
    });
});

onUnmounted(() => {
    if (themeObserver) {
        themeObserver.disconnect();
        themeObserver = null;
    }
});

const cambiarPeriodo = (periodo) => {
    router.get('/estadisticas', { periodo }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const totalRoles = computed(() =>
    props.graficaRoles.reduce((acc, item) => acc + (Number(item.total) || 0), 0)
);

const rankingFiltrado = computed(() => {
    const q = busquedaRanking.value.trim().toLowerCase();
    if (!q) return props.rankingTutores;
    return props.rankingTutores.filter(
        (t) =>
            String(t.nombre_tutor || '').toLowerCase().includes(q) ||
            String(t.telefono || '').toLowerCase().includes(q) ||
            String(t.nombre_alumno || '').toLowerCase().includes(q) ||
            String(t.matricula_alumno || '').toLowerCase().includes(q)
    );
});

const etiquetaPeriodo = computed(() => {
    if (props.filtros?.periodo === '14d') return 'últimas 14 jornadas con actividad';
    if (props.filtros?.periodo === '30d') return 'últimas 30 jornadas con actividad';
    return 'últimas 7 jornadas con actividad';
});

const page = usePage();
const usuarioEmisor = computed(() => page.props.auth?.user ?? { name: 'Dirección Escolar', role: 'Director' });
const barChartRef = ref(null);
const doughnutChartRef = ref(null);
const rolEnFoco = ref(null);
const pdfBarImg = ref('');
const pdfDoughnutImg = ref('');
const pdfFolio = ref('');
const pdfFechaEmision = ref('');
let barAnimacionInicialLista = false;
let barraActivaIdx = -1;

const coloresRol = {
    Alumnos: '#009FE3',
    Personal: '#A64B9D',
    Tutores: '#f59e0b',
};

const limpiarHoverBarras = () => {
    if (barraActivaIdx === -1) return;
    barraActivaIdx = -1;
    barChartRef.value?.chart?.update('active');
};

const limpiarHoverDona = () => {
    rolEnFoco.value = null;
};

// Gráfica 1: Barras (Accesos Registrados por Jornada) con entrada en cascada y enfoque interactivo
const barData = computed(() => ({
    labels: props.graficaDias.map((d) => d.dia),
    datasets: [
        {
            label: 'Accesos Registrados',
            data: props.graficaDias.map((d) => d.total),
            backgroundColor: (ctx) => {
                if (barraActivaIdx === -1) return '#009FE3';
                return ctx.dataIndex === barraActivaIdx ? '#006894' : 'rgba(0, 159, 227, 0.28)';
            },
            hoverBackgroundColor: '#006894',
            borderRadius: { topLeft: 10, topRight: 10, bottomLeft: 0, bottomRight: 0 },
            borderSkipped: 'bottom',
            borderWidth: 0,
            maxBarThickness: 46,
        },
    ],
}));

const barOptions = computed(() => {
    const sinMovimiento = prefersReducedMotion();
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
            mode: 'index',
            intersect: false,
        },
        onHover: (event, elements, chart) => {
            const canvas = event?.native?.target;
            if (canvas) {
                canvas.style.cursor = elements?.length ? 'pointer' : 'default';
            }
            const nextIdx = elements?.[0]?.index ?? -1;
            if (nextIdx !== barraActivaIdx) {
                barraActivaIdx = nextIdx;
                chart.update('active');
            }
        },
        animation: sinMovimiento
            ? false
            : {
                  duration: 680,
                  easing: 'easeOutQuart',
                  onComplete: () => {
                      barAnimacionInicialLista = true;
                  },
                  delay: (context) => {
                      if (
                          context.type === 'data' &&
                          context.mode === 'default' &&
                          !barAnimacionInicialLista
                      ) {
                          return context.dataIndex * 55;
                      }
                      return 0;
                  },
              },
        transitions: {
            active: {
                animation: {
                    duration: sinMovimiento ? 0 : 260,
                },
            },
            resize: {
                animation: {
                    duration: 0,
                },
            },
        },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: isDark.value ? 'rgba(15, 23, 42, 0.96)' : 'rgba(15, 23, 42, 0.94)',
                titleColor: '#f8fafc',
                bodyColor: '#e2e8f0',
                borderColor: 'rgba(255, 255, 255, 0.12)',
                borderWidth: 1,
                titleFont: { family: 'Bricolage Grotesque, Onest, system-ui, sans-serif', size: 13, weight: 'bold' },
                bodyFont: { family: 'Onest, system-ui, sans-serif', size: 12 },
                padding: 12,
                cornerRadius: 12,
                boxPadding: 6,
                displayColors: true,
                callbacks: {
                    title: (items) => {
                        const idx = items?.[0]?.dataIndex;
                        const item = idx !== undefined ? props.graficaDias[idx] : null;
                        return item ? `${item.dia} (${item.fecha})` : '';
                    },
                    label: (context) => {
                        const n = context.parsed.y ?? 0;
                        return ` ${n} ${n === 1 ? 'asistencia registrada' : 'asistencias registradas'}`;
                    },
                },
            },
        },
        scales: {
            y: {
                beginAtZero: true,
                grid: {
                    color: isDark.value ? 'rgba(255, 255, 255, 0.06)' : 'rgba(148, 163, 184, 0.18)',
                    tickLength: 0,
                },
                border: { display: false, dash: [4, 4] },
                ticks: {
                    font: { family: 'JetBrains Mono, ui-monospace, monospace', weight: '600', size: 11 },
                    color: isDark.value ? '#94a3b8' : '#64748b',
                    precision: 0,
                    padding: 8,
                },
            },
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: {
                    font: { family: 'JetBrains Mono, ui-monospace, monospace', weight: '600', size: 11 },
                    color: isDark.value ? '#94a3b8' : '#64748b',
                    padding: 6,
                },
            },
        },
    };
});

// Gráfica 2: Dona (Distribución por Rol) con bordes redondeados, empuje hover y centro reactivo
const doughnutData = computed(() => ({
    labels: props.graficaRoles.map((r) => r.tipo),
    datasets: [
        {
            data: props.graficaRoles.map((r) => r.total),
            backgroundColor: props.graficaRoles.map((r) => coloresRol[r.tipo] || '#94a3b8'),
            hoverOffset: 10,
            borderRadius: 8,
            spacing: 4,
            borderWidth: 2,
            borderColor: isDark.value ? '#141A26' : '#ffffff',
        },
    ],
}));

const doughnutOptions = computed(() => {
    const sinMovimiento = prefersReducedMotion();
    return {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '70%',
        layout: {
            padding: 8,
        },
        onHover: (event, elements) => {
            const canvas = event?.native?.target;
            if (canvas) {
                canvas.style.cursor = elements?.length ? 'pointer' : 'default';
            }
            const idx = elements?.[0]?.index;
            if (idx === undefined) {
                if (rolEnFoco.value !== null) {
                    rolEnFoco.value = null;
                }
                return;
            }
            const item = props.graficaRoles[idx];
            if (!item) return;
            if (rolEnFoco.value?.tipo === item.tipo) return;
            const total = totalRoles.value || 1;
            const pct = ((Number(item.total) / total) * 100).toFixed(0);
            rolEnFoco.value = {
                tipo: item.tipo,
                total: item.total,
                porcentaje: `${pct}%`,
                color: coloresRol[item.tipo] || '#009FE3',
            };
        },
        animation: sinMovimiento
            ? false
            : {
                  animateRotate: true,
                  animateScale: false,
                  duration: 780,
                  easing: 'easeOutQuart',
              },
        transitions: {
            active: {
                animation: {
                    duration: sinMovimiento ? 0 : 280,
                },
            },
            resize: {
                animation: {
                    duration: 0,
                },
            },
        },
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    usePointStyle: true,
                    pointStyle: 'circle',
                    padding: 16,
                    font: { family: 'Onest, system-ui, sans-serif', weight: '600', size: 12 },
                    color: isDark.value ? '#cbd5e1' : '#475569',
                },
            },
            tooltip: {
                backgroundColor: isDark.value ? 'rgba(15, 23, 42, 0.96)' : 'rgba(15, 23, 42, 0.94)',
                titleColor: '#f8fafc',
                bodyColor: '#e2e8f0',
                borderColor: 'rgba(255, 255, 255, 0.12)',
                borderWidth: 1,
                bodyFont: { family: 'Onest, system-ui, sans-serif', size: 12, weight: '600' },
                padding: 12,
                cornerRadius: 12,
                boxPadding: 6,
                callbacks: {
                    label: (context) => {
                        const label = context.label || '';
                        const val = Number(context.raw) || 0;
                        const total = context.dataset.data.reduce((a, b) => a + (Number(b) || 0), 0);
                        const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                        return ` ${label}: ${val} (${pct}%)`;
                    },
                },
            },
        },
    };
});

const capturarGraficasEjecutivas = () => {
    const barCanvas = barChartRef.value?.chart?.canvas ?? null;
    const donutCanvas = doughnutChartRef.value?.chart?.canvas ?? null;
    return {
        barChartImg: capturarGraficaConFondoBlanco(barCanvas),
        doughnutChartImg: capturarGraficaConFondoBlanco(donutCanvas),
    };
};

const exportarPDF = async () => {
    const ahora = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    pdfFolio.value = `CAM48-EST-${ahora.getFullYear()}${pad(ahora.getMonth() + 1)}${pad(ahora.getDate())}`;
    pdfFechaEmision.value = ahora.toLocaleString('es-MX', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    });

    const { barChartImg, doughnutChartImg } = capturarGraficasEjecutivas();
    pdfBarImg.value = barChartImg || '';
    pdfDoughnutImg.value = doughnutChartImg || '';

    await nextTick();
    window.requestAnimationFrame(() => {
        window.print();
    });
};

/**
 * Carga diferida (lazy dynamic import) de exceljs dentro de `generarExcelEjecutivo`:
 * genera libro institucional de 4 hojas con escudo, gráficas HD y fórmulas reales.
 */
const exportarExcel = async (reportProgress = () => {}) => {
    if (exportandoExcel.value) return;
    exportandoExcel.value = true;
    errorExcel.value = '';

    try {
        const { barChartImg, doughnutChartImg } = capturarGraficasEjecutivas();
        await generarExcelEjecutivo({
            kpis: props.kpis,
            graficaDias: props.graficaDias,
            graficaRoles: props.graficaRoles,
            participacionEventos: props.participacionEventos,
            rankingTutores: props.rankingTutores,
            periodoLabel: etiquetaPeriodo.value,
            emisorNombre: usuarioEmisor.value.name || 'Dirección Escolar',
            emisorRol: usuarioEmisor.value.role || 'Director',
            barChartImg,
            doughnutChartImg,
            onProgress: reportProgress,
        });
    } catch {
        errorExcel.value = 'No se pudo generar el archivo Excel en este navegador.';
    } finally {
        exportandoExcel.value = false;
    }
};
</script>

<template>
    <div>
        <Head title="Estadísticas y Análisis" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto print:hidden">
                <div
                    v-if="errorExcel"
                    role="alert"
                    class="mb-4 p-3 rounded-2xl bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/30 text-xs font-semibold text-rose-700 dark:text-rose-300"
                >
                    {{ errorExcel }}
                </div>

                <!-- Encabezado v1.4.9 -->
                <div class="mb-8 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 no-print">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight leading-tight">
                            Análisis Estadístico
                        </h1>
                        <p class="text-slate-500 dark:text-slate-400 text-xs sm:text-sm font-normal mt-1">
                            Monitoreo del flujo escolar, tendencias e indicadores de asistencia en tiempo real.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="flex items-center gap-1.5" role="group" aria-label="Periodo de jornadas">
                            <button
                                v-for="opcion in [
                                    { id: '7d', label: '7 jornadas' },
                                    { id: '14d', label: '14 jornadas' },
                                    { id: '30d', label: '30 jornadas' },
                                ]"
                                :key="opcion.id"
                                type="button"
                                :class="filtros.periodo === opcion.id ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                @click="cambiarPeriodo(opcion.id)"
                            >
                                {{ opcion.label }}
                            </button>
                        </div>

                        <button
                            type="button"
                            class="btn-secondary text-xs"
                            title="Imprimir o guardar reporte estadístico en PDF"
                            @click="exportarPDF"
                        >
                            <AppIcon name="printer" size="w-4 h-4 text-rose-500" />
                            <span>Exportar a PDF</span>
                        </button>
                    </div>
                </div>

                <!-- 3 Tarjetas KPI con ReactBits Spotlight Card -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-8">
                    <SpotlightCard as="article" class="kpi-card group">
                        <div class="flex-1 min-w-0 pr-3 relative z-10">
                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 tracking-wide uppercase">
                                Días con Actividad
                            </p>
                            <h2 class="kpi-number text-emerald-600 dark:text-emerald-400">
                                {{ kpis.diasActivos }}
                            </h2>
                            <div class="flex items-center gap-1.5 mt-2">
                                <span class="inline-block w-2 h-2 rounded-full bg-emerald-500"></span>
                                <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                    Jornadas escolares
                                </span>
                            </div>
                        </div>
                        <div class="kpi-icon relative z-10 bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-500/25 shadow-sm">
                            <AppIcon name="calendar" size="w-6 h-6" />
                        </div>
                    </SpotlightCard>

                    <SpotlightCard as="article" class="kpi-card group">
                        <div class="flex-1 min-w-0 pr-3 relative z-10">
                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 tracking-wide uppercase">
                                Asistencia Promedio Hoy
                            </p>
                            <h2 class="kpi-number text-sky-600 dark:text-sky-400">
                                {{ kpis.promedioAsistenciaHoy }}%
                            </h2>
                            <div class="flex items-center gap-1.5 mt-2">
                                <span class="inline-block w-2 h-2 rounded-full bg-sky-500"></span>
                                <span class="text-xs font-semibold text-sky-700 dark:text-sky-300">
                                    {{ kpis.asistenciasHoy }} de {{ kpis.totalAlumnos }} alumnos activos
                                </span>
                            </div>
                        </div>
                        <div class="kpi-icon relative z-10 bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-400 border border-sky-100 dark:border-sky-500/25 shadow-sm">
                            <AppIcon name="trending-up" size="w-6 h-6" />
                        </div>
                    </SpotlightCard>

                    <SpotlightCard as="article" class="kpi-card group">
                        <div class="flex-1 min-w-0 pr-3 relative z-10">
                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 tracking-wide uppercase">
                                Tutores Pendientes
                            </p>
                            <h2 class="kpi-number text-amber-600 dark:text-amber-400">
                                {{ kpis.tutoresInactivos }}
                            </h2>
                            <div class="flex items-center gap-1.5 mt-2">
                                <span class="inline-block w-2 h-2 rounded-full bg-amber-500"></span>
                                <span class="text-xs font-semibold text-amber-700 dark:text-amber-300">
                                    Sin alumno activo vinculado
                                </span>
                            </div>
                        </div>
                        <div class="kpi-icon relative z-10 bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-100 dark:border-amber-500/25 shadow-sm">
                            <AppIcon name="clock" size="w-6 h-6" />
                        </div>
                    </SpotlightCard>
                </div>

                <!-- Sección de Gráficas Chart.js v1.4.8 -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                    <!-- Gráfica 1: Barras (Accesos Registrados por Jornada) -->
                    <section class="lg:col-span-2 premium-card-static p-5 sm:p-6 flex flex-col">
                        <div class="flex justify-between items-center gap-3 mb-5">
                            <div>
                                <h2 class="font-display font-black text-slate-900 dark:text-white text-base">
                                    Accesos Registrados por Jornada
                                </h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 font-medium">
                                    Historial de asistencias en las {{ etiquetaPeriodo }}
                                </p>
                            </div>
                            <div class="w-9 h-9 rounded-xl bg-sky-500/10 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                                <AppIcon name="chart-bar" size="w-4 h-4" />
                            </div>
                        </div>

                        <div
                            class="h-64 sm:h-72 w-full flex-1"
                            aria-label="Gráfica de barras de accesos registrados por jornada"
                            @mouseleave="limpiarHoverBarras"
                        >
                            <Bar v-if="graficaDias.length > 0" ref="barChartRef" :data="barData" :options="barOptions" />
                            <div v-else class="w-full h-full flex flex-col items-center justify-center text-slate-400">
                                <AppIcon name="chart-bar" size="w-8 h-8 mb-2 opacity-50" />
                                <p class="text-xs font-semibold">Sin datos de asistencias recientes</p>
                            </div>
                        </div>
                    </section>

                    <!-- Gráfica 2: Dona (Distribución por Rol) -->
                    <section class="premium-card-static p-5 sm:p-6 flex flex-col">
                        <div class="flex justify-between items-center gap-3 mb-5">
                            <div>
                                <h2 class="font-display font-black text-slate-900 dark:text-white text-base">
                                    Distribución por Rol
                                </h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 font-medium">
                                    Participación en el total escolar autorizado
                                </p>
                            </div>
                            <div class="w-9 h-9 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                                <AppIcon name="chart-pie" size="w-4 h-4" />
                            </div>
                        </div>

                        <div
                            class="flex-1 flex items-center justify-center min-h-[240px] relative"
                            aria-label="Gráfica de dona de distribución por rol"
                            @mouseleave="limpiarHoverDona"
                        >
                            <Doughnut v-if="graficaRoles.length > 0" ref="doughnutChartRef" :data="doughnutData" :options="doughnutOptions" />
                            <div v-else class="w-full h-full flex flex-col items-center justify-center text-slate-400">
                                <AppIcon name="chart-pie" size="w-8 h-8 mb-2 opacity-50" />
                                <p class="text-xs font-semibold">Sin registros clasificados</p>
                            </div>

                            <!-- Indicador central reactivo al segmento en hover -->
                            <div
                                v-if="graficaRoles.length > 0"
                                class="absolute top-[41%] left-1/2 -translate-x-1/2 -translate-y-1/2 text-center pointer-events-none w-24"
                            >
                                <Transition name="btn-state" mode="out-in">
                                    <div v-if="rolEnFoco" :key="rolEnFoco.tipo">
                                        <p
                                            class="text-[10px] font-bold uppercase tracking-wider truncate"
                                            :style="{ color: rolEnFoco.color }"
                                        >
                                            {{ rolEnFoco.tipo }}
                                        </p>
                                        <p class="text-2xl font-bold text-slate-900 dark:text-white font-mono leading-none mt-0.5 tabular-nums">
                                            {{ rolEnFoco.total }}
                                        </p>
                                        <p class="text-[10px] font-mono font-semibold text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                                            {{ rolEnFoco.porcentaje }}
                                        </p>
                                    </div>
                                    <div v-else key="total">
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total</p>
                                        <p class="text-2xl font-bold text-slate-900 dark:text-white font-mono leading-none mt-0.5 tabular-nums">
                                            {{ totalRoles }}
                                        </p>
                                    </div>
                                </Transition>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Sección 3: Participación en Juntas y Eventos Escolares (Familias Únicas) -->
                <section class="premium-card-static overflow-hidden mb-8">
                    <div class="p-5 sm:p-6 border-b border-slate-200/70 dark:border-white/[0.08] flex items-center justify-between gap-4 bg-slate-50/50 dark:bg-slate-900/40">
                        <div class="flex items-center gap-3.5">
                            <div class="w-11 h-11 rounded-2xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0 border border-sky-500/20">
                                <AppIcon name="calendar" size="w-5 h-5" />
                            </div>
                            <div>
                                <h2 class="font-display font-black text-lg text-slate-900 dark:text-white">
                                    Asistencia a Juntas y Eventos
                                </h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                                    Comparativa de familias únicas convocadas vs familias asistentes registradas.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div v-if="participacionEventos.length > 0" v-auto-animate class="p-5 sm:p-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <article
                            v-for="evento in participacionEventos"
                            :key="evento.id"
                            class="p-4 rounded-2xl border border-slate-200/70 dark:border-white/10 bg-white/70 dark:bg-slate-800/60 shadow-sm space-y-2.5"
                        >
                            <div class="flex justify-between items-start gap-2">
                                <h3 class="font-bold text-xs text-slate-800 dark:text-slate-100 uppercase leading-snug">
                                    {{ evento.nombre }}
                                </h3>
                                <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400 shrink-0">
                                    {{ evento.fecha }}
                                </span>
                            </div>

                            <div class="flex items-baseline justify-between gap-2">
                                <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">
                                    {{ evento.asistentes }}
                                    <span class="text-xs font-normal text-slate-500 dark:text-slate-400">
                                        / {{ evento.convocados }} familias
                                    </span>
                                </span>
                                <span
                                    class="font-bold text-xs px-2 py-0.5 rounded-md tabular-nums"
                                    :class="
                                        evento.porcentaje >= 70
                                            ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                            : 'bg-amber-50 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'
                                    "
                                >
                                    {{ evento.porcentaje }}% asistencia
                                </span>
                            </div>

                            <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-2 overflow-hidden">
                                <div
                                    class="bg-sky-500 h-2 rounded-full transition-[width] duration-500"
                                    :style="{ width: `${Math.min(100, evento.porcentaje)}%` }"
                                ></div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                                <span>
                                    Tutores presentes: <strong class="tabular-nums">{{ evento.tutores_asistentes }}</strong> / {{ evento.tutores_convocados }}
                                </span>
                                <span
                                    v-if="evento.es_fecha_ambigua && evento.registros_ambiguos > 0"
                                    class="text-amber-600 dark:text-amber-400 font-semibold"
                                >
                                    {{ evento.registros_ambiguos }} sin evento asignado
                                </span>
                            </div>
                        </article>
                    </div>

                    <div v-else class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                        Aún no hay juntas o eventos programados para comparar asistencia.
                    </div>
                </section>

                <!-- Sección 4: Ranking Histórico Top Padres Comprometidos (Top 20) -->
                <section class="premium-card-static overflow-hidden">
                    <div class="p-5 sm:p-6 border-b border-slate-200/70 dark:border-white/[0.08] flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 bg-slate-50/50 dark:bg-slate-900/40">
                        <div class="flex items-center gap-3.5">
                            <div class="w-11 h-11 rounded-2xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 border border-amber-500/20">
                                <AppIcon name="trophy" size="w-5 h-5" />
                            </div>
                            <div>
                                <h2 class="font-display font-black text-lg text-slate-900 dark:text-white">
                                    Top Padres Comprometidos
                                </h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                                    Ranking de hasta 20 tutores activos con mayor frecuencia de asistencia y sesiones deduplicadas.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2.5 w-full lg:w-auto no-print">
                            <div class="relative flex-1 sm:flex-initial sm:w-64">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <AppIcon name="search" size="w-4 h-4" />
                                </span>
                                <input
                                    v-model="busquedaRanking"
                                    type="search"
                                    aria-label="Filtrar ranking por tutor, teléfono o alumno"
                                    placeholder="Filtrar tutor o alumno..."
                                    class="input-premium w-full pl-10 pr-3 py-2 text-xs"
                                />
                            </div>

                            <BeadDownloadButton
                                :action="exportarExcel"
                                :disabled="exportandoExcel"
                                label="Descargar Excel"
                                done-label="Excel listo"
                                accent="emerald"
                                size="sm"
                                class="shrink-0"
                            />
                        </div>
                    </div>

                    <!-- Tabla escritorio -->
                    <div class="hidden md:block overflow-x-auto" id="tabla-ranking-padres">
                        <table class="table-premium">
                            <thead>
                                <tr>
                                    <th class="text-center w-20">Lugar</th>
                                    <th>Nombre del Tutor</th>
                                    <th>Teléfono / Contacto</th>
                                    <th>Alumno Vinculado</th>
                                    <th class="text-center">Asistencias</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(tutor, index) in rankingFiltrado" :key="tutor.tutor_id ?? index">
                                    <td>
                                        <div class="flex justify-center">
                                            <div
                                                class="w-8 h-8 rounded-xl flex items-center justify-center gap-0.5 text-xs font-black shadow-sm tabular-nums"
                                                :class="{
                                                    'bg-gradient-to-br from-amber-300 to-amber-500 text-amber-950': index === 0,
                                                    'bg-gradient-to-br from-slate-200 to-slate-400 dark:from-slate-600 dark:to-slate-700 text-slate-800 dark:text-slate-100': index === 1,
                                                    'bg-gradient-to-br from-amber-600/30 to-amber-700/40 text-amber-900 dark:text-amber-300': index === 2,
                                                    'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300': index > 2,
                                                }"
                                            >
                                                <AppIcon v-if="index === 0" name="crown" size="w-3 h-3" />
                                                <span>{{ index + 1 }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <p class="font-bold text-slate-800 dark:text-slate-100 text-xs uppercase tracking-tight">
                                            {{ tutor.nombre_tutor }}
                                        </p>
                                    </td>
                                    <td>
                                        <span class="font-mono text-xs text-slate-600 dark:text-slate-300">
                                            {{ tutor.telefono || 'Sin teléfono' }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="inline-block font-bold text-xs text-sky-700 dark:text-sky-300 bg-sky-50 dark:bg-sky-500/10 px-2.5 py-1 rounded-md uppercase border border-sky-200/50 dark:border-sky-500/20">
                                            {{ tutor.nombre_alumno }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="flex justify-center">
                                            <span class="font-bold text-xs px-2.5 py-1 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/50 dark:border-emerald-500/30 tabular-nums">
                                                {{ tutor.asistencias }} {{ tutor.asistencias === 1 ? 'asistencia' : 'asistencias' }}
                                            </span>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="rankingFiltrado.length === 0">
                                    <td colspan="5" class="py-12 text-center">
                                        <p class="text-slate-700 dark:text-slate-200 font-bold text-sm">
                                            {{ rankingTutores.length === 0 ? 'Aún no hay tutores en el ranking' : 'Sin coincidencias en el ranking' }}
                                        </p>
                                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-1">
                                            {{
                                                rankingTutores.length === 0
                                                    ? 'Registra asistencias de tutores para comenzar a tabular el ranking.'
                                                    : 'Prueba con otro nombre, teléfono o matrícula.'
                                            }}
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Tarjetas móvil (< md) sin desbordamiento horizontal -->
                    <div class="md:hidden divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <article
                            v-for="(tutor, index) in rankingFiltrado"
                            :key="`mob-${tutor.tutor_id ?? index}`"
                            class="p-4 space-y-2.5"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div
                                        class="w-8 h-8 rounded-xl flex items-center justify-center gap-0.5 text-xs font-black shrink-0 tabular-nums"
                                        :class="{
                                            'bg-gradient-to-br from-amber-300 to-amber-500 text-amber-950': index === 0,
                                            'bg-gradient-to-br from-slate-200 to-slate-400 dark:from-slate-600 dark:to-slate-700 text-slate-800 dark:text-slate-100': index === 1,
                                            'bg-gradient-to-br from-amber-600/30 to-amber-700/40 text-amber-900 dark:text-amber-300': index === 2,
                                            'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300': index > 2,
                                        }"
                                    >
                                        <AppIcon v-if="index === 0" name="crown" size="w-3 h-3" />
                                        <span>{{ index + 1 }}</span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-900 dark:text-white text-xs uppercase break-words">
                                            {{ tutor.nombre_tutor }}
                                        </p>
                                        <p class="font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                            {{ tutor.telefono || 'Sin teléfono' }}
                                        </p>
                                    </div>
                                </div>

                                <span class="badge badge-emerald shrink-0 tabular-nums">
                                    {{ tutor.asistencias }} {{ tutor.asistencias === 1 ? 'asistencia' : 'asistencias' }}
                                </span>
                            </div>

                            <div class="text-xs">
                                <span class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Alumno vinculado</span>
                                <span class="inline-block font-bold text-[11px] text-sky-700 dark:text-sky-300 bg-sky-50 dark:bg-sky-500/10 px-2 py-0.5 rounded uppercase">
                                    {{ tutor.nombre_alumno }}
                                </span>
                            </div>
                        </article>

                        <div v-if="rankingFiltrado.length === 0" class="p-8 text-center">
                            <p class="text-slate-700 dark:text-slate-200 font-bold text-sm">
                                {{ rankingTutores.length === 0 ? 'Aún no hay tutores en el ranking' : 'Sin coincidencias en el ranking' }}
                            </p>
                            <p class="text-slate-500 dark:text-slate-400 text-xs mt-1">
                                {{
                                    rankingTutores.length === 0
                                        ? 'Registra asistencias de tutores para comenzar a tabular el ranking.'
                                        : 'Prueba con otro criterio de búsqueda.'
                                }}
                            </p>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Dossier Ejecutivo oficial exclusivo para impresión / Guardar como PDF -->
            <ReporteEjecutivoPrint
                :kpis="kpis"
                :grafica-dias="graficaDias"
                :grafica-roles="graficaRoles"
                :participacion-eventos="participacionEventos"
                :ranking-tutores="rankingTutores"
                :periodo-label="etiquetaPeriodo"
                :emisor-nombre="usuarioEmisor.name"
                :emisor-rol="usuarioEmisor.role"
                :bar-chart-img="pdfBarImg"
                :doughnut-chart-img="pdfDoughnutImg"
                :fecha-emision="pdfFechaEmision"
                :folio="pdfFolio"
            />
        </AppShell>
    </div>
</template>
