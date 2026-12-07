<script setup>
import { onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: true,
    },
    variant: {
        type: String,
        default: 'table', // table | list | cards
    },
    rows: {
        type: Number,
        default: 4,
    },
    delayMs: {
        type: Number,
        default: 150,
    },
});

const visible = ref(false);
let timerId = null;

const limpiarTimer = () => {
    if (timerId !== null) {
        window.clearTimeout(timerId);
        timerId = null;
    }
};

watch(
    () => props.show,
    (activo) => {
        limpiarTimer();
        if (!activo) {
            visible.value = false;
            return;
        }
        if (props.delayMs <= 0) {
            visible.value = true;
            return;
        }
        timerId = window.setTimeout(() => {
            visible.value = true;
            timerId = null;
        }, props.delayMs);
    },
    { immediate: true }
);

onUnmounted(limpiarTimer);
</script>

<template>
    <Transition name="backdrop-fade">
        <div
            v-if="visible"
            role="status"
            aria-live="polite"
            aria-label="Cargando información"
        >
            <div v-if="variant === 'table'" class="divide-y divide-slate-100 dark:divide-slate-800/70">
                <div
                    v-for="idx in rows"
                    :key="idx"
                    class="px-5 py-3.5 flex items-center justify-between gap-4"
                >
                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <div class="h-6 w-16 rounded-md bg-slate-200/80 dark:bg-slate-800 skeleton-pulse shrink-0" />
                        <div class="w-8 h-8 rounded-full bg-slate-200/75 dark:bg-slate-800 skeleton-pulse shrink-0" />
                        <div class="space-y-1.5 flex-1 max-w-xs">
                            <div class="h-3.5 w-3/4 rounded bg-slate-200/80 dark:bg-slate-800 skeleton-pulse" />
                            <div class="h-2.5 w-1/2 rounded bg-slate-200/60 dark:bg-slate-800/70 skeleton-pulse" />
                        </div>
                    </div>
                    <div class="hidden sm:flex items-center gap-3 shrink-0">
                        <div class="h-5 w-20 rounded-md bg-slate-200/70 dark:bg-slate-800 skeleton-pulse" />
                        <div class="h-5 w-16 rounded-md bg-slate-200/70 dark:bg-slate-800 skeleton-pulse" />
                        <div class="h-8 w-24 rounded-lg bg-slate-200/70 dark:bg-slate-800 skeleton-pulse" />
                    </div>
                </div>
            </div>

            <div v-else-if="variant === 'cards'" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div
                    v-for="idx in rows"
                    :key="idx"
                    class="rounded-xl border border-slate-200/80 dark:border-white/[0.08] bg-white dark:bg-[#141A26] p-4 space-y-3"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="h-4 w-2/3 rounded bg-slate-200/80 dark:bg-slate-800 skeleton-pulse" />
                        <div class="h-5 w-14 rounded-md bg-slate-200/70 dark:bg-slate-800 skeleton-pulse" />
                    </div>
                    <div class="h-3 w-full rounded bg-slate-200/60 dark:bg-slate-800/75 skeleton-pulse" />
                    <div class="h-3 w-4/5 rounded bg-slate-200/60 dark:bg-slate-800/75 skeleton-pulse" />
                </div>
            </div>

            <div v-else class="divide-y divide-slate-100 dark:divide-slate-800/70">
                <div
                    v-for="idx in rows"
                    :key="idx"
                    class="px-4 py-3 flex items-center justify-between gap-3"
                >
                    <div class="space-y-1.5 flex-1">
                        <div class="h-3.5 w-2/5 rounded bg-slate-200/80 dark:bg-slate-800 skeleton-pulse" />
                        <div class="h-2.5 w-1/3 rounded bg-slate-200/60 dark:bg-slate-800/70 skeleton-pulse" />
                    </div>
                    <div class="h-7 w-16 rounded-lg bg-slate-200/70 dark:bg-slate-800 skeleton-pulse shrink-0" />
                </div>
            </div>
        </div>
    </Transition>
</template>
