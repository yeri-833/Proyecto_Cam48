<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import BeadDownloadButton from '@/Components/BeadDownloadButton.vue';
import DocumentPreviewModal from '@/Components/DocumentPreviewModal.vue';
import InlineConfirm from '@/Components/InlineConfirm.vue';
import Pagination from '@/Components/Pagination.vue';
import SkeletonLoader from '@/Components/SkeletonLoader.vue';
import UploadPillV2 from '@/Components/UploadPillV2.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { animateShakeError } from '@/utils/motionEngine';

const props = defineProps({
    archivos: {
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
const formCardRef = ref(null);
const confirmandoEliminarId = ref(null);
const eliminandoId = ref(null);
const cargandoLista = ref(false);
const subidaExito = ref(false);
const visorAbierto = ref(false);
const visorIndice = ref(0);
let debounce = null;
let timerSubidaExito = null;

const abrirVistaPrevia = (indice) => {
    visorIndice.value = indice;
    visorAbierto.value = true;
};

watch(busqueda, (valor) => {
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(() => {
        router.get('/expedientes', valor.trim() !== '' ? { busqueda: valor.trim() } : {}, {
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
    if (timerSubidaExito) clearTimeout(timerSubidaExito);
});

const form = useForm({
    matricula: '',
    archivo: null,
});

const tipoDocumento = (nombre) => {
    const ext = String(nombre || '').split('.').pop()?.toLowerCase() || '';
    if (ext === 'pdf') return { label: 'PDF', clase: 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200/80 dark:border-rose-500/30' };
    if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) return { label: 'IMG', clase: 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-200/80 dark:border-sky-500/30' };
    if (['doc', 'docx'].includes(ext)) return { label: 'DOC', clase: 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200/80 dark:border-indigo-500/30' };
    return { label: 'ARC', clase: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-white/10' };
};

const subirDocumento = () => {
    if (!form.matricula || !form.archivo || form.processing) return;
    form.post('/expedientes', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            subidaExito.value = true;
            if (timerSubidaExito) clearTimeout(timerSubidaExito);
            timerSubidaExito = setTimeout(() => {
                form.archivo = null;
                subidaExito.value = false;
                timerSubidaExito = null;
            }, 2200);
        },
        onError: () => {
            animateShakeError(formCardRef.value);
        },
    });
};

const confirmarEliminar = (id) => {
    confirmandoEliminarId.value = null;
    eliminandoId.value = id;
    router.delete(`/expedientes/${id}`, {
        preserveScroll: true,
        onFinish: () => {
            eliminandoId.value = null;
        },
    });
};
</script>

<template>
    <div>
        <Head title="Expedientes Privados" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div>
                    <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                        Expedientes Privados
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400 mt-1">
                        Bóveda privada exclusiva de Dirección con acceso protegido y registro de auditoría.
                    </p>
                </div>

                <!-- Formulario de carga con zona arrastrar y soltar -->
                <section ref="formCardRef" class="premium-card-static p-5 sm:p-6">
                    <h2 class="font-display font-semibold text-base text-slate-900 dark:text-white mb-4">
                        Resguardar nuevo documento
                    </h2>
                    <form class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end" @submit.prevent="subirDocumento">
                        <div class="lg:col-span-4">
                            <label for="exp-alumno" class="field-label">Alumno *</label>
                            <select id="exp-alumno" v-model="form.matricula" class="input-premium w-full" required>
                                <option value="">Selecciona un alumno...</option>
                                <option v-for="al in alumnos" :key="al.matricula" :value="al.matricula">
                                    {{ al.matricula }} · {{ al.nombre_completo }}
                                </option>
                            </select>
                            <p v-if="form.errors.matricula" class="field-error">{{ form.errors.matricula }}</p>
                        </div>

                        <div class="lg:col-span-8">
                            <label for="exp-file" class="field-label">Documento (PDF, JPG, PNG, Word · máx. 10 MB) *</label>
                            <UploadPillV2
                                v-model="form.archivo"
                                input-id="exp-file"
                                :uploading="form.processing"
                                :progress="form.progress?.percentage ?? 0"
                                :uploaded="subidaExito"
                                :can-upload="Boolean(form.matricula)"
                                :auto-upload-on-drop="true"
                                @upload="subirDocumento"
                            />
                            <p v-if="form.errors.archivo" class="field-error">{{ form.errors.archivo }}</p>
                        </div>
                    </form>
                </section>

                <!-- Listado de documentos -->
                <section class="premium-card-static overflow-hidden">
                    <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/60 dark:bg-slate-900/40">
                        <span class="badge badge-blue tabular-nums">{{ archivos.total ?? archivos.data.length }} documentos privados</span>
                        <div class="relative w-full sm:w-80">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <AppIcon name="search" size="w-4 h-4" />
                            </span>
                            <input
                                v-model="busqueda"
                                type="search"
                                aria-label="Buscar documento, matrícula o alumno"
                                placeholder="Buscar documento, matrícula o alumno..."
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

                    <SkeletonLoader :show="cargandoLista" variant="list" :rows="3" :delay-ms="150" />

                    <div v-auto-animate class="divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <article
                            v-for="(doc, idx) in archivos.data"
                            :key="doc.id"
                            :class="eliminandoId === doc.id ? 'row-deleting' : ''"
                            class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors"
                        >
                            <div class="flex items-start gap-3.5 min-w-0">
                                <span
                                    class="w-11 h-11 rounded-xl border text-[11px] font-black font-mono flex items-center justify-center shrink-0"
                                    :class="tipoDocumento(doc.nombre_original).clase"
                                >
                                    {{ tipoDocumento(doc.nombre_original).label }}
                                </span>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            class="font-mono text-xs font-bold text-sky-700 dark:text-sky-400 hover:underline cursor-pointer"
                                            title="Filtrar documentos de este alumno"
                                            @click="busqueda = doc.matricula"
                                        >
                                            {{ doc.matricula }}
                                        </button>
                                        <span class="badge badge-slate tabular-nums">{{ doc.tamano_legible }}</span>
                                    </div>
                                    <p class="font-bold text-sm text-slate-900 dark:text-white mt-1 break-all">
                                        {{ doc.nombre_original }}
                                    </p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        {{ doc.alumno_nombre }} · Subido {{ doc.fecha_subida }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <template v-if="confirmandoEliminarId !== doc.id && eliminandoId !== doc.id">
                                    <button
                                        type="button"
                                        class="btn-secondary text-xs min-h-[40px] py-1.5 cursor-pointer"
                                        @click="abrirVistaPrevia(idx)"
                                    >
                                        <AppIcon name="eye" size="w-3.5 h-3.5" />
                                        <span>Ver</span>
                                    </button>
                                    <BeadDownloadButton
                                        :href="doc.descargar_url"
                                        :filename="doc.nombre_original"
                                        label="Descargar"
                                        done-label="Descargado"
                                        accent="sky"
                                        size="sm"
                                    />
                                </template>

                                <InlineConfirm
                                    :confirming="confirmandoEliminarId === doc.id"
                                    :loading="eliminandoId === doc.id"
                                    prompt="¿Eliminar?"
                                    confirm-label="Confirmar"
                                    cancel-label="Cancelar"
                                    loading-label="Eliminando..."
                                    trigger-icon="trash"
                                    trigger-label="Eliminar documento"
                                    trigger-title="Eliminar documento"
                                    @request="confirmandoEliminarId = doc.id"
                                    @confirm="confirmarEliminar(doc.id)"
                                    @cancel="confirmandoEliminarId = null"
                                />
                            </div>
                        </article>

                        <div v-if="archivos.data.length === 0" class="p-10 text-center space-y-3">
                            <p class="font-bold text-sm text-slate-700 dark:text-slate-200">
                                {{ busqueda ? 'No hay documentos que coincidan con tu búsqueda' : 'Aún no hay documentos en la bóveda privada' }}
                            </p>
                            <button v-if="busqueda" type="button" class="btn-ghost text-xs" @click="busqueda = ''">
                                Limpiar búsqueda
                            </button>
                        </div>
                    </div>

                    <div v-if="archivos.links && archivos.links.length > 3" class="p-4 border-t border-slate-200/70 dark:border-white/[0.08]">
                        <Pagination :links="archivos.links" />
                    </div>
                </section>
            </div>
        </AppShell>

        <DocumentPreviewModal
            :show="visorAbierto"
            :documents="archivos.data"
            v-model:active-index="visorIndice"
            @close="visorAbierto = false"
        />
    </div>
</template>
