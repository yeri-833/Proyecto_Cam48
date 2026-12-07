<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { prefersReducedMotion } from '@/utils/motionEngine';

const props = defineProps({
    label: {
        type: String,
        default: 'Descargar',
    },
    doneLabel: {
        type: String,
        default: 'Listo',
    },
    href: {
        type: String,
        default: '',
    },
    filename: {
        type: String,
        default: '',
    },
    action: {
        type: Function,
        default: null,
    },
    accent: {
        type: String,
        default: 'sky', // sky | emerald | navy
    },
    size: {
        type: String,
        default: 'md', // sm | md
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    fullWidth: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['error', 'complete']);

const rootRef = ref(null);
const phase = ref('idle'); // idle | furling | loading | done-circle | unfurling | settled
const progress = ref(0);
const currentW = ref(152);
const baseW = ref(152);
const sag = ref(0);
const dotPos = ref({ x: 76, y: 1, visible: false, scale: 1 });
const errorMessage = ref('');

const H = computed(() => (props.size === 'sm' ? 38 : 42));
const PAD_X = 4;
const PAD_T = 4;
const PAD_B = 14;

const palette = computed(() => {
    if (props.accent === 'emerald') {
        return {
            stroke: '#059669',
            strokeDark: '#34d399',
            dot: '#10b981',
            dotGlow: 'rgba(16, 185, 129, 0.6)',
            waveA: '#10b981',
            waveB: '#34d399',
            fillDone: 'rgba(16, 185, 129, 0.14)',
        };
    }
    return {
        stroke: '#006894',
        strokeDark: '#38bdf8',
        dot: '#009fe3',
        dotGlow: 'rgba(0, 159, 227, 0.65)',
        waveA: '#009fe3',
        waveB: '#38bdf8',
        fillDone: 'rgba(16, 185, 129, 0.14)',
    };
});

const viewW = computed(() => baseW.value + PAD_X * 2);
const viewH = computed(() => H.value + PAD_T + PAD_B);
const centerX = computed(() => viewW.value / 2);
const centerY = computed(() => PAD_T + H.value / 2);
const circleR = computed(() => H.value / 2 - 1);
const circleCircumference = computed(() => 2 * Math.PI * circleR.value);

const bump = (t, u = 0.5) => {
    const s = t < u ? t / u : (1 - t) / (1 - u);
    return 0.5 - 0.5 * Math.cos(Math.PI * Math.max(0, Math.min(1, s)));
};

const pillPathD = computed(() => {
    const h = H.value;
    const r = h / 2;
    const w = Math.max(h, currentW.value);
    const left = centerX.value - w / 2;
    const right = centerX.value + w / 2;
    const top = PAD_T;
    const bottom = PAD_T + h;
    const flatW = Math.max(0, w - h);
    const s = sag.value;

    if (flatW <= 0.5 && Math.abs(s) < 0.05) {
        return [
            `M ${centerX.value} ${top}`,
            `A ${r} ${r} 0 1 1 ${centerX.value} ${bottom}`,
            `A ${r} ${r} 0 1 1 ${centerX.value} ${top}`,
            'Z',
        ].join(' ');
    }

    const xL = left + r;
    const xR = right - r;
    const segments = [];
    segments.push(`M ${xL.toFixed(2)} ${top.toFixed(2)}`);
    segments.push(`L ${xR.toFixed(2)} ${top.toFixed(2)}`);
    segments.push(`A ${r.toFixed(2)} ${r.toFixed(2)} 0 0 1 ${xR.toFixed(2)} ${bottom.toFixed(2)}`);

    if (Math.abs(s) > 0.04 && flatW > 1) {
        const steps = 22;
        for (let i = 1; i <= steps; i++) {
            const u = i / steps;
            const x = xR - flatW * u;
            const dy = s * bump(u, 0.5);
            segments.push(`L ${x.toFixed(2)} ${(bottom + dy).toFixed(2)}`);
        }
    } else {
        segments.push(`L ${xL.toFixed(2)} ${bottom.toFixed(2)}`);
    }

    segments.push(`A ${r.toFixed(2)} ${r.toFixed(2)} 0 0 1 ${xL.toFixed(2)} ${top.toFixed(2)}`);
    segments.push('Z');
    return segments.join(' ');
});

const arcDashOffset = computed(() => circleCircumference.value * (1 - Math.max(0, Math.min(1, progress.value))));

const isCirclePhase = computed(() => phase.value === 'loading' || phase.value === 'done-circle');
const isBusy = computed(() => phase.value !== 'idle' && phase.value !== 'settled');

let rafId = null;
let resetTimer = null;
let resizeObserver = null;

const cancelAnimation = () => {
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId);
        rafId = null;
    }
    if (resetTimer !== null) {
        window.clearTimeout(resetTimer);
        resetTimer = null;
    }
};

