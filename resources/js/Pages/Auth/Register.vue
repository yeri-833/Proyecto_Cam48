<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onUnmounted, ref } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { animateShakeError } from '@/utils/motionEngine';

const props = defineProps({
    cuentas: {
        type: Array,
        required: true,
    },
    rolesPermitidos: {
        type: Array,
        required: true,
    },
});

const mostrarClave = ref(false);
const filtroRol = ref('Todos');
const formCardRef = ref(null);
const cuentaCreadaExito = ref(false);
let timerCuentaExito = null;

onUnmounted(() => {
    if (timerCuentaExito) clearTimeout(timerCuentaExito);
});

const descripcionPerfil = {
    Director: 'Acceso total: padrón, personal, expedientes privados, cuentas y pase de lista manual.',
    Secretaria: 'Alumnos, tutores, credenciales de alumnos/tutores, agenda, historial y estadísticas (sin personal ni pase manual).',
    Operador: 'Solo terminal QR de puerta a pantalla completa, sin menú administrativo ni captura manual.',
};

const form = useForm({
    name: '',
    email: '',
    tipo_usuario: 'Secretaria',
    password: '',
    password_confirmation: '',
});

const clavesCoinciden = computed(
    () => form.password_confirmation.length > 0 && form.password === form.password_confirmation
);

const cuentasFiltradas = computed(() => {
    if (filtroRol.value === 'Todos') return props.cuentas;
    return props.cuentas.filter((c) => c.role === filtroRol.value);
});

