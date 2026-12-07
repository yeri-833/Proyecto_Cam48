<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onUnmounted, ref } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import Pagination from '@/Components/Pagination.vue';
import SkeletonLoader from '@/Components/SkeletonLoader.vue';
import { useCountUp } from '@/composables/useCountUp';
import AppShell from '@/Layouts/AppShell.vue';
import { animateShakeError } from '@/utils/motionEngine';

const props = defineProps({
    canales: {
        type: Object,
        required: true,
    },
    tutores: {
        type: Array,
        default: () => [],
    },
    estadoFiltro: {
        type: String,
        default: 'todos',
    },
    modoSimulado: {
        type: Boolean,
        default: true,
    },
    resumen: {
        type: Object,
        required: true,
    },
});

const pendientesAnimado = useCountUp(() => props.resumen?.pendiente ?? 0, 300);
const enviadasAnimado = useCountUp(() => props.resumen?.enviado ?? 0, 300);
const revisionAnimado = useCountUp(() => props.resumen?.incierto_revision ?? 0, 300);
const fallidasAnimado = useCountUp(() => props.resumen?.fallido ?? 0, 300);

const totalCanales = computed(
    () =>
        (props.resumen?.pendiente ?? 0) +
        (props.resumen?.enviado ?? 0) +
        (props.resumen?.incierto_revision ?? 0) +
        (props.resumen?.fallido ?? 0)
);

const plantillasRapidas = [
    {
        etiqueta: 'Recordatorio de junta',
        titulo: 'Recordatorio de junta escolar',
        mensaje: 'Le recordamos su asistencia a la junta de padres en CAM #48. Presente su credencial QR habitual en puerta.',
    },
    {
        etiqueta: 'Citatorio escolar',
        titulo: 'Citatorio de seguimiento académico',
        mensaje: 'Se solicita amablemente su presencia en Dirección del CAM #48 para seguimiento de su hijo(a).',
    },
    {
        etiqueta: 'Aviso general',
        titulo: 'Comunicado institucional CAM #48',
        mensaje: 'Estimado padre o tutor, le compartimos un aviso importante respecto a las actividades escolares de esta semana.',
    },
];

const form = useForm({
    tutor_id: '',
    canal: 'telegram',
    titulo: '',
    mensaje: '',
});

const aplicarPlantilla = (plantilla) => {
    form.titulo = plantilla.titulo;
    form.mensaje = plantilla.mensaje;
};

const formCardRef = ref(null);
const cargandoBandeja = ref(false);
const procesandoCola = ref(false);
const colaExito = ref(false);
const avisoExito = ref(false);
const resolviendoCanal = ref(''); // `${canalId}:${decision}`
let timerCola = null;
let timerAviso = null;

onUnmounted(() => {
    if (timerCola) clearTimeout(timerCola);
    if (timerAviso) clearTimeout(timerAviso);
});

const enviarAviso = () => {
    form.post('/notificaciones', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('titulo', 'mensaje');
            avisoExito.value = true;
            if (timerAviso) clearTimeout(timerAviso);
            timerAviso = setTimeout(() => {
                avisoExito.value = false;
                timerAviso = null;
            }, 1200);
        },
        onError: () => {
            animateShakeError(formCardRef.value);
        },
    });
};

const filtrar = (estado) => {
    router.get('/notificaciones', estado === 'todos' ? {} : { estado }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            cargandoBandeja.value = true;
        },
        onFinish: () => {
            cargandoBandeja.value = false;
        },
    });
};

const resolver = (canalId, decision) => {
    if (resolviendoCanal.value) return;
    resolviendoCanal.value = `${canalId}:${decision}`;
    router.post(
        `/notificaciones/canales/${canalId}/resolver`,
        { decision },
        {
            preserveScroll: true,
            onFinish: () => {
                resolviendoCanal.value = '';
            },
        }
    );
};

const procesarPendientes = () => {
    if (procesandoCola.value) return;
    procesandoCola.value = true;
    router.post(
        '/notificaciones/procesar-pendientes',
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                colaExito.value = true;
                if (timerCola) clearTimeout(timerCola);
                timerCola = setTimeout(() => {
                    colaExito.value = false;
                    timerCola = null;
                }, 1200);
            },
            onFinish: () => {
                procesandoCola.value = false;
            },
        }
    );
};

const etiquetaEstado = (estado) => {
    const mapa = {
        todos: 'Todos',
        pendiente: 'Pendientes',
        enviado: 'Enviadas',
        incierto_revision: 'Revisión humana',
        fallido: 'Fallidas',
    };
    return mapa[estado] || estado;
};

const conteoEstado = (estado) => {
    if (estado === 'todos') return totalCanales.value;
    return props.resumen?.[estado] ?? 0;
};
</script>