const medirAncho = () => {
    const el = rootRef.value;
    if (!el) return;
    const measured = Math.max(H.value + 72, Math.round(el.offsetWidth));
    baseW.value = measured;
    if (phase.value === 'idle' || phase.value === 'settled') {
        currentW.value = measured;
    }
};

onMounted(() => {
    medirAncho();
    if (typeof ResizeObserver !== 'undefined' && rootRef.value) {
        resizeObserver = new ResizeObserver(() => {
            if (phase.value === 'idle' || phase.value === 'settled') {
                medirAncho();
            }
        });
        resizeObserver.observe(rootRef.value);
    }
});

onUnmounted(() => {
    cancelAnimation();
    resizeObserver?.disconnect();
});

const easeOutQuart = (t) => 1 - Math.pow(1 - t, 4);
const easeInOutCubic = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

const animateTween = (durationMs, onFrame) =>
    new Promise((resolve) => {
        const start = performance.now();
        const tick = (now) => {
            const t = Math.min(1, (now - start) / durationMs);
            onFrame(t);
            if (t < 1) {
                rafId = window.requestAnimationFrame(tick);
            } else {
                rafId = null;
                resolve();
            }
        };
        rafId = window.requestAnimationFrame(tick);
    });

const updateOrbitDot = (p) => {
    const angle = -Math.PI / 2 + p * Math.PI * 2;
    const r = circleR.value;
    dotPos.value = {
        x: centerX.value + r * Math.cos(angle),
        y: centerY.value + r * Math.sin(angle),
        visible: true,
        scale: 1,
    };
};

const extraerNombreArchivo = (header, fallbackUrl, propName) => {
    if (header) {
        const utf8Match = header.match(/filename\*=UTF-8''([^;]+)/i);
        if (utf8Match?.[1]) {
            try {
                return decodeURIComponent(utf8Match[1].replace(/['"]/g, ''));
            } catch {
                // fallback below
            }
        }
        const basicMatch = header.match(/filename="?([^";]+)"?/i);
        if (basicMatch?.[1]) {
            return basicMatch[1];
        }
    }
    if (propName) return propName;
    try {
        const urlObj = new URL(fallbackUrl, window.location.origin);
        const seg = urlObj.pathname.split('/').filter(Boolean).pop();
        return seg || 'archivo';
    } catch {
        return 'archivo';
    }
};

const ejecutarDescargaStream = async (url, onProgress) => {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    });

    if (!response.ok) {
        throw new Error(`No se pudo descargar (HTTP ${response.status}).`);
    }

    const total = Number(response.headers.get('content-length') || 0);
    const contentType = response.headers.get('content-type') || 'application/octet-stream';
    const disposition = response.headers.get('content-disposition') || '';
    const nombreFinal = extraerNombreArchivo(disposition, url, props.filename);

    let blob;
    if (response.body && typeof response.body.getReader === 'function') {
        const reader = response.body.getReader();
        const chunks = [];
        let loaded = 0;

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            if (value) {
                chunks.push(value);
                loaded += value.byteLength;
                if (total > 0) {
                    onProgress(Math.min(0.98, loaded / total));
                } else {
                    onProgress(Math.min(0.92, 1 - Math.exp(-loaded / 32768)));
                }
            }
        }
        blob = new Blob(chunks, { type: contentType });
    } else {
        blob = await response.blob();
    }

    onProgress(1);
    const blobUrl = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = blobUrl;
    a.download = nombreFinal;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.setTimeout(() => window.URL.revokeObjectURL(blobUrl), 4000);
};

