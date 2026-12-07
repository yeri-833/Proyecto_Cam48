<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import PdfCanvasViewer from '@/Components/PdfCanvasViewer.vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    documents: {
        type: Array,
        default: () => [],
    },
    activeIndex: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['close', 'update:activeIndex']);

const closeBtnRef = ref(null);
const pdfViewerRef = ref(null);
const cargando = ref(true);
const errorCarga = ref(false);
const zoom = ref(1);
const rotacion = ref(0);
const pdfPaginaActual = ref(1);
const pdfTotalPaginas = ref(0);
const panX = ref(0);
const panY = ref(0);
const arrastrando = ref(false);
let startPanX = 0;
let startPanY = 0;
let originPanX = 0;
let originPanY = 0;
let activePointerId = null;
let previousFocusEl = null;

const total = computed(() => props.documents.length);
const indiceSeguro = computed(() => {
    if (total.value === 0) return 0;
    return Math.max(0, Math.min(total.value - 1, props.activeIndex));
});
const docActual = computed(() => props.documents[indiceSeguro.value] ?? null);

const extensionActual = computed(() =>
    String(docActual.value?.nombre_original || '')
        .split('.')
        .pop()
        ?.toLowerCase() || ''
);

const modoVista = computed(() => {
    if (!docActual.value) return 'none';
    const mime = String(docActual.value.tipo_mime || '').toLowerCase();
    const ext = extensionActual.value;

    if (
        mime.startsWith('image/') ||
        ['jpg', 'jpeg', 'png', 'webp'].includes(ext)
    ) {
        return 'image';
    }
    if (mime === 'application/pdf' || ext === 'pdf') {
        return 'pdf';
    }
    return 'unsupported';
});

const etiquetaTipo = computed(() => {
    if (modoVista.value === 'image') {
        return {
            label: 'IMG',
            clase: 'bg-sky-500/20 text-sky-300 border-sky-400/35',
        };
    }
    if (modoVista.value === 'pdf') {
        return {
            label: 'PDF',
            clase: 'bg-rose-500/20 text-rose-300 border-rose-400/35',
        };
    }
    return {
        label: extensionActual.value.toUpperCase().slice(0, 4) || 'DOC',
        clase: 'bg-indigo-500/20 text-indigo-300 border-indigo-400/35',
    };
});

const puedeAnterior = computed(() => total.value > 1 && indiceSeguro.value > 0);
const puedeSiguiente = computed(() => total.value > 1 && indiceSeguro.value < total.value - 1);

const resetTransform = () => {
    zoom.value = 1;
    rotacion.value = 0;
    panX.value = 0;
    panY.value = 0;
    arrastrando.value = false;
    activePointerId = null;
};

const zoomIn = () => {
    zoom.value = Math.min(3, Math.round((zoom.value + 0.25) * 100) / 100);
};

const zoomOut = () => {
    const next = Math.max(0.5, Math.round((zoom.value - 0.25) * 100) / 100);
    zoom.value = next;
    if (next <= 1) {
        panX.value = 0;
        panY.value = 0;
    }
};

const toggleQuickZoom = () => {
    if (zoom.value > 1.05) {
        resetTransform();
    } else {
        zoom.value = 1.75;
    }
};

const rotarDerecha = () => {
    rotacion.value = (rotacion.value + 90) % 360;
};

const irAnterior = () => {
    if (puedeAnterior.value) {
        emit('update:activeIndex', indiceSeguro.value - 1);
    }
};

const irSiguiente = () => {
    if (puedeSiguiente.value) {
        emit('update:activeIndex', indiceSeguro.value + 1);
    }
};

const cerrar = () => {
    emit('close');
};

const onWheelStage = (event) => {
    if (modoVista.value !== 'image') return;
    event.preventDefault();
    if (event.deltaY < 0) {
        zoomIn();
    } else {
        zoomOut();
    }
};

const onPointerDownImg = (event) => {
    if (modoVista.value !== 'image' || zoom.value <= 1) return;
    if (event.button !== 0 && event.pointerType === 'mouse') return;
    arrastrando.value = true;
    activePointerId = event.pointerId;
    startPanX = event.clientX;
    startPanY = event.clientY;
    originPanX = panX.value;
    originPanY = panY.value;
    event.currentTarget?.setPointerCapture?.(event.pointerId);
};

