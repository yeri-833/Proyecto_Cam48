<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { onUnmounted, ref, watch } from 'vue';
import ActionButton from '@/Components/ActionButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import Pagination from '@/Components/Pagination.vue';
import SkeletonLoader from '@/Components/SkeletonLoader.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { animateShakeError } from '@/utils/motionEngine';

const props = defineProps({
    personal: {
        type: Object,
        required: true,
    },
    filtros: {
        type: Object,
        default: () => ({ busqueda: '' }),
    },
});

const busqueda = ref(props.filtros?.busqueda ?? '');
const cargandoLista = ref(false);
const modalPanelRef = ref(null);
const guardadoExito = ref(false);
let debounce = null;
let timerExito = null;

watch(busqueda, (valor) => {
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(() => {
        router.get('/personal', valor.trim() !== '' ? { busqueda: valor.trim() } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                cargandoLista.value = true;
            },
            onFinish: () => {
                cargandoLista.value = false;
            },
        });
    }, 280);
});

onUnmounted(() => {
    if (debounce) clearTimeout(debounce);
    if (timerExito) clearTimeout(timerExito);
});

const modalAbierto = ref(false);
const itemEditando = ref(null);

const form = useForm({
    identificador_institucional: '',
    nombre_completo: '',
    correo: '',
    telefono: '',
    rfc: '',
    categoria: '',
    funcion: '',
    plaza: '',
    grado_grupo: '',
    telegram_chat_id: '',
    _method: 'post',
});

const abrirNuevo = () => {
    itemEditando.value = null;
    form.clearErrors();
    form.reset();
    form._method = 'post';
    modalAbierto.value = true;
};

const abrirEditar = (item) => {
    itemEditando.value = item;
    form.clearErrors();
    form.identificador_institucional = item.identificador_institucional;
    form.nombre_completo = item.nombre_completo;
    form.correo = item.correo || '';
    form.telefono = item.telefono || '';
    form.rfc = item.rfc || '';
    form.categoria = item.categoria || '';
    form.funcion = item.funcion || '';
    form.plaza = item.plaza || '';
    form.grado_grupo = item.grado_grupo || '';
    form.telegram_chat_id = item.telegram_chat_id || '';
    form._method = 'put';
    modalAbierto.value = true;
};

const guardar = () => {
    const url = itemEditando.value ? `/personal/${itemEditando.value.id}` : '/personal';
    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            guardadoExito.value = true;
            if (timerExito) clearTimeout(timerExito);
            timerExito = setTimeout(() => {
                guardadoExito.value = false;
                modalAbierto.value = false;
                timerExito = null;
            }, 340);
        },
        onError: () => {
            animateShakeError(modalPanelRef.value);
        },
    });
};
</script>

