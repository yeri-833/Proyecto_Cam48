<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

defineProps({
    canResetPassword: {
        type: Boolean,
        default: true,
    },
    status: {
        type: String,
        default: null,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

const isPasswordVisible = ref(false);
const isDark = ref(false);

onMounted(() => {
    const saved = localStorage.getItem('theme');
    isDark.value =
        saved === 'dark' ||
        (saved === null && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', isDark.value);
});

const toggleTheme = () => {
    isDark.value = !isDark.value;
    document.documentElement.classList.toggle('dark', isDark.value);
    localStorage.setItem('theme', isDark.value ? 'dark' : 'light');
};

const submit = () => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 dark:bg-[#0b0f19] flex flex-col md:flex-row font-sans transition-colors duration-300">
        <Head title="Acceso al Sistema" />

        <!-- Columna izquierda institucional (v1.4.8) -->
        <section class="hidden md:flex md:w-5/12 lg:w-1/2 bg-[#0c1322] text-white p-10 lg:p-14 flex-col justify-between relative overflow-hidden border-r border-slate-800/80">
            <div class="absolute -top-24 -left-24 w-96 h-96 bg-sky-500/10 rounded-full blur-[100px] pointer-events-none" aria-hidden="true"></div>
            <div class="absolute -bottom-24 -right-24 w-96 h-96 bg-purple-500/10 rounded-full blur-[100px] pointer-events-none" aria-hidden="true"></div>

            <div class="relative z-10">
                <div class="inline-flex items-center bg-white/[0.08] backdrop-blur-xl px-5 py-3 rounded-2xl border border-white/10 shadow-sm">
                    <ApplicationLogo variant="horizontal" force-theme="dark" size="h-12 lg:h-14" alt="CAM Tonalpouhqui #48" />
                </div>
            </div>

            <div class="relative z-10 max-w-lg my-auto py-8">
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-sky-400/10 border border-sky-400/20 text-sky-300 text-xs font-semibold mb-6">
                    <span class="w-2 h-2 rounded-full bg-sky-400"></span>
                    <span>Plataforma Institucional Oficial</span>
                </div>

                <h1 class="font-display font-black text-4xl lg:text-5xl text-white tracking-tight leading-[1.1] mb-5">
                    Gestión Escolar <br />
                    <span class="text-transparent bg-clip-text bg-gradient-to-r from-sky-400 via-blue-200 to-white">
                        Confiable y Precisa
                    </span>
                </h1>

                <p class="text-slate-300 text-base leading-relaxed mb-8 font-normal max-w-md">
                    Control centralizado de asistencias QR en tiempo real, expedientes estudiantiles y comunicación escolar automatizada.
                </p>

                <div class="grid grid-cols-2 gap-3.5 max-w-md">
                    <div class="bg-white/[0.05] backdrop-blur-md p-3.5 rounded-2xl border border-white/[0.08] flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-400 flex items-center justify-center shrink-0">
                            <AppIcon name="qr" size="w-4 h-4" />
                        </div>
                        <div>
                            <p class="text-xs font-bold text-white leading-tight">Pase de Lista</p>
                            <p class="text-[11px] text-slate-300 mt-0.5">Lectura QR y USB</p>
                        </div>
                    </div>

                    <div class="bg-white/[0.05] backdrop-blur-md p-3.5 rounded-2xl border border-white/[0.08] flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center shrink-0">
                            <AppIcon name="send" size="w-4 h-4" />
                        </div>
                        <div>
                            <p class="text-xs font-bold text-white leading-tight">Telegram Sync</p>
                            <p class="text-[11px] text-slate-300 mt-0.5">Alertas a tutores</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="relative z-10 text-xs text-slate-400 font-medium flex items-center justify-between border-t border-white/[0.08] pt-6">
                <span>Centro de Atención Múltiple #48</span>
                <span class="tabular-nums">Ciclo Escolar 2025-2026</span>
            </div>
        </section>

        <!-- Botón flotante de tema -->
        <button
            type="button"
            class="btn-icon fixed top-4 right-4 z-30"
            :title="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
            :aria-label="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
            @click="toggleTheme"
        >
            <AppIcon v-if="!isDark" name="moon" size="w-4 h-4" />
            <AppIcon v-else name="sun" size="w-4 h-4 text-amber-400" />
        </button>

        <!-- Columna derecha: Formulario de acceso -->
        <main class="w-full md:w-7/12 lg:w-1/2 flex items-center justify-center p-6 sm:p-8 lg:p-12 xl:p-16 relative">
            <div class="w-full max-w-md">
                <div class="mb-5 flex flex-col items-center text-center">
                    <div class="mb-3 flex justify-center w-full">
                        <ApplicationLogo
                            variant="completo"
                            size="h-36 sm:h-40 md:h-44 lg:h-48"
                            alt="Centro de Atención Múltiple Tonalpouhqui #48"
                        />
                    </div>
                    <h2 class="font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tracking-tight">
                        Iniciar Sesión
                    </h2>
                    <p class="text-slate-500 dark:text-slate-400 text-sm mt-1.5 font-normal max-w-sm">
                        Ingresa tus credenciales autorizadas para acceder a la administración de FamilyLock.
                    </p>
                </div>

                <div
                    v-if="status"
                    role="status"
                    class="badge-emerald mb-6 p-4 rounded-2xl border text-xs font-semibold flex items-center gap-3 w-full justify-start normal-case tracking-normal"
                >
                    <AppIcon name="check-circle" size="w-4 h-4 shrink-0" />
                    <span>{{ status }}</span>
                </div>

                <form class="space-y-4" @submit.prevent="submit">
                    <div>
                        <label for="email" class="field-label">
                            Correo Electrónico
                        </label>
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

                    <div>
                        <div class="flex justify-between items-center mb-2 gap-2">
                            <label for="password" class="field-label !mb-0">
                                Contraseña
                            </label>
                            <Link
                                v-if="canResetPassword"
                                href="/forgot-password"
                                class="text-xs font-semibold text-primary hover:text-sky-600 dark:text-sky-400 transition-colors hover:underline"
                            >
                                ¿Olvidaste tu contraseña?
                            </Link>
                        </div>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <AppIcon name="lock" size="w-4 h-4" />
                            </div>
                            <input
                                id="password"
                                v-model="form.password"
                                :type="isPasswordVisible ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                class="input-premium w-full !pl-10 !pr-12"
                                placeholder="Ingresa tu contraseña"
                                :aria-invalid="Boolean(form.errors.password)"
                            />
                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 min-w-[44px] flex items-center justify-center text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 cursor-pointer"
                                :aria-label="isPasswordVisible ? 'Ocultar contraseña' : 'Ver contraseña'"
                                :aria-pressed="isPasswordVisible"
                                @click="isPasswordVisible = !isPasswordVisible"
                            >
                                <AppIcon :name="isPasswordVisible ? 'eye-off' : 'eye'" size="w-4 h-4" />
                            </button>
                        </div>
                        <p v-if="form.errors.password" role="alert" class="field-error">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <label class="inline-flex items-center min-h-[44px] cursor-pointer select-none group">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="w-4 h-4 rounded border-slate-300 dark:border-slate-700 accent-[#009FE3] cursor-pointer"
                            />
                            <span class="ml-2.5 text-xs font-medium text-slate-600 dark:text-slate-400 group-hover:text-slate-900 dark:group-hover:text-slate-200 transition-colors">
                                Mantener sesión activa
                            </span>
                        </label>
                    </div>

                    <div class="pt-1">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="btn-premium w-full py-3.5"
                        >
                            <span>{{ form.processing ? 'Verificando acceso...' : 'Ingresar a FamilyLock' }}</span>
                            <AppIcon v-if="!form.processing" name="arrow-right" size="w-4 h-4" />
                        </button>
                    </div>
                </form>

                <div class="mt-6 pt-5 border-t border-slate-200/70 dark:border-slate-800/80 text-center">
                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                        Sistema Administrativo Escolar · FamilyLock v1.4.9
                    </p>
                </div>
            </div>
        </main>
    </div>
</template>

<style scoped>
input::-ms-reveal,
input::-ms-clear {
    display: none;
}
</style>
