<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import { actualizarRestanteAlerta, useAlertas } from '@/composables/useAlertas';
import { prefersReducedMotion } from '@/utils/motionEngine';

const props = defineProps({
    position: {
        type: String,
        default: 'top-right',
    },
});

const posicionClase = computed(() => {
    if (props.position === 'bottom-right') {
        return 'fixed bottom-6 right-4 sm:right-6 z-[70] items-end';
    }
    if (props.position === 'login') {
        return 'fixed top-16 right-4 lg:right-8 z-[70] items-end';
    }
    return 'fixed top-[4.5rem] right-4 sm:right-6 z-[70] items-end';
});

const { alertas, cerrarAlerta } = useAlertas();

// Más reciente al frente de la pila (estilo Sonner)
const alertasOrdenadas = computed(() => [...alertas.value].reverse());

const contenedorRef = ref(null);

// Controladores de auto-cierre sincronizados con barra de progreso WAAPI (sin deriva ni bloqueos)
const controladoresTiempo = new Map();
const timersMorph = new Map();
const salidaPorSwipe = new Set();

const pilaExpandida = ref(false);
const expandidas = reactive({});
const dragState = reactive({});

const ESTILOS = {
    success: {
        borde: 'border-emerald-300/70 dark:border-emerald-400/30',
        glow: 'shadow-[0_14px_34px_-10px_rgba(16,185,129,0.22),0_4px_12px_-4px_rgba(15,23,42,0.08)] dark:shadow-[0_18px_40px_-10px_rgba(0,0,0,0.72),0_0_0_1px_rgba(52,211,153,0.16)]',
        badge: 'bg-emerald-500/14 text-emerald-700 dark:bg-emerald-400/18 dark:text-emerald-300 ring-1 ring-emerald-500/25',
        barra: 'bg-gradient-to-r from-emerald-500 to-teal-400 dark:from-emerald-400 dark:to-teal-300',
    },
    error: {
        borde: 'border-rose-300/75 dark:border-rose-400/35',
        glow: 'shadow-[0_14px_34px_-10px_rgba(244,63,94,0.24),0_4px_12px_-4px_rgba(15,23,42,0.08)] dark:shadow-[0_18px_40px_-10px_rgba(0,0,0,0.72),0_0_0_1px_rgba(251,113,133,0.18)]',
        badge: 'bg-rose-500/14 text-rose-700 dark:bg-rose-400/18 dark:text-rose-300 ring-1 ring-rose-500/25',
        barra: 'bg-gradient-to-r from-rose-600 to-rose-400 dark:from-rose-500 dark:to-rose-400',
    },
    warning: {
        borde: 'border-amber-300/80 dark:border-amber-400/35',
        glow: 'shadow-[0_14px_34px_-10px_rgba(245,158,11,0.22),0_4px_12px_-4px_rgba(15,23,42,0.08)] dark:shadow-[0_18px_40px_-10px_rgba(0,0,0,0.72),0_0_0_1px_rgba(251,191,36,0.18)]',
        badge: 'bg-amber-500/15 text-amber-800 dark:bg-amber-400/18 dark:text-amber-300 ring-1 ring-amber-500/25',
        barra: 'bg-gradient-to-r from-amber-500 to-amber-400 dark:from-amber-400 dark:to-yellow-300',
    },
    info: {
        borde: 'border-sky-300/75 dark:border-sky-400/35',
        glow: 'shadow-[0_14px_34px_-10px_rgba(2,132,199,0.22),0_4px_12px_-4px_rgba(15,23,42,0.08)] dark:shadow-[0_18px_40px_-10px_rgba(0,0,0,0.72),0_0_0_1px_rgba(56,189,248,0.18)]',
        badge: 'bg-sky-500/14 text-sky-700 dark:bg-sky-400/18 dark:text-sky-300 ring-1 ring-sky-500/25',
        barra: 'bg-gradient-to-r from-sky-600 to-cyan-400 dark:from-sky-400 dark:to-cyan-300',
    },
};

const estiloDe = (tipo) => ESTILOS[tipo] ?? ESTILOS.info;

const pausarAlerta = (id) => {
    const ctrl = controladoresTiempo.get(id);
    if (!ctrl || ctrl.pausado) {
        return;
    }
    ctrl.pausado = true;
    const transcurrido = performance.now() - ctrl.inicioMarca;
    ctrl.restante = Math.max(0, ctrl.restante - transcurrido);
    if (ctrl.timerId !== null) {
        window.clearTimeout(ctrl.timerId);
        ctrl.timerId = null;
    }
    if (ctrl.anim && ctrl.anim.playState === 'running') {
        try {
            ctrl.anim.pause();
        } catch {
            // Ignorar si ya concluyó
        }
    }
};