<template>
    <div @keydown.escape="modalAbierto = false">
        <Head title="Personal Institucional" />

        <AppShell>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Directorio de Personal
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            Gestión exclusiva de Dirección. Identificadores preservan ceros a la izquierda para compatibilidad QR.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                        <Link href="/credenciales" class="btn-ghost text-xs">
                            <AppIcon name="id-card" size="w-4 h-4" />
                            <span>Credenciales QR</span>
                        </Link>
                        <button type="button" class="btn-premium text-xs" @click="abrirNuevo">
                            <AppIcon name="plus" size="w-4 h-4" />
                            <span>Nuevo Personal</span>
                        </button>
                    </div>
                </div>

                <section class="premium-card-static overflow-hidden">
                    <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/60 dark:bg-slate-900/40">
                        <span class="badge badge-blue tabular-nums self-start sm:self-auto">{{ personal.total ?? personal.data.length }} registros activos</span>
                        <div class="relative w-full sm:w-80">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <AppIcon name="search" size="w-4 h-4" />
                            </span>
                            <input
                                v-model="busqueda"
                                type="search"
                                aria-label="Buscar personal por ID, nombre o función"
                                placeholder="Buscar por ID, nombre o función..."
                                class="input-premium w-full pl-10 pr-9 py-2 text-xs"
                            />
                            <button
                                v-if="busqueda"
                                type="button"
                                class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                aria-label="Limpiar búsqueda"
                                @click="busqueda = ''"
                            >
                                <AppIcon name="x" size="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <div class="hidden md:block overflow-x-auto">
                        <table class="table-premium">
                            <thead>
                                <tr>
                                    <th>Personal</th>
                                    <th>ID Institucional</th>
                                    <th>Función</th>
                                    <th>Categoría</th>
                                    <th>Contacto</th>
                                    <th class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <TransitionGroup name="list-row" tag="tbody">
                                <tr v-for="item in personal.data" :key="item.id">
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <div class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 ring-1 ring-black/10 dark:ring-white/10 flex items-center justify-center font-display font-black text-xs shrink-0">
                                                {{ item.nombre_completo?.charAt(0)?.toUpperCase() || 'P' }}
                                            </div>
                                            <span class="font-bold text-slate-800 dark:text-slate-100 text-xs uppercase">
                                                {{ item.nombre_completo }}
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="font-mono font-bold text-sky-700 dark:text-sky-400 text-xs bg-sky-50 dark:bg-sky-500/10 px-2.5 py-1 rounded-md">
                                            {{ item.identificador_institucional }}
                                        </span>
                                    </td>
                                    <td class="text-xs text-slate-600 dark:text-slate-300">{{ item.funcion || 'Sin asignar' }}</td>
                                    <td class="text-xs text-slate-600 dark:text-slate-300">{{ item.categoria || 'N/D' }}</td>
                                    <td class="text-xs text-slate-600 dark:text-slate-300">
                                        {{ item.correo || item.telefono || 'Sin contacto' }}
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn-icon" aria-label="Editar personal" title="Editar personal" @click="abrirEditar(item)">
                                            <AppIcon name="edit" size="w-4 h-4" />
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="personal.data.length === 0" key="empty-personal">
                                    <td colspan="6" class="py-10 text-center space-y-2">
                                        <p class="text-sm font-bold text-slate-700 dark:text-slate-200">
                                            No se encontró personal con ese criterio
                                        </p>
                                        <button v-if="busqueda" type="button" class="btn-ghost text-xs mt-2" @click="busqueda = ''">
                                            Limpiar búsqueda
                                        </button>
                                    </td>
                                </tr>
                            </TransitionGroup>
                        </table>
                        <SkeletonLoader :show="cargandoLista" variant="table" :rows="3" :delay-ms="150" />
                    </div>

                    <div v-auto-animate class="md:hidden divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <article v-for="item in personal.data" :key="item.id" class="p-4 flex items-start justify-between gap-3">
                            <div class="flex items-start gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 ring-1 ring-black/10 dark:ring-white/10 flex items-center justify-center font-display font-black text-xs shrink-0">
                                    {{ item.nombre_completo?.charAt(0)?.toUpperCase() || 'P' }}
                                </div>
                                <div class="min-w-0">
                                    <span class="font-mono font-bold text-sky-700 dark:text-sky-400 text-xs">{{ item.identificador_institucional }}</span>
                                    <p class="font-bold text-slate-800 dark:text-slate-100 text-sm uppercase mt-0.5 truncate">{{ item.nombre_completo }}</p>
                                    <p class="text-xs text-slate-500 mt-0.5">{{ item.funcion || 'Personal CAM #48' }}</p>
                                </div>
                            </div>
                            <button type="button" class="btn-icon shrink-0" aria-label="Editar personal" @click="abrirEditar(item)">
                                <AppIcon name="edit" size="w-4 h-4" />
                            </button>
                        </article>
                    </div>

                    <div v-if="personal.links && personal.links.length > 3" class="p-4 border-t border-slate-200/70 dark:border-white/[0.08]">
                        <Pagination :links="personal.links" />
                    </div>
                </section>
            </div>
        </AppShell>

        <!-- Modal personal -->
        <Transition name="modal-pop">
            <div v-if="modalAbierto" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-md" @click="modalAbierto = false"></div>
                <div ref="modalPanelRef" class="modal-panel relative w-full max-w-xl bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10 max-h-[90vh] flex flex-col">
                    <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-center">
                        <h3 class="font-display font-black text-lg text-slate-900 dark:text-white">
                            {{ itemEditando ? 'Editar Personal' : 'Registrar Personal' }}
                        </h3>
                        <button type="button" class="btn-icon" aria-label="Cerrar" @click="modalAbierto = false">
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>

                    <form class="p-5 overflow-y-auto space-y-4" @submit.prevent="guardar">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div v-if="!itemEditando">
                                <label for="pers-id" class="field-label">ID Institucional *</label>
                                <input id="pers-id" v-model="form.identificador_institucional" type="text" class="input-premium w-full font-mono" placeholder="Ej. 007" required />
                                <p v-if="form.errors.identificador_institucional" class="field-error">{{ form.errors.identificador_institucional }}</p>
                            </div>
                            <div :class="itemEditando ? 'sm:col-span-2' : ''">
                                <label for="pers-nombre" class="field-label">Nombre Completo *</label>
                                <input id="pers-nombre" v-model="form.nombre_completo" type="text" class="input-premium w-full uppercase" required />
                                <p v-if="form.errors.nombre_completo" class="field-error">{{ form.errors.nombre_completo }}</p>
                            </div>
                            <div>
                                <label for="pers-funcion" class="field-label">Función</label>
                                <input id="pers-funcion" v-model="form.funcion" type="text" class="input-premium w-full" placeholder="Docente de grupo, Psicología..." />
                            </div>
                            <div>
                                <label for="pers-cat" class="field-label">Categoría</label>
                                <input id="pers-cat" v-model="form.categoria" type="text" class="input-premium w-full" />
                            </div>
                            <div>
                                <label for="pers-correo" class="field-label">Correo</label>
                                <input id="pers-correo" v-model="form.correo" type="email" class="input-premium w-full" />
                            </div>
                            <div>
                                <label for="pers-tel" class="field-label">Teléfono</label>
                                <input id="pers-tel" v-model="form.telefono" type="text" class="input-premium w-full" />
                            </div>
                        </div>

                        <div class="pt-4 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-3">
                            <button type="button" class="btn-ghost" @click="modalAbierto = false">Cancelar</button>
                            <ActionButton
                                type="submit"
                                :loading="form.processing"
                                :success="guardadoExito"
                                loading-text="Guardando..."
                                success-text="Guardado"
                            >
                                Guardar
                            </ActionButton>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </div>
</template>
