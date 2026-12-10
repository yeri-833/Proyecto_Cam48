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
