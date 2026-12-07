/**
 * Motor ligero de animaciones JavaScript (Web Animations API + requestAnimationFrame)
 * para FamilyLock CAM #48. Respeta siempre `prefers-reduced-motion` y opera
 * exclusivamente sobre propiedades compuestas por GPU (`transform` y `opacity`).
 */

const EASE_OUT_EXPO = 'cubic-bezier(0.16, 1, 0.3, 1)';
const EASE_SPRING_SOFT = 'cubic-bezier(0.22, 1, 0.36, 1)';

export function prefersReducedMotion() {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
        return true;
    }

    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function puedeAnimar(el) {
    return Boolean(el && typeof el.animate === 'function' && !prefersReducedMotion());
}

/**
 * Revelado escalonado de entrada en una sola pasada (sin bucles infinitos).
 * Devuelve una función de limpieza para cancelar animaciones si el componente se desmonta.
 */
export function animateStaggerReveal(elements, options = {}) {
    const lista = Array.from(elements ?? []).filter(Boolean);
    if (lista.length === 0) {
        return () => {};
    }

    if (prefersReducedMotion()) {
        lista.forEach((el) => {
            el.style.opacity = '1';
            el.style.transform = '';
        });
        return () => {};
    }

    const {
        distance = 14,
        duration = 420,
        stagger = 55,
        delay = 0,
        scaleFrom = 0.985,
    } = options;

    const animaciones = [];

    lista.forEach((el, index) => {
        if (typeof el.animate !== 'function') {
            return;
        }

        const anim = el.animate(
            [
                {
                    opacity: 0,
                    transform: `translate3d(0, ${distance}px, 0) scale(${scaleFrom})`,
                },
                {
                    opacity: 1,
                    transform: 'translate3d(0, 0, 0) scale(1)',
                },
            ],
            {
                duration,
                delay: delay + index * stagger,
                easing: EASE_OUT_EXPO,
                fill: 'backwards',
            }
        );

        animaciones.push(anim);
    });

    return () => {
        animaciones.forEach((anim) => {
            try {
                anim.cancel();
            } catch {
                // Ignorar cancelación de animaciones ya concluidas
            }
        });
    };
}

/**
 * Sacudida horizontal breve para retroalimentación inmediata de credenciales
 * o validaciones fallidas.
 */
export function animateShakeError(el, options = {}) {
    if (!puedeAnimar(el)) {
        return null;
    }

    const { distance = 7, duration = 340 } = options;

    return el.animate(
        [
            { transform: 'translate3d(0, 0, 0)' },
            { transform: `translate3d(-${distance}px, 0, 0)`, offset: 0.18 },
            { transform: `translate3d(${distance}px, 0, 0)`, offset: 0.38 },
            { transform: `translate3d(-${Math.round(distance * 0.65)}px, 0, 0)`, offset: 0.58 },
            { transform: `translate3d(${Math.round(distance * 0.4)}px, 0, 0)`, offset: 0.78 },
            { transform: 'translate3d(0, 0, 0)' },
        ],
        {
            duration,
            easing: 'ease-out',
        }
    );
}

/**
 * Animación táctil breve para iconos que cambian de estado (tema, visibilidad de clave, alertas).
 */
export function animateIconPop(el, options = {}) {
    if (!puedeAnimar(el)) {
        return null;
    }

    const { rotateDeg = 0, duration = 240 } = options;

    return el.animate(
        [
            { opacity: 0.65, transform: `scale(0.82) rotate(${rotateDeg}deg)` },
            { opacity: 1, transform: 'scale(1.08) rotate(0deg)', offset: 0.65 },
            { opacity: 1, transform: 'scale(1) rotate(0deg)' },
        ],
        {
            duration,
            easing: EASE_SPRING_SOFT,
        }
    );
}

/**
 * Hook JS `@enter` para `<TransitionGroup :css="false">` en alertas flotantes.
 */
