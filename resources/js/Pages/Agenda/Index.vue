<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { computed, onUnmounted, ref } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import CalendarioEscolar from '@/Components/CalendarioEscolar.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { animateShakeError } from '@/utils/motionEngine';

const props = defineProps({
    eventos: {
        type: Array,
        default: () => [],
    },
    niveles: {
        type: Array,
        default: () => [],
    },
    tutores: {
        type: Array,
        default: () => [],
    },
});

const filtroEstado = ref('todos'); // 'todos' | 'programado' | 'realizado' | 'cancelado'
const busqueda = ref('');
const fechaCalendario = ref('');

const conteosEstado = computed(() => {
    const base = { todos: props.eventos.length, programado: 0, realizado: 0, cancelado: 0 };
    for (const ev of props.eventos) {
        if (Object.prototype.hasOwnProperty.call(base, ev.estado)) {
            base[ev.estado] += 1;
        }
    }
    return base;
});

const eventosFiltrados = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    return props.eventos.filter((ev) => {
        if (filtroEstado.value !== 'todos' && ev.estado !== filtroEstado.value) {
            return false;
        }
        if (fechaCalendario.value && String(ev.fecha_hora || '').slice(0, 10) !== fechaCalendario.value) {
            return false;
        }
        if (!q) return true;
        return (
            String(ev.nombre_evento || '').toLowerCase().includes(q) ||
            String(ev.ubicacion || '').toLowerCase().includes(q) ||
            String(ev.descripcion || '').toLowerCase().includes(q)
        );
    });
});

const porcentajeAsistencia = (ev) => {
    if (!ev.convocados_count || ev.convocados_count <= 0) return 0;
    return Math.min(100, Math.round((ev.asistentes_count / ev.convocados_count) * 100));
};