const ejecutarResorteAbolladura = () =>
    new Promise((resolve) => {
        let sagVal = 0;
        let sagV = 148;
        let prev = performance.now();
        const start = prev;
        const dropDuration = 160;
        const startW = H.value;
        const targetW = baseW.value;
        let impactado = false;

        const step = (now) => {
            const dt = Math.min(0.032, (now - prev) / 1000);
            prev = now;
            const elapsed = now - start;

            const expandT = Math.min(1, elapsed / 260);
            currentW.value = startW + (targetW - startW) * easeOutQuart(expandT);

            if (elapsed < dropDuration) {
                const dtDrop = easeInOutCubic(elapsed / dropDuration);
                dotPos.value = {
                    x: centerX.value,
                    y: PAD_T + H.value * dtDrop,
                    visible: true,
                    scale: 1 - dtDrop * 0.2,
                };
            } else {
                if (!impactado) {
                    impactado = true;
                    sagVal = 0.2;
                    sagV = 152;
                }
                sagV += (-175 * sagVal - 10.5 * sagV) * dt;
                sagVal += sagV * dt;
                sag.value = sagVal;

                const fadeDot = Math.max(0, 1 - (elapsed - dropDuration) / 180);
                dotPos.value = {
                    x: centerX.value,
                    y: PAD_T + H.value + sagVal,
                    visible: fadeDot > 0.02,
                    scale: Math.max(0.2, fadeDot),
                };
            }

            const settled = impactado && Math.abs(sagVal) < 0.06 && Math.abs(sagV) < 0.45 && elapsed > 460;
            if (settled || elapsed > 1200) {
                sag.value = 0;
                currentW.value = targetW;
                dotPos.value = { x: centerX.value, y: PAD_T, visible: false, scale: 1 };
                rafId = null;
                resolve();
                return;
            }

            rafId = window.requestAnimationFrame(step);
        };

        rafId = window.requestAnimationFrame(step);
    });

