<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    links: {
        type: Array,
        default: () => [],
    },
});

const limpiarEtiqueta = (label) =>
    String(label ?? '')
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&amp;/g, '&')
        .replace(/<[^>]*>/g, '')
        .trim();
</script>

<template>
    <nav v-if="links.length > 3" class="flex flex-wrap items-center justify-center gap-1.5" aria-label="Paginación">
        <template v-for="(link, idx) in links" :key="idx">
            <span
                v-if="!link.url"
                class="min-w-[44px] min-h-[44px] px-3 inline-flex items-center justify-center rounded-xl text-xs font-semibold text-slate-400 dark:text-slate-600 border border-slate-200/70 dark:border-white/5 select-none"
            >
                {{ limpiarEtiqueta(link.label) }}
            </span>
            <Link
                v-else
                :href="link.url"
                preserve-scroll
                preserve-state
                :class="link.active
                    ? 'min-w-[44px] min-h-[44px] px-3 inline-flex items-center justify-center rounded-xl text-xs font-bold bg-sky-600 text-white shadow-sm'
                    : 'min-w-[44px] min-h-[44px] px-3 inline-flex items-center justify-center rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-white/10 hover:border-sky-400 hover:text-sky-600 dark:hover:text-sky-300 transition-colors'"
            >
                {{ limpiarEtiqueta(link.label) }}
            </Link>
        </template>
    </nav>
</template>