export function animateAlertEnter(el, tipo = 'info', done = () => {}) {
    if (!puedeAnimar(el)) {
        done();
        return;
    }

    const keyframes =
        tipo === 'error'
            ? [
                  { opacity: 0, transform: 'translate3d(28px, 0, 0) scale(0.96)' },
                  { opacity: 1, transform: 'translate3d(-4px, 0, 0) scale(1)', offset: 0.68 },
                  { opacity: 1, transform: 'translate3d(2px, 0, 0) scale(1)', offset: 0.85 },
                  { opacity: 1, transform: 'translate3d(0, 0, 0) scale(1)' },
              ]
            : [
                  { opacity: 0, transform: 'translate3d(24px, -4px, 0) scale(0.96)' },
                  { opacity: 1, transform: 'translate3d(0, 0, 0) scale(1)' },
              ];

    const anim = el.animate(keyframes, {
        duration: tipo === 'error' ? 320 : 260,
        easing: tipo === 'error' ? EASE_OUT_EXPO : EASE_SPRING_SOFT,
    });

    anim.onfinish = () => done();
    anim.oncancel = () => done();
}

/**
 * Hook JS `@leave` para salida rápida y discreta de alertas flotantes.
 */
export function animateAlertLeave(el, done = () => {}) {
    if (!puedeAnimar(el)) {
        done();
        return;
    }

    const anim = el.animate(
        [
            { opacity: 1, transform: 'translate3d(0, 0, 0) scale(1)' },
            { opacity: 0, transform: 'translate3d(20px, -4px, 0) scale(0.96)' },
        ],
        {
            duration: 180,
            easing: 'ease-in',
            fill: 'forwards',
        }
    );

    anim.onfinish = () => done();
    anim.oncancel = () => done();
}

/**
 * Transición editorial `blur-in` + deslizamiento suave para titulares del Login.
 */
export function animateBlurInEnter(el, done = () => {}) {
    if (!puedeAnimar(el)) {
        done();
        return;
    }

    const anim = el.animate(
        [
            { opacity: 0, filter: 'blur(6px)', transform: 'translate3d(0, 10px, 0)' },
            { opacity: 1, filter: 'blur(0px)', transform: 'translate3d(0, 0, 0)' },
        ],
        {
            duration: 420,
            easing: EASE_OUT_EXPO,
        }
    );

    anim.onfinish = () => done();
    anim.oncancel = () => done();
}

export function animateBlurOutLeave(el, done = () => {}) {
    if (!puedeAnimar(el)) {
        done();
        return;
    }

    const anim = el.animate(
        [
            { opacity: 1, filter: 'blur(0px)', transform: 'translate3d(0, 0, 0)' },
            { opacity: 0, filter: 'blur(4px)', transform: 'translate3d(0, -8px, 0)' },
        ],
        {
            duration: 220,
            easing: 'ease-in',
            fill: 'forwards',
        }
    );

    anim.onfinish = () => done();
    anim.oncancel = () => done();
}

/**
 * Entrada suave para mensajes de error o estado en línea dentro de formularios.
 */
export function animateInlineBanner(el, done = () => {}) {
    if (!puedeAnimar(el)) {
        done();
        return;
    }

    const anim = el.animate(
        [
            { opacity: 0, transform: 'translate3d(0, -6px, 0)' },
            { opacity: 1, transform: 'translate3d(0, 0, 0)' },
        ],
        {
            duration: 210,
            easing: EASE_OUT_EXPO,
        }
    );

    anim.onfinish = () => done();
    anim.oncancel = () => done();
}

/**
 * Controlador de barra de tiempo JS para alertas auto-descartables con soporte de pausa al pasar el cursor.
 */
