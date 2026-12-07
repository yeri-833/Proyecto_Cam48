/**
 * Motor Canvas 2D ligero (60 fps, sin dependencias externas) para el panel visual
 * del Login institucional de FamilyLock CAM #48.
 *
 * Paleta institucional: base profunda Navy (#071326 / #0d213d),
 * velos orgánicos en Azul Sky (#009FE3), Cerulean (#0284C7), acento Magenta (#A64B9D)
 * y destello Sky claro (#38BDF8), con respuesta suave al puntero y soporte automático
 * para `prefers-reduced-motion`.
 */

import { prefersReducedMotion } from '@/utils/motionEngine';

export function mountLoginFluidCanvas(canvasEl, containerEl) {
    if (!canvasEl || !containerEl) {
        return () => {};
    }

    const ctx = canvasEl.getContext('2d', { alpha: false });
    if (!ctx) {
        return () => {};
    }

    const reduced = prefersReducedMotion();
    let width = 1;
    let height = 1;
    let dpr = 1;
    let rafId = null;
    let disposed = false;

    const pointer = {
        x: 0.6,
        y: 0.36,
        tx: 0.6,
        ty: 0.36,
        active: false,
        energy: 0,
    };

    const orbs = [
        { bx: 0.24, by: 0.28, r: 0.56, speedX: 0.2, speedY: 0.16, phase: 0.4, color: [0, 159, 227], alpha: 0.52 },
        { bx: 0.78, by: 0.3, r: 0.5, speedX: 0.16, speedY: 0.22, phase: 2.0, color: [2, 132, 199], alpha: 0.42 },
        { bx: 0.68, by: 0.68, r: 0.44, speedX: 0.23, speedY: 0.17, phase: 3.7, color: [166, 75, 157], alpha: 0.28 },
        { bx: 0.3, by: 0.72, r: 0.52, speedX: 0.18, speedY: 0.15, phase: 5.1, color: [56, 189, 248], alpha: 0.24 },
    ];

    const resize = () => {
        const rect = containerEl.getBoundingClientRect();
        width = Math.max(1, Math.round(rect.width));
        height = Math.max(1, Math.round(rect.height));
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvasEl.width = Math.round(width * dpr);
        canvasEl.height = Math.round(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    };

    const drawFrame = (timeMs) => {
        const t = timeMs * 0.00045;

        pointer.x += (pointer.tx - pointer.x) * 0.06;
        pointer.y += (pointer.ty - pointer.y) * 0.06;
        pointer.energy += ((pointer.active ? 1 : 0) - pointer.energy) * 0.05;

        // 1. Base Navy profunda institucional
        const bgGrad = ctx.createLinearGradient(0, 0, width * 0.85, height);
        bgGrad.addColorStop(0, '#071326');
        bgGrad.addColorStop(0.5, '#0d213d');
        bgGrad.addColorStop(1, '#091529');
        ctx.fillStyle = bgGrad;
        ctx.fillRect(0, 0, width, height);

        // 2. Velos fluidos orgánicos en paleta Sky / Navy / Magenta
        ctx.save();
        ctx.globalCompositeOperation = 'screen';
        const minDim = Math.min(width, height);

        for (let i = 0; i < orbs.length; i += 1) {
            const orb = orbs[i];
            const driftX = Math.sin(t * (1 + orb.speedX) + orb.phase) * 0.11;
            const driftY = Math.cos(t * (1 + orb.speedY) + orb.phase * 1.3) * 0.1;

            const pullX = (pointer.x - orb.bx) * 0.09 * pointer.energy;
            const pullY = (pointer.y - orb.by) * 0.09 * pointer.energy;

            const cx = (orb.bx + driftX + pullX) * width;
            const cy = (orb.by + driftY + pullY) * height;
            const radius = orb.r * minDim * (1 + 0.06 * Math.sin(t * 1.4 + orb.phase));

            const [r, g, b] = orb.color;
            const grad = ctx.createRadialGradient(cx, cy, 0, cx, cy, radius);
            grad.addColorStop(0, `rgba(${r}, ${g}, ${b}, ${orb.alpha.toFixed(3)})`);
            grad.addColorStop(0.55, `rgba(${r}, ${g}, ${b}, ${(orb.alpha * 0.35).toFixed(3)})`);
            grad.addColorStop(1, `rgba(${r}, ${g}, ${b}, 0)`);

            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, width, height);
        }

        // 3. Ondas sutiles horizontales
        const waveCount = 3;
        for (let w = 0; w < waveCount; w += 1) {
            const baseY = height * (0.28 + w * 0.18);
            const amp = 18 + w * 8;
            const freq = 0.0042 + w * 0.0009;
            const phase = t * (1.25 - w * 0.2) + w * 1.6;

            ctx.beginPath();
            for (let x = 0; x <= width; x += 24) {
                const y =
                    baseY +
                    Math.sin(x * freq + phase) * amp +
                    Math.cos(x * freq * 0.6 - phase * 0.8) * (amp * 0.45);
                if (x === 0) {
                    ctx.moveTo(x, y);
                } else {
                    ctx.lineTo(x, y);
                }
            }

            const lineGrad = ctx.createLinearGradient(0, baseY, width, baseY);
            lineGrad.addColorStop(0, 'rgba(56, 189, 248, 0)');
            lineGrad.addColorStop(0.35, `rgba(125, 211, 252, ${(0.18 - w * 0.04).toFixed(3)})`);
            lineGrad.addColorStop(0.7, `rgba(56, 189, 248, ${(0.14 - w * 0.03).toFixed(3)})`);
            lineGrad.addColorStop(1, 'rgba(56, 189, 248, 0)');

            ctx.strokeStyle = lineGrad;
            ctx.lineWidth = w === 0 ? 1.5 : 1.1;
            ctx.stroke();
        }
        ctx.restore();

        // 4. Viñeta inferior en Navy profundo para contraste WCAG AAA del texto blanco
        const vignette = ctx.createLinearGradient(0, height * 0.4, 0, height);
        vignette.addColorStop(0, 'rgba(7, 19, 38, 0)');
        vignette.addColorStop(0.58, 'rgba(7, 19, 38, 0.55)');
        vignette.addColorStop(1, 'rgba(7, 19, 38, 0.92)');
        ctx.fillStyle = vignette;
        ctx.fillRect(0, 0, width, height);
    };

    const tick = (now) => {
        if (disposed) {
            return;
        }
        if (!document.hidden) {
            drawFrame(now);
        }
        rafId = window.requestAnimationFrame(tick);
    };

    const onPointerMove = (event) => {
        const rect = containerEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) {
            return;
        }
        pointer.tx = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        pointer.ty = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
        pointer.active = true;
    };

    const onPointerLeave = () => {
        pointer.active = false;
        pointer.tx = 0.6;
        pointer.ty = 0.36;
    };

    const resizeObserver =
        typeof ResizeObserver === 'function'
            ? new ResizeObserver(() => {
                  resize();
                  if (reduced) {
                      drawFrame(2400);
                  }
              })
            : null;

    resize();
    resizeObserver?.observe(containerEl);
    containerEl.addEventListener('pointermove', onPointerMove, { passive: true });
    containerEl.addEventListener('pointerleave', onPointerLeave, { passive: true });

    if (reduced) {
        drawFrame(2400);
    } else {
        rafId = window.requestAnimationFrame(tick);
    }

    return () => {
        disposed = true;
        if (rafId !== null) {
            window.cancelAnimationFrame(rafId);
            rafId = null;
        }
        resizeObserver?.disconnect();
        containerEl.removeEventListener('pointermove', onPointerMove);
        containerEl.removeEventListener('pointerleave', onPointerLeave);
    };
}