const onPointerMoveImg = (event) => {
    if (!arrastrando.value || activePointerId !== event.pointerId) return;
    panX.value = originPanX + (event.clientX - startPanX);
    panY.value = originPanY + (event.clientY - startPanY);
};

const onPointerUpImg = (event) => {
    if (!arrastrando.value || activePointerId !== event.pointerId) return;
    arrastrando.value = false;
    activePointerId = null;
};

const onPdfLoaded = ({ total: totalPags }) => {
    pdfTotalPaginas.value = totalPags || 0;
    cargando.value = false;
};

const onPdfPageChange = ({ page, total: totalPags }) => {
    pdfPaginaActual.value = page;
    pdfTotalPaginas.value = totalPags;
};

const onPdfError = () => {
    cargando.value = false;
    errorCarga.value = true;
};

const manejarTeclado = (event) => {
    if (!props.show) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        cerrar();
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        irAnterior();
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        irSiguiente();
    } else if (modoVista.value === 'image' || modoVista.value === 'pdf') {
        if (event.key === '+' || event.key === '=') {
            event.preventDefault();
            zoomIn();
        } else if (event.key === '-') {
            event.preventDefault();
            zoomOut();
        } else if (event.key === '0') {
            event.preventDefault();
            resetTransform();
        } else if (event.key.toLowerCase() === 'r') {
            event.preventDefault();
            rotarDerecha();
        }
    }
};

const restaurarScroll = () => {
    document.body.style.overflow = '';
};

watch(
    () => [props.show, docActual.value?.id],
    ([abierto]) => {
        resetTransform();
        pdfPaginaActual.value = 1;
        pdfTotalPaginas.value = 0;
        errorCarga.value = false;
        cargando.value = abierto && modoVista.value !== 'unsupported';
    }
);

watch(
    () => props.show,
    (abierto) => {
        if (abierto) {
            previousFocusEl = document.activeElement;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', manejarTeclado);
            nextTick(() => {
                closeBtnRef.value?.focus({ preventScroll: true });
            });
        } else {
            restaurarScroll();
            window.removeEventListener('keydown', manejarTeclado);
            if (previousFocusEl && typeof previousFocusEl.focus === 'function') {
                nextTick(() => previousFocusEl?.focus?.({ preventScroll: true }));
            }
            previousFocusEl = null;
        }
    }
);

onUnmounted(() => {
    restaurarScroll();
    window.removeEventListener('keydown', manejarTeclado);
});

const estiloImagen = computed(() => ({
    transform: `translate3d(${panX.value}px, ${panY.value}px, 0) scale(${zoom.value}) rotate(${rotacion.value}deg)`,
    transition: arrastrando.value
        ? 'none'
        : 'transform 220ms cubic-bezier(0.22, 1, 0.36, 1)',
}));
</script>