export function createCountdownController(barEl, durationMs, onComplete) {
    if (durationMs <= 0) {
        return {
            pause() {},
            resume() {},
            cancel() {},
        };
    }

    if (puedeAnimar(barEl)) {
        const anim = barEl.animate(
            [{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }],
            {
                duration: durationMs,
                easing: 'linear',
                fill: 'forwards',
            }
        );

        let finalizado = false;
        anim.onfinish = () => {
            if (!finalizado) {
                finalizado = true;
                onComplete?.();
            }
        };

        return {
            pause() {
                if (!finalizado && anim.playState === 'running') {
                    anim.pause();
                }
            },
            resume() {
                if (!finalizado && anim.playState === 'paused') {
                    anim.play();
                }
            },
            cancel() {
                finalizado = true;
                try {
                    anim.cancel();
                } catch {
                    // Ignorar si ya fue cancelada
                }
            },
        };
    }

    // Respaldo exacto para `prefers-reduced-motion` sin animación visual
    let restante = durationMs;
    let inicio = Date.now();
    let timerId = window.setTimeout(() => onComplete?.(), restante);

    return {
        pause() {
            if (timerId !== null) {
                window.clearTimeout(timerId);
                timerId = null;
                restante = Math.max(0, restante - (Date.now() - inicio));
            }
        },
        resume() {
            if (timerId === null && restante > 0) {
                inicio = Date.now();
                timerId = window.setTimeout(() => onComplete?.(), restante);
            }
        },
        cancel() {
            if (timerId !== null) {
                window.clearTimeout(timerId);
                timerId = null;
            }
        },
    };
}

/**
 * Trazo animado en una sola pasada para líneas geométricas SVG del panel institucional.
 * Usa `getTotalLength()` y Web Animations API sobre `strokeDashoffset`.
 */
export function animateSvgPathsDraw(svgEl, options = {}) {
    if (!svgEl || prefersReducedMotion()) {
        return () => {};
    }

    const { duration = 950, stagger = 90, delay = 40 } = options;
    const formas = Array.from(svgEl.querySelectorAll('path, circle, line'));
    const animaciones = [];

    formas.forEach((forma, idx) => {
        if (typeof forma.getTotalLength !== 'function' || typeof forma.animate !== 'function') {
            return;
        }
        // Respetar círculos con patrón discontinuo (solo animar opacidad en ellos)
        if (forma.getAttribute('stroke-dasharray')) {
            const anim = forma.animate([{ opacity: 0 }, { opacity: 1 }], {
                duration: 600,
                delay: delay + idx * stagger,
                easing: EASE_OUT_EXPO,
                fill: 'backwards',
            });
            animaciones.push(anim);
            return;
        }

        const longitud = forma.getTotalLength();
        forma.style.strokeDasharray = `${longitud}`;
        const anim = forma.animate(
            [
                { strokeDashoffset: longitud, opacity: 0.2 },
                { strokeDashoffset: 0, opacity: 1 },
            ],
            {
                duration,
                delay: delay + idx * stagger,
                easing: EASE_OUT_EXPO,
                fill: 'both',
            }
        );
        animaciones.push(anim);
    });

    return () => {
        animaciones.forEach((anim) => {
            try {
                anim.cancel();
            } catch {
                // Ignorar animaciones ya concluidas
            }
        });
    };
}

/**
 * Luz ambiental reactiva al puntero dentro del panel institucional del Login.
 * Se ejecuta únicamente cuando el usuario mueve el cursor (cero bucles en reposo).
 */