const crearCuenta = () => {
    form.post('/register', {
        onSuccess: () => {
            form.reset('name', 'email', 'password', 'password_confirmation');
            cuentaCreadaExito.value = true;
            if (timerCuentaExito) clearTimeout(timerCuentaExito);
            timerCuentaExito = setTimeout(() => {
                cuentaCreadaExito.value = false;
                timerCuentaExito = null;
            }, 1200);
        },
        onError: () => {
            animateShakeError(formCardRef.value);
        },
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};

const claseRol = (rol) => {
    if (rol === 'Director') {
        return 'badge badge-blue';
    }
    if (rol === 'Secretaria') {
        return 'badge badge-emerald';
    }
    return 'badge badge-amber';
};
</script>

<template>
    <div>
        <Head title="Cuentas institucionales" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Cuentas institucionales
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            Crea accesos con el perfil adecuado y revisa quién tiene permiso en el plantel CAM #48.
                        </p>
                    </div>

                    <Link href="/dashboard" class="btn-ghost text-xs">
                        <AppIcon name="arrow-right" size="w-3.5 h-3.5 rotate-180" />
                        <span>Volver al panel</span>
                    </Link>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <section ref="formCardRef" class="lg:col-span-5 premium-card-static p-5 sm:p-6">
                        <h2 class="font-display text-base font-semibold text-slate-900 dark:text-white mb-4">
                            Registrar nueva cuenta
                        </h2>

                        <form class="space-y-4" @submit.prevent="crearCuenta">
                            <div>
                                <label for="name" class="field-label">
                                    Nombre completo <span aria-hidden="true">*</span>
                                </label>
                                <input
                                    id="name"
                                    v-model="form.name"
                                    type="text"
                                    required
                                    aria-required="true"
                                    autocomplete="name"
                                    placeholder="Ej. María López Hernández"
                                    class="input-premium w-full"
                                    :aria-invalid="Boolean(form.errors.name)"
                                    :aria-describedby="form.errors.name ? 'name-error' : undefined"
                                />
                                <p v-if="form.errors.name" id="name-error" role="alert" class="field-error">
                                    {{ form.errors.name }}
                                </p>
                            </div>

                            <div>
                                <label for="email" class="field-label">
                                    Correo electrónico <span aria-hidden="true">*</span>
                                </label>
                                <input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    required
                                    aria-required="true"
                                    autocomplete="email"
                                    placeholder="usuario@cam48.local"
                                    class="input-premium w-full"
                                    :aria-invalid="Boolean(form.errors.email)"
                                    :aria-describedby="form.errors.email ? 'email-error' : undefined"
                                />
                                <p v-if="form.errors.email" id="email-error" role="alert" class="field-error">
                                    {{ form.errors.email }}
                                </p>
                            </div>

                            <!-- Selector accesible de perfil con explicación clara de permisos -->
                            <div>
                                <p id="label-perfil-institucional" class="field-label">
                                    Perfil institucional <span aria-hidden="true">*</span>
                                </p>
                                <div
                                    role="radiogroup"
                                    aria-labelledby="label-perfil-institucional"
                                    :aria-describedby="form.errors.tipo_usuario ? 'tipo-usuario-error' : undefined"
                                    class="space-y-2"
                                >
                                    <button
                                        v-for="rol in rolesPermitidos"
                                        :key="rol"
                                        type="button"
                                        role="radio"
                                        :aria-checked="form.tipo_usuario === rol"
                                        class="w-full p-3 rounded-lg border text-left transition-colors cursor-pointer flex items-start gap-3"
                                        :class="
                                            form.tipo_usuario === rol
                                                ? 'bg-sky-50/70 dark:bg-sky-500/12 border-[#006894] dark:border-sky-400'
                                                : 'bg-white dark:bg-slate-900/50 border-slate-200 dark:border-white/10 hover:border-slate-300 dark:hover:border-white/20'
                                        "
                                        @click="form.tipo_usuario = rol"
                                    >
                                        <span
                                            class="mt-0.5 w-4 h-4 rounded-full border flex items-center justify-center shrink-0 transition-colors"
                                            :class="
                                                form.tipo_usuario === rol
                                                    ? 'border-[#006894] bg-[#006894] dark:border-sky-400 dark:bg-sky-400'
                                                    : 'border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900'
                                            "
                                            aria-hidden="true"
                                        >
                                            <span
                                                v-if="form.tipo_usuario === rol"
                                                class="w-1.5 h-1.5 rounded-full bg-white dark:bg-slate-950"
                                            ></span>
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-semibold text-sm text-slate-900 dark:text-white leading-snug">
                                                {{ rol }}
                                            </span>
                                            <span class="block text-xs text-slate-600 dark:text-slate-400 mt-0.5 leading-snug">
                                                {{ descripcionPerfil[rol] || 'Perfil institucional autorizado.' }}
                                            </span>
                                        </span>
                                    </button>
                                </div>
                                <p v-if="form.errors.tipo_usuario" id="tipo-usuario-error" role="alert" class="field-error">
                                    {{ form.errors.tipo_usuario }}
                                </p>
                            </div>

                            <div>
                                <label for="password" class="field-label">
                                    Contraseña <span aria-hidden="true">*</span>
                                </label>
                                <div class="relative">
                                    <input
                                        id="password"
                                        v-model="form.password"
                                        :type="mostrarClave ? 'text' : 'password'"
                                        autocomplete="new-password"
                                        required
                                        aria-required="true"
                                        placeholder="Mínimo 10 caracteres con mayúscula y número"
                                        class="input-premium w-full pr-12"
                                        :aria-invalid="Boolean(form.errors.password)"
                                        :aria-describedby="form.errors.password ? 'password-error' : undefined"
                                    />
                                    <button
                                        type="button"
                                        class="absolute inset-y-0 right-0 min-w-[44px] flex items-center justify-center text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200 cursor-pointer"
                                        :aria-label="mostrarClave ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                        :aria-pressed="mostrarClave"
                                        @click="mostrarClave = !mostrarClave"
                                    >
                                        <AppIcon :name="mostrarClave ? 'eye-off' : 'eye'" size="w-4 h-4" />
                                    </button>
                                </div>
                                <p v-if="form.errors.password" id="password-error" role="alert" class="field-error">
                                    {{ form.errors.password }}
                                </p>
                            </div>

                            <div>
                                <label for="password_confirmation" class="field-label">
                                    Confirmar contraseña <span aria-hidden="true">*</span>
                                </label>
                                <input
                                    id="password_confirmation"
                                    v-model="form.password_confirmation"
                                    :type="mostrarClave ? 'text' : 'password'"
                                    autocomplete="new-password"
                                    required
                                    aria-required="true"
                                    class="input-premium w-full"
                                    :aria-describedby="form.password_confirmation.length > 0 ? 'password-match-hint' : undefined"
                                />
                                <p
                                    v-if="form.password_confirmation.length > 0"
                                    id="password-match-hint"
                                    class="mt-1.5 text-xs font-medium"
                                    :class="clavesCoinciden ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'"
                                >
                                    {{ clavesCoinciden ? 'Las contraseñas coinciden.' : 'Las contraseñas aún no coinciden.' }}
                                </p>
                            </div>

                            <ActionButton
                                type="submit"
                                :loading="form.processing"
                                :success="cuentaCreadaExito"
                                loading-text="Guardando..."
                                success-text="Cuenta creada"
                                class="w-full"
                            >
                                <AppIcon name="user-plus" size="w-4 h-4" />
                                <span>Crear cuenta institucional</span>
                            </ActionButton>
                        </form>
                    </section>

                    <section class="lg:col-span-7 premium-card-static overflow-hidden">
                        <div class="p-5 border-b border-slate-200 dark:border-white/[0.08] bg-slate-50/70 dark:bg-slate-900/40 space-y-3">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="font-display text-base font-semibold text-slate-900 dark:text-white">
                                    Directorio de cuentas
                                </h2>
                                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                                    {{ cuentas.length }} registradas
                                </span>
                            </div>

                            <div class="segmented-track flex-wrap">
                                <button
                                    v-for="r in ['Todos', ...rolesPermitidos]"
                                    :key="r"
                                    type="button"
                                    :class="filtroRol === r ? 'segmented-item segmented-item-active' : 'segmented-item'"
                                    @click="filtroRol = r"
                                >
                                    {{ r }}
                                </button>
                            </div>
                        </div>

                        <ul v-auto-animate class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            <li
                                v-for="cuenta in cuentasFiltradas"
                                :key="cuenta.id"
                                class="p-4 sm:px-5 flex flex-wrap items-center justify-between gap-3 hover:bg-slate-50/80 dark:hover:bg-white/[0.02] transition-colors"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-9 h-9 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-white/10 flex items-center justify-center font-display font-semibold text-xs shrink-0">
                                        {{ cuenta.name?.charAt(0)?.toUpperCase() || 'U' }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">{{ cuenta.name }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 break-all">{{ cuenta.email }}</p>
                                    </div>
                                </div>
                                <span :class="claseRol(cuenta.role)">
                                    {{ cuenta.role }}
                                </span>
                            </li>

                            <li v-if="cuentasFiltradas.length === 0" class="p-8 text-center text-xs text-slate-500">
                                No hay cuentas registradas con este perfil.
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </AppShell>
    </div>
</template>
