<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AlertCenter from '@/Components/AlertCenter.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { useAlertas } from '@/composables/useAlertas';
import { animateInlineBanner, animateShakeError, animateStaggerReveal } from '@/utils/motionEngine';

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

const { error: alertaError } = useAlertas();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const mainRef = ref(null);
const cardRef = ref(null);
let limpiarAnim = null;

onMounted(() => {
    const nodos = mainRef.value?.querySelectorAll('[data-auth-reveal]') ?? [];
    limpiarAnim = animateStaggerReveal(nodos, { distance: 14, duration: 400, stagger: 55 });
});

onUnmounted(() => {
    limpiarAnim?.();
});

const alEntrarBanner = (el, done) => animateInlineBanner(el, done);

const enviar = () => {
    form.post('/reset-password', {
        onError: (errores) => {
            animateShakeError(cardRef.value);
            const msg = errores.password || errores.email || 'Revisa los requisitos de contraseña.';
            alertaError(msg, 'No se pudo actualizar la contraseña');
        },
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0b0f19] text-slate-800 dark:text-slate-100 flex items-center justify-center p-6">
        <Head title="Restablecer contraseña" />

        <AlertCenter position="bottom-right" />

        <main ref="mainRef" class="w-full max-w-md">
            <div data-auth-reveal class="mb-6 flex flex-col items-center text-center">
                <ApplicationLogo variant="completo" size="h-28" alt="CAM #48 Tonalpouhqui" class="mb-3" />
                <h1 class="font-display font-black text-2xl text-slate-900 dark:text-white">
                    Nueva contraseña
                </h1>
                <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                    Define una contraseña segura de al menos 10 caracteres con mayúsculas, minúsculas, números y símbolos.
                </p>
            </div>

            <div ref="cardRef" data-auth-reveal class="premium-card-static p-6 space-y-5">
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
                        <Transition :css="false" @enter="alEntrarBanner">
                            <p v-if="form.errors.email" role="alert" class="field-error">
                                {{ form.errors.email }}
                            </p>
                        </Transition>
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
                        <Transition :css="false" @enter="alEntrarBanner">
                            <p v-if="form.errors.password" role="alert" class="field-error">
                                {{ form.errors.password }}
                            </p>
                        </Transition>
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

                    <ActionButton
                        type="submit"
                        :loading="form.processing"
                        loading-text="Actualizando..."
                        class="w-full"
                    >
                        Guardar nueva contraseña
                    </ActionButton>
                </form>

                <div class="pt-2 border-t border-slate-200/70 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 text-center">
                    <Link href="/login" class="inline-flex items-center min-h-[44px] text-xs font-semibold text-[#006894] dark:text-sky-400 hover:underline">
                        ← Volver al inicio de sesión
                    </Link>
                    <Link href="/privacidad" class="inline-flex items-center gap-1 min-h-[44px] text-xs font-semibold text-slate-500 dark:text-slate-400 hover:text-[#006894] dark:hover:text-sky-300 hover:underline">
                        <AppIcon name="shield" size="w-3.5 h-3.5" />
                        <span>Políticas de Privacidad</span>
                    </Link>
                </div>
            </div>
        </main>
    </div>
</template>
