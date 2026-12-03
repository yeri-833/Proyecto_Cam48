<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import Pagination from '@/Components/Pagination.vue';
import AppShell from '@/Layouts/AppShell.vue';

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
const archivoInput = ref(null);
const arrastrandoArchivo = ref(false);
const confirmandoEliminarId = ref(null);
let debounce = null;

watch(busqueda, (valor) => {
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(() => {
        router.get('/expedientes', valor.trim() !== '' ? { busqueda: valor.trim() } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 280);
});

const form = useForm({
    matricula: '',
    archivo: null,
});

const asignarArchivo = (file) => {
    form.archivo = file || null;
};

const onArchivoChange = (event) => {
    const files = event.target?.files;
    asignarArchivo(files && files.length > 0 ? files[0] : null);
};

const onDropArchivo = (event) => {
    arrastrandoArchivo.value = false;
    const files = event.dataTransfer?.files;
    if (files && files.length > 0) {
        asignarArchivo(files[0]);
    }
};

const limpiarArchivoSeleccionado = () => {
    form.archivo = null;
    if (archivoInput.value) {
        archivoInput.value.value = '';
    }
};

const formatearBytes = (bytes) => {
    if (!bytes || bytes <= 0) return '0 KB';
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
};

const tipoDocumento = (nombre) => {
    const ext = String(nombre || '').split('.').pop()?.toLowerCase() || '';
    if (ext === 'pdf') return { label: 'PDF', clase: 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200/80 dark:border-rose-500/30' };
    if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) return { label: 'IMG', clase: 'bg-[#E6F8F7] dark:bg-[#006A6A]/25 text-[#004F50] dark:text-[#9FF1F0] border-[#8CDDDD]/80 dark:border-[#67B8B8]/30' };
    if (['doc', 'docx'].includes(ext)) return { label: 'DOC', clase: 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200/80 dark:border-indigo-500/30' };
    return { label: 'ARC', clase: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-white/10' };
};

const subirDocumento = () => {
    form.post('/expedientes', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            limpiarArchivoSeleccionado();
        },
    });
};

const confirmarEliminar = (id) => {
    confirmandoEliminarId.value = null;
    router.delete(`/expedientes/${id}`, { preserveScroll: true });
};
</script>

<template>
    <div>
        <Head title="Expedientes Privados" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div>
                    <h1 class="font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tracking-tight text-balance">
                        Expedientes <span class="text-gradient-primary">Privados</span>
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400 mt-1">
                        Bóveda privada exclusiva de Dirección con acceso protegido y registro de auditoría.
                    </p>
                </div>

                <!-- Formulario de carga con zona arrastrar y soltar -->
                <section class="premium-card-static p-5 sm:p-6">
                    <h2 class="font-display font-black text-base text-slate-900 dark:text-white mb-4">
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

                        <div class="lg:col-span-6">
                            <label for="exp-file" class="field-label">Documento (PDF, JPG, PNG, Word · máx. 10 MB) *</label>
                            <div
                                class="rounded-2xl border-2 border-dashed px-4 py-3 transition-colors"
                                :class="
                                    arrastrandoArchivo
                                        ? 'border-[#006A6A] bg-[#E6F8F7] dark:bg-[#006A6A]/20'
                                        : 'border-[#E0BFB9] dark:border-white/15 bg-[#F5EFE4]/60 dark:bg-[#2B211B]/50'
                                "
                                @dragover.prevent="arrastrandoArchivo = true"
                                @dragleave.prevent="arrastrandoArchivo = false"
                                @drop.prevent="onDropArchivo"
                            >
                                <input
                                    id="exp-file"
                                    ref="archivoInput"
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"
                                    class="sr-only"
                                    @change="onArchivoChange"
                                />
                                <div v-if="!form.archivo" class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <span class="text-slate-600 dark:text-slate-300">
                                        Arrastra un archivo aquí o selecciona desde tu equipo
                                    </span>
                                    <label for="exp-file" class="btn-ghost min-h-[36px] px-3 py-1.5 text-xs cursor-pointer">
                                        Elegir archivo
                                    </label>
                                </div>
                                <div v-else class="flex items-center justify-between gap-3 text-xs">
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-900 dark:text-white truncate">{{ form.archivo.name }}</p>
                                        <p class="text-[11px] text-slate-500 tabular-nums">{{ formatearBytes(form.archivo.size) }}</p>
                                    </div>
                                    <button
                                        type="button"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 cursor-pointer shrink-0"
                                        aria-label="Quitar archivo seleccionado"
                                        @click="limpiarArchivoSeleccionado"
                                    >
                                        <AppIcon name="x" size="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                            <p v-if="form.errors.archivo" class="field-error">{{ form.errors.archivo }}</p>
                        </div>

                        <div class="lg:col-span-2">
                            <button
                                type="submit"
                                :disabled="form.processing || !form.matricula || !form.archivo"
                                class="btn-premium w-full"
                            >
                                <AppIcon name="folder" size="w-4 h-4" />
                                <span>{{ form.processing ? 'Subiendo...' : 'Subir' }}</span>
                            </button>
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

                    <div v-auto-animate class="divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <article
                            v-for="doc in archivos.data"
                            :key="doc.id"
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
                                            class="font-mono text-xs font-bold text-[#006A6A] dark:text-[#9FF1F0] hover:underline cursor-pointer"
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
                                <template v-if="confirmandoEliminarId === doc.id">
                                    <span class="text-xs font-bold text-rose-600 dark:text-rose-400 mr-1">¿Eliminar?</span>
                                    <button
                                        type="button"
                                        class="btn-danger text-xs min-h-[38px] px-3 py-1.5"
                                        @click="confirmarEliminar(doc.id)"
                                    >
                                        Confirmar
                                    </button>
                                    <button
                                        type="button"
                                        class="btn-ghost text-xs min-h-[38px] px-3 py-1.5"
                                        @click="confirmandoEliminarId = null"
                                    >
                                        Cancelar
                                    </button>
                                </template>

                                <template v-else>
                                    <a :href="doc.ver_url" target="_blank" rel="noopener" class="btn-secondary text-xs min-h-[40px] py-1.5">
                                        <AppIcon name="eye" size="w-3.5 h-3.5" />
                                        <span>Ver</span>
                                    </a>
                                    <a :href="doc.descargar_url" class="btn-premium text-xs min-h-[40px] py-1.5">
                                        <AppIcon name="download" size="w-3.5 h-3.5" />
                                        <span>Descargar</span>
                                    </a>
                                    <button
                                        type="button"
                                        class="btn-icon text-rose-500 hover:text-rose-600"
                                        aria-label="Eliminar documento"
                                        title="Eliminar documento"
                                        @click="confirmandoEliminarId = doc.id"
                                    >
                                        <AppIcon name="trash" size="w-4 h-4" />
                                    </button>
                                </template>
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
    </div>
</template>