const reanudarAlerta = (id) => {
    if (pilaExpandida.value || document.hidden || dragState[id]?.active) {
        return;
    }
    const ctrl = controladoresTiempo.get(id);
    if (!ctrl || !ctrl.pausado) {
        return;
    }
    if (ctrl.restante <= 40) {
        cerrarAlerta(id);
        return;
    }
    ctrl.pausado = false;
    ctrl.inicioMarca = performance.now();
    ctrl.timerId = window.setTimeout(() => {
        limpiarRecursosAlerta(id);
        cerrarAlerta(id);
    }, ctrl.restante);

    if (ctrl.anim && ctrl.anim.playState === 'paused') {
        try {
            ctrl.anim.play();
        } catch {
            // Ignorar si ya concluyó
        }
    }
};

const limpiarRecursosAlerta = (id, preservarRestante = false) => {
    const ctrl = controladoresTiempo.get(id);
    if (ctrl) {
        if (preservarRestante) {
            const restante = ctrl.pausado
                ? ctrl.restante
                : Math.max(0, ctrl.restante - (performance.now() - ctrl.inicioMarca));
            actualizarRestanteAlerta(id, restante);
        }
        if (ctrl.timerId !== null) {
            window.clearTimeout(ctrl.timerId);
        }
        if (ctrl.anim) {
            ctrl.anim.onfinish = null;
            try {
                ctrl.anim.cancel();
            } catch {
                // Ignorar
            }
        }
        controladoresTiempo.delete(id);
    }

    const timer = timersMorph.get(id);
    if (timer) {
        window.clearTimeout(timer);
        timersMorph.delete(id);
    }

    delete expandidas[id];
    delete dragState[id];
};

const expandirPila = () => {
    if (alertas.value.length === 0) {
        return;
    }
    pilaExpandida.value = true;
    controladoresTiempo.forEach((_, id) => pausarAlerta(id));
};

const contraerPila = () => {
    pilaExpandida.value = false;
    if (!document.hidden) {
        controladoresTiempo.forEach((_, id) => reanudarAlerta(id));
    }
};

const manejarVisibilidad = () => {
    if (document.hidden) {
        controladoresTiempo.forEach((_, id) => pausarAlerta(id));
    } else if (!pilaExpandida.value) {
        controladoresTiempo.forEach((_, id) => reanudarAlerta(id));
    }
};

// Inicia temporizador determinista + barra WAAPI sincronizada 1:1 (nunca se congela)
const iniciarCuentaRegresiva = (alerta, el) => {
    if (!alerta || !(alerta.duracion > 0)) {
        return;
    }

    if (controladoresTiempo.has(alerta.id)) {
        return;
    }

    const duracionTotal = alerta.duracion;
    const restanteInicial =
        typeof alerta.restanteMs === 'number' && alerta.restanteMs > 0
            ? Math.min(duracionTotal, alerta.restanteMs)
            : duracionTotal;

    const proporcionInicial = Math.max(0.02, Math.min(1, restanteInicial / duracionTotal));
    const barra = el?.querySelector?.('[data-alert-progress]') ?? null;

    let anim = null;
    if (barra && typeof barra.animate === 'function' && !prefersReducedMotion()) {
        anim = barra.animate(
            [{ transform: `scaleX(${proporcionInicial})` }, { transform: 'scaleX(0)' }],
            {
                duration: restanteInicial,
                easing: 'linear',
                fill: 'forwards',
            }
        );
    }

    const ctrl = {
        anim,
        restante: restanteInicial,
        inicioMarca: performance.now(),
        pausado: false,
        timerId: null,
    };

    if (pilaExpandida.value || document.hidden) {
        ctrl.pausado = true;
        if (anim) {
            anim.pause();
        }
    } else {
        ctrl.timerId = window.setTimeout(() => {
            limpiarRecursosAlerta(alerta.id);
            cerrarAlerta(alerta.id);
        }, restanteInicial);
    }

    controladoresTiempo.set(alerta.id, ctrl);
};

