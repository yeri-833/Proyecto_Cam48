import { onUnmounted, ref, watch } from 'vue';

/**
 * Contador numérico suavizado con requestAnimationFrame (curva easeOutExpo).
 * Respeta prefers-reduced-motion actualizando instantáneamente si el usuario reduce movimiento.
 */
export function useCountUp(sourceGetter, durationMs = 360) {
    const initial = Number(sourceGetter()) || 0;
    const displayValue = ref(initial);
    let rafId = null;

    const animarHasta = (objetivo) => {
        if (rafId !== null) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }

        const destino = Number(objetivo) || 0;
        const inicio = displayValue.value;
        if (inicio === destino) {
            return;
        }

        const reduceMotion =
            typeof window !== 'undefined' &&
            window.matchMedia &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reduceMotion || typeof requestAnimationFrame !== 'function') {
            displayValue.value = destino;
            return;
        }

        const startTime = performance.now();

        const step = (now) => {
            const elapsed = now - startTime;
            const progress = Math.min(1, elapsed / durationMs);
            const eased = progress === 1 ? 1 : 1 - Math.pow(2, -10 * progress);
            displayValue.value = Math.round(inicio + (destino - inicio) * eased);

            if (progress < 1) {
                rafId = requestAnimationFrame(step);
            } else {
                displayValue.value = destino;
                rafId = null;
            }
        };

        rafId = requestAnimationFrame(step);
    };

    watch(sourceGetter, (nuevo) => {
        animarHasta(nuevo);
    });

    onUnmounted(() => {
        if (rafId !== null) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
    });

    return displayValue;
}
