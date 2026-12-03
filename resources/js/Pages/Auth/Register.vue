<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import AppShell from '@/Layouts/AppShell.vue';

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
        onSuccess: () => form.reset('name', 'email', 'password', 'password_confirmation'),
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
                        <h1 class="font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Cuentas <span class="text-gradient-primary">Institucionales</span>
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            Crea accesos con el perfil adecuado y revisa quién tiene permiso en el plantel CAM #48.
                        </p>
                    </div>

                    <Link href="/dashboard" class="btn-ghost text-xs">
                        ← Volver al Dashboard
                    </Link>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <section class="lg:col-span-5 premium-card-static p-5 sm:p-6">
                        <h2 class="font-display text-lg font-black text-slate-900 dark:text-white mb-4">
                            Registrar nueva cuenta
                        </h2>

                        <form class="space-y-4" @submit.prevent="crearCuenta">
                            <div>
                                <label for="name" class="field-label">Nombre completo *</label>
                                <input
                                    id="name"
                                    v-model="form.name"
                                    type="text"
                                    required
                                    placeholder="Ej. María López Hernández"
                                    class="input-premium w-full"
                                    :aria-invalid="Boolean(form.errors.name)"
                                />
                                <p v-if="form.errors.name" role="alert" class="field-error">
                                    {{ form.errors.name }}
                                </p>
                            </div>

                            <div>
                                <label for="email" class="field-label">Correo electrónico *</label>
                                <input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    required
                                    placeholder="usuario@cam48.local"
                                    class="input-premium w-full"
                                    :aria-invalid="Boolean(form.errors.email)"
                                />
                                <p v-if="form.errors.email" role="alert" class="field-error">
                                    {{ form.errors.email }}
                                </p>
                            </div>

                            <!-- Selector visual de perfil con explicación clara de permisos -->
                            <div>
                                <label for="tipo_usuario" class="field-label">Perfil institucional *</label>
                                <div class="space-y-2">
                                    <button
                                        v-for="rol in rolesPermitidos"
                                        :key="rol"
                                        type="button"
                                        class="w-full p-3 rounded-2xl border text-left transition-colors cursor-pointer"
                                        :class="
                                            form.tipo_usuario === rol
                                                ? 'bg-[#E6F8F7] dark:bg-[#006A6A]/25 border-[#006A6A] dark:border-[#67B8B8]/60'
                                                : 'bg-white dark:bg-[#211A16] border-[#E0BFB9] dark:border-white/10 hover:border-[#B9928A] dark:hover:border-white/25'
                                        "
                                        @click="form.tipo_usuario = rol"
                                    >
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-xs text-slate-900 dark:text-white">{{ rol }}</span>
                                            <span :class="claseRol(rol)">
                                                {{ form.tipo_usuario === rol ? 'Seleccionado' : rol }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-1 leading-snug">
                                            {{ descripcionPerfil[rol] || 'Perfil institucional autorizado.' }}
                                        </p>
                                    </button>
                                </div>
                                <input id="tipo_usuario" v-model="form.tipo_usuario" type="hidden" name="tipo_usuario" />
                                <p v-if="form.errors.tipo_usuario" role="alert" class="field-error">
                                    {{ form.errors.tipo_usuario }}
                                </p>
                            </div>

                            <div>
                                <label for="password" class="field-label">Contraseña *</label>
                                <div class="relative">
                                    <input
                                        id="password"
                                        v-model="form.password"
                                        :type="mostrarClave ? 'text' : 'password'"
                                        autocomplete="new-password"
                                        required
                                        placeholder="Mínimo 10 caracteres con mayúscula y número"
                                        class="input-premium w-full pr-11"
                                        :aria-invalid="Boolean(form.errors.password)"
                                    />
                                    <button
                                        type="button"
                                        class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                        :aria-label="mostrarClave ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                        @click="mostrarClave = !mostrarClave"
                                    >
                                        <AppIcon :name="mostrarClave ? 'eye-off' : 'eye'" size="w-4 h-4" />
                                    </button>
                                </div>
                                <p v-if="form.errors.password" role="alert" class="field-error">
                                    {{ form.errors.password }}
                                </p>
                            </div>

                            <div>
                                <label for="password_confirmation" class="field-label">Confirmar contraseña *</label>
                                <input
                                    id="password_confirmation"
                                    v-model="form.password_confirmation"
                                    :type="mostrarClave ? 'text' : 'password'"
                                    autocomplete="new-password"
                                    required
                                    class="input-premium w-full"
                                />
                                <p
                                    v-if="form.password_confirmation.length > 0"
                                    class="mt-1 text-[11px] font-semibold"
                                    :class="clavesCoinciden ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'"
                                >
                                    {{ clavesCoinciden ? 'Las contraseñas coinciden.' : 'Las contraseñas aún no coinciden.' }}
                                </p>
                            </div>

                            <button type="submit" :disabled="form.processing" class="btn-premium w-full">
                                <AppIcon name="user-plus" size="w-4 h-4" />
                                <span>{{ form.processing ? 'Guardando...' : 'Crear cuenta institucional' }}</span>
                            </button>
                        </form>
                    </section>

                    <section class="lg:col-span-7 premium-card-static overflow-hidden">
                        <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] bg-slate-50/60 dark:bg-slate-900/40 space-y-3">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="font-display text-lg font-black text-slate-900 dark:text-white">
                                    Directorio de cuentas
                                </h2>
                                <span class="badge badge-blue tabular-nums">{{ cuentas.length }} registradas</span>
                            </div>

                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="r in ['Todos', ...rolesPermitidos]"
                                    :key="r"
                                    type="button"
                                    :class="filtroRol === r ? 'filter-chip filter-chip-active' : 'filter-chip'"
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
                                class="p-4 sm:px-5 flex flex-wrap items-center justify-between gap-3"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-10 h-10 rounded-xl bg-[#E6F8F7] dark:bg-[#006A6A]/25 text-[#004F50] dark:text-[#9FF1F0] ring-1 ring-[#E0BFB9]/70 dark:ring-white/10 flex items-center justify-center font-display font-black text-xs shrink-0">
                                        {{ cuenta.name?.charAt(0)?.toUpperCase() || 'U' }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-slate-800 dark:text-slate-100 truncate">{{ cuenta.name }}</p>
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
