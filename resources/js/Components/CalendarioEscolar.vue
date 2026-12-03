<script setup>
import { computed, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';

const props = defineProps({
    eventos: {
        type: Array,
        default: () => [],
    },
    fechaSeleccionada: {
        type: String,
        default: '',
    },
    mostrarBotonOcultar: {
        type: Boolean,
        default: false,
    },
    panelLateral: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['select-date', 'create-on-date', 'hide']);

const hoyIso = (() => {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'America/Mexico_City',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
})();

const [anioHoy, mesHoy] = hoyIso.split('-').map(Number);
const anioActual = ref(anioHoy);
const mesActual = ref(mesHoy - 1); // 0-11

const diasSemana = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];

const nombresMeses = [
    'enero',
    'febrero',
    'marzo',
    'abril',
    'mayo',
    'junio',
    'julio',
    'agosto',
    'septiembre',
    'octubre',
    'noviembre',
    'diciembre',
];

const tituloMesMayus = computed(() => `${nombresMeses[mesActual.value].toUpperCase()} DE ${anioActual.value}`);

const nombreMesCapitalizado = computed(() => {
    const n = nombresMeses[mesActual.value];
    return n.charAt(0).toUpperCase() + n.slice(1);
});

const colorEstado = (estado) => {
    if (estado === 'realizado') return '#006A6A';
    if (estado === 'cancelado') return '#962315';
    return '#266596'; // programado
};

const claseTextoEstado = (estado) => {
    if (estado === 'realizado') return 'text-[#006A6A] dark:text-[#9FF1F0]';
    if (estado === 'cancelado') return 'text-[#962315] dark:text-[#FF8A77]';
    return 'text-[#266596] dark:text-[#CEE5FF]';
};

const etiquetaEstado = (estado) => {
    if (estado === 'realizado') return 'Realizado';
    if (estado === 'cancelado') return 'Cancelado';
    return 'Programado';
};

const fechaSeleccionadaLegible = computed(() => {
    if (!props.fechaSeleccionada) return '';
    const [, mesStr, diaStr] = String(props.fechaSeleccionada).split('-');
    const diaNum = Number(diaStr);
    const mesIdx = Number(mesStr) - 1;
    if (diaNum && mesIdx >= 0 && mesIdx < 12) {
        return `${diaNum} de ${nombresMeses[mesIdx]}`;
    }
    return props.fechaSeleccionada;
});

// Agrupa eventos por YYYY-MM-DD (usando fecha_hora local YYYY-MM-DDTHH:mm)
const eventosPorFecha = computed(() => {
    const mapa = {};
    for (const ev of props.eventos) {
        const clave = String(ev.fecha_hora || '').slice(0, 10);
        if (!clave) continue;
        if (!mapa[clave]) mapa[clave] = [];
        mapa[clave].push(ev);
    }
    return mapa;
});

// Cuadrícula fija de 42 celdas (7 x 6), mostrando días atenuados del mes anterior y siguiente como en SIGU4
const celdasMes = computed(() => {
    const primerDia = new Date(anioActual.value, mesActual.value, 1);
    const ultimoDiaMesActual = new Date(anioActual.value, mesActual.value + 1, 0).getDate();
    const ultimoDiaMesAnterior = new Date(anioActual.value, mesActual.value, 0).getDate();
    const offsetLunes = (primerDia.getDay() + 6) % 7;

    const celdas = [];
    const pad = (n) => String(n).padStart(2, '0');

    // Días del mes anterior (fuera de mes)
    for (let i = offsetLunes - 1; i >= 0; i--) {
        celdas.push({
            fueraMes: true,
            key: `prev-${i}`,
            dia: ultimoDiaMesAnterior - i,
        });
    }

    // Días del mes actual
    for (let dia = 1; dia <= ultimoDiaMesActual; dia++) {
        const iso = `${anioActual.value}-${pad(mesActual.value + 1)}-${pad(dia)}`;
        const lista = eventosPorFecha.value[iso] ?? [];
        const coloresUnicos = [...new Set(lista.map((e) => colorEstado(e.estado)))];

        let fondoEstilo = null;
        if (iso === hoyIso && coloresUnicos.length === 0) {
            fondoEstilo = '#231A14';
        } else if (coloresUnicos.length === 1) {
            fondoEstilo = coloresUnicos[0];
        } else if (coloresUnicos.length >= 2) {
            fondoEstilo = `conic-gradient(${coloresUnicos[0]} 0% 50%, ${coloresUnicos[1]} 50% 100%)`;
        }

        celdas.push({
            fueraMes: false,
            key: iso,
            dia,
            iso,
            esHoy: iso === hoyIso,
            esSeleccionada: iso === props.fechaSeleccionada,
            eventos: lista,
            fondoEstilo,
        });
    }

    // Días del mes siguiente hasta completar 42 celdas
    let diaSig = 1;
    while (celdas.length < 42) {
        celdas.push({
            fueraMes: true,
            key: `next-${diaSig}`,
            dia: diaSig,
        });
        diaSig += 1;
    }

    return celdas;
});

// Lista "Fechas de [Mes]" debajo del calendario (o filtrada al día si el usuario seleccionó uno)
const fechasDelMes = computed(() => {
    const pad = (n) => String(n).padStart(2, '0');
    const prefijoMes = `${anioActual.value}-${pad(mesActual.value + 1)}-`;

    return props.eventos
        .filter((ev) => {
            const iso = String(ev.fecha_hora || '').slice(0, 10);
            if (props.fechaSeleccionada) {
                return iso === props.fechaSeleccionada;
            }
            return iso.startsWith(prefijoMes);
        })
        .map((ev) => {
            const iso = String(ev.fecha_hora || '').slice(0, 10);
            const [, mesStr, diaStr] = iso.split('-');
            const diaNum = Number(diaStr);
            const mesIdx = Number(mesStr) - 1;
            const fechaCorta =
                diaNum && mesIdx >= 0 && mesIdx < 12 ? `${diaNum} de ${nombresMeses[mesIdx]}` : ev.fecha_legible;

            return {
                ...ev,
                fecha_corta: fechaCorta,
                color: colorEstado(ev.estado),
            };
        });
});

const cambiarMes = (delta) => {
    const siguiente = new Date(anioActual.value, mesActual.value + delta, 1);
    anioActual.value = siguiente.getFullYear();
    mesActual.value = siguiente.getMonth();
};

const seleccionarDia = (celda) => {
    if (celda.fueraMes) return;
    emit('select-date', props.fechaSeleccionada === celda.iso ? '' : celda.iso);
};
</script>

<template>
    <aside :class="panelLateral ? 'p-5 space-y-5' : 'premium-card-static p-4 sm:p-5 space-y-5'">
        <!-- Cabecera limpia estilo SIGU4: botón ocultar + título Calendario Escolar -->
        <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-200/70 dark:border-white/[0.08]">
            <div class="flex items-center gap-2 min-w-0 text-slate-600 dark:text-slate-300">
                <button
                    v-if="mostrarBotonOcultar"
                    type="button"
                    class="w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 hover:text-slate-800 dark:hover:text-white flex items-center justify-center transition-colors cursor-pointer shrink-0"
                    title="Ocultar panel derecho"
                    aria-label="Ocultar calendario escolar"
                    @click="emit('hide')"
                >
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M16 6 20 10l-4 4" />
                        <path d="M4 7h8" />
                        <path d="M4 12h8" />
                        <path d="M4 17h16" />
                    </svg>
                </button>
                <AppIcon name="calendar" size="w-4 h-4 text-slate-500 dark:text-slate-400 shrink-0" />
                <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200 truncate">
                    Calendario Escolar
                </h2>
            </div>

            <button
                v-if="fechaSeleccionada"
                type="button"
                class="text-[11px] font-bold text-[#006A6A] dark:text-[#9FF1F0] hover:underline cursor-pointer shrink-0"
                @click="emit('select-date', '')"
            >
                Ver mes
            </button>
        </div>

        <!-- Tarjeta blanca interior del mes -->
        <div
            class="space-y-3"
            :class="panelLateral ? 'rounded-2xl bg-[#FFFDFB] dark:bg-[#2B211B]/80 border border-[#E0BFB9]/70 dark:border-white/10 p-4 shadow-xs' : ''"
        >
            <div class="flex items-center justify-between gap-2 px-1">
                <button
                    type="button"
                    class="w-9 h-9 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-sm flex items-center justify-center cursor-pointer transition-colors"
                    aria-label="Mes anterior"
                    @click="cambiarMes(-1)"
                >
                    ‹
                </button>
                <span aria-live="polite" class="text-xs font-extrabold tracking-wide text-slate-900 dark:text-white uppercase">
                    {{ tituloMesMayus }}
                </span>
                <button
                    type="button"
                    class="w-9 h-9 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-sm flex items-center justify-center cursor-pointer transition-colors"
                    aria-label="Mes siguiente"
                    @click="cambiarMes(1)"
                >
                    ›
                </button>
            </div>

            <!-- Cuadrícula 7 x 6 con círculos sólidos de color -->
            <div class="grid grid-cols-7 gap-y-1.5 gap-x-1 text-center place-items-center">
                <span
                    v-for="dia in diasSemana"
                    :key="dia"
                    class="text-[11px] font-bold text-slate-600 dark:text-slate-300 pb-1"
                >
                    {{ dia }}
                </span>

                <template v-for="celda in celdasMes" :key="celda.key">
                    <span
                        v-if="celda.fueraMes"
                        aria-hidden="true"
                        class="w-8 h-8 flex items-center justify-center text-xs text-slate-400 dark:text-slate-600 tabular-nums select-none"
                    >
                        {{ celda.dia }}
                    </span>

                    <button
                        v-else
                        type="button"
                        :aria-pressed="celda.esSeleccionada"
                        :aria-current="celda.esHoy ? 'date' : undefined"
                        class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-semibold tabular-nums transition-transform active:scale-95 cursor-pointer"
                        :style="celda.fondoEstilo ? { background: celda.fondoEstilo } : undefined"
                        :class="[
                            celda.fondoEstilo
                                ? 'text-white font-bold shadow-xs'
                                : 'text-[#231A14] dark:text-[#F5EFE4] hover:bg-[#F5EFE4] dark:hover:bg-[#2B211B]',
                            celda.esSeleccionada ? 'ring-2 ring-offset-2 ring-[#006A6A] dark:ring-[#67B8B8] dark:ring-offset-[#211A16]' : '',
                            celda.esHoy && celda.eventos.length > 0 ? 'ring-2 ring-offset-1 ring-[#D99B26] dark:ring-[#DEA02B] dark:ring-offset-[#211A16]' : '',
                        ]"
                        :aria-label="`${celda.dia} de ${nombreMesCapitalizado} de ${anioActual}${celda.eventos.length > 0 ? `, ${celda.eventos.length} evento(s)` : ''}`"
                        @click="seleccionarDia(celda)"
                    >
                        {{ celda.dia }}
                    </button>
                </template>
            </div>
        </div>

        <!-- Fechas del mes (leyenda integrada por punto de color, estilo SIGU4) -->
        <div class="pt-3 border-t border-slate-200/70 dark:border-white/[0.08] space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-xs font-bold text-slate-700 dark:text-slate-200">
                    {{ fechaSeleccionadaLegible ? `Fechas del ${fechaSeleccionadaLegible}` : `Fechas de ${nombreMesCapitalizado}` }}
                </h3>
                <button
                    v-if="fechaSeleccionada"
                    type="button"
                    class="min-h-[36px] px-2 text-[11px] font-bold text-[#006A6A] dark:text-[#9FF1F0] hover:underline cursor-pointer inline-flex items-center gap-0.5"
                    @click="emit('create-on-date', fechaSeleccionada)"
                >
                    <AppIcon name="plus" size="w-3 h-3" />
                    <span>Programar</span>
                </button>
            </div>

            <div v-if="fechasDelMes.length > 0" class="space-y-2.5">
                <article
                    v-for="ev in fechasDelMes"
                    :key="ev.id"
                    class="flex items-start gap-2.5 text-xs"
                >
                    <span
                        class="w-2 h-2 rounded-full mt-1.5 shrink-0"
                        :style="{ backgroundColor: ev.color }"
                        aria-hidden="true"
                    ></span>
                    <div class="min-w-0">
                        <p class="font-bold leading-snug" :class="claseTextoEstado(ev.estado)">
                            {{ ev.fecha_corta }} · <span class="font-semibold">{{ etiquetaEstado(ev.estado) }}</span>
                        </p>
                        <p class="text-slate-700 dark:text-slate-200 leading-snug mt-0.5">
                            {{ ev.nombre_evento }}
                        </p>
                    </div>
                </article>
            </div>

            <p v-else class="text-xs text-slate-600 dark:text-slate-300">
                Sin eventos programados en este periodo.
            </p>
        </div>
    </aside>
</template>
