<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import { prefersReducedMotion } from '@/utils/motionEngine';

const props = defineProps({
    slides: {
        type: Array,
        required: true,
    },
    modelValue: {
        type: Number,
        default: 0,
    },
    paused: {
        type: Boolean,
        default: false,
    },
    autoplayMs: {
        type: Number,
        default: 5600,
    },
});

const emit = defineEmits(['update:modelValue']);

const isDragging = ref(false);
const dragOffsetX = ref(0);
const pointerStartX = ref(0);
const pointerId = ref(null);
const brokenImages = ref({});
const progressKey = ref(0);
const reducedMotion = ref(false);

const total = computed(() => props.slides.length);
const activeIndex = computed(() => {
    if (total.value === 0) {
        return 0;
    }
    return ((props.modelValue % total.value) + total.value) % total.value;
});

const isEffectivelyPaused = computed(
    () => props.paused || isDragging.value || reducedMotion.value
);

let autoplayTimer = null;

const clearAutoplay = () => {
    if (autoplayTimer !== null) {
        window.clearInterval(autoplayTimer);
        autoplayTimer = null;
    }
};

const goTo = (index) => {
    if (total.value === 0) {
        return;
    }
    const normalized = ((index % total.value) + total.value) % total.value;
    emit('update:modelValue', normalized);
    progressKey.value += 1;
};

const nextSlide = () => goTo(activeIndex.value + 1);
const prevSlide = () => goTo(activeIndex.value - 1);

const startAutoplay = () => {
    clearAutoplay();
    if (reducedMotion.value || total.value <= 1) {
        return;
    }
    autoplayTimer = window.setInterval(() => {
        if (!isEffectivelyPaused.value && !document.hidden) {
            nextSlide();
        }
    }, props.autoplayMs);
};

watch(
    () => props.modelValue,
    () => {
        progressKey.value += 1;
        if (!reducedMotion.value) {
            startAutoplay();
        }
    }
);

onMounted(() => {
    reducedMotion.value = prefersReducedMotion();
    startAutoplay();
});

onUnmounted(() => {
    clearAutoplay();
});

const trackStyle = computed(() => ({
    transform: `translate3d(calc(-${activeIndex.value * 100}% + ${dragOffsetX.value}px), 0, 0)`,
    transition: isDragging.value
        ? 'none'
        : 'transform 680ms cubic-bezier(0.22, 1, 0.36, 1)',
}));

const onPointerDown = (event) => {
    if (event.button !== 0 && event.pointerType === 'mouse') {
        return;
    }
    if (event.target.closest('button')) {
        return;
    }
    pointerId.value = event.pointerId;
    pointerStartX.value = event.clientX;
    dragOffsetX.value = 0;
    isDragging.value = true;
    event.currentTarget?.setPointerCapture?.(event.pointerId);
};

const onPointerMove = (event) => {
    if (!isDragging.value || pointerId.value !== event.pointerId) {
        return;
    }
    dragOffsetX.value = event.clientX - pointerStartX.value;
};

const finishPointerDrag = (event) => {
    if (!isDragging.value || pointerId.value !== event.pointerId) {
        return;
    }
    const dx = dragOffsetX.value;
    isDragging.value = false;
    pointerId.value = null;
    dragOffsetX.value = 0;

    if (dx <= -60) {
        nextSlide();
    } else if (dx >= 60) {
        prevSlide();
    }
};

const onImageError = (id) => {
    brokenImages.value = { ...brokenImages.value, [id]: true };
};

defineExpose({
    goTo,
    nextSlide,
    prevSlide,
    progressKey,
    isEffectivelyPaused,
});
</script>

<template>
    <div
        class="absolute inset-0 overflow-hidden select-none touch-pan-y group/carousel"
        :class="isDragging ? 'cursor-grabbing' : 'cursor-grab'"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="finishPointerDrag"
        @pointercancel="finishPointerDrag"
    >
        <!-- Carrusel full-bleed con deslizamiento suave y zoom cinematográfico -->
        <div
            class="flex w-full h-full will-change-transform"
            :style="trackStyle"
        >
            <div
                v-for="(slide, idx) in slides"
                :key="slide.id"
                class="relative w-full h-full shrink-0 overflow-hidden"
            >
                <img
                    v-if="slide.imagen && !brokenImages[slide.id]"
                    :src="slide.imagen"
                    :alt="slide.imagenAlt || slide.titulo"
                    draggable="false"
                    class="w-full h-full object-cover pointer-events-none"
                    :class="
                        activeIndex === idx && !reducedMotion
                            ? 'slide-ken-burns'
                            : 'scale-100'
                    "
                    @error="onImageError(slide.id)"
                />
            </div>
        </div>

        <!-- Degradado editorial superior e inferior para legibilidad perfecta -->
        <div class="fullbleed-scrim absolute inset-0 pointer-events-none" aria-hidden="true"></div>

        <!-- Flechas discretas Liquid Glass al pasar el cursor -->
        <button
            type="button"
            aria-label="Imagen anterior"
            class="liquid-arrow absolute left-4 top-1/2 -translate-y-1/2 z-20 w-10 h-10 rounded-full flex items-center justify-center text-white/90 hover:text-white opacity-0 group-hover/carousel:opacity-100 focus-visible:opacity-100 transition-all duration-300 cursor-pointer active:scale-95"
            @click.stop="prevSlide"
        >
            <AppIcon name="chevron-left" size="w-5 h-5" />
        </button>

        <button
            type="button"
            aria-label="Imagen siguiente"
            class="liquid-arrow absolute right-4 top-1/2 -translate-y-1/2 z-20 w-10 h-10 rounded-full flex items-center justify-center text-white/90 hover:text-white opacity-0 group-hover/carousel:opacity-100 focus-visible:opacity-100 transition-all duration-300 cursor-pointer active:scale-95"
            @click.stop="nextSlide"
        >
            <AppIcon name="chevron-right" size="w-5 h-5" />
        </button>
    </div>
</template>

<style scoped>
.fullbleed-scrim {
    background:
        linear-gradient(
            to bottom,
            rgba(7, 19, 38, 0.56) 0%,
            rgba(7, 19, 38, 0.14) 18%,
            rgba(7, 19, 38, 0) 34%
        ),
        linear-gradient(
            to top,
            rgba(7, 19, 38, 0.88) 0%,
            rgba(7, 19, 38, 0.72) 18%,
            rgba(7, 19, 38, 0.42) 38%,
            rgba(7, 19, 38, 0.12) 56%,
            rgba(7, 19, 38, 0) 72%
        );
}

.liquid-arrow {
    background: rgba(7, 19, 38, 0.42);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    box-shadow:
        inset 0 0 0 1px rgba(255, 255, 255, 0.22),
        inset 0 1px 0 rgba(255, 255, 255, 0.34),
        0 10px 24px -8px rgba(0, 0, 0, 0.5);
}

.liquid-arrow:hover {
    background: rgba(7, 19, 38, 0.62);
}

.slide-ken-burns {
    animation: kenBurnsZoom 6200ms ease-out forwards;
}

@keyframes kenBurnsZoom {
    from {
        transform: scale(1.06);
    }
    to {
        transform: scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .slide-ken-burns {
        animation: none;
        transform: scale(1);
    }
}
</style>
