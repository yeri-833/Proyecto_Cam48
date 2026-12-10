<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { onUnmounted, ref, watch } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import InlineConfirm from '@/Components/InlineConfirm.vue';

const props = defineProps({
    alumno: {
        type: Object,
        default: null,
    },
    tutoresDisponibles: {
        type: Array,
        default: () => [],
    },
    permisosPerfil: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['close', 'edit']);

const confirmandoDesvincularId = ref(null);
const desvinculandoTutorId = ref(null);
const vinculandoTutor = ref(false);
const vinculoExito = ref(false);
let timerExitoVinculo = null;

const formVinculo = useForm({
    tutor_id: '',
    parentesco: 'Madre',
    es_tutor_principal: false,
    autorizado_recoger: true,
});

watch(
    () => props.alumno?.matricula,
    () => {
        confirmandoDesvincularId.value = null;
        formVinculo.reset();
        formVinculo.clearErrors();
    }
);

onUnmounted(() => {
    if (timerExitoVinculo !== null) {
        clearTimeout(timerExitoVinculo);
        timerExitoVinculo = null;
    }
});

const vincularTutor = () => {
    if (!props.alumno || !formVinculo.tutor_id || vinculandoTutor.value) return;

    vinculandoTutor.value = true;
    router.post(
        `/tutores/${formVinculo.tutor_id}/vincular-alumno`,
        {
            matricula_alumno: props.alumno.matricula,
            parentesco: formVinculo.parentesco,
            es_tutor_principal: formVinculo.es_tutor_principal,
            autorizado_recoger: formVinculo.autorizado_recoger,
            motivo: 'Vinculación desde ficha del alumno',
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                formVinculo.reset();
                vinculoExito.value = true;
                if (timerExitoVinculo !== null) clearTimeout(timerExitoVinculo);
                timerExitoVinculo = setTimeout(() => {
                    vinculoExito.value = false;
                    timerExitoVinculo = null;
                }, 1100);
            },
            onFinish: () => {
                vinculandoTutor.value = false;
            },
        }
    );
};

const desvincularTutor = (tutorId) => {
    if (!props.alumno) return;
    confirmandoDesvincularId.value = null;
    desvinculandoTutorId.value = tutorId;
    router.delete(
        `/tutores/${tutorId}/desvincular-alumno/${encodeURIComponent(props.alumno.matricula)}`,
        {
            preserveScroll: true,
            onFinish: () => {
                desvinculandoTutorId.value = null;
            },
        }
    );
};
</script>