export function bindSubtleSpotlight(containerEl, glowEl) {
    if (!containerEl || !glowEl || prefersReducedMotion()) {
        return () => {};
    }

    let targetX = 0;
    let targetY = 0;
    let currentX = 0;
    let currentY = 0;
    let rafId = null;
    let activo = false;

    const render = () => {
        currentX += (targetX - currentX) * 0.12;
        currentY += (targetY - currentY) * 0.12;
        glowEl.style.transform = `translate3d(${currentX - 180}px, ${currentY - 180}px, 0)`;

        const dist = Math.hypot(targetX - currentX, targetY - currentY);
        if (activo && dist > 0.6) {
            rafId = window.requestAnimationFrame(render);
        } else {
            rafId = null;
        }
    };

    const onPointerMove = (event) => {
        const rect = containerEl.getBoundingClientRect();
        targetX = event.clientX - rect.left;
        targetY = event.clientY - rect.top;

        if (!activo) {
            activo = true;
            currentX = targetX;
            currentY = targetY;
            glowEl.style.opacity = '1';
        }

        if (rafId === null) {
            rafId = window.requestAnimationFrame(render);
        }
    };

    const onPointerLeave = () => {
        activo = false;
        glowEl.style.opacity = '0';
        if (rafId !== null) {
            window.cancelAnimationFrame(rafId);
            rafId = null;
        }
    };

    containerEl.addEventListener('pointermove', onPointerMove, { passive: true });
    containerEl.addEventListener('pointerleave', onPointerLeave, { passive: true });

    return () => {
        onPointerLeave();
        containerEl.removeEventListener('pointermove', onPointerMove);
        containerEl.removeEventListener('pointerleave', onPointerLeave);
    };
}

/**
 * Entrada sutil de cambio de módulo (170ms estilo Linear/Stripe) sin desmontar estado.
 */
export function animatePageEnter(el, options = {}) {
    if (!puedeAnimar(el)) {
        return null;
    }

    const { distance = 6, duration = 175 } = options;

    return el.animate(
        [
            { opacity: 0.72, transform: `translate3d(0, ${distance}px, 0)` },
            { opacity: 1, transform: 'translate3d(0, 0, 0)' },
        ],
        {
            duration,
            easing: EASE_OUT_EXPO,
        }
    );
}

/**
 * Destello breve de una sola pasada sobre una fila o tarjeta recién creada/actualizada.
 */
export function animateRowFlash(el, tone = 'success') {
    if (!puedeAnimar(el)) {
        return null;
    }

    const color =
        tone === 'info'
            ? 'rgba(0, 159, 227, 0.16)'
            : tone === 'danger'
              ? 'rgba(244, 63, 94, 0.16)'
              : 'rgba(16, 185, 129, 0.18)';

    return el.animate(
        [{ backgroundColor: color }, { backgroundColor: 'transparent' }],
        {
            duration: 900,
            easing: EASE_OUT_EXPO,
        }
    );
}

/**
 * Cambio de tema claro/oscuro con onda circular expansiva (View Transitions API)
 * que nace desde las coordenadas exactas del botón pulsado.
 * Respeta `prefers-reduced-motion` y hace fallback limpio en navegadores sin soporte.
 */
export function animateThemeToggle(event, applyTheme) {
    if (
        typeof document === 'undefined' ||
        typeof document.startViewTransition !== 'function' ||
        prefersReducedMotion()
    ) {
        applyTheme();
        return;
    }

    let x = window.innerWidth - 48;
    let y = 32;
    const target = event?.currentTarget;
    if (target && typeof target.getBoundingClientRect === 'function') {
        const rect = target.getBoundingClientRect();
        x = rect.left + rect.width / 2;
        y = rect.top + rect.height / 2;
    } else if (typeof event?.clientX === 'number' && typeof event?.clientY === 'number') {
        x = event.clientX;
        y = event.clientY;
    }

    const maxRadius = Math.hypot(
        Math.max(x, window.innerWidth - x),
        Math.max(y, window.innerHeight - y)
    );

    const transition = document.startViewTransition(() => {
        applyTheme();
    });

    transition.ready
        .then(() => {
            document.documentElement.animate(
                {
                    clipPath: [
                        `circle(0px at ${x}px ${y}px)`,
                        `circle(${maxRadius}px at ${x}px ${y}px)`,
                    ],
                },
                {
                    duration: 420,
                    easing: EASE_SPRING_SOFT,
                    pseudoElement: '::view-transition-new(root)',
                }
            );
        })
        .catch(() => {
            // Ignorar si la transición fue interrumpida por otra navegación
        });
}