const iniciar = async () => {
    if (props.disabled || isBusy.value) return;
    cancelAnimation();
    errorMessage.value = '';
    medirAncho();

    if (prefersReducedMotion()) {
        phase.value = 'loading';
        progress.value = 0.5;
        try {
            if (typeof props.action === 'function') {
                await props.action((p) => {
                    progress.value = Math.max(progress.value, Math.min(1, p));
                });
            } else if (props.href) {
                await ejecutarDescargaStream(props.href, (p) => {
                    progress.value = Math.max(progress.value, Math.min(1, p));
                });
            }
            progress.value = 1;
            phase.value = 'settled';
            emit('complete');
            resetTimer = window.setTimeout(() => {
                phase.value = 'idle';
                progress.value = 0;
            }, 1800);
        } catch (err) {
            phase.value = 'idle';
            progress.value = 0;
            errorMessage.value = err?.message || 'Error al descargar.';
            emit('error', err);
        }
        return;
    }

    try {
        // 1. Plegar píldora a círculo
        phase.value = 'furling';
        progress.value = 0;
        const startW = baseW.value;
        const circleW = H.value;
        await animateTween(230, (t) => {
            currentW.value = startW + (circleW - startW) * easeOutQuart(t);
        });

        // 2. Progreso en órbita + llenado líquido
        phase.value = 'loading';
        let realTarget = 0.08;
        let workFinished = false;
        let workError = null;
        const minSpinMs = 660;
        const loadingStart = performance.now();

        const reportProgress = (val) => {
            realTarget = Math.max(realTarget, Math.min(1, val));
        };

        const workPromise = (async () => {
            if (typeof props.action === 'function') {
                await props.action(reportProgress);
                realTarget = 1;
            } else if (props.href) {
                await ejecutarDescargaStream(props.href, reportProgress);
                realTarget = 1;
            } else {
                realTarget = 1;
            }
        })()
            .then(() => {
                workFinished = true;
            })
            .catch((err) => {
                workError = err;
                workFinished = true;
            });

        await new Promise((resolve) => {
            const loop = (now) => {
                const elapsed = now - loadingStart;
                const smoothFloor = Math.min(0.84, (elapsed / minSpinMs) * 0.84);
                const desired = workFinished && !workError
                    ? Math.min(1, Math.max(realTarget, elapsed / minSpinMs))
                    : Math.max(realTarget * 0.92, smoothFloor);

                progress.value += (desired - progress.value) * 0.22;
                if (workFinished && !workError && elapsed >= minSpinMs && progress.value > 0.985) {
                    progress.value = 1;
                }

                updateOrbitDot(progress.value);

                if (workError) {
                    rafId = null;
                    resolve();
                    return;
                }

                if (workFinished && elapsed >= minSpinMs && progress.value >= 1) {
                    rafId = null;
                    resolve();
                    return;
                }

                rafId = window.requestAnimationFrame(loop);
            };
            rafId = window.requestAnimationFrame(loop);
        });

        await workPromise;
        if (workError) {
            throw workError;
        }

        // 3. Pausa breve de palomita en el círculo lleno
        phase.value = 'done-circle';
        dotPos.value = { x: centerX.value, y: PAD_T, visible: true, scale: 1 };
        await animateTween(250, () => {});

        // 4. Expansión + caída del punto + abolladura con resorte amortiguado
        phase.value = 'unfurling';
        await ejecutarResorteAbolladura();

        phase.value = 'settled';
        emit('complete');

        resetTimer = window.setTimeout(() => {
            phase.value = 'idle';
            progress.value = 0;
        }, 2000);
    } catch (err) {
        cancelAnimation();
        sag.value = 0;
        currentW.value = baseW.value;
        dotPos.value = { x: centerX.value, y: PAD_T, visible: false, scale: 1 };
        phase.value = 'idle';
        progress.value = 0;
        errorMessage.value = err?.message || 'Error al descargar.';
        emit('error', err);
    }
};
</script>

