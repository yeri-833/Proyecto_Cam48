<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import InlineConfirm from '@/Components/InlineConfirm.vue';
import Pagination from '@/Components/Pagination.vue';
import SkeletonLoader from '@/Components/SkeletonLoader.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { animateShakeError } from '@/utils/motionEngine';

const props = defineProps({
    tutores: {
        type: Object,
        required: true,
    },
    alumnos: {
        type: Array,
        default: () => [],
    },
    filtros: {
        type: Object,
        default: () => ({ busqueda: '' }),
    },
});

const busqueda = ref(props.filtros?.busqueda ?? '');
const filtroRapido = ref('todos'); // 'todos' | 'con_alumnos' | 'sin_alumnos' | 'telegram'
const confirmandoDesvincular = ref(''); // `${tutorId}:${matricula}`
const desvinculandoClave = ref('');
const cargandoLista = ref(false);
const modalTutorPanelRef = ref(null);
const modalVinculoPanelRef = ref(null);
const guardadoTutorExito = ref(false);
const guardadoVinculoExito = ref(false);
let debounce = null;
let timerTutorExito = null;
let timerVinculoExito = null;

watch(busqueda, (valor) => {
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(() => {
        router.get('/tutores', valor.trim() !== '' ? { busqueda: valor.trim() } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                cargandoLista.value = true;
            },
            onFinish: () => {
                cargandoLista.value = false;
            },
        });
    }, 280);
});

onUnmounted(() => {
    if (debounce) clearTimeout(debounce);
    if (timerTutorExito) clearTimeout(timerTutorExito);
    if (timerVinculoExito) clearTimeout(timerVinculoExito);
});

const tutoresVisibles = computed(() => {
    const lista = props.tutores?.data ?? [];
    if (filtroRapido.value === 'con_alumnos') {
        return lista.filter((t) => (t.alumnos?.length ?? 0) > 0);
    }
    if (filtroRapido.value === 'sin_alumnos') {
        return lista.filter((t) => (t.alumnos?.length ?? 0) === 0);
    }
    if (filtroRapido.value === 'telegram') {
        return lista.filter((t) => Boolean(t.telegram_chat_id));
    }
    return lista;
});

const modalTutor = ref(false);
const modalVinculo = ref(false);
const tutorEditando = ref(null);
const tutorParaVincular = ref(null);

const formTutor = useForm({
    nombre_completo: '',
    telefono: '',
    correo: '',
    parentesco: 'Madre',
    telegram_chat_id: '',
    whatsapp_telefono: '',
    matricula_alumno: '',
    contacto_secundario_nombre: '',
    contacto_secundario_parentesco: '',
    contacto_secundario_telefono: '',
    _method: 'post',
});

const formVinculo = useForm({
    matricula_alumno: '',
    parentesco: 'Tutor',
    es_tutor_principal: false,
    autorizado_recoger: true,
});

const abrirNuevo = () => {
    tutorEditando.value = null;
    formTutor.clearErrors();
    formTutor.reset();
    formTutor.parentesco = 'Madre';
    formTutor._method = 'post';
    modalTutor.value = true;
};

const abrirEditar = (tutor) => {
    tutorEditando.value = tutor;
    formTutor.clearErrors();
    formTutor.nombre_completo = tutor.nombre_completo;
    formTutor.telefono = tutor.telefono || '';
    formTutor.correo = tutor.correo || '';
    formTutor.parentesco = tutor.parentesco || 'Tutor';
    formTutor.telegram_chat_id = tutor.telegram_chat_id || '';
    formTutor.whatsapp_telefono = tutor.whatsapp_telefono || '';
    formTutor.matricula_alumno = '';
    formTutor._method = 'put';
    modalTutor.value = true;
};

const guardarTutor = () => {
    const url = tutorEditando.value ? `/tutores/${tutorEditando.value.id}` : '/tutores';
    formTutor.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            guardadoTutorExito.value = true;
            if (timerTutorExito) clearTimeout(timerTutorExito);
            timerTutorExito = setTimeout(() => {
                guardadoTutorExito.value = false;
                modalTutor.value = false;
                timerTutorExito = null;
            }, 340);
        },
        onError: () => {
            animateShakeError(modalTutorPanelRef.value);
        },
    });
};

const abrirVincular = (tutor) => {
    tutorParaVincular.value = tutor;
    formVinculo.clearErrors();
    formVinculo.reset();
    formVinculo.parentesco = tutor.parentesco || 'Tutor';
    formVinculo.autorizado_recoger = true;
    modalVinculo.value = true;
};

