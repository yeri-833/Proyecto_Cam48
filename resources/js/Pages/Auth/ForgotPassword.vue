<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref, watch } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AlertCenter from '@/Components/AlertCenter.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { useAlertas } from '@/composables/useAlertas';
import { animateInlineBanner, animateShakeError, animateStaggerReveal } from '@/utils/motionEngine';

const props = defineProps({
    status: {
        type: String,
        default: null,
    },
});

const { exito: alertaExito, error: alertaError } = useAlertas();

const form = useForm({
    email: '',
});

const mainRef = ref(null);
const cardRef = ref(null);
let limpiarAnim = null;

onMounted(() => {
    const nodos = mainRef.value?.querySelectorAll('[data-auth-reveal]') ?? [];
    limpiarAnim = animateStaggerReveal(nodos, { distance: 14, duration: 400, stagger: 55 });

    if (props.status) {
        alertaExito(props.status, 'Enlace enviado');
    }
});

onUnmounted(() => {
    limpiarAnim?.();
});

watch(
    () => props.status,
    (nuevo) => {
        if (nuevo) {
            alertaExito(nuevo, 'Enlace enviado');
        }
    }
);

const alEntrarBanner = (el, done) => animateInlineBanner(el, done);

const enviar = () => {
    form.post('/forgot-password', {
        onError: (errores) => {
            animateShakeError(cardRef.value);
            alertaError(errores.email || 'Verifica el correo ingresado.', 'No se pudo enviar el enlace');
        },
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0b0f19] text-slate-800 dark:text-slate-100 flex items-center justify-center p-6">
        <Head title="Recuperar contraseña" />

        <AlertCenter position="bottom-right" />

        <main ref="mainRef" class="w-full max-w-md">
            <div data-auth-reveal class="mb-6 flex flex-col items-center text-center">
                <ApplicationLogo variant="completo" size="h-28" alt="CAM #48 Tonalpouhqui" class="mb-3" />
                <h1 class="font-display font-black text-2xl text-slate-900 dark:text-white">
                    Recuperar contraseña
                </h1>
                <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                    Indica tu correo institucional y te enviaremos un enlace para restablecer tu acceso.
                </p>
            </div>

            <div ref="cardRef" data-auth-reveal class="premium-card-static p-6 space-y-5">
                <Transition :css="false" @enter="alEntrarBanner">
                    <div
                        v-if="status"
                        role="status"
                        class="badge-emerald p-3.5 rounded-2xl border text-xs font-semibold flex items-center gap-2.5 w-full justify-start normal-case tracking-normal"
                    >
                        <AppIcon name="check-circle" size="w-4 h-4 shrink-0" />
                        <span>{{ status }}</span>
                    </div>
                </Transition>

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
                        <Transition :css="false" @enter="alEntrarBanner">
                            <p v-if="form.errors.email" role="alert" class="field-error">
                                {{ form.errors.email }}
                            </p>
                        </Transition>
                    </div>

                    <ActionButton
                        type="submit"
                        :loading="form.processing"
                        :success="Boolean(status)"
                        loading-text="Enviando enlace..."
                        success-text="Enlace enviado"
                        class="w-full"
                    >
                        Enviar enlace de recuperación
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
