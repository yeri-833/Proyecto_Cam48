<script setup>
import { computed } from 'vue';

const props = defineProps({
    type: {
        type: String,
        default: 'button',
    },
    variant: {
        type: String,
        default: 'primary', // primary | secondary | danger | ghost
    },
    size: {
        type: String,
        default: 'md', // xs | sm | md
    },
    loading: {
        type: Boolean,
        default: false,
    },
    success: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    loadingText: {
        type: String,
        default: '',
    },
    successText: {
        type: String,
        default: '',
    },
});

const variantClass = computed(() => {
    if (props.success) {
        return 'bg-emerald-600 hover:bg-emerald-600 text-white border border-emerald-600 shadow-sm';
    }
    if (props.variant === 'secondary') {
        return 'btn-secondary';
    }
    if (props.variant === 'danger') {
        return 'bg-rose-600 hover:bg-rose-700 text-white border border-rose-600 shadow-sm';
    }
    if (props.variant === 'ghost') {
        return 'bg-transparent hover:bg-slate-100 dark:hover:bg-white/[0.06] text-slate-700 dark:text-slate-200 border border-transparent';
    }
    return 'btn-premium';
});

const sizeClass = computed(() => {
    if (props.size === 'xs') {
        return '!min-h-[30px] !px-2.5 !py-1 !text-xs !rounded-md';
    }
    if (props.size === 'sm') {
        return '!min-h-[36px] !px-3.5 !py-1.5 !text-xs !rounded-lg';
    }
    return '';
});

const estadoActual = computed(() => {
    if (props.success) return 'success';
    if (props.loading) return 'loading';
    return 'idle';
});
</script>

<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        :aria-busy="loading ? 'true' : undefined"
        :class="[
            variantClass,
            sizeClass,
            'relative inline-flex items-center justify-center gap-2 font-semibold select-none active:scale-[0.98] transition-[background-color,border-color,color,transform,opacity] duration-150 disabled:opacity-65 disabled:cursor-not-allowed',
        ]"
    >
        <Transition name="btn-state" mode="out-in">
            <span
                v-if="estadoActual === 'loading'"
                key="loading"
                class="inline-flex items-center justify-center gap-2"
            >
                <svg
                    class="w-4 h-4 animate-spin shrink-0"
                    viewBox="0 0 24 24"
                    fill="none"
                    aria-hidden="true"
                >
                    <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="3.2"
                    />
                    <path
                        class="opacity-90"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                    />
                </svg>
                <span v-if="loadingText">{{ loadingText }}</span>
                <slot v-else name="loading">Procesando...</slot>
            </span>

            <span
                v-else-if="estadoActual === 'success'"
                key="success"
                class="inline-flex items-center justify-center gap-1.5"
            >
                <svg
                    class="w-4 h-4 shrink-0"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M5 13l4 4L19 7" class="action-check-path" />
                </svg>
                <span>{{ successText || 'Listo' }}</span>
            </span>

            <span
                v-else
                key="idle"
                class="inline-flex items-center justify-center gap-2"
            >
                <slot />
            </span>
        </Transition>
    </button>
</template>
