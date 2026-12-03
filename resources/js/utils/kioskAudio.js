let sharedAudioContext = null;

function getAudioContext() {
    if (typeof window === 'undefined') {
        return null;
    }

    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) {
        return null;
    }

    if (!sharedAudioContext) {
        sharedAudioContext = new AudioCtx();
    }

    if (sharedAudioContext.state === 'suspended') {
        sharedAudioContext.resume().catch(() => {});
    }

    return sharedAudioContext;
}

/**
 * Síntesis local de tonos de confirmación para la terminal de Pase de Lista.
 * No realiza peticiones externas (compatible con CSP estricto y uso offline).
 */
export function playKioskTone(type = 'ok') {
    const ctx = getAudioContext();
    if (!ctx) {
        return;
    }

    try {
        const now = ctx.currentTime;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);

        if (type === 'ok') {
            osc.type = 'sine';
            osc.frequency.setValueAtTime(784, now);
            osc.frequency.setValueAtTime(1046.5, now + 0.075);
            gain.gain.setValueAtTime(0.14, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.24);
            osc.start(now);
            osc.stop(now + 0.25);
        } else if (type === 'warning') {
            osc.type = 'triangle';
            osc.frequency.setValueAtTime(520, now);
            osc.frequency.setValueAtTime(440, now + 0.09);
            gain.gain.setValueAtTime(0.13, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.26);
            osc.start(now);
            osc.stop(now + 0.28);
        } else {
            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(280, now);
            osc.frequency.setValueAtTime(205, now + 0.11);
            gain.gain.setValueAtTime(0.11, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.3);
            osc.start(now);
            osc.stop(now + 0.32);
        }
    } catch {
        // Silencioso si el navegador bloquea reproducción sin gesto previo
    }
}
