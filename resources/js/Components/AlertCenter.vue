<script setup>
import { computed, nextTick, onUnmounted } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import { useAlertas } from '@/composables/useAlertas';
import {
    animateAlertEnter,
    animateAlertLeave,
    animateIconPop,
    createCountdownController,
} from '@/utils/motionEngine';

const props = defineProps({
    position: {
        type: String,
        default: 'top-right',
    },
});

const posicionClase = computed(() => {
    if (props.position === 'bottom-right') {
        return 'fixed bottom-6 right-5 sm:right-6 z-[70]';
    }
    if (props.position === 'login') {
        return 'fixed top-16 right-4 lg:right-8 z-[70]';
    }
    return 'fixed top-[4.5rem] right-4 sm:right-6 z-[70]';
});

const { alertas, cerrarAlerta } = useAlertas();

const controladores = new Map();

const ESTILOS = {
    success: {
        icono: 'check-circle',
        franja: 'bg-[#006A6A] dark:bg-[#67B8B8]',
        badge: 'bg-[#9FF1F0] text-[#002020] dark:bg-[#006A6A]/35 dark:text-[#9FF1F0]',
        barra: 'bg-[#006A6A] dark:bg-[#67B8B8]',
    },
    error: {
        icono: 'x-circle',
        franja: 'bg-[#962315] dark:bg-[#FF8A77]',
        badge: 'bg-[#FFDAD4] text-[#400100] dark:bg-[#962315]/40 dark:text-[#FFDAD4]',
        barra: 'bg-[#962315] dark:bg-[#FF8A77]',
    },
    warning: {
        icono: 'alert-triangle',
        franja: 'bg-[#D99B26] dark:bg-[#DEA02B]',
        badge: 'bg-[#FFDEAE] text-[#281900] dark:bg-[#6A4800]/45 dark:text-[#FFDEAE]',
        barra: 'bg-[#D99B26] dark:bg-[#DEA02B]',
    },
    info: {
        icono: 'bell',
        franja: 'bg-[#266596] dark:bg-[#78B0E5]',
        badge: 'bg-[#CEE5FF] text-[#001D33] dark:bg-[#266596]/35 dark:text-[#CEE5FF]',
        barra: 'bg-[#266596] dark:bg-[#78B0E5]',
    },
};

const estiloDe = (tipo) => ESTILOS[tipo] ?? ESTILOS.info;

const registrarTemporizador = (alerta, el) => {
    const existente = controladores.get(alerta.id);
    if (existente) {
        existente.cancel();
        controladores.delete(alerta.id);
    }

    const barra = el.querySelector('[data-alert-progress]');
    const icono = el.querySelector('[data-alert-icon]');

    if (icono) {
        animateIconPop(icono, { rotateDeg: alerta.tipo === 'error' ? -10 : 8 });
    }

    const ctrl = createCountdownController(barra, alerta.duracion, () => {
        cerrarAlerta(alerta.id);
    });
    controladores.set(alerta.id, ctrl);
};

const onEnter = (el, done) => {
    const id = el.dataset.alertId;
    const tipo = el.dataset.alertTipo || 'info';
    const alerta = alertas.value.find((a) => a.id === id);

    animateAlertEnter(el, tipo, done);

    if (alerta) {
        nextTick(() => registrarTemporizador(alerta, el));
    }
};

const onLeave = (el, done) => {
    const id = el.dataset.alertId;
    const ctrl = controladores.get(id);
    if (ctrl) {
        ctrl.cancel();
        controladores.delete(id);
    }

    animateAlertLeave(el, done);
};

const pausar = (id) => {
    controladores.get(id)?.pause();
};

const reanudar = (id) => {
    controladores.get(id)?.resume();
};

onUnmounted(() => {
    controladores.forEach((ctrl) => ctrl.cancel());
    controladores.clear();
});
</script>

<template>
    <div
        :class="posicionClase"
        class="w-[380px] max-w-[calc(100vw-2rem)] pointer-events-none flex flex-col gap-3 no-print"
        aria-label="Alertas del sistema"
    >
        <TransitionGroup :css="false" @enter="onEnter" @leave="onLeave">
            <article
                v-for="alerta in alertas"
                :key="alerta.id"
                :data-alert-id="alerta.id"
                :data-alert-tipo="alerta.tipo"
                :role="alerta.tipo === 'error' || alerta.tipo === 'warning' ? 'alert' : 'status'"
                :aria-live="alerta.tipo === 'error' || alerta.tipo === 'warning' ? 'assertive' : 'polite'"
                class="pointer-events-auto relative overflow-hidden rounded-lg bg-[#FFFDFB] dark:bg-[#211A16] border border-[#E0BFB9] dark:border-white/10 shadow-[0_14px_32px_-8px_rgba(35,26,20,0.2)] dark:shadow-[0_16px_36px_-8px_rgba(0,0,0,0.65)] flex items-stretch"
                @mouseenter="pausar(alerta.id)"
                @mouseleave="reanudar(alerta.id)"
                @focusin="pausar(alerta.id)"
                @focusout="reanudar(alerta.id)"
            >
                <!-- Franja lateral semántica (diseño Stitch) -->
                <div class="w-1 shrink-0" :class="estiloDe(alerta.tipo).franja" aria-hidden="true"></div>

                <div class="flex-1 px-3.5 py-3 flex items-center gap-3 min-w-0">
                    <div
                        data-alert-icon
                        class="w-8 h-8 rounded-full flex items-center justify-center shrink-0"
                        :class="estiloDe(alerta.tipo).badge"
                    >
                        <AppIcon :name="estiloDe(alerta.tipo).icono" size="w-4 h-4" />
                    </div>

                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-bold text-[#231A14] dark:text-[#FFF8F5] leading-tight truncate">
                            {{ alerta.titulo }}
                        </p>
                        <p class="text-[13px] text-[#59413D] dark:text-[#D8C7BF] mt-0.5 leading-snug break-words">
                            {{ alerta.mensaje }}
                        </p>
                    </div>

                    <button
                        type="button"
                        class="min-w-[40px] min-h-[40px] -mr-1.5 rounded-lg flex items-center justify-center text-[#59413D] hover:text-[#231A14] dark:text-[#CBBAB2] dark:hover:text-white hover:bg-[#F5EFE4] dark:hover:bg-white/10 transition-colors cursor-pointer shrink-0"
                        aria-label="Cerrar alerta"
                        @click="cerrarAlerta(alerta.id)"
                    >
                        <AppIcon name="x" size="w-4 h-4" />
                    </button>
                </div>

                <!-- Barra de tiempo temporal JS (2px, pausable al pasar el cursor) -->
                <div
                    v-if="alerta.duracion > 0"
                    class="absolute bottom-0 left-1 right-0 h-[2px] bg-[#F5EFE4] dark:bg-[#2B211B] overflow-hidden"
                    aria-hidden="true"
                >
                    <div
                        data-alert-progress
                        class="h-full w-full origin-left"
                        :class="estiloDe(alerta.tipo).barra"
                    ></div>
                </div>
            </article>
        </TransitionGroup>
    </div>
</template>