<template>
    <Teleport to="body">
        <Transition name="doc-preview">
            <div
                v-if="show && docActual"
                class="fixed inset-0 h-dvh z-[80] flex flex-col overflow-hidden bg-[#080c12]/90 backdrop-blur-md text-slate-100 select-none"
                role="dialog"
                aria-modal="true"
                :aria-label="`Vista previa de ${docActual.nombre_original}`"
                @click.self="cerrar"
            >
                <!-- Barra flotante superior Liquid Glass -->
                <header class="relative z-20 shrink-0 px-3 sm:px-6 py-3 bg-[#10151d]/90 backdrop-blur-xl border-b border-white/10 flex flex-wrap items-center justify-between gap-3">
                    <!-- Identidad del documento -->
                    <div class="flex items-center gap-3 min-w-[180px] flex-1">
                        <span
                            class="px-2.5 py-1 rounded-lg border text-[11px] font-black font-mono shrink-0"
                            :class="etiquetaTipo.clase"
                        >
                            {{ etiquetaTipo.label }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="font-display font-semibold text-sm text-white truncate" :title="docActual.nombre_original">
                                {{ docActual.nombre_original }}
                            </p>
                            <p class="text-[11px] text-slate-300/85 truncate">
                                <span class="font-mono text-sky-300 font-semibold">{{ docActual.matricula }}</span>
                                <span class="mx-1.5 text-slate-500">·</span>
                                <span>{{ docActual.alumno_nombre }}</span>
                                <span class="hidden lg:inline mx-1.5 text-slate-500">·</span>
                                <span class="hidden lg:inline tabular-nums">{{ docActual.tamano_legible }}</span>
                            </p>
                        </div>
                    </div>

                    <!-- Controles ópticos centrales (páginas PDF / zoom / rotación / archivos) -->
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <!-- Selector de página para PDF -->
                        <div
                            v-if="modoVista === 'pdf' && pdfTotalPaginas > 1"
                            class="inline-flex items-center p-1 rounded-xl bg-white/[0.06] border border-white/10 gap-0.5"
                        >
                            <button
                                type="button"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 text-slate-200 flex items-center justify-center transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                                title="Página anterior"
                                aria-label="Página anterior"
                                :disabled="pdfPaginaActual <= 1"
                                @click="pdfViewerRef?.prevPage()"
                            >
                                <AppIcon name="chevron-left" size="w-4 h-4" />
                            </button>
                            <span class="px-2 text-[11px] font-mono text-slate-200 tabular-nums">
                                Pág. {{ pdfPaginaActual }} / {{ pdfTotalPaginas }}
                            </span>
                            <button
                                type="button"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 text-slate-200 flex items-center justify-center transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                                title="Página siguiente"
                                aria-label="Página siguiente"
                                :disabled="pdfPaginaActual >= pdfTotalPaginas"
                                @click="pdfViewerRef?.nextPage()"
                            >
                                <AppIcon name="chevron-right" size="w-4 h-4" />
                            </button>
                        </div>

                        <div
                            v-if="modoVista === 'image' || modoVista === 'pdf'"
                            class="inline-flex items-center p-1 rounded-xl bg-white/[0.06] border border-white/10 gap-0.5"
                        >
                            <button
                                type="button"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 text-slate-200 flex items-center justify-center transition-colors cursor-pointer disabled:opacity-40"
                                title="Alejar (-)"
                                aria-label="Alejar imagen"
                                :disabled="zoom <= 0.5"
                                @click="zoomOut"
                            >
                                <span class="text-base font-bold leading-none">−</span>
                            </button>
                            <button
                                type="button"
                                class="min-w-[52px] h-8 px-2 rounded-lg hover:bg-white/10 text-xs font-mono font-semibold text-slate-100 tabular-nums transition-colors cursor-pointer"
                                title="Restablecer ajuste (0)"
                                aria-label="Restablecer zoom"
                                @click="resetTransform"
                            >
                                {{ Math.round(zoom * 100) }}%
                            </button>
                            <button
                                type="button"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 text-slate-200 flex items-center justify-center transition-colors cursor-pointer disabled:opacity-40"
                                title="Acercar (+)"
                                aria-label="Acercar imagen"
                                :disabled="zoom >= 3"
                                @click="zoomIn"
                            >
                                <AppIcon name="plus" size="w-3.5 h-3.5" />
                            </button>
                            <div class="w-px h-4 bg-white/15 mx-0.5" aria-hidden="true"></div>
                            <button
                                type="button"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 text-slate-200 flex items-center justify-center transition-colors cursor-pointer"
                                title="Rotar 90° (R)"
                                aria-label="Rotar 90 grados"
                                @click="rotarDerecha"
                            >
                                <AppIcon name="refresh" size="w-3.5 h-3.5" />
                            </button>
                        </div>

                        <div
                            v-if="total > 1"
                            class="hidden xl:inline-flex items-center p-1 rounded-xl bg-white/[0.06] border border-white/10 gap-0.5"
                        >
                            <button
                                type="button"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 text-slate-200 flex items-center justify-center transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                                title="Documento anterior (←)"
                                aria-label="Documento anterior"
                                :disabled="!puedeAnterior"
                                @click="irAnterior"
                            >
                                <AppIcon name="chevron-left" size="w-4 h-4" />
                            </button>
                            <span class="px-2 text-[11px] font-mono text-slate-300 tabular-nums">
                                {{ indiceSeguro + 1 }} / {{ total }}
                            </span>
                            <button
                                type="button"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 text-slate-200 flex items-center justify-center transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                                title="Documento siguiente (→)"
                                aria-label="Documento siguiente"
                                :disabled="!puedeSiguiente"
                                @click="irSiguiente"
                            >
                                <AppIcon name="chevron-right" size="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Acciones derechas: Descargar + Cerrar -->
                    <div class="flex items-center gap-2 shrink-0">
                        <a
                            :href="docActual.descargar_url"
                            :download="docActual.nombre_original"
                            class="min-h-[40px] px-3.5 rounded-xl bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-xs inline-flex items-center gap-1.5 transition-[background-color,transform] duration-150 active:scale-[0.97]"
                        >
                            <AppIcon name="download" size="w-3.5 h-3.5" />
                            <span class="hidden sm:inline">Descargar</span>
                        </a>

                        <button
                            ref="closeBtnRef"
                            type="button"
                            class="w-10 h-10 rounded-xl bg-white/[0.08] hover:bg-white/15 border border-white/10 text-slate-200 hover:text-white flex items-center justify-center transition-[background-color,color,transform] duration-150 active:scale-95 cursor-pointer"
                            title="Cerrar vista previa (Esc)"
                            aria-label="Cerrar vista previa"
                            @click="cerrar"
                        >
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>
                </header>

                <!-- Escenario central de previsualización -->
                <div
                    class="doc-preview-stage relative flex-1 min-h-0 flex items-center justify-center overflow-hidden"
                    :class="modoVista === 'pdf' ? 'p-0' : 'p-4 sm:p-6'"
                    @click.self="cerrar"
                    @wheel="onWheelStage"
                >
                    <!-- Indicador de carga mientras llega el archivo privado -->
                    <div
                        v-if="cargando && !errorCarga"
                        class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-3 pointer-events-none"
                        role="status"
                        aria-live="polite"
                    >
                        <div class="w-12 h-12 rounded-2xl bg-[#141b26]/90 border border-white/10 flex items-center justify-center shadow-xl">
                            <svg class="w-6 h-6 animate-spin text-sky-400" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="2.5" />
                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                            </svg>
                        </div>
                        <span class="text-xs font-medium text-slate-300">Cargando documento seguro...</span>
                    </div>

                    <!-- Vista previa de Imagen (PNG / JPG / WEBP) -->
                    <template v-if="modoVista === 'image' && !errorCarga">
                        <img
                            :key="docActual.id"
                            :src="docActual.ver_url"
                            :alt="docActual.nombre_original"
                            draggable="false"
                            :style="estiloImagen"
                            class="max-w-full max-h-full object-contain rounded-xl shadow-[0_24px_70px_-18px_rgba(0,0,0,0.85)] outline outline-1 -outline-offset-1 outline-white/15 will-change-transform"
                            :class="[
                                cargando ? 'opacity-0' : 'opacity-100 transition-opacity duration-200',
                                zoom > 1 ? (arrastrando ? 'cursor-grabbing' : 'cursor-grab') : 'cursor-zoom-in',
                            ]"
                            @load="cargando = false"
                            @error="cargando = false; errorCarga = true"
                            @dblclick="toggleQuickZoom"
                            @pointerdown="onPointerDownImg"
                            @pointermove="onPointerMoveImg"
                            @pointerup="onPointerUpImg"
                            @pointercancel="onPointerUpImg"
                        />
                    </template>

                    <!-- Vista previa de PDF limpia en canvas HiDPI (cero barra duplicada del navegador) -->
                    <template v-else-if="modoVista === 'pdf' && !errorCarga">
                        <PdfCanvasViewer
                            ref="pdfViewerRef"
                            :key="docActual.id"
                            :url="docActual.ver_url"
                            :zoom="zoom"
                            :rotation="rotacion"
                            @loaded="onPdfLoaded"
                            @page-change="onPdfPageChange"
                            @error="onPdfError"
                        />
                    </template>

                    <!-- Respaldo limpio para Word (.doc/.docx) o error de carga -->
                    <div
                        v-else
                        class="w-full max-w-md rounded-3xl bg-[#141a22] border border-white/12 p-7 text-center space-y-4 shadow-2xl"
                    >
                        <div class="w-16 h-16 rounded-2xl bg-indigo-500/15 border border-indigo-400/30 text-indigo-300 font-mono font-black text-base flex items-center justify-center mx-auto">
                            {{ etiquetaTipo.label }}
                        </div>
                        <div class="space-y-1.5">
                            <h2 class="font-display font-bold text-lg text-white break-words text-balance">
                                {{ errorCarga ? 'No se pudo cargar la vista previa' : 'Vista previa no disponible para este formato' }}
                            </h2>
                            <p class="text-xs sm:text-sm text-slate-300 text-pretty leading-relaxed">
                                {{
                                    errorCarga
                                        ? 'Ocurrió un problema al abrir el archivo en línea. Puedes descargarlo directamente a tu equipo.'
                                        : `Los archivos ${etiquetaTipo.label} (Word) se abren mejor en tu aplicación de escritorio. Descárgalo de forma segura sin salir de Expedientes.`
                                }}
                            </p>
                        </div>
                        <div class="pt-1 flex flex-wrap items-center justify-center gap-2.5">
                            <a
                                :href="docActual.descargar_url"
                                :download="docActual.nombre_original"
                                class="min-h-[42px] px-4 rounded-xl bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-xs sm:text-sm inline-flex items-center gap-2 transition-[background-color,transform] active:scale-[0.97]"
                            >
                                <AppIcon name="download" size="w-4 h-4" />
                                <span>Descargar documento</span>
                            </a>
                            <button
                                type="button"
                                class="min-h-[42px] px-4 rounded-xl bg-white/[0.08] hover:bg-white/15 border border-white/10 text-slate-200 font-semibold text-xs sm:text-sm cursor-pointer transition-colors"
                                @click="cerrar"
                            >
                                Volver a lista
                            </button>
                        </div>
                    </div>

                    <!-- Flechas laterales flotantes cuando hay varios documentos -->
                    <button
                        v-if="puedeAnterior"
                        type="button"
                        class="hidden md:flex absolute left-5 top-1/2 -translate-y-1/2 z-20 w-11 h-11 rounded-full bg-[#10151d]/80 hover:bg-[#1a2331] backdrop-blur-md border border-white/15 text-white items-center justify-center shadow-lg transition-[background-color,transform] active:scale-95 cursor-pointer"
                        aria-label="Documento anterior"
                        @click.stop="irAnterior"
                    >
                        <AppIcon name="chevron-left" size="w-5 h-5" />
                    </button>

                    <button
                        v-if="puedeSiguiente"
                        type="button"
                        class="hidden md:flex absolute right-5 top-1/2 -translate-y-1/2 z-20 w-11 h-11 rounded-full bg-[#10151d]/80 hover:bg-[#1a2331] backdrop-blur-md border border-white/15 text-white items-center justify-center shadow-lg transition-[background-color,transform] active:scale-95 cursor-pointer"
                        aria-label="Documento siguiente"
                        @click.stop="irSiguiente"
                    >
                        <AppIcon name="chevron-right" size="w-5 h-5" />
                    </button>
                </div>

                <!-- Pie discreto con atajos -->
                <footer class="relative z-20 shrink-0 px-4 sm:px-6 py-2 bg-[#10151d]/90 border-t border-white/[0.08] flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-400">
                    <div class="flex items-center gap-2">
                        <span>Acceso auditado · Bóveda privada CAM #48</span>
                        <span v-if="total > 1" class="px-2 py-0.5 rounded-md bg-white/[0.06] font-mono text-[10px] text-slate-300 tabular-nums">
                            Archivo {{ indiceSeguro + 1 }} / {{ total }}
                        </span>
                    </div>
                    <span class="hidden sm:inline font-mono text-[10px] text-slate-400">
                        <template v-if="modoVista === 'image'">Doble clic / Rueda: zoom · R: rotar · </template>
                        <template v-else-if="modoVista === 'pdf'">+ / −: zoom · R: rotar · </template>
                        <template v-if="total > 1">← / →: cambiar archivo · </template>
                        Esc: cerrar
                    </span>
                </footer>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.doc-preview-enter-active,
.doc-preview-leave-active {
    transition: opacity 200ms cubic-bezier(0.22, 1, 0.36, 1);
}

.doc-preview-enter-active .doc-preview-stage,
.doc-preview-leave-active .doc-preview-stage {
    transition: transform 240ms cubic-bezier(0.22, 1, 0.36, 1), opacity 200ms ease;
}

.doc-preview-enter-from,
.doc-preview-leave-to {
    opacity: 0;
}

.doc-preview-enter-from .doc-preview-stage {
    opacity: 0;
    transform: scale(0.95);
}

.doc-preview-leave-to .doc-preview-stage {
    opacity: 0;
    transform: scale(0.97);
}

@media (prefers-reduced-motion: reduce) {
    .doc-preview-enter-active,
    .doc-preview-leave-active,
    .doc-preview-enter-active .doc-preview-stage,
    .doc-preview-leave-active .doc-preview-stage {
        transition: opacity 120ms linear;
        transform: none !important;
    }
}
</style>
