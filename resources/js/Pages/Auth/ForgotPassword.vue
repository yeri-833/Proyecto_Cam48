<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

defineProps({
    status: {
        type: String,
        default: null,
    },
});

const form = useForm({
    email: '',
});

const enviar = () => {
    form.post('/forgot-password');
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0b0f19] flex items-center justify-center p-6">
        <Head title="Recuperar contraseña" />

        <main class="w-full max-w-md">
            <div class="mb-6 flex flex-col items-center text-center">
                <ApplicationLogo variant="completo" size="h-28" alt="CAM #48 Tonalpouhqui" class="mb-3" />
                <h1 class="font-display font-black text-2xl text-slate-900 dark:text-white">
                    Recuperar contraseña
                </h1>
                <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                    Indica tu correo institucional y te enviaremos un enlace para restablecer tu acceso.
                </p>
            </div>

            <div class="premium-card-static p-6 space-y-5">
                <div
                    v-if="status"
                    role="status"
                    class="badge-emerald p-3.5 rounded-2xl border text-xs font-semibold flex items-center gap-2.5 w-full justify-start normal-case tracking-normal"
                >
                    <AppIcon name="check-circle" size="w-4 h-4 shrink-0" />
                    <span>{{ status }}</span>
                </div>

                <form class="space-y-4" @submit.prevent="enviar">
                    <div>
                        <label for="email" class="field-label">Correo electrónico</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <AppIcon name="mail" size="w-4 h-4" />
                            </div>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autofocus
                                autocomplete="username"
                                class="input-premium w-full !pl-10 pr-4"
                                placeholder="usuario@cam48.local"
                                :aria-invalid="Boolean(form.errors.email)"
                            />
                        </div>
                        <p v-if="form.errors.email" role="alert" class="field-error">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <button type="submit" :disabled="form.processing" class="btn-premium w-full">
                        {{ form.processing ? 'Enviando enlace...' : 'Enviar enlace de recuperación' }}
                    </button>
                </form>

                <div class="pt-2 border-t border-slate-200/70 dark:border-slate-800 text-center">
                    <Link href="/login" class="inline-flex items-center min-h-[44px] text-xs font-semibold text-primary hover:underline">
                        ← Volver al inicio de sesión
                    </Link>
                </div>
            </div>
        </main>
    </div>
</template>