// Secuencia cápsula -> tarjeta estilo Sileo (sin truncar el título y siempre garantizando expansión)
const programarMorphCapsula = (alerta, inmediato = false) => {
    if (inmediato || prefersReducedMotion()) {
        expandidas[alerta.id] = true;
        return;
    }

    if (expandidas[alerta.id] === true) {
        return;
    }

    expandidas[alerta.id] = false;
    const previo = timersMorph.get(alerta.id);
    if (previo) {
        window.clearTimeout(previo);
    }
    const timer = window.setTimeout(() => {
        expandidas[alerta.id] = true;
        timersMorph.delete(alerta.id);
    }, 120);
    timersMorph.set(alerta.id, timer);
};

// Garantiza que alertas ya presentes al montar (flash en redirect o navegación Inertia) se expandan y cierren solas
const sincronizarAlertasMontadas = () => {
    if (alertas.value.length === 0) {
        pilaExpandida.value = false;
        return;
    }
    const contenedor = contenedorRef.value;
    for (const alerta of alertas.value) {
        const el = contenedor?.querySelector?.(`[data-alert-id="${alerta.id}"]`) ?? null;
        const yaTranscurrida =
            typeof alerta.restanteMs === 'number' && alerta.restanteMs < alerta.duracion;
        if (expandidas[alerta.id] === undefined) {
            programarMorphCapsula(alerta, yaTranscurrida);
        }
        if (!controladoresTiempo.has(alerta.id)) {
            iniciarCuentaRegresiva(alerta, el);
        }
    }
};

const onEnter = (el, done) => {
    const id = el.dataset.alertId;
    const tipo = el.dataset.alertTipo || 'info';
    const alerta = alertas.value.find((a) => a.id === id);

    if (alerta) {
        const yaTranscurrida =
            typeof alerta.restanteMs === 'number' && alerta.restanteMs < alerta.duracion;
        programarMorphCapsula(alerta, yaTranscurrida);
        nextTick(() => iniciarCuentaRegresiva(alerta, el));
    }

    if (prefersReducedMotion() || typeof el.animate !== 'function') {
        done();
        return;
    }

    const keyframes =
        tipo === 'error'
            ? [
                  { opacity: 0, transform: 'translate3d(24px, -8px, 0) scale(0.92)' },
                  { opacity: 1, transform: 'translate3d(-5px, 0, 0) scale(1.015)', offset: 0.62 },
                  { opacity: 1, transform: 'translate3d(3px, 0, 0) scale(1)', offset: 0.82 },
                  { opacity: 1, transform: 'translate3d(0, 0, 0) scale(1)' },
              ]
            : [
                  { opacity: 0, transform: 'translate3d(0, -14px, 0) scale(0.92)' },
                  { opacity: 1, transform: 'translate3d(0, 1.5px, 0) scale(1.015)', offset: 0.65 },
                  { opacity: 1, transform: 'translate3d(0, 0, 0) scale(1)' },
              ];

    const anim = el.animate(keyframes, {
        duration: tipo === 'error' ? 360 : 320,
        easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
    });

    anim.onfinish = () => done();
    anim.oncancel = () => done();
};

const onLeave = (el, done) => {
    const id = el.dataset.alertId;
    const fueSwipe = salidaPorSwipe.has(id);
    salidaPorSwipe.delete(id);
    limpiarRecursosAlerta(id, false);

    if (prefersReducedMotion() || typeof el.animate !== 'function') {
        done();
        return;
    }

    const keyframes = fueSwipe
        ? [
              { opacity: 0.85, transform: el.style.transform || 'translate3d(90px, 0, 0) scale(0.96)' },
              { opacity: 0, transform: 'translate3d(115%, 0, 0) scale(0.92)' },
          ]
        : [
              { opacity: 1, transform: 'translate3d(0, 0, 0) scale(1)' },
              { opacity: 0, transform: 'translate3d(16px, -6px, 0) scale(0.94)' },
          ];

    const anim = el.animate(keyframes, {
        duration: fueSwipe ? 180 : 190,
        easing: 'cubic-bezier(0.4, 0, 1, 1)',
        fill: 'forwards',
    });

    anim.onfinish = () => done();
    anim.oncancel = () => done();
};

// Física de arrastre con inercia endurecida ante gestos interrumpidos
const onPointerDown = (event, id) => {
    if (event.button !== 0 && event.pointerType === 'mouse') {
        return;
    }
    if (event.target?.closest?.('button')) {
        return;
    }
    if (dragState[id]?.active) {
        return;
    }

    pausarAlerta(id);
    dragState[id] = {
        active: true,
        pointerId: event.pointerId,
        startX: event.clientX,
        startTime: performance.now(),
        dx: 0,
    };
    try {
        event.currentTarget?.setPointerCapture?.(event.pointerId);
    } catch {
        // Ignorar si el navegador no permite captura para este puntero
    }
};