<template>
    <div>
        <Head title="Bandeja de Notificaciones" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Bandeja de Notificaciones
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            Envía avisos a tutores, procesa la cola local y resuelve entregas que requieren confirmación humana.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                        <ActionButton
                            v-if="resumen.pendiente > 0"
                            size="sm"
                            :loading="procesandoCola"
                            :success="colaExito"
                            loading-text="Procesando..."
                            success-text="Procesados"
                            @click="procesarPendientes"
                        >
                            <AppIcon name="send" size="w-4 h-4" />
                            <span>Procesar pendientes ({{ resumen.pendiente }})</span>
                        </ActionButton>
                        <span v-if="modoSimulado" class="badge badge-amber">
                            Modo simulado local (sin envíos reales)
                        </span>
                    </div>
                </div>

                <!-- Tarjetas KPI interactivas por estado -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    <button
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="estadoFiltro === 'pendiente' ? 'ring-2 ring-sky-500/40 border-sky-400 dark:border-sky-500/60' : 'hover:border-sky-300 dark:hover:border-sky-500/40'"
                        @click="filtrar(estadoFiltro === 'pendiente' ? 'todos' : 'pendiente')"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pendientes</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-sky-600 dark:text-sky-400 tabular-nums mt-1">{{ pendientesAnimado }}</p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Listas para procesar</p>
                    </button>

                    <button
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="estadoFiltro === 'enviado' ? 'ring-2 ring-emerald-500/40 border-emerald-400 dark:border-emerald-500/60' : 'hover:border-emerald-300 dark:hover:border-emerald-500/40'"
                        @click="filtrar(estadoFiltro === 'enviado' ? 'todos' : 'enviado')"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Enviadas</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-emerald-600 dark:text-emerald-400 tabular-nums mt-1">{{ enviadasAnimado }}</p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Entregadas o confirmadas</p>
                    </button>

                    <button
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="estadoFiltro === 'incierto_revision' ? 'ring-2 ring-amber-500/40 border-amber-400 dark:border-amber-500/60' : 'hover:border-amber-300 dark:hover:border-amber-500/40'"
                        @click="filtrar(estadoFiltro === 'incierto_revision' ? 'todos' : 'incierto_revision')"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Revisión humana</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-amber-600 dark:text-amber-400 tabular-nums mt-1">{{ revisionAnimado }}</p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Requieren decisión manual</p>
                    </button>

                    <button
                        type="button"
                        class="premium-card-static p-4 text-left transition-[border-color,transform] active:scale-[0.99] cursor-pointer"
                        :class="estadoFiltro === 'fallido' ? 'ring-2 ring-rose-500/40 border-rose-400 dark:border-rose-500/60' : 'hover:border-rose-300 dark:hover:border-rose-500/40'"
                        @click="filtrar(estadoFiltro === 'fallido' ? 'todos' : 'fallido')"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Fallidas</p>
                        <p class="font-display font-black text-2xl sm:text-3xl text-rose-600 dark:text-rose-400 tabular-nums mt-1">{{ fallidasAnimado }}</p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Agotaron reintentos</p>
                    </button>
                </div>

                <!-- Encolar aviso con plantillas rápidas -->
                <section ref="formCardRef" class="premium-card-static p-5 sm:p-6 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <h2 class="font-display font-black text-base text-slate-900 dark:text-white">
                            Registrar aviso en bandeja de salida
                        </h2>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mr-1">Plantillas:</span>
                            <button
                                v-for="p in plantillasRapidas"
                                :key="p.etiqueta"
                                type="button"
                                class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-sky-50 dark:bg-slate-800 dark:hover:bg-sky-500/15 border border-slate-200/80 dark:border-white/10 text-[11px] font-bold text-slate-700 dark:text-slate-200 cursor-pointer transition-colors"
                                @click="aplicarPlantilla(p)"
                            >
                                {{ p.etiqueta }}
                            </button>
                        </div>
                    </div>

                    <form class="grid grid-cols-1 md:grid-cols-12 gap-4" @submit.prevent="enviarAviso">
                        <div class="md:col-span-4">
                            <label for="not-tutor" class="field-label">Tutor destinatario *</label>
                            <select id="not-tutor" v-model="form.tutor_id" class="input-premium w-full" required>
                                <option value="">Selecciona un tutor...</option>
                                <option v-for="t in tutores" :key="t.id" :value="t.id">
                                    {{ t.nombre_completo }}
                                </option>
                            </select>
                            <p v-if="form.errors.tutor_id" class="field-error">{{ form.errors.tutor_id }}</p>
                        </div>

                        <div class="md:col-span-3">
                            <label for="not-canal" class="field-label">Canal *</label>
                            <select id="not-canal" v-model="form.canal" class="input-premium w-full">
                                <option value="telegram">Telegram</option>
                                <option value="whatsapp">WhatsApp</option>
                            </select>
                            <p v-if="form.errors.canal" class="field-error">{{ form.errors.canal }}</p>
                        </div>

                        <div class="md:col-span-5">
                            <label for="not-titulo" class="field-label">Asunto *</label>
                            <input id="not-titulo" v-model="form.titulo" type="text" class="input-premium w-full" placeholder="Ej. Recordatorio de junta escolar" required />
                            <p v-if="form.errors.titulo" class="field-error">{{ form.errors.titulo }}</p>
                        </div>

                        <div class="md:col-span-9">
                            <label for="not-msg" class="field-label">Mensaje *</label>
                            <textarea
                                id="not-msg"
                                v-model="form.mensaje"
                                rows="2"
                                class="input-premium w-full resize-y"
                                placeholder="Texto del comunicado institucional..."
                                required
                            ></textarea>
                            <p v-if="form.errors.mensaje" class="field-error">{{ form.errors.mensaje }}</p>
                        </div>

                        <div class="md:col-span-3 flex items-end">
                            <ActionButton
                                type="submit"
                                :loading="form.processing"
                                :success="avisoExito"
                                loading-text="Registrando..."
                                success-text="Registrado"
                                class="w-full"
                            >
                                <AppIcon name="send" size="w-4 h-4" />
                                <span>Registrar aviso</span>
                            </ActionButton>
                        </div>
                    </form>
                </section>

                <!-- Bandeja de canales -->
                <section class="premium-card-static overflow-hidden">
                    <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex flex-wrap gap-2 bg-slate-50/60 dark:bg-slate-900/40">
                        <button
                            v-for="est in ['todos', 'pendiente', 'enviado', 'incierto_revision', 'fallido']"
                            :key="est"
                            type="button"
                            :aria-pressed="estadoFiltro === est"
                            :class="estadoFiltro === est ? 'filter-chip filter-chip-active' : 'filter-chip'"
                            @click="filtrar(est)"
                        >
                            <span>{{ etiquetaEstado(est) }}</span>
                            <span class="font-mono text-[11px] tabular-nums ml-1">({{ conteoEstado(est) }})</span>
                        </button>
                    </div>

                    <SkeletonLoader :show="cargandoBandeja" variant="list" :rows="3" :delay-ms="150" />

                    <div v-auto-animate class="divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <article v-for="c in canales.data" :key="c.id" class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                            <div class="space-y-1.5 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span :class="c.estado === 'enviado' ? 'badge badge-emerald' : c.estado === 'incierto_revision' ? 'badge badge-amber' : c.estado === 'fallido' ? 'badge badge-red' : 'badge badge-blue'">
                                        {{ etiquetaEstado(c.estado) }}
                                    </span>
                                    <span class="badge badge-slate uppercase">{{ c.canal }}</span>
                                    <span class="font-mono text-[11px] text-slate-500">{{ c.destinatario }}</span>
                                    <span class="text-[11px] text-slate-400 tabular-nums">Intentos: {{ c.intentos }}/{{ c.max_intentos }}</span>
                                </div>
                                <p class="font-bold text-sm text-slate-900 dark:text-white">{{ c.titulo }} · {{ c.tutor_nombre }}</p>
                                <p class="text-xs text-slate-600 dark:text-slate-300">{{ c.mensaje }}</p>
                                <p v-if="c.ultimo_error" class="text-[11px] text-amber-700 dark:text-amber-300 font-medium">
                                    Detalle: {{ c.ultimo_error }}
                                </p>
                            </div>

                            <div v-if="c.estado === 'incierto_revision'" class="flex flex-wrap gap-2 shrink-0">
                                <ActionButton
                                    variant="secondary"
                                    size="sm"
                                    :loading="resolviendoCanal === `${c.id}:confirmado_enviado`"
                                    :disabled="Boolean(resolviendoCanal) && resolviendoCanal !== `${c.id}:confirmado_enviado`"
                                    loading-text="Confirmando..."
                                    title="Marca la entrega como confirmada sin reenviar"
                                    @click="resolver(c.id, 'confirmado_enviado')"
                                >
                                    Confirmar enviado
                                </ActionButton>
                                <ActionButton
                                    size="sm"
                                    :loading="resolviendoCanal === `${c.id}:reintentar_manual`"
                                    :disabled="Boolean(resolviendoCanal) && resolviendoCanal !== `${c.id}:reintentar_manual`"
                                    loading-text="Reintentando..."
                                    title="Vuelve a poner el aviso en cola para reintentar"
                                    @click="resolver(c.id, 'reintentar_manual')"
                                >
                                    Reintentar manual
                                </ActionButton>
                            </div>
                        </article>

                        <div v-if="canales.data.length === 0" class="p-10 text-center space-y-3">
                            <p class="font-bold text-sm text-slate-700 dark:text-slate-200">
                                No hay registros en este estado
                            </p>
                            <button v-if="estadoFiltro !== 'todos'" type="button" class="btn-ghost text-xs" @click="filtrar('todos')">
                                Ver toda la bandeja
                            </button>
                        </div>
                    </div>

                    <div v-if="canales.links && canales.links.length > 3" class="p-4 border-t border-slate-200/70 dark:border-white/[0.08]">
                        <Pagination :links="canales.links" />
                    </div>
                </section>
            </div>
        </AppShell>
    </div>
</template>
