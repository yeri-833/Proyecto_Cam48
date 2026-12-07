<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { prefersReducedMotion } from '@/utils/motionEngine';

const props = defineProps({
    modelValue: {
        type: Object, // File | null
        default: null,
    },
    accept: {
        type: String,
        default: '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx',
    },
    uploading: {
        type: Boolean,
        default: false,
    },
    progress: {
        type: Number,
        default: 0,
    },
    uploaded: {
        type: Boolean,
        default: false,
    },
    canUpload: {
        type: Boolean,
        default: false,
    },
    autoUploadOnDrop: {
        type: Boolean,
        default: false,
    },
    inputId: {
        type: String,
        default: 'exp-file',
    },
});

const emit = defineEmits(['update:modelValue', 'upload', 'clear']);

const fileInputRef = ref(null);
const isDragging = ref(false);
const displayProgress = ref(0);
const localPhase = ref('idle'); // idle | dragover | ready | merging | uploading | completing | done

let rafId = null;
let phaseTimer = null;

const clearTimers = () => {
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId);
        rafId = null;
    }
    if (phaseTimer !== null) {
        window.clearTimeout(phaseTimer);
        phaseTimer = null;
    }
};

onUnmounted(clearTimers);

const fileExt = computed(() => {
    const name = props.modelValue?.name || '';
    const ext = name.split('.').pop()?.toUpperCase() || 'FILE';
    return ext.slice(0, 4);
});

const fileSizeText = computed(() => {
    const bytes = props.modelValue?.size || 0;
    if (!bytes) return '';
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
});

const isMerged = computed(
    () =>
        localPhase.value === 'merging' ||
        localPhase.value === 'uploading' ||
        localPhase.value === 'completing' ||
        localPhase.value === 'done'
);

const showFloatingPct = computed(
    () => localPhase.value === 'uploading' || localPhase.value === 'completing'
);

const pctClamp = computed(() => Math.max(0, Math.min(100, Math.round(displayProgress.value))));

const animateProgressTo = (target, durationMs = 520) =>
    new Promise((resolve) => {
        if (prefersReducedMotion()) {
            displayProgress.value = target;
            resolve();
            return;
        }
        const from = displayProgress.value;
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / durationMs);
            const eased = 1 - Math.pow(1 - t, 3);
            displayProgress.value = from + (target - from) * eased;
            if (t < 1) {
                rafId = window.requestAnimationFrame(step);
            } else {
                rafId = null;
                resolve();
            }
        };
        rafId = window.requestAnimationFrame(step);
    });

watch(
    () => props.uploading,
    (isUp) => {
        if (isUp) {
            clearTimers();
            displayProgress.value = 6;
            localPhase.value = 'merging';
            phaseTimer = window.setTimeout(() => {
                localPhase.value = 'uploading';
                const target = Math.max(24, Math.min(92, props.progress || 76));
                animateProgressTo(target, 600);
            }, prefersReducedMotion() ? 0 : 190);
        } else if (!props.uploaded && (localPhase.value === 'merging' || localPhase.value === 'uploading')) {
            clearTimers();
            displayProgress.value = 0;
            localPhase.value = props.modelValue ? 'ready' : 'idle';
        }
    }
);

watch(
    () => props.progress,
    (pct) => {
        if (localPhase.value === 'uploading' && pct > displayProgress.value) {
            displayProgress.value = Math.min(96, pct);
        }
    }
);

watch(
    () => props.uploaded,
    async (isDone) => {
        if (!isDone) {
            if (localPhase.value === 'done') {
                localPhase.value = props.modelValue ? 'ready' : 'idle';
                displayProgress.value = 0;
            }
            return;
        }

        clearTimers();
        localPhase.value = 'completing';
        await animateProgressTo(100, prefersReducedMotion() ? 0 : 320);

        phaseTimer = window.setTimeout(() => {
            localPhase.value = 'done';
        }, prefersReducedMotion() ? 0 : 220);
    }
);

watch(
    () => props.modelValue,
    (file) => {
        if (props.uploading || props.uploaded) return;
        if (!file) {
            if (fileInputRef.value) fileInputRef.value.value = '';
            localPhase.value = isDragging.value ? 'dragover' : 'idle';
        } else {
            localPhase.value = 'ready';
        }
    }
);