const fechaPorDefectoLocal = () => {
    const d = new Date(Date.now() + 60 * 60 * 1000);
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:00`;
};

const modalEvento = ref(false);
const eventoEditando = ref(null);
const modalEventoPanelRef = ref(null);
const modalConvocarPanelRef = ref(null);
const guardadoEventoExito = ref(false);
const convocatoriaExito = ref(false);
let timerEventoExito = null;
let timerConvocatoriaExito = null;

onUnmounted(() => {
    if (timerEventoExito) clearTimeout(timerEventoExito);
    if (timerConvocatoriaExito) clearTimeout(timerConvocatoriaExito);
});

const formEvento = useForm({
    nombre_evento: '',
    fecha_hora: '',
    ubicacion: '',
    descripcion: '',
    estado: 'programado',
    _method: 'post',
});

const abrirNuevo = (fechaIso = '') => {
    eventoEditando.value = null;
    formEvento.clearErrors();
    formEvento.reset();
    const fechaValida = typeof fechaIso === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(fechaIso);
    formEvento.fecha_hora = fechaValida ? `${fechaIso}T09:00` : fechaPorDefectoLocal();
    formEvento.estado = 'programado';
    formEvento._method = 'post';
    modalEvento.value = true;
};

const abrirEditar = (ev) => {
    eventoEditando.value = ev;
    formEvento.clearErrors();
    formEvento.nombre_evento = ev.nombre_evento;
    formEvento.fecha_hora = ev.fecha_hora;
    formEvento.ubicacion = ev.ubicacion || '';
    formEvento.descripcion = ev.descripcion || '';
    formEvento.estado = ev.estado || 'programado';
    formEvento._method = 'put';
    modalEvento.value = true;
};

const guardarEvento = () => {
    const url = eventoEditando.value ? `/eventos/${eventoEditando.value.id}` : '/eventos';
    formEvento.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            guardadoEventoExito.value = true;
            if (timerEventoExito) clearTimeout(timerEventoExito);
            timerEventoExito = setTimeout(() => {
                guardadoEventoExito.value = false;
                modalEvento.value = false;
                timerEventoExito = null;
            }, 340);
        },
        onError: () => {
            animateShakeError(modalEventoPanelRef.value);
        },
    });
};

const modalConvocar = ref(false);
const eventoConvocatoria = ref(null);
const formConvocar = useForm({
    alcance: 'todos',
    nivel_educativo: '',
    grado: '',
    grupo: '',
    tutores_ids: [],
});

const abrirConvocar = (ev) => {
    eventoConvocatoria.value = ev;
    formConvocar.clearErrors();
    formConvocar.reset();
    formConvocar.alcance = 'todos';
    modalConvocar.value = true;
};

const enviarConvocatoria = () => {
    if (!eventoConvocatoria.value) return;
    formConvocar.post(`/eventos/${eventoConvocatoria.value.id}/convocar`, {
        preserveScroll: true,
        onSuccess: () => {
            convocatoriaExito.value = true;
            if (timerConvocatoriaExito) clearTimeout(timerConvocatoriaExito);
            timerConvocatoriaExito = setTimeout(() => {
                convocatoriaExito.value = false;
                modalConvocar.value = false;
                timerConvocatoriaExito = null;
            }, 340);
        },
        onError: () => {
            animateShakeError(modalConvocarPanelRef.value);
        },
    });
};

// Modal "Ver asistentes" (consume GET /eventos/{id}/convocatorias)
const modalAsistentes = ref(false);
const cargandoAsistentes = ref(false);
const errorAsistentes = ref('');
const eventoAsistentes = ref(null);
const listaConvocatorias = ref([]);
const filtroAsistentes = ref('todos'); // 'todos' | 'asistio' | 'pendiente'

const convocatoriasFiltradas = computed(() => {
    if (filtroAsistentes.value === 'asistio') {
        return listaConvocatorias.value.filter((c) => c.asistio);
    }
    if (filtroAsistentes.value === 'pendiente') {
        return listaConvocatorias.value.filter((c) => !c.asistio);
    }
    return listaConvocatorias.value;
});

const resumenAsistentes = computed(() => {
    const total = listaConvocatorias.value.length;
    const asistieron = listaConvocatorias.value.filter((c) => c.asistio).length;
    return { total, asistieron, pendientes: Math.max(0, total - asistieron) };
});

const abrirAsistentes = async (ev) => {
    eventoAsistentes.value = ev;
    listaConvocatorias.value = [];
    errorAsistentes.value = '';
    filtroAsistentes.value = 'todos';
    modalAsistentes.value = true;
    cargandoAsistentes.value = true;

    try {
        const res = await fetch(`/eventos/${ev.id}/convocatorias`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) {
            throw new Error('No se pudo cargar la lista de convocados.');
        }
        const data = await res.json();
        listaConvocatorias.value = Array.isArray(data.convocatorias) ? data.convocatorias : [];
    } catch {
        errorAsistentes.value = 'No se pudo consultar la lista de asistencia de este evento.';
    } finally {
        cargandoAsistentes.value = false;
    }
};

const cerrarModales = () => {
    modalEvento.value = false;
    modalConvocar.value = false;
    modalAsistentes.value = false;
};
</script>

<template>
    <div @keydown.escape="cerrarModales">
        <Head title="Agenda y Eventos" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Agenda de Eventos
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            Programa juntas, convoca tutores y consulta en vivo quién ya registró asistencia con su QR.
                        </p>
                    </div>
                    <button type="button" class="btn-premium self-start sm:self-auto" @click="abrirNuevo">
                        <AppIcon name="plus" size="w-4 h-4" />
                        <span>Nuevo Evento</span>
                    </button>
                </div>

                <!-- Barra de filtros rápidos y buscador -->
                <div class="premium-card-static p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="est in [
                                { id: 'todos', label: 'Todos' },
                                { id: 'programado', label: 'Programados' },
                                { id: 'realizado', label: 'Realizados' },
                                { id: 'cancelado', label: 'Cancelados' },
                            ]"
                            :key="est.id"
                            type="button"
                            :aria-pressed="filtroEstado === est.id"
                            :class="filtroEstado === est.id ? 'filter-chip filter-chip-active' : 'filter-chip'"
                            @click="filtroEstado = est.id"
                        >
                            <span>{{ est.label }}</span>
                            <span class="font-mono text-[11px] tabular-nums ml-1">({{ conteosEstado[est.id] }})</span>
                        </button>
                    </div>

                    <div class="relative w-full lg:w-72">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <AppIcon name="search" size="w-4 h-4" />
                        </span>
                        <input
                            v-model="busqueda"
                            type="search"
                            aria-label="Buscar eventos por nombre o ubicación"
                            placeholder="Buscar evento o ubicación..."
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

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <!-- Calendario escolar mensual interactivo -->
                    <div class="lg:col-span-4 lg:sticky lg:top-6">
                        <CalendarioEscolar
                            :eventos="eventos"
                            :fecha-seleccionada="fechaCalendario"
                            @select-date="fechaCalendario = $event"
                            @create-on-date="abrirNuevo($event)"
                        />
                    </div>

                    <!-- Lista de eventos filtrada -->
                    <div class="lg:col-span-8 space-y-5">
                        <div v-auto-animate class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                            <article
                                v-for="ev in eventosFiltrados"
                                :key="ev.id"
                                class="premium-card p-5 flex flex-col justify-between gap-4"
                            >
                        <div class="space-y-2.5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span :class="ev.estado === 'programado' ? 'badge badge-blue' : ev.estado === 'realizado' ? 'badge badge-emerald' : 'badge badge-red'">
                                        {{ ev.estado === 'programado' ? 'Programado' : ev.estado === 'realizado' ? 'Realizado' : 'Cancelado' }}
                                    </span>
                                    <span v-if="ev.es_proximo" class="badge badge-amber">Próximo</span>
                                </div>
                                <button
                                    type="button"
                                    class="btn-icon"
                                    :aria-label="`Editar evento ${ev.nombre_evento}`"
                                    title="Editar evento"
                                    @click="abrirEditar(ev)"
                                >
                                    <AppIcon name="edit" size="w-4 h-4" />
                                </button>
                            </div>

                            <h2 class="font-display font-black text-lg text-slate-900 dark:text-white leading-snug">
                                {{ ev.nombre_evento }}
                            </h2>

                            <div class="flex flex-wrap gap-3 text-xs text-slate-600 dark:text-slate-300">
                                <span class="inline-flex items-center gap-1.5 tabular-nums">
                                    <AppIcon name="clock" size="w-3.5 h-3.5 text-sky-500" />
                                    {{ ev.fecha_legible }}
                                </span>
                                <span v-if="ev.ubicacion" class="inline-flex items-center gap-1.5">
                                    <AppIcon name="map-pin" size="w-3.5 h-3.5 text-amber-500" />
                                    {{ ev.ubicacion }}
                                </span>
                            </div>

                            <p v-if="ev.descripcion" class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                                {{ ev.descripcion }}
                            </p>

                            <!-- Barra visual de asistencia a la junta -->
                            <div class="pt-1 space-y-1.5">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-slate-600 dark:text-slate-300">
                                        Convocados: <strong class="tabular-nums">{{ ev.convocados_count }}</strong> ·
                                        Asistentes: <strong class="tabular-nums text-emerald-600 dark:text-emerald-400">{{ ev.asistentes_count }}</strong>
                                    </span>
                                    <span v-if="ev.convocados_count > 0" class="font-mono font-bold text-xs text-emerald-700 dark:text-emerald-400 tabular-nums">
                                        {{ porcentajeAsistencia(ev) }}%
                                    </span>
                                </div>
                                <div v-if="ev.convocados_count > 0" class="h-1.5 w-full rounded-full bg-slate-200/80 dark:bg-slate-800 overflow-hidden">
                                    <div
                                        class="h-full rounded-full bg-emerald-500 transition-[width] duration-300"
                                        :style="{ width: `${porcentajeAsistencia(ev)}%` }"
                                    ></div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-2">
                            <button
                                type="button"
                                class="btn-ghost text-xs min-h-[44px] px-3 py-1.5"
                                :aria-label="`Ver lista de convocados de ${ev.nombre_evento}`"
                                @click="abrirAsistentes(ev)"
                            >
                                <AppIcon name="list-checks" size="w-3.5 h-3.5" />
                                <span>Ver lista ({{ ev.convocados_count }})</span>
                            </button>
                            <button
                                type="button"
                                class="btn-secondary text-xs min-h-[44px] py-1.5 disabled:opacity-50 disabled:cursor-not-allowed"
                                :disabled="ev.estado !== 'programado'"
                                :title="ev.estado !== 'programado' ? 'Solo disponible para eventos programados' : 'Convocar tutores'"
                                :aria-label="`Convocar tutores a ${ev.nombre_evento}`"
                                @click="abrirConvocar(ev)"
                            >
                                <AppIcon name="users" size="w-3.5 h-3.5" />
                                <span>Convocar tutores</span>
                            </button>
                        </div>
                    </article>
                </div>

                        <div v-if="eventosFiltrados.length === 0" class="premium-card-static p-10 text-center space-y-3">
                            <p class="font-bold text-slate-700 dark:text-slate-200">
                                {{ eventos.length === 0 ? 'No hay eventos programados' : 'Sin eventos que coincidan con el filtro' }}
                            </p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ eventos.length === 0 ? 'Crea el primer evento escolar para habilitar convocatorias y detección automática por QR.' : 'Prueba mostrando todos los estados, otra fecha del calendario o limpiando la búsqueda.' }}
                            </p>
                            <div class="pt-1 flex justify-center gap-2">
                                <button
                                    v-if="eventos.length > 0"
                                    type="button"
                                    class="btn-ghost text-xs"
                                    @click="filtroEstado = 'todos'; busqueda = ''; fechaCalendario = ''"
                                >
                                    Ver todos los eventos
                                </button>
                                <button
                                    v-if="fechaCalendario"
                                    type="button"
                                    class="btn-premium text-xs"
                                    @click="abrirNuevo(fechaCalendario)"
                                >
                                    <AppIcon name="plus" size="w-4 h-4" />
                                    <span>Programar el {{ fechaCalendario }}</span>
                                </button>
                                <button v-else-if="eventos.length === 0" type="button" class="btn-premium text-xs" @click="abrirNuevo()">
                                    <AppIcon name="plus" size="w-4 h-4" />
                                    <span>Programar primer evento</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AppShell>

        <!-- Modal crear/editar evento -->
        <Transition name="modal-pop">
            <div v-if="modalEvento" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="modalEvento = false"></div>
                <div ref="modalEventoPanelRef" class="modal-panel relative w-full max-w-lg bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10">
                    <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-center">
                        <h3 class="font-display font-black text-lg text-slate-900 dark:text-white">
                            {{ eventoEditando ? 'Editar Evento' : 'Programar Nuevo Evento' }}
                        </h3>
                        <button type="button" class="btn-icon" aria-label="Cerrar" @click="modalEvento = false">
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>

                    <form class="p-5 space-y-4" @submit.prevent="guardarEvento">
                        <div>
                            <label for="ev-nombre" class="field-label">Nombre del evento *</label>
                            <input id="ev-nombre" v-model="formEvento.nombre_evento" type="text" class="input-premium w-full" placeholder="Ej. Junta Trimestral de Padres" required />
                            <p v-if="formEvento.errors.nombre_evento" class="field-error">{{ formEvento.errors.nombre_evento }}</p>
                        </div>
                        <div>
                            <label for="ev-fecha" class="field-label">Fecha y hora *</label>
                            <input id="ev-fecha" v-model="formEvento.fecha_hora" type="datetime-local" class="input-premium w-full" required />
                            <p v-if="formEvento.errors.fecha_hora" class="field-error">{{ formEvento.errors.fecha_hora }}</p>
                        </div>
                        <div>
                            <label for="ev-ubicacion" class="field-label">Ubicación</label>
                            <input id="ev-ubicacion" v-model="formEvento.ubicacion" type="text" class="input-premium w-full" placeholder="Ej. Auditorio CAM #48" />
                        </div>
                        <div>
                            <label for="ev-desc" class="field-label">Descripción</label>
                            <textarea id="ev-desc" v-model="formEvento.descripcion" rows="2" class="input-premium w-full resize-none" placeholder="Temas a tratar o indicaciones para familias..."></textarea>
                        </div>
                        <div v-if="eventoEditando">
                            <label for="ev-estado" class="field-label">Estado</label>
                            <select id="ev-estado" v-model="formEvento.estado" class="input-premium w-full">
                                <option value="programado">Programado</option>
                                <option value="realizado">Realizado</option>
                                <option value="cancelado">Cancelado</option>
                            </select>
                        </div>
                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-2">
                            <button type="button" class="btn-ghost" @click="modalEvento = false">Cancelar</button>
                            <ActionButton
                                type="submit"
                                :loading="formEvento.processing"
                                :success="guardadoEventoExito"
                                loading-text="Guardando..."
                                success-text="Guardado"
                            >
                                Guardar
                            </ActionButton>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>

        <!-- Modal convocar tutores -->
        <Transition name="modal-pop">
            <div v-if="modalConvocar" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="modalConvocar = false"></div>
                <div ref="modalConvocarPanelRef" class="modal-panel relative w-full max-w-lg bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10">
                    <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-center">
                        <h3 class="font-display font-black text-base text-slate-900 dark:text-white">
                            Convocar a: {{ eventoConvocatoria?.nombre_evento }}
                        </h3>
                        <button type="button" class="btn-icon" aria-label="Cerrar" @click="modalConvocar = false">
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>

                    <form class="p-5 space-y-4" @submit.prevent="enviarConvocatoria">
                        <div>
                            <label for="conv-alcance" class="field-label">Alcance de convocatoria</label>
                            <select id="conv-alcance" v-model="formConvocar.alcance" class="input-premium w-full">
                                <option value="todos">Todos los tutores activos</option>
                                <option value="nivel">Por nivel educativo / grupo</option>
                                <option value="seleccion">Selección manual de tutores</option>
                            </select>
                        </div>

                        <div v-if="formConvocar.alcance === 'nivel'" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label for="conv-nivel" class="field-label">Nivel</label>
                                <select id="conv-nivel" v-model="formConvocar.nivel_educativo" class="input-premium w-full">
                                    <option value="">Cualquiera</option>
                                    <option v-for="n in niveles" :key="n" :value="n">{{ n }}</option>
                                </select>
                            </div>
                            <div>
                                <label for="conv-grado" class="field-label">Grado</label>
                                <input id="conv-grado" v-model="formConvocar.grado" type="text" class="input-premium w-full" placeholder="Ej. 3" />
                            </div>
                            <div>
                                <label for="conv-grupo" class="field-label">Grupo</label>
                                <input id="conv-grupo" v-model="formConvocar.grupo" type="text" class="input-premium w-full uppercase" placeholder="Ej. A" />
                            </div>
                        </div>

                        <div v-if="formConvocar.alcance === 'seleccion'" class="max-h-48 overflow-y-auto space-y-2 border border-slate-200 dark:border-white/10 rounded-2xl p-3">
                            <label
                                v-for="t in tutores"
                                :key="t.id"
                                class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer"
                            >
                                <input v-model="formConvocar.tutores_ids" type="checkbox" :value="t.id" class="rounded border-slate-300 text-sky-600" />
                                <span>{{ t.nombre_completo }}</span>
                            </label>
                        </div>

                        <p class="rounded-2xl bg-sky-50/90 dark:bg-sky-500/10 border border-sky-200/80 dark:border-sky-400/20 px-3.5 py-2.5 text-xs text-sky-900 dark:text-sky-200">
                            Los tutores convocados usarán su credencial QR habitual: al escanearla en el kiosco el día de la junta, la asistencia se vinculará automáticamente a este evento sin selección manual.
                        </p>

                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-2">
                            <button type="button" class="btn-ghost" @click="modalConvocar = false">Cancelar</button>
                            <ActionButton
                                type="submit"
                                :loading="formConvocar.processing"
                                :success="convocatoriaExito"
                                loading-text="Generando..."
                                success-text="Convocado"
                            >
                                Generar convocatoria
                            </ActionButton>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>

        <!-- Modal ver lista de convocados y asistentes -->
        <Transition name="modal-pop">
            <div v-if="modalAsistentes" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="modalAsistentes = false"></div>
                <div class="modal-panel relative w-full max-w-xl bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10 max-h-[88vh] flex flex-col">
                    <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-start gap-3">
                        <div class="min-w-0">
                            <h3 class="font-display font-black text-base text-slate-900 dark:text-white truncate">
                                Lista de asistencia: {{ eventoAsistentes?.nombre_evento }}
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                                {{ resumenAsistentes.asistieron }} de {{ resumenAsistentes.total }} tutores presentes
                            </p>
                        </div>
                        <button type="button" class="btn-icon shrink-0" aria-label="Cerrar" @click="modalAsistentes = false">
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>

                    <div class="p-4 border-b border-slate-200/70 dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-2 bg-slate-50/60 dark:bg-slate-900/50">
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                type="button"
                                :class="filtroAsistentes === 'todos' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                @click="filtroAsistentes = 'todos'"
                            >
                                Todos ({{ resumenAsistentes.total }})
                            </button>
                            <button
                                type="button"
                                :class="filtroAsistentes === 'asistio' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                @click="filtroAsistentes = 'asistio'"
                            >
                                Asistieron ({{ resumenAsistentes.asistieron }})
                            </button>
                            <button
                                type="button"
                                :class="filtroAsistentes === 'pendiente' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                @click="filtroAsistentes = 'pendiente'"
                            >
                                Pendientes ({{ resumenAsistentes.pendientes }})
                            </button>
                        </div>
                    </div>

                    <div class="overflow-y-auto custom-scroll flex-1 divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <div v-if="cargandoAsistentes" class="p-8 text-center text-xs text-slate-500">
                            Cargando lista de convocados...
                        </div>
                        <div v-else-if="errorAsistentes" class="p-8 text-center text-xs text-rose-600 dark:text-rose-400 font-semibold">
                            {{ errorAsistentes }}
                        </div>
                        <template v-else>
                            <div
                                v-for="item in convocatoriasFiltradas"
                                :key="item.id"
                                class="p-4 flex items-center justify-between gap-3"
                            >
                                <div class="min-w-0">
                                    <p class="font-bold text-xs text-slate-900 dark:text-white uppercase truncate">
                                        {{ item.tutor_nombre }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                        <span v-if="item.tutor_telefono">Tel: {{ item.tutor_telefono }}</span>
                                        <span v-if="item.alumno_nombre"> · Alumno: {{ item.alumno_nombre }}</span>
                                    </p>
                                </div>
                                <span
                                    class="shrink-0"
                                    :class="item.asistio ? 'badge badge-emerald' : 'badge badge-amber'"
                                >
                                    {{ item.asistio ? 'Asistió' : 'Pendiente' }}
                                </span>
                            </div>

                            <div v-if="convocatoriasFiltradas.length === 0" class="p-8 text-center text-xs text-slate-500 space-y-2">
                                <p>{{ listaConvocatorias.length === 0 ? 'Aún no hay tutores convocados a esta junta.' : 'No hay tutores en este filtro.' }}</p>
                                <button
                                    v-if="listaConvocatorias.length === 0 && eventoAsistentes"
                                    type="button"
                                    class="btn-secondary text-xs"
                                    @click="modalAsistentes = false; abrirConvocar(eventoAsistentes)"
                                >
                                    Convocar tutores ahora
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
