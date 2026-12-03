<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppShell from '@/Layouts/AppShell.vue';
import AppIcon from '@/Components/AppIcon.vue';

defineProps({
    rutaSolicitada: {
        type: String,
        required: true,
    },
    rolActual: {
        type: String,
        required: true,
    },
    rutaInicio: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <div>
        <Head title="Acceso denegado" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-3xl mx-auto">
                <section class="premium-card-static p-6 sm:p-8 space-y-5">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-2xl bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                            <AppIcon name="shield" size="w-6 h-6" />
                        </div>
                        <div>
                            <h1 class="font-display font-black text-2xl text-slate-900 dark:text-white">
                                Acceso denegado (403)
                            </h1>
                            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                                Tu perfil actual no tiene autorización para esta sección.
                            </p>
                        </div>
                    </div>

                    <div class="badge-red rounded-2xl border p-4 text-sm space-y-1 w-full justify-start flex-col items-start normal-case tracking-normal">
                        <p>
                            Ruta solicitada:
                            <code class="font-mono font-bold">{{ rutaSolicitada }}</code>
                        </p>
                        <p>
                            Perfil activo:
                            <span class="font-bold">{{ rolActual }}</span>
                        </p>
                    </div>

                    <div>
                        <Link :href="rutaInicio" class="btn-premium">
                            Volver a mi pantalla autorizada
                        </Link>
                    </div>
                </section>
            </div>
        </AppShell>
    </div>
</template>