<template>
    <div
        ref="rootRef"
        class="relative inline-flex items-center justify-center select-none"
        :class="fullWidth ? 'w-full' : ''"
        :style="{ height: `${H}px` }"
    >
        <button
            type="button"
            :disabled="disabled || isBusy"
            :aria-busy="isBusy ? 'true' : undefined"
            :aria-label="label"
            :title="title || label"
            class="relative inline-flex items-center justify-center w-full h-full px-4 cursor-pointer disabled:cursor-not-allowed focus:outline-none focus-visible:ring-2 focus-visible:ring-[#009FE3] rounded-full group"
            @click="iniciar"
        >
            <!-- Capa SVG sincronizada: fondo rellenable + borde físico + pista circular + punto orbital -->
            <svg
                class="absolute left-1/2 pointer-events-none overflow-visible"
                :style="{
                    width: `${viewW}px`,
                    height: `${viewH}px`,
                    top: `${-PAD_T}px`,
                    transform: 'translateX(-50%)',
                }"
                :viewBox="`0 0 ${viewW} ${viewH}`"
                aria-hidden="true"
            >
                <path
                    :d="pillPathD"
                    class="transition-colors duration-200"
                    :class="
                        phase === 'settled' || phase === 'unfurling'
                            ? 'fill-emerald-50/95 dark:fill-emerald-500/15'
                            : 'fill-white dark:fill-[#141A26] group-hover:fill-sky-50/80 dark:group-hover:fill-sky-500/10'
                    "
                />
                <path
                    :d="pillPathD"
                    fill="none"
                    stroke-width="1.5"
                    class="transition-colors duration-200"
                    :class="
                        phase === 'settled' || phase === 'unfurling'
                            ? 'stroke-emerald-500/75 dark:stroke-emerald-400/75'
                            : isCirclePhase
                              ? 'stroke-slate-200 dark:stroke-white/15'
                              : 'stroke-slate-300 dark:stroke-white/20 group-hover:stroke-[#006894] dark:group-hover:stroke-sky-400'
                    "
                />

                <!-- Pista circular de progreso (coincide exacto con el contorno del círculo) -->
                <circle
                    v-if="isCirclePhase"
                    :cx="centerX"
                    :cy="centerY"
                    :r="circleR"
                    fill="none"
                    :stroke="phase === 'done-circle' ? '#10b981' : palette.stroke"
                    stroke-width="2"
                    stroke-linecap="round"
                    :stroke-dasharray="circleCircumference"
                    :stroke-dashoffset="arcDashOffset"
                    :transform="`rotate(-90 ${centerX} ${centerY})`"
                />

                <!-- El punto luminoso que recorre la órbita y cae para abollar el borde -->
                <circle
                    v-if="dotPos.visible"
                    :cx="dotPos.x"
                    :cy="dotPos.y"
                    :r="3.2 * dotPos.scale"
                    :fill="phase === 'unfurling' || phase === 'done-circle' ? '#10b981' : palette.dot"
                    :style="{ filter: `drop-shadow(0 0 5px ${palette.dotGlow})` }"
                />
            </svg>

            <!-- Pozo líquido circular (solo visible mientras se llena en fase circular) -->
            <span
                v-if="isCirclePhase"
                class="pointer-events-none absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 rounded-full overflow-hidden"
                :style="{ width: `${H - 4}px`, height: `${H - 4}px` }"
                aria-hidden="true"
            >
                <span
                    class="absolute left-1/2 w-[180%] aspect-square rounded-[42%] bead-wave-a transition-[top] duration-100"
                    :style="{
                        top: `${102 - progress * 106}%`,
                        backgroundColor: phase === 'done-circle' ? '#10b981' : palette.waveA,
                        opacity: 0.78,
                    }"
                ></span>
                <span
                    class="absolute left-1/2 w-[185%] aspect-square rounded-[39%] bead-wave-b transition-[top] duration-100"
                    :style="{
                        top: `${104 - progress * 106}%`,
                        backgroundColor: phase === 'done-circle' ? '#34d399' : palette.waveB,
                        opacity: 0.45,
                    }"
                ></span>
            </span>

            <!-- Contenido de texto/icono (mide el ancho base de la píldora) -->
            <span
                class="relative z-10 inline-flex items-center justify-center gap-2 text-xs font-semibold whitespace-nowrap transition-opacity duration-150"
                :class="
                    phase === 'idle'
                        ? 'opacity-100 text-[#005B86] dark:text-sky-200'
                        : 'opacity-0 pointer-events-none'
                "
            >
                <span
                    class="w-5 h-5 rounded-full inline-flex items-center justify-center bg-sky-500/12 dark:bg-sky-400/15 text-[#006894] dark:text-sky-300 transition-transform duration-150 group-hover:translate-y-[1px]"
                >
                    <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 4v12" />
                        <path d="M7 11l5 5 5-5" />
                        <path d="M5 20h14" />
                    </svg>
                </span>
                <span>{{ label }}</span>
            </span>

            <!-- Glifo central en fase circular (archivo / palomita) -->
            <span
                v-if="isCirclePhase"
                class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center"
                aria-hidden="true"
            >
                <svg
                    v-if="phase === 'loading'"
                    class="w-4 h-4 text-slate-800 dark:text-white drop-shadow-xs"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="M12 3l6.5 9L12 21 5.5 12 12 3z" />
                </svg>
                <svg
                    v-else
                    class="w-4 h-4 text-white"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="M5 13l4 4L19 7" class="action-check-path" />
                </svg>
            </span>

            <!-- Etiqueta final sincronizada con el rebote del resorte (--sag) -->
            <span
                v-if="phase === 'unfurling' || phase === 'settled'"
                class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center gap-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"
                :style="{
                    transform: `translate3d(0, ${(sag * 0.45).toFixed(2)}px, 0) scale(${(1 - Math.abs(sag) * 0.004).toFixed(4)})`,
                }"
            >
                <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 13l4 4L19 7" class="action-check-path" />
                </svg>
                <span>{{ doneLabel }}</span>
            </span>
        </button>
    </div>
</template>
