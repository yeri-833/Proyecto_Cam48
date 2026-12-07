<script setup>
import { onUnmounted, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import { prefersReducedMotion } from '@/utils/motionEngine';

const props = defineProps({
    label: {
        type: String,
        default: 'Mantén para eliminar',
    },
    holdingLabel: {
        type: String,
        default: 'Confirmando...',
    },
    icon: {
        type: String,
        default: 'trash',
    },
    holdingIcon: {
        type: String,
        default: 'check-circle',
    },
    duration: {
        type: Number,
        default: 750,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['confirm']);

const buttonRef = ref(null);
const overlayRef = ref(null);
const isHolding = ref(false);
const showTapHint = ref(false);

let activeAnim = null;
let holdStartMs = 0;
let activePointerId = null;
let keyHolding = false;
let hintTimer = null;

const clearHintTimer = () => {
    if (hintTimer !== null) {
        window.clearTimeout(hintTimer);
        hintTimer = null;
    }
};

const triggerTapHint = () => {
    clearHintTimer();
    showTapHint.value = true;
    hintTimer = window.setTimeout(() => {
        showTapHint.value = false;
        hintTimer = null;
    }, 1500);
};

const cancelAnimation = () => {
    if (activeAnim) {
        activeAnim.onfinish = null;
        try {
            activeAnim.cancel();
        } catch {
            // Ignorar
        }
        activeAnim = null;
    }
};

const completarConfirmacion = () => {
    isHolding.value = false;
    activePointerId = null;
    keyHolding = false;
    clearHintTimer();
    showTapHint.value = false;

    const btn = buttonRef.value;
    if (btn && typeof btn.animate === 'function' && !prefersReducedMotion()) {
        btn.animate(
            [
                { transform: 'scale(0.97)' },
                { transform: 'scale(1.045)', offset: 0.55 },
                { transform: 'scale(1)' },
            ],
            { duration: 220, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' }
        );
    }

    emit('confirm');
};

const iniciarSostenido = () => {
    if (props.disabled) {
        return;
    }

    // Respetar preferencia de movimiento reducido: confirmar sin obligar animación larga
    if (prefersReducedMotion()) {
        completarConfirmacion();
        return;
    }

    const overlay = overlayRef.value;
    if (!overlay || typeof overlay.animate !== 'function') {
        completarConfirmacion();
        return;
    }

    clearHintTimer();
    showTapHint.value = false;
    isHolding.value = true;
    holdStartMs = performance.now();

    if (activeAnim) {
        try {
            activeAnim.playbackRate = 1;
            activeAnim.play();
            return;
        } catch {
            cancelAnimation();
        }
    }

    const anim = overlay.animate(
        [
            { clipPath: 'inset(0 100% 0 0)' },
            { clipPath: 'inset(0 0% 0 0)' },
        ],
        {
            duration: props.duration,
            easing: 'linear',
            fill: 'forwards',
        }
    );

    anim.onfinish = () => {
        if (activeAnim !== anim) {
            return;
        }
        const dir = anim.playbackRate;
        if (dir > 0) {
            activeAnim = null;
            completarConfirmacion();
        } else {
            cancelAnimation();
        }
    };

    activeAnim = anim;
};

const cancelarSostenido = () => {
    if (!isHolding.value && !activeAnim) {
        return;
    }

    const duracionToque = performance.now() - holdStartMs;
    const fueToqueCorto = isHolding.value && duracionToque < 220;

    isHolding.value = false;
    activePointerId = null;
    keyHolding = false;

    if (activeAnim) {
        try {
            if (activeAnim.playState === 'finished' && activeAnim.playbackRate > 0) {
                return;
            }
            activeAnim.playbackRate = -2.2;
            activeAnim.play();
        } catch {
            cancelAnimation();
        }
    }

    if (fueToqueCorto) {
        triggerTapHint();
    }
};

const onPointerDown = (event) => {
    if (event.button !== 0 && event.pointerType === 'mouse') {
        return;
    }
    activePointerId = event.pointerId;
    event.currentTarget?.setPointerCapture?.(event.pointerId);
    iniciarSostenido();
};

const onPointerUp = (event) => {
    if (activePointerId !== null && event.pointerId !== activePointerId) {
        return;
    }
    cancelarSostenido();
};

const onKeyDown = (event) => {
    if (event.repeat) {
        return;
    }
    if (event.key === ' ' || event.key === 'Enter') {
        event.preventDefault();
        keyHolding = true;
        iniciarSostenido();
    }
};

const onKeyUp = (event) => {
    if (keyHolding && (event.key === ' ' || event.key === 'Enter')) {
        event.preventDefault();
        cancelarSostenido();
    }
};

onUnmounted(() => {
    clearHintTimer();
    cancelAnimation();
});
</script>

<template>
    <button
        ref="buttonRef"
        type="button"
        :disabled="disabled"
        :aria-label="`${label} (mantén presionado para confirmar)`"
        :title="showTapHint ? 'Mantén presionado 0.75 s para confirmar' : 'Mantén presionado para confirmar'"
        class="hold-confirm-btn relative inline-flex items-center justify-center overflow-hidden rounded-md select-none touch-none border border-rose-300/80 dark:border-rose-400/35 bg-rose-100/90 dark:bg-rose-500/18 text-rose-800 dark:text-rose-200 font-semibold cursor-pointer focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-rose-500 disabled:opacity-50 disabled:cursor-not-allowed"
        :class="[
            compact ? 'px-2.5 py-1 text-[11px]' : 'px-3 py-1.5 text-xs',
            isHolding ? 'scale-[0.97] border-rose-500 dark:border-rose-400' : 'hover:bg-rose-200/75 dark:hover:bg-rose-500/25',
        ]"
        @click.stop
        @pointerdown.stop="onPointerDown"
        @pointerup.stop="onPointerUp"
        @pointercancel.stop="onPointerUp"
        @pointerleave.stop="onPointerUp"
        @keydown.stop="onKeyDown"
        @keyup.stop="onKeyUp"
        @blur="cancelarSostenido"
    >
        <!-- Capa base (estado en reposo) -->
        <span class="relative z-10 inline-flex items-center gap-1.5 whitespace-nowrap">
            <AppIcon :name="icon" :size="compact ? 'w-3 h-3' : 'w-3.5 h-3.5'" />
            <span>{{ showTapHint ? 'Mantén presionado' : label }}</span>
        </span>

        <!-- Capa de barrido clip-path (inspirada en jakub.kr/work/clip-path-buttons) -->
        <span
            ref="overlayRef"
            aria-hidden="true"
            class="hold-clip-overlay pointer-events-none absolute inset-0 z-20 inline-flex items-center justify-center gap-1.5 whitespace-nowrap bg-rose-600 dark:bg-rose-500 text-white font-semibold"
        >
            <AppIcon :name="holdingIcon" :size="compact ? 'w-3 h-3' : 'w-3.5 h-3.5'" />
            <span>{{ holdingLabel }}</span>
        </span>
    </button>
</template>

<style scoped>
.hold-confirm-btn {
    transition-property: transform, background-color, border-color, color;
    transition-duration: 160ms;
    transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
}

.hold-clip-overlay {
    clip-path: inset(0 100% 0 0);
    will-change: clip-path;
}
</style>