const abrirSelector = () => {
    if (isMerged.value) return;
    fileInputRef.value?.click();
};

const onFileChange = (event) => {
    const files = event.target?.files;
    const file = files && files.length > 0 ? files[0] : null;
    emit('update:modelValue', file);
};

const onDragEnter = () => {
    if (isMerged.value) return;
    isDragging.value = true;
    localPhase.value = 'dragover';
};

const onDragOver = () => {
    if (isMerged.value) return;
    isDragging.value = true;
    if (localPhase.value !== 'dragover') {
        localPhase.value = 'dragover';
    }
};

const onDragLeave = (event) => {
    if (event.currentTarget?.contains(event.relatedTarget)) return;
    isDragging.value = false;
    if (!isMerged.value) {
        localPhase.value = props.modelValue ? 'ready' : 'idle';
    }
};

const onDrop = (event) => {
    isDragging.value = false;
    if (isMerged.value) return;
    const files = event.dataTransfer?.files;
    if (files && files.length > 0) {
        const file = files[0];
        emit('update:modelValue', file);
        if (props.autoUploadOnDrop && props.canUpload) {
            phaseTimer = window.setTimeout(() => {
                emit('upload');
            }, 90);
        }
    } else {
        localPhase.value = props.modelValue ? 'ready' : 'idle';
    }
};

const limpiar = () => {
    if (fileInputRef.value) fileInputRef.value.value = '';
    emit('update:modelValue', null);
    emit('clear');
    localPhase.value = 'idle';
};

const triggerUpload = () => {
    if (!props.canUpload || !props.modelValue || isMerged.value) return;
    emit('upload');
};
</script>

