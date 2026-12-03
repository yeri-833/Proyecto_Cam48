<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const enviar = () => {
    form.post('/reset-password', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0b0f19] flex items-center justify-center p-6">
        <Head title="Restablecer contraseña" />

        <main class="w-full max-w-md">
            <div class="mb-6 flex flex-col items-center text-center">
                <ApplicationLogo variant="completo" size="h-28" alt="CAM #48 Tonalpouhqui" class="mb-3" />
                <h1 class="font-display font-black text-2xl text-slate-900 dark:text-white">
                    Nueva contraseña
                </h1>
                <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                    Define una contraseña segura de al menos 10 caracteres con mayúsculas, minúsculas, números y símbolos.
                </p>
            </div>

            <div class="premium-card-static p-6 space-y-5">
                <form class="space-y-4" @submit.prevent="enviar">
                    <div>
                        <label for="email" class="field-label">Correo electrónico</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                            autocomplete="username"
                            class="input-premium w-full"
                            :aria-invalid="Boolean(form.errors.email)"
                        />
                        <p v-if="form.errors.email" role="alert" class="field-error">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label for="password" class="field-label">Nueva contraseña</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <AppIcon name="lock" size="w-4 h-4" />
                            </div>
                            <input
                                id="password"
                                v-model="form.password"
                                type="password"
                                required
                                autocomplete="new-password"
                                class="input-premium w-full !pl-10 pr-4"
                                :aria-invalid="Boolean(form.errors.password)"
                            />
                        </div>
                        <p v-if="form.errors.password" role="alert" class="field-error">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label for="password_confirmation" class="field-label">Confirmar contraseña</label>
                        <input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="input-premium w-full"
                        />
                    </div>

                    <button type="submit" :disabled="form.processing" class="btn-premium w-full">
                        {{ form.processing ? 'Actualizando...' : 'Guardar nueva contraseña' }}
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