const onPointerMove = (event, id) => {
    const state = dragState[id];
    if (!state?.active || state.pointerId !== event.pointerId) {
        return;
    }
    const rawDx = event.clientX - state.startX;
    state.dx = rawDx < 0 ? rawDx * 0.28 : rawDx;
};

const finalizarArrastre = (event, id, forzarCancelacion = false) => {
    const state = dragState[id];
    if (!state?.active || (event && state.pointerId !== event.pointerId)) {
        return;
    }

    const elapsed = Math.max(1, performance.now() - state.startTime);
    const dx = state.dx;
    const velocity = dx / elapsed;

    state.active = false;

    try {
        if (event?.currentTarget?.hasPointerCapture?.(state.pointerId)) {
            event.currentTarget.releasePointerCapture(state.pointerId);
        }
    } catch {
        // Ignorar
    }

    if (!forzarCancelacion && (dx >= 84 || velocity > 0.36)) {
        salidaPorSwipe.add(id);
        cerrarAlerta(id);
        return;
    }

    state.dx = 0;
    reanudarAlerta(id);
};

const cancelarTodosLosArrastres = () => {
    Object.keys(dragState).forEach((id) => {
        if (dragState[id]?.active) {
            dragState[id].active = false;
            dragState[id].dx = 0;
            reanudarAlerta(id);
        }
    });
    if (pilaExpandida.value) {
        contraerPila();
    }
};

const cerrarManual = (id) => {
    if (alertas.value.length <= 1) {
        pilaExpandida.value = false;
    }
    cerrarAlerta(id);
};

const estiloTarjeta = (alerta, indice) => {
    const state = dragState[alerta.id];
    const total = alertasOrdenadas.value.length;
    const depth = Math.min(indice, 3);
    const expandida = Boolean(expandidas[alerta.id]);

    if (state?.active) {
        const rot = Math.max(-3, Math.min(5, state.dx * 0.018));
        const op = Math.max(0.28, 1 - Math.max(0, state.dx) / 260);
        return {
            zIndex: 50 - indice,
            transform: `translate3d(${state.dx}px, 0, 0) rotate(${rot}deg) scale(1)`,
            opacity: op,
            marginTop: indice === 0 ? '0px' : '10px',
            maxWidth: '384px',
            transition: 'none',
            cursor: 'grabbing',
        };
    }

    if (total > 1 && !pilaExpandida.value && indice > 0) {
        const escala = Math.max(0.86, 1 - depth * 0.055);
        const opacidad = Math.max(0.45, 1 - depth * 0.22);
        return {
            zIndex: 50 - indice,
            transform: `translate3d(0, ${depth * 7}px, 0) scale(${escala})`,
            opacity: opacidad,
            marginTop: '-58px',
            maxWidth: '384px',
            cursor: 'grab',
        };
    }

    return {
        zIndex: 50 - indice,
        transform: 'translate3d(0, 0, 0) scale(1)',
        opacity: 1,
        marginTop: indice === 0 ? '0px' : '10px',
        maxWidth: expandida ? '384px' : '316px',
        cursor: 'grab',
    };
};

// Limpieza automática de estados y prevención de hover atascado cuando se vacía la pila
watch(
    () => alertas.value.map((a) => a.id),
    (idsActivos) => {
        if (idsActivos.length === 0) {
            pilaExpandida.value = false;
        }
        const setActivos = new Set(idsActivos);
        Object.keys(expandidas).forEach((id) => {
            if (!setActivos.has(id)) {
                limpiarRecursosAlerta(id, false);
            }
        });
        nextTick(sincronizarAlertasMontadas);
    }
);

onMounted(() => {
    document.addEventListener('visibilitychange', manejarVisibilidad);
    window.addEventListener('blur', cancelarTodosLosArrastres);
    nextTick(sincronizarAlertasMontadas);
});

onUnmounted(() => {
    document.removeEventListener('visibilitychange', manejarVisibilidad);
    window.removeEventListener('blur', cancelarTodosLosArrastres);
    // Preservar tiempo restante si la alerta sigue viva tras navegar entre vistas Inertia
    Array.from(controladoresTiempo.keys()).forEach((id) => limpiarRecursosAlerta(id, true));
    Array.from(timersMorph.keys()).forEach((id) => {
        window.clearTimeout(timersMorph.get(id));
        timersMorph.delete(id);
    });
});
</script>

