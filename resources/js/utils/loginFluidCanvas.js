/**
 * Motor Canvas 2D ligero (60 fps, sin dependencias externas) para el panel visual
 * del Login institucional de FamilyLock CAM #48 Tonalpouhqui.
 *
 * Paleta Códice Tonalpouhqui: base profunda en Tinta Códice (#1A130F / #231A14),
 * velos orgánicos en Turquesa Jade (#1F7A7A), Terracota Códice (#B83B2A),
 * Ocre Tonalli (#D99B26) y destello sutil Azul Cobalto (#266596), con respuesta
 * suave al puntero y soporte automático para `prefers-reduced-motion`.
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
        // Turquesa Jade (calma y claridad)
        { bx: 0.24, by: 0.28, r: 0.56, speedX: 0.2, speedY: 0.16, phase: 0.4, color: [31, 122, 122], alpha: 0.56 },
        // Terracota Códice (identidad cálida)
        { bx: 0.78, by: 0.3, r: 0.5, speedX: 0.16, speedY: 0.22, phase: 2.0, color: [184, 59, 42], alpha: 0.38 },
        // Ocre Tonalli (calidez solar)
        { bx: 0.68, by: 0.68, r: 0.44, speedX: 0.23, speedY: 0.17, phase: 3.7, color: [217, 155, 38], alpha: 0.24 },
        // Azul Cobalto (profundidad secundaria)
        { bx: 0.3, by: 0.72, r: 0.52, speedX: 0.18, speedY: 0.15, phase: 5.1, color: [38, 101, 150], alpha: 0.32 },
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

        // 1. Base cálida profunda Tinta Códice -> Turquesa nocturno
        const bgGrad = ctx.createLinearGradient(0, 0, width * 0.85, height);
        bgGrad.addColorStop(0, '#18120E');
        bgGrad.addColorStop(0.5, '#1D1815');
        bgGrad.addColorStop(1, '#121D1D');
        ctx.fillStyle = bgGrad;
        ctx.fillRect(0, 0, width, height);

        // 2. Velos fluidos orgánicos en paleta Códice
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

            const grad = ctx.createRadialGradient(cx, cy, 0, cx, cy, radius);
            const [r, g, b] = orb.color;
            grad.addColorStop(0, `rgba(${r}, ${g}, ${b}, ${orb.alpha})`);
            grad.addColorStop(0.55, `rgba(${r}, ${g}, ${b}, ${orb.alpha * 0.34})`);
            grad.addColorStop(1, `rgba(${r}, ${g}, ${b}, 0)`);

            ctx.fillStyle = grad;
            ctx.beginPath();
            ctx.arc(cx, cy, radius, 0, Math.PI * 2);
            ctx.fill();
        }

        // Destello reactivo suave en Turquesa claro / Ocre siguiendo al puntero
        if (pointer.energy > 0.02) {
            const px = pointer.x * width;
            const py = pointer.y * height;
            const pr = minDim * 0.42;
            const pGrad = ctx.createRadialGradient(px, py, 0, px, py, pr);
            pGrad.addColorStop(0, `rgba(159, 241, 240, ${0.2 * pointer.energy})`);
            pGrad.addColorStop(0.5, `rgba(217, 155, 38, ${0.09 * pointer.energy})`);
            pGrad.addColorStop(1, 'rgba(31, 122, 122, 0)');
            ctx.fillStyle = pGrad;
            ctx.beginPath();
            ctx.arc(px, py, pr, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.restore();

        // 3. Ondas sedosas vectoriales sutiles (Ocre Tonalli + Turquesa Jade)
        ctx.save();
        for (let w = 0; w < 4; w += 1) {
            const baseY = height * (0.28 + w * 0.14);
            const amp = 22 + w * 9 + pointer.energy * 12;
            const freq = 0.0042 + w * 0.0008;
            const phase = t * (1.25 + w * 0.25) + w * 1.6;

            ctx.beginPath();
            for (let x = -20; x <= width + 20; x += 14) {
                const normX = x / width;
                const pointerRipple =
                    Math.exp(-Math.pow((normX - pointer.x) * 3.2, 2)) *
                    (pointer.y - 0.5) *
                    48 *
                    pointer.energy;
                const y =
                    baseY +
                    Math.sin(x * freq + phase) * amp +
                    Math.cos(x * freq * 0.55 - phase * 0.7) * (amp * 0.45) +
                    pointerRipple;

                if (x === -20) {
                    ctx.moveTo(x, y);
                } else {
                    ctx.lineTo(x, y);
                }
            }

            const lineGrad = ctx.createLinearGradient(0, baseY - amp, width, baseY + amp);
            if (w === 1 || w === 3) {
                lineGrad.addColorStop(0, 'rgba(222, 160, 43, 0.02)');
                lineGrad.addColorStop(0.5, 'rgba(222, 160, 43, 0.26)');
                lineGrad.addColorStop(1, 'rgba(222, 160, 43, 0.02)');
            } else {
                lineGrad.addColorStop(0, 'rgba(159, 241, 240, 0.02)');
                lineGrad.addColorStop(0.5, `rgba(159, 241, 240, ${0.2 - w * 0.03})`);
                lineGrad.addColorStop(1, 'rgba(159, 241, 240, 0.02)');
            }

            ctx.strokeStyle = lineGrad;
            ctx.lineWidth = w === 0 ? 1.5 : 1.1;
            ctx.stroke();
        }
        ctx.restore();

        // 4. Viñeta inferior en Tinta Códice para contraste WCAG AAA del texto Papel Amate
        const vignette = ctx.createLinearGradient(0, height * 0.4, 0, height);
        vignette.addColorStop(0, 'rgba(24, 18, 14, 0)');
        vignette.addColorStop(0.58, 'rgba(24, 18, 14, 0.52)');
        vignette.addColorStop(1, 'rgba(24, 18, 14, 0.9)');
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
