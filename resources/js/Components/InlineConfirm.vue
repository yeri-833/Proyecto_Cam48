<script setup>
import AppIcon from './AppIcon.vue';
import HoldConfirmButton from './HoldConfirmButton.vue';

defineProps({
    confirming: {
        type: Boolean,
        default: false,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    prompt: {
        type: String,
        default: '¿Eliminar?',
    },
    confirmLabel: {
        type: String,
        default: 'Sí',
    },
    cancelLabel: {
        type: String,
        default: 'No',
    },
    loadingLabel: {
        type: String,
        default: 'Eliminando...',
    },
    triggerLabel: {
        type: String,
        default: 'Eliminar',
    },
    triggerTitle: {
        type: String,
        default: 'Eliminar',
    },
    triggerIcon: {
        type: String,
        default: 'trash',
    },
    triggerText: {
        type: String,
        default: '',
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['request', 'confirm', 'cancel']);
</script>

<template>
    <Transition name="inline-confirm" mode="out-in">
        <span
            v-if="loading"
            key="loading"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs font-semibold"
            role="status"
            aria-live="polite"
        >
            <svg
                class="w-3.5 h-3.5 animate-spin shrink-0"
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
            <span>{{ loadingLabel }}</span>
        </span>

        <span
            v-else-if="confirming"
            key="confirming"
            class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-rose-50/90 dark:bg-rose-500/10 border border-rose-200/80 dark:border-rose-500/25"
            @keydown.escape.stop="emit('cancel')"
        >
            <span class="text-[11px] font-semibold text-rose-700 dark:text-rose-300 px-0.5 whitespace-nowrap">
                {{ prompt }}
            </span>
            <HoldConfirmButton
                :label="`Mantén: ${confirmLabel}`"
                :holding-label="confirmLabel"
                :icon="triggerIcon || 'trash'"
                holding-icon="check-circle"
                :duration="750"
                compact
                @confirm="emit('confirm')"
            />
            <button
                type="button"
                @click.stop="emit('cancel')"
                class="px-2 py-1 rounded-md text-[11px] font-medium bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-white/10 hover:bg-slate-100 dark:hover:bg-slate-700 active:scale-95 transition-[background-color,transform] duration-150 cursor-pointer"
            >
                {{ cancelLabel }}
            </button>
        </span>

        <button
            v-else
            key="idle"
            type="button"
            :aria-label="triggerLabel"
            :title="triggerTitle"
            @click.stop="emit('request')"
            :class="[
                triggerText
                    ? 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 active:scale-95 transition-[background-color,color,transform] duration-150'
                    : compact
                      ? 'inline-flex items-center justify-center w-6 h-6 rounded-md text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 active:scale-95 transition-[background-color,color,transform] duration-150'
                      : 'inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200/90 dark:border-white/10 bg-white dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:border-rose-200 dark:hover:border-rose-500/30 hover:bg-rose-50/70 dark:hover:bg-rose-500/10 active:scale-95 transition-[background-color,border-color,color,transform] duration-150',
            ]"
        >
            <AppIcon v-if="triggerIcon" :name="triggerIcon" :class="compact ? 'w-3.5 h-3.5' : 'w-4 h-4'" />
            <span v-if="triggerText">{{ triggerText }}</span>
        </button>
    </Transition>
</template>