<template>
    <div
        ref="contenedorRef"
        :class="posicionClase"
        class="w-[384px] max-w-[calc(100vw-2rem)] pointer-events-none flex flex-col no-print"
        aria-label="Alertas del sistema"
        @mouseenter="expandirPila"
        @mouseleave="contraerPila"
        @focusin="expandirPila"
        @focusout="contraerPila"
    >
        <TransitionGroup :css="false" appear @enter="onEnter" @leave="onLeave">
            <article
                v-for="(alerta, idx) in alertasOrdenadas"
                :key="alerta.id"
                :data-alert-id="alerta.id"
                :data-alert-tipo="alerta.tipo"
                :data-expanded="expandidas[alerta.id] ? 'true' : 'false'"
                :role="alerta.tipo === 'error' || alerta.tipo === 'warning' ? 'alert' : 'status'"
                :aria-live="alerta.tipo === 'error' || alerta.tipo === 'warning' ? 'assertive' : 'polite'"
                :class="[
                    estiloDe(alerta.tipo).borde,
                    estiloDe(alerta.tipo).glow,
                    expandidas[alerta.id] ? 'rounded-[18px]' : 'rounded-full',
                ]"
                :style="estiloTarjeta(alerta, idx)"
                class="sileo-toast pointer-events-auto relative w-full overflow-hidden bg-white/96 dark:bg-[#141921]/96 backdrop-blur-xl border select-none touch-pan-y"
                @pointerdown="onPointerDown($event, alerta.id)"
                @pointermove="onPointerMove($event, alerta.id)"
                @pointerup="finalizarArrastre($event, alerta.id, false)"
                @pointercancel="finalizarArrastre($event, alerta.id, true)"
                @lostpointercapture="finalizarArrastre($event, alerta.id, true)"
                @mouseenter="pausarAlerta(alerta.id)"
                @mouseleave="reanudarAlerta(alerta.id)"
                @focusin="pausarAlerta(alerta.id)"
                @focusout="reanudarAlerta(alerta.id)"
            >
                <!-- Brillo especular superior de 1px -->
                <div
                    class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-white/70 dark:via-white/20 to-transparent"
                    aria-hidden="true"
                ></div>

                <div class="px-3.5 py-2.5 flex items-start gap-3 min-w-0">
                    <!-- Badge con ícono SVG animado por trazo -->
                    <div
                        data-alert-icon
                        class="sileo-icon-badge mt-0.5 w-9 h-9 rounded-xl flex items-center justify-center shrink-0"
                        :class="estiloDe(alerta.tipo).badge"
                        aria-hidden="true"
                    >
                        <svg
                            v-if="alerta.tipo === 'success'"
                            class="w-[18px] h-[18px]"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.4"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="12" r="9" class="sileo-ring-draw" pathLength="1" />
                            <path d="M8 12.4 10.8 15.2 16.4 9.2" class="sileo-stroke-draw" pathLength="1" />
                        </svg>

                        <svg
                            v-else-if="alerta.tipo === 'error'"
                            class="w-[18px] h-[18px]"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.4"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="12" r="9" class="sileo-ring-draw" pathLength="1" />
                            <path d="m9.2 9.2 5.6 5.6" class="sileo-stroke-draw" pathLength="1" />
                            <path d="m14.8 9.2-5.6 5.6" class="sileo-stroke-draw sileo-stroke-delay" pathLength="1" />
                        </svg>

                        <svg
                            v-else-if="alerta.tipo === 'warning'"
                            class="w-[18px] h-[18px]"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M10.3 4.2 2.2 18a2 2 0 0 0 1.7 3h16.2a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0Z"
                                class="sileo-ring-draw"
                                pathLength="1"
                            />
                            <path d="M12 9.5v4.2" class="sileo-stroke-draw" pathLength="1" />
                            <circle cx="12" cy="17.2" r="0.8" fill="currentColor" stroke="none" />
                        </svg>

                        <AppIcon v-else name="bell" size="w-[18px] h-[18px]" />
                    </div>

                    <!-- Cabecera compacta + cuerpo expandible -->
                    <div class="flex-1 min-w-0 py-0.5">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-display font-semibold text-[13px] text-slate-900 dark:text-slate-50 leading-tight truncate">
                                {{ alerta.titulo }}
                            </p>
                        </div>

                        <div
                            class="sileo-body-collapse grid"
                            :class="expandidas[alerta.id] ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'"
                        >
                            <div class="overflow-hidden">
                                <p
                                    class="sileo-body-text text-[13px] text-slate-600 dark:text-slate-300 mt-1 leading-snug break-words text-pretty"
                                    :class="expandidas[alerta.id] ? 'blur-0 translate-y-0' : 'blur-[3px] -translate-y-1'"
                                >
                                    {{ alerta.mensaje }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Botón cerrar (>=40px hit area) -->
                    <button
                        type="button"
                        class="w-10 h-10 -mr-1.5 -mt-0.5 rounded-[10px] flex items-center justify-center text-slate-400 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 transition-[background-color,color,transform] duration-150 active:scale-95 cursor-pointer shrink-0"
                        aria-label="Cerrar alerta"
                        @click.stop="cerrarManual(alerta.id)"
                    >
                        <AppIcon name="x" size="w-4 h-4" />
                    </button>
                </div>

                <!-- Barra de tiempo temporal sincronizada -->
                <div
                    v-if="alerta.duracion > 0"
                    class="absolute bottom-0 left-0 right-0 h-[2.5px] bg-slate-100/80 dark:bg-white/[0.06] overflow-hidden"
                    aria-hidden="true"
                >
                    <div
                        data-alert-progress
                        class="h-full w-full origin-left will-change-transform"
                        :class="estiloDe(alerta.tipo).barra"
                    ></div>
                </div>
            </article>
        </TransitionGroup>
    </div>
</template>

<style scoped>
/* Curva spring de 33 puntos inspirada en Sileo */
.sileo-toast {
    --sileo-spring: linear(
        0,
        0.002 0.6%,
        0.007 1.2%,
        0.015 1.8%,
        0.026 2.4%,
        0.041 3.1%,
        0.06 3.8%,
        0.108 5.3%,
        0.157 6.6%,
        0.214 8%,
        0.467 13.7%,
        0.577 16.3%,
        0.631 17.7%,
        0.682 19.1%,
        0.73 20.5%,
        0.771 21.8%,
        0.808 23.1%,
        0.844 24.5%,
        0.874 25.8%,
        0.903 27.2%,
        0.928 28.6%,
        0.952 30.1%,
        0.972 31.6%,
        0.988 33.1%,
        1.01 35.7%,
        1.025 38.5%,
        1.034 41.6%,
        1.038 45%,
        1.035 50.1%,
        1.012 64.2%,
        1.003 73%,
        0.999 83.7%,
        1
    );
    transition-property: transform, opacity, margin-top, max-width, border-radius;
    transition-duration: 460ms, 240ms, 380ms, 460ms, 400ms;
    transition-timing-function: var(--sileo-spring), ease-out, var(--sileo-spring), var(--sileo-spring), ease-out;
}

.sileo-body-collapse {
    transition-property: grid-template-rows, opacity;
    transition-duration: 400ms, 260ms;
    transition-timing-function: var(--sileo-spring), ease-out;
}

.sileo-body-text {
    transition-property: filter, transform;
    transition-duration: 300ms;
    transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
    transition-delay: 60ms;
}

.sileo-icon-badge {
    animation: sileoBadgePop 380ms cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

.sileo-ring-draw {
    stroke-dasharray: 1;
    stroke-dashoffset: 1;
    animation: sileoStrokeDraw 380ms cubic-bezier(0.22, 1, 0.36, 1) 40ms forwards;
}

.sileo-stroke-draw {
    stroke-dasharray: 1;
    stroke-dashoffset: 1;
    animation: sileoStrokeDraw 300ms cubic-bezier(0.22, 1, 0.36, 1) 140ms forwards;
}

.sileo-stroke-delay {
    animation-delay: 220ms;
}

@keyframes sileoBadgePop {
    0% {
        opacity: 0;
        transform: scale(0.6) rotate(-14deg);
    }
    100% {
        opacity: 1;
        transform: scale(1) rotate(0deg);
    }
}

@keyframes sileoStrokeDraw {
    to {
        stroke-dashoffset: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sileo-toast,
    .sileo-body-collapse,
    .sileo-body-text {
        transition-duration: 0.01ms !important;
        transition-delay: 0ms !important;
    }

    .sileo-icon-badge,
    .sileo-ring-draw,
    .sileo-stroke-draw {
        animation: none !important;
        stroke-dashoffset: 0 !important;
    }
}
</style>