<template>
    <div class="relative pt-5 pb-1">
        <!-- Filtro SVG metaball / gooey para unir el círculo izquierdo y la píldora al iniciar subida -->
        <svg class="sr-only" width="0" height="0" aria-hidden="true">
            <defs>
                <filter :id="`upload-goo-${inputId}`">
                    <feGaussianBlur in="SourceGraphic" stdDeviation="6" result="blur" />
                    <feColorMatrix
                        in="blur"
                        mode="matrix"
                        values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 22 -9"
                        result="goo"
                    />
                    <feComposite in="SourceGraphic" in2="goo" operator="atop" />
                </filter>
            </defs>
        </svg>

        <!-- Porcentaje flotante sincronizado con el progreso real (estilo Upload Animation V2) -->
        <Transition name="toast-slide">
            <div
                v-if="showFloatingPct"
                class="pointer-events-none absolute top-0 z-20 -translate-x-1/2 transition-[left,color] duration-150"
                :style="{ left: `${Math.max(12, Math.min(88, pctClamp))}%` }"
            >
                <span
                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold font-mono tabular-nums shadow-xs border"
                    :class="
                        pctClamp >= 100
                            ? 'bg-emerald-50 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                            : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-white/10'
                    "
                >
                    {{ pctClamp }}%
                </span>
            </div>
        </Transition>

        <!-- Partículas burbuja en la esquina superior derecha al completar -->
        <div
            v-if="localPhase === 'done'"
            class="pointer-events-none absolute top-1 left-1/2 translate-x-16 z-20"
            aria-hidden="true"
        >
            <span class="upload-bubble-1 absolute w-2 h-2 rounded-full border border-emerald-500/80 bg-emerald-400/25"></span>
            <span class="upload-bubble-2 absolute left-3 top-1 w-1.5 h-1.5 rounded-full bg-emerald-400/80"></span>
            <span class="upload-bubble-3 absolute -left-2 top-2 w-1.5 h-1.5 rounded-full border border-sky-400/80 bg-sky-300/30"></span>
        </div>

        <input
            :id="inputId"
            ref="fileInputRef"
            type="file"
            :accept="accept"
            class="sr-only"
            @change="onFileChange"
        />

        <!-- Contenedor principal táctil con dropzone -->
        <div
            class="relative flex items-center transition-[transform] duration-200"
            :class="[
                localPhase === 'dragover' ? 'scale-[1.015]' : '',
                localPhase === 'done' ? 'justify-center' : 'justify-start',
            ]"
            @dragenter.prevent="onDragEnter"
            @dragover.prevent="onDragOver"
            @dragleave.prevent="onDragLeave"
            @drop.prevent="onDrop"
        >
            <!-- Estado completado compacto (✓ Subido) -->
            <Transition name="inline-confirm" mode="out-in">
                <div
                    v-if="localPhase === 'done'"
                    key="done-pill"
                    role="status"
                    aria-live="polite"
                    class="inline-flex items-center justify-center gap-2 h-12 px-6 rounded-full bg-emerald-600 text-white font-semibold text-sm shadow-lg ring-4 ring-white dark:ring-[#141A26]"
                >
                    <svg
                        class="w-4 h-4 shrink-0"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M5 13l4 4L19 7" class="action-check-path" />
                    </svg>
                    <span>Subido</span>
                </div>

                <!-- Píldora dividida -> fusión líquida -> barra de progreso -->
                <div
                    v-else
                    key="active-pill"
                    class="relative w-full h-12 flex items-center"
                >
                    <!-- Capa de fondo con filtro gooey/metaball -->
                    <div
                        class="pointer-events-none absolute inset-0 flex items-center"
                        :style="isMerged ? { filter: `url(#upload-goo-${inputId})` } : undefined"
                        aria-hidden="true"
                    >
                        <!-- Círculo izquierdo -->
                        <div
                            class="h-12 w-12 rounded-full shrink-0 transition-[background-color,transform] duration-200"
                            :class="
                                localPhase === 'dragover'
                                    ? 'bg-emerald-100 dark:bg-emerald-500/25'
                                    : isMerged
                                      ? 'bg-slate-100 dark:bg-slate-800 translate-x-2'
                                      : 'bg-slate-100 dark:bg-slate-800 border border-slate-200/90 dark:border-white/10 shadow-xs'
                            "
                        ></div>

                        <!-- Puente líquido al fusionarse -->
                        <div
                            class="h-8 transition-[width,opacity,background-color] duration-200"
                            :class="
                                isMerged
                                    ? 'w-4 -mx-2 opacity-100 bg-slate-100 dark:bg-slate-800'
                                    : 'w-2.5 opacity-0'
                            "
                        ></div>

                        <!-- Píldora derecha -->
                        <div
                            class="h-12 flex-1 rounded-full transition-[background-color,border-color] duration-200"
                            :class="
                                localPhase === 'dragover'
                                    ? 'bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-300 dark:border-emerald-500/40'
                                    : isMerged
                                      ? 'bg-slate-100 dark:bg-slate-800'
                                      : 'bg-slate-100/95 dark:bg-slate-800/90 border border-slate-200/90 dark:border-white/10 shadow-xs'
                            "
                        ></div>
                    </div>

                    <!-- Capa de progreso esmeralda recortada en la cápsula unida -->
                    <div
                        v-if="isMerged"
                        class="pointer-events-none absolute inset-0 rounded-full overflow-hidden ring-2 ring-white dark:ring-[#141A26]"
                        aria-hidden="true"
                    >
                        <div
                            class="h-full transition-[width,background-color] duration-150"
                            :class="
                                pctClamp >= 100
                                    ? 'bg-emerald-500/90 dark:bg-emerald-500/80'
                                    : 'bg-emerald-500/20 dark:bg-emerald-400/25'
                            "
                            :style="{ width: `${pctClamp}%` }"
                        ></div>
                    </div>

                    <!-- Capa interactiva nítida (iconos, texto, archivo y botón subir) -->
                    <div class="relative z-10 w-full h-12 flex items-center">
                        <!-- Icono izquierdo (nube o insignia de archivo inclinada al arrastrar) -->
                        <button
                            type="button"
                            class="w-12 h-12 rounded-full shrink-0 inline-flex items-center justify-center cursor-pointer transition-transform duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#009FE3]"
                            :class="
                                localPhase === 'dragover'
                                    ? 'text-emerald-600 dark:text-emerald-300 -rotate-6 scale-105'
                                    : isMerged && pctClamp >= 100
                                      ? 'text-white'
                                      : 'text-[#006894] dark:text-sky-300 hover:scale-105'
                            "
                            :aria-label="modelValue ? 'Cambiar archivo' : 'Elegir archivo para subir'"
                            @click="abrirSelector"
                        >
                            <span
                                v-if="modelValue && !isMerged"
                                class="px-1.5 py-0.5 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/15 text-[10px] font-mono font-bold text-[#006894] dark:text-sky-300 shadow-2xs -rotate-3"
                            >
                                {{ fileExt }}
                            </span>
                            <svg
                                v-else
                                class="w-5 h-5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M12 16V8" />
                                <path d="M8.5 11.5L12 8l3.5 3.5" />
                                <path d="M20 16.5A4.5 4.5 0 0017.5 8h-.4A6 6 0 005.2 9.8 4 4 0 006 17.5h2" />
                            </svg>
                        </button>

                        <!-- Espaciador que colapsa al fusionarse -->
                        <span
                            class="shrink-0 transition-[width] duration-200"
                            :class="isMerged ? 'w-0' : 'w-2.5'"
                            aria-hidden="true"
                        ></span>

                        <!-- Contenido principal de la píldora -->
                        <div
                            class="flex-1 min-w-0 h-12 px-4 flex items-center justify-between gap-2.5 rounded-full"
                            :class="!modelValue && !isMerged ? 'cursor-pointer' : ''"
                            @click="!modelValue && !isMerged ? abrirSelector() : undefined"
                        >
                            <!-- Modo subiendo -->
                            <div
                                v-if="isMerged"
                                class="flex items-center gap-2 min-w-0 flex-1"
                            >
                                <span
                                    class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold shrink-0"
                                    :class="
                                        pctClamp >= 100
                                            ? 'bg-white/20 text-white'
                                            : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border border-slate-200/80 dark:border-white/10'
                                    "
                                >
                                    {{ fileExt }}
                                </span>
                                <span
                                    class="text-xs font-semibold truncate"
                                    :class="pctClamp >= 100 ? 'text-white' : 'text-slate-800 dark:text-slate-100'"
                                >
                                    {{ modelValue?.name || 'Subiendo documento...' }}
                                </span>
                            </div>

                            <!-- Modo dragover -->
                            <div
                                v-else-if="localPhase === 'dragover'"
                                class="flex items-center justify-between w-full gap-2"
                            >
                                <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-300 truncate">
                                    {{ autoUploadOnDrop && canUpload ? 'Suelta para subir ahora' : 'Suelta el archivo aquí' }}
                                </span>
                                <span class="text-[11px] font-medium text-emerald-600/80 dark:text-emerald-300/80 shrink-0">
                                    PDF · IMG · DOC
                                </span>
                            </div>

                            <!-- Modo archivo listo seleccionado -->
                            <template v-else-if="modelValue">
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-semibold text-slate-900 dark:text-white truncate">
                                        {{ modelValue.name }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                                        {{ fileSizeText }}
                                        <span v-if="!canUpload" class="text-amber-600 dark:text-amber-400 ml-1">
                                            · Selecciona un alumno
                                        </span>
                                    </p>
                                </div>

                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button
                                        type="button"
                                        class="w-7 h-7 rounded-full inline-flex items-center justify-center text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-500/15 transition-colors cursor-pointer"
                                        aria-label="Quitar archivo seleccionado"
                                        title="Quitar archivo"
                                        @click.stop="limpiar"
                                    >
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M18 6L6 18M6 6l12 12" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="!canUpload"
                                        class="h-8 px-3.5 rounded-full text-xs font-semibold text-white bg-[#006894] hover:bg-[#005276] active:scale-95 transition-[background-color,transform,opacity] duration-150 disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer"
                                        @click.stop="triggerUpload"
                                    >
                                        Subir
                                    </button>
                                </div>
                            </template>

                            <!-- Modo reposo (idle) -->
                            <div
                                v-else
                                class="flex items-center justify-between w-full gap-2"
                            >
                                <span class="text-xs font-medium text-slate-600 dark:text-slate-300 truncate">
                                    Arrastra un documento para subir o haz clic
                                </span>
                                <span class="hidden sm:inline-flex items-center px-2.5 py-1 rounded-full bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-white/10 text-[11px] font-semibold text-[#006894] dark:text-sky-300 shrink-0">
                                    Elegir archivo
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>
        </div>
    </div>
</template>
