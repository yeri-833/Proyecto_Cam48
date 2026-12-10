<script setup>
import { useForm } from '@inertiajs/vue3';
import { onUnmounted, ref, watch } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { animateShakeError } from '@/utils/motionEngine';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    modoEdicion: {
        type: Boolean,
        default: false,
    },
    alumno: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'saved']);

const guardadoAlumnoExito = ref(false);
const modalFormularioPanelRef = ref(null);
let timerExitoAlumno = null;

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

watch(
    () => [props.show, props.modoEdicion, props.alumno],
    ([abierto, esEdicion, alumno]) => {
        if (!abierto) return;
        guardadoAlumnoExito.value = false;
        form.clearErrors();

        if (esEdicion && alumno) {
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
        } else {
            form.reset();
            form.sexo = 'M';
            form.activo = true;
            form.foto_perfil = null;
            form._method = 'post';
        }
    }
);

onUnmounted(() => {
    if (timerExitoAlumno !== null) {
        clearTimeout(timerExitoAlumno);
        timerExitoAlumno = null;
    }
});

const handleFotoChange = (event) => {
    const files = event.target?.files;
    form.foto_perfil = files && files.length > 0 ? files[0] : null;
};

const guardarAlumno = () => {
    const matriculaObjetivo = props.modoEdicion ? props.alumno?.matricula : form.matricula;
    const url = props.modoEdicion
        ? `/alumnos/${encodeURIComponent(props.alumno?.matricula || '')}`
        : '/alumnos';

    form.post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            guardadoAlumnoExito.value = true;
            form.reset('foto_perfil');
            if (timerExitoAlumno !== null) clearTimeout(timerExitoAlumno);
            timerExitoAlumno = setTimeout(() => {
                guardadoAlumnoExito.value = false;
                emit('saved', matriculaObjetivo);
                timerExitoAlumno = null;
            }, 340);
        },
        onError: () => {
            animateShakeError(modalFormularioPanelRef.value);
        },
    });
};
</script>

<template>
    <Transition name="modal-pop">
        <div
            v-if="show"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            :aria-label="modoEdicion ? 'Editar expediente de alumno' : 'Registrar nuevo alumno'"
        >
            <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm" @click="emit('close')"></div>

            <div
                ref="modalFormularioPanelRef"
                class="modal-panel relative w-full max-w-2xl bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10 max-h-[90vh] flex flex-col"
            >
                <div class="p-5 sm:p-6 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-center bg-slate-50/50 dark:bg-slate-900/50 shrink-0">
                    <div>
                        <h3 class="font-display font-black text-lg text-slate-900 dark:text-white">
                            {{ modoEdicion ? 'Editar Expediente de Alumno' : 'Registrar Nuevo Alumno' }}
                        </h3>
                        <p v-if="modoEdicion && alumno" class="text-xs text-sky-600 dark:text-sky-400 font-mono font-bold mt-0.5">
                            Matrícula: {{ alumno.matricula }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="btn-icon"
                        aria-label="Cerrar ventana"
                        @click="emit('close')"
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
                                class="input-premium w-full file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-sky-50 file:text-sky-700 cursor-pointer"
                                @change="handleFotoChange"
                            />
                            <p v-if="form.errors.foto_perfil" class="field-error">{{ form.errors.foto_perfil }}</p>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-3">
                        <button type="button" class="btn-ghost" @click="emit('close')">
                            Cancelar
                        </button>
                        <ActionButton
                            type="submit"
                            :loading="form.processing"
                            :success="guardadoAlumnoExito"
                            loading-text="Guardando..."
                            success-text="Guardado"
                        >
                            {{ modoEdicion ? 'Guardar Cambios' : 'Registrar Alumno' }}
                        </ActionButton>
                    </div>
                </form>
            </div>
        </div>
    </Transition>
</template>