const guardarVinculo = () => {
    if (!tutorParaVincular.value) return;
    formVinculo.post(`/tutores/${tutorParaVincular.value.id}/vincular-alumno`, {
        preserveScroll: true,
        onSuccess: () => {
            guardadoVinculoExito.value = true;
            if (timerVinculoExito) clearTimeout(timerVinculoExito);
            timerVinculoExito = setTimeout(() => {
                guardadoVinculoExito.value = false;
                modalVinculo.value = false;
                timerVinculoExito = null;
            }, 340);
        },
        onError: () => {
            animateShakeError(modalVinculoPanelRef.value);
        },
    });
};

const desvincular = (tutorId, matricula) => {
    const clave = `${tutorId}:${matricula}`;
    confirmandoDesvincular.value = '';
    desvinculandoClave.value = clave;
    router.delete(`/tutores/${tutorId}/desvincular-alumno/${encodeURIComponent(matricula)}`, {
        preserveScroll: true,
        onFinish: () => {
            desvinculandoClave.value = '';
        },
    });
};
</script>

<template>
    <div @keydown.escape="modalTutor = false; modalVinculo = false; confirmandoDesvincular = ''">
        <Head title="Tutores y Vínculos" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Directorio de Tutores
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            Vínculos familiares, contactos secundarios y seguimiento auditable por alumno.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                        <Link href="/credenciales" class="btn-ghost text-xs">
                            <AppIcon name="id-card" size="w-4 h-4" />
                            <span>Credenciales QR</span>
                        </Link>
                        <button type="button" class="btn-premium text-xs" @click="abrirNuevo">
                            <AppIcon name="plus" size="w-4 h-4" />
                            <span>Nuevo Tutor</span>
                        </button>
                    </div>
                </div>

                <section class="premium-card-static overflow-hidden">
                    <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] space-y-3 bg-slate-50/60 dark:bg-slate-900/40">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <span class="badge badge-blue tabular-nums self-start sm:self-auto">
                                {{ tutores.total ?? tutores.data.length }} tutores activos
                            </span>
                            <div class="relative w-full sm:w-80">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <AppIcon name="search" size="w-4 h-4" />
                                </span>
                                <input
                                    v-model="busqueda"
                                    type="search"
                                    aria-label="Buscar tutor, teléfono o matrícula"
                                    placeholder="Buscar tutor, teléfono o matrícula..."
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

                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="op in [
                                    { id: 'todos', label: 'Todos' },
                                    { id: 'con_alumnos', label: 'Con alumnos' },
                                    { id: 'sin_alumnos', label: 'Sin alumnos' },
                                    { id: 'telegram', label: 'Con Telegram' },
                                ]"
                                :key="op.id"
                                type="button"
                                :class="filtroRapido === op.id ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                @click="filtroRapido = op.id"
                            >
                                {{ op.label }}
                            </button>
                        </div>
                    </div>

                    <SkeletonLoader :show="cargandoLista" variant="list" :rows="3" :delay-ms="150" />

                    <div v-auto-animate class="divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <article
                            v-for="tutor in tutoresVisibles"
                            :key="tutor.id"
                            class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-start justify-between gap-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors"
                        >
                            <div class="flex items-start gap-3.5 min-w-0 flex-1">
                                <div class="w-11 h-11 rounded-xl bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 ring-1 ring-black/10 dark:ring-white/10 flex items-center justify-center font-display font-black text-sm shrink-0">
                                    {{ tutor.nombre_completo?.charAt(0)?.toUpperCase() || 'T' }}
                                </div>

                                <div class="space-y-2 min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="font-bold text-slate-900 dark:text-white text-sm uppercase">
                                            {{ tutor.nombre_completo }}
                                        </h2>
                                        <span class="badge badge-slate">{{ tutor.parentesco }}</span>
                                        <span class="font-mono text-[11px] text-slate-500">ID QR: {{ tutor.id }}</span>
                                    </div>

                                    <div class="flex flex-wrap gap-4 text-xs text-slate-600 dark:text-slate-300">
                                        <span>Tel: <strong class="tabular-nums">{{ tutor.telefono || 'Sin teléfono' }}</strong></span>
                                        <span v-if="tutor.correo">Correo: {{ tutor.correo }}</span>
                                        <span v-if="tutor.telegram_chat_id" class="text-emerald-600 dark:text-emerald-400 font-semibold">
                                            Telegram vinculado
                                        </span>
                                    </div>

                                    <div v-auto-animate class="pt-1 flex flex-wrap gap-2">
                                        <span
                                            v-for="al in tutor.alumnos"
                                            :key="al.matricula"
                                            :class="desvinculandoClave === `${tutor.id}:${al.matricula}` ? 'row-deleting' : ''"
                                            class="inline-flex items-center gap-2 text-xs px-2.5 py-1 rounded-xl bg-sky-50 dark:bg-sky-500/10 text-sky-800 dark:text-sky-300 border border-sky-200/60 dark:border-sky-500/20 transition-colors"
                                        >
                                            <span class="font-mono font-bold">{{ al.matricula }}</span>
                                            <span>{{ al.nombre_completo }}</span>
                                            <span v-if="al.es_tutor_principal" class="text-[10px] font-bold uppercase text-emerald-700 dark:text-emerald-300">(Principal)</span>

                                            <InlineConfirm
                                                compact
                                                :confirming="confirmandoDesvincular === `${tutor.id}:${al.matricula}`"
                                                :loading="desvinculandoClave === `${tutor.id}:${al.matricula}`"
                                                prompt="¿Quitar?"
                                                confirm-label="Quitar"
                                                cancel-label="No"
                                                loading-label="Quitando..."
                                                trigger-icon="x"
                                                :trigger-label="`Desvincular ${al.nombre_completo}`"
                                                trigger-title="Desvincular alumno"
                                                @request="confirmandoDesvincular = `${tutor.id}:${al.matricula}`"
                                                @confirm="desvincular(tutor.id, al.matricula)"
                                                @cancel="confirmandoDesvincular = ''"
                                            />
                                        </span>
                                        <span v-if="tutor.alumnos.length === 0" class="text-xs text-amber-700 dark:text-amber-300 font-medium">
                                            Sin alumnos vinculados actualmente
                                        </span>
                                    </div>

                                    <div v-if="tutor.contactos_secundarios.length > 0" class="pt-1 text-xs text-slate-500 dark:text-slate-400">
                                        Contacto alterno:
                                        <span v-for="(c, i) in tutor.contactos_secundarios" :key="c.id">
                                            {{ i > 0 ? ' · ' : '' }}{{ c.nombre }} ({{ c.parentesco }}, {{ c.telefono }})
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <button type="button" class="btn-secondary text-xs min-h-[40px] py-1.5" @click="abrirVincular(tutor)">
                                    <AppIcon name="link" size="w-3.5 h-3.5" />
                                    <span>Vincular alumno</span>
                                </button>
                                <button type="button" class="btn-icon" aria-label="Editar tutor" title="Editar tutor" @click="abrirEditar(tutor)">
                                    <AppIcon name="edit" size="w-4 h-4" />
                                </button>
                            </div>
                        </article>

                        <div v-if="tutoresVisibles.length === 0" class="p-10 text-center space-y-3">
                            <p class="font-bold text-slate-700 dark:text-slate-200">
                                {{ tutores.data.length === 0 ? 'No hay tutores registrados' : 'Sin tutores en este filtro' }}
                            </p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ tutores.data.length === 0 ? 'Registra el primer tutor para vincularlo a los alumnos.' : 'Prueba seleccionando otro filtro o limpiando la búsqueda.' }}
                            </p>
                            <button
                                v-if="filtroRapido !== 'todos' || busqueda"
                                type="button"
                                class="btn-ghost text-xs"
                                @click="filtroRapido = 'todos'; busqueda = ''"
                            >
                                Mostrar todos
                            </button>
                        </div>
                    </div>

                    <div v-if="tutores.links && tutores.links.length > 3" class="p-4 border-t border-slate-200/70 dark:border-white/[0.08]">
                        <Pagination :links="tutores.links" />
                    </div>
                </section>
            </div>
        </AppShell>

        <!-- Modal crear/editar tutor -->
        <Transition name="modal-pop">
            <div v-if="modalTutor" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="modalTutor = false"></div>
                <div ref="modalTutorPanelRef" class="modal-panel relative w-full max-w-xl bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10 max-h-[90vh] flex flex-col">
                    <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-center">
                        <h3 class="font-display font-black text-lg text-slate-900 dark:text-white">
                            {{ tutorEditando ? 'Editar Tutor' : 'Registrar Nuevo Tutor' }}
                        </h3>
                        <button type="button" class="btn-icon" aria-label="Cerrar" @click="modalTutor = false">
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>

                    <form class="p-5 overflow-y-auto space-y-4" @submit.prevent="guardarTutor">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2">
                                <label for="tutor-nombre" class="field-label">Nombre Completo *</label>
                                <input id="tutor-nombre" v-model="formTutor.nombre_completo" type="text" class="input-premium w-full uppercase" required />
                                <p v-if="formTutor.errors.nombre_completo" class="field-error">{{ formTutor.errors.nombre_completo }}</p>
                            </div>
                            <div>
                                <label for="tutor-tel" class="field-label">Teléfono *</label>
                                <input id="tutor-tel" v-model="formTutor.telefono" type="text" class="input-premium w-full" required />
                                <p v-if="formTutor.errors.telefono" class="field-error">{{ formTutor.errors.telefono }}</p>
                            </div>
                            <div>
                                <label for="tutor-parentesco" class="field-label">Parentesco</label>
                                <input id="tutor-parentesco" v-model="formTutor.parentesco" type="text" class="input-premium w-full" placeholder="Madre, Padre, Abuela..." />
                            </div>
                            <div>
                                <label for="tutor-correo" class="field-label">Correo electrónico</label>
                                <input id="tutor-correo" v-model="formTutor.correo" type="email" class="input-premium w-full" />
                            </div>
                            <div>
                                <label for="tutor-tg" class="field-label">Telegram Chat ID</label>
                                <input id="tutor-tg" v-model="formTutor.telegram_chat_id" type="text" class="input-premium w-full font-mono" />
                            </div>

                            <div v-if="!tutorEditando" class="sm:col-span-2">
                                <label for="tutor-alumno" class="field-label">Vincular a alumno (opcional)</label>
                                <select id="tutor-alumno" v-model="formTutor.matricula_alumno" class="input-premium w-full">
                                    <option value="">Sin vincular por ahora</option>
                                    <option v-for="al in alumnos" :key="al.matricula" :value="al.matricula">
                                        {{ al.matricula }} · {{ al.nombre_completo }}
                                    </option>
                                </select>
                            </div>

                            <div v-if="!tutorEditando" class="sm:col-span-2 pt-2 border-t border-slate-200/70 dark:border-white/[0.08]">
                                <p class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase mb-2">Contacto secundario (opcional)</p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <input v-model="formTutor.contacto_secundario_nombre" type="text" class="input-premium" placeholder="Nombre" />
                                    <input v-model="formTutor.contacto_secundario_parentesco" type="text" class="input-premium" placeholder="Parentesco" />
                                    <input v-model="formTutor.contacto_secundario_telefono" type="text" class="input-premium" placeholder="Teléfono" />
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-3">
                            <button type="button" class="btn-ghost" @click="modalTutor = false">Cancelar</button>
                            <ActionButton
                                type="submit"
                                :loading="formTutor.processing"
                                :success="guardadoTutorExito"
                                loading-text="Guardando..."
                                success-text="Guardado"
                            >
                                Guardar Tutor
                            </ActionButton>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>

        <!-- Modal vincular alumno -->
        <Transition name="modal-pop">
            <div v-if="modalVinculo" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="modalVinculo = false"></div>
                <div ref="modalVinculoPanelRef" class="modal-panel relative w-full max-w-md bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10">
                    <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-center">
                        <h3 class="font-display font-black text-base text-slate-900 dark:text-white">
                            Vincular alumno a {{ tutorParaVincular?.nombre_completo }}
                        </h3>
                        <button type="button" class="btn-icon" aria-label="Cerrar" @click="modalVinculo = false">
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>

                    <form class="p-5 space-y-4" @submit.prevent="guardarVinculo">
                        <div>
                            <label for="vinc-alumno" class="field-label">Alumno *</label>
                            <select id="vinc-alumno" v-model="formVinculo.matricula_alumno" class="input-premium w-full" required>
                                <option value="">Selecciona un alumno...</option>
                                <option v-for="al in alumnos" :key="al.matricula" :value="al.matricula">
                                    {{ al.matricula }} · {{ al.nombre_completo }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label for="vinc-parentesco" class="field-label">Parentesco</label>
                            <input id="vinc-parentesco" v-model="formVinculo.parentesco" type="text" class="input-premium w-full" />
                        </div>
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                            <input v-model="formVinculo.es_tutor_principal" type="checkbox" class="rounded border-slate-300 text-sky-600" />
                            <span>Marcar como tutor principal del alumno</span>
                        </label>
                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-2">
                            <button type="button" class="btn-ghost" @click="modalVinculo = false">Cancelar</button>
                            <ActionButton
                                type="submit"
                                :loading="formVinculo.processing"
                                :success="guardadoVinculoExito"
                                loading-text="Vinculando..."
                                success-text="Vinculado"
                            >
                                Vincular
                            </ActionButton>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </div>
</template>