<template>
    <Transition name="modal-pop">
        <div
            v-if="alumno"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Ficha de consulta del alumno"
        >
            <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm" @click="emit('close')"></div>

            <div class="modal-panel relative w-full max-w-2xl bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10 max-h-[92vh] flex flex-col">
                <div class="p-5 sm:p-6 border-b border-slate-200/70 dark:border-white/[0.08] flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-12 h-12 rounded-2xl overflow-hidden bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center shrink-0">
                            <img
                                v-if="alumno.foto_url"
                                :src="alumno.foto_url"
                                :alt="`Foto de ${alumno.nombre_completo}`"
                                class="w-full h-full object-cover"
                            />
                            <span v-else class="font-display font-black text-base text-sky-600 dark:text-sky-400">
                                {{ alumno.nombre?.charAt(0) || 'A' }}
                            </span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-display font-black text-lg text-slate-900 dark:text-white uppercase truncate">
                                {{ alumno.nombre_completo }}
                            </h3>
                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                <span class="font-mono text-xs font-bold text-sky-700 dark:text-sky-400">
                                    Matrícula: {{ alumno.matricula }}
                                </span>
                                <span :class="alumno.activo ? 'badge badge-blue text-[10px]' : 'badge badge-slate text-[10px]'">
                                    {{ alumno.activo ? 'Activo' : 'Inactivo' }}
                                </span>
                                <span v-if="alumno.activo && alumno.asistio_hoy" class="badge badge-emerald text-[10px]">
                                    Asistió hoy ({{ alumno.hora_asistencia_hoy }})
                                </span>
                                <span v-else-if="alumno.activo" class="badge badge-amber text-[10px]">
                                    Pendiente hoy
                                </span>
                            </div>
                        </div>
                    </div>

                    <button type="button" class="btn-icon shrink-0" aria-label="Cerrar ficha" @click="emit('close')">
                        <AppIcon name="x" size="w-5 h-5" />
                    </button>
                </div>

                <div class="p-5 sm:p-6 overflow-y-auto custom-scroll flex-1 space-y-5">
                    <!-- Datos académicos y personales -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-400">Nivel / Grado / Grupo</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 mt-0.5 block">
                                {{ alumno.nivel_educativo || 'Sin definir' }}
                                <template v-if="alumno.grado || alumno.grupo">
                                    · {{ alumno.grado }} {{ alumno.grupo }}
                                </template>
                            </span>
                        </div>
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-400">CURP / Sexo / Edad</span>
                            <span class="font-mono font-bold text-slate-800 dark:text-slate-100 mt-0.5 block">
                                {{ alumno.curp || 'Sin CURP' }} · {{ alumno.sexo }}
                                <template v-if="alumno.edad !== null && alumno.edad !== undefined">
                                    · {{ alumno.edad }} años
                                </template>
                            </span>
                        </div>
                        <div class="sm:col-span-2 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-400">Diagnóstico / Observaciones</span>
                            <span class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5 block">
                                {{ alumno.discapacidad || 'Sin diagnóstico registrado' }}
                            </span>
                            <p v-if="alumno.comentarios" class="text-slate-500 dark:text-slate-400 mt-1">
                                {{ alumno.comentarios }}
                            </p>
                        </div>

                        <div class="sm:col-span-2 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/5">
                            <span class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300">Última asistencia</span>
                            <span class="font-mono font-bold text-slate-800 dark:text-slate-100 mt-0.5 block tabular-nums">
                                <template v-if="alumno.asistio_hoy">
                                    Hoy · {{ alumno.hora_asistencia_hoy }}
                                </template>
                                <template v-else-if="alumno.ultima_asistencia">
                                    {{ alumno.ultima_asistencia }}
                                </template>
                                <template v-else>Sin registros aún</template>
                            </span>
                        </div>
                    </div>

                    <!-- Tutores vinculados -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h4 class="font-display font-black text-sm text-slate-900 dark:text-white">
                                Tutores vinculados ({{ (alumno.tutores ?? []).length }})
                            </h4>
                            <Link href="/tutores" class="text-xs font-bold text-sky-700 dark:text-sky-400 hover:underline">
                                Ir a directorio de tutores
                            </Link>
                        </div>

                        <div v-if="(alumno.tutores ?? []).length > 0" v-auto-animate class="space-y-2">
                            <div
                                v-for="t in alumno.tutores"
                                :key="t.id"
                                :class="desvinculandoTutorId === t.id ? 'row-deleting' : ''"
                                class="p-3 rounded-2xl border border-slate-200/70 dark:border-white/10 bg-white dark:bg-slate-800/50 flex items-center justify-between gap-3 transition-colors"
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
                                    <InlineConfirm
                                        :confirming="confirmandoDesvincularId === t.id"
                                        :loading="desvinculandoTutorId === t.id"
                                        prompt="¿Quitar?"
                                        confirm-label="Quitar"
                                        cancel-label="No"
                                        loading-label="Quitando..."
                                        trigger-icon="unlink"
                                        :trigger-label="`Desvincular a ${t.nombre_completo}`"
                                        trigger-title="Desvincular tutor"
                                        @request="confirmandoDesvincularId = t.id"
                                        @confirm="desvincularTutor(t.id)"
                                        @cancel="confirmandoDesvincularId = null"
                                    />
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
                            @submit.prevent="vincularTutor"
                        >
                            <p class="text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1.5">
                                <AppIcon name="link" size="w-3.5 h-3.5 text-sky-500" />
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
                                <ActionButton
                                    type="submit"
                                    variant="secondary"
                                    size="sm"
                                    :loading="vinculandoTutor"
                                    :success="vinculoExito"
                                    :disabled="!formVinculo.tutor_id"
                                    loading-text="Vinculando..."
                                    success-text="Vinculado"
                                >
                                    Guardar vínculo
                                </ActionButton>
                            </div>
                        </form>
                    </div>

                    <!-- Accesos rápidos autorizados -->
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200/70 dark:border-white/[0.08]">
                        <div class="flex flex-wrap gap-2">
                            <Link
                                v-if="permisosPerfil.credenciales_generar && alumno.activo"
                                :href="`/credenciales?filtro=alumnos&busqueda=${encodeURIComponent(alumno.matricula)}`"
                                class="btn-secondary text-xs"
                            >
                                <AppIcon name="id-card" size="w-4 h-4" />
                                <span>Credencial QR</span>
                            </Link>
                            <Link
                                v-if="permisosPerfil.expedientes_consultar"
                                :href="`/expedientes?busqueda=${encodeURIComponent(alumno.matricula)}`"
                                class="btn-secondary text-xs"
                            >
                                <AppIcon name="folder" size="w-4 h-4" />
                                <span>Expedientes privados ({{ alumno.expedientes_count ?? 0 }})</span>
                            </Link>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                v-if="permisosPerfil.alumnos_actualizar"
                                type="button"
                                class="btn-premium text-xs"
                                @click="emit('edit', alumno)"
                            >
                                <AppIcon name="edit" size="w-4 h-4" />
                                <span>Editar</span>
                            </button>
                            <button type="button" class="btn-ghost text-xs" @click="emit('close')">
                                Cerrar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Transition>
</template>
