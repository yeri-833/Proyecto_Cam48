<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useCountUp } from '@/composables/useCountUp';
import AppShell from '@/Layouts/AppShell.vue';
import { playKioskTone } from '@/utils/kioskAudio';

const props = defineProps({
    kioscoBloqueado: {
        type: Boolean,
        default: false,
    },
    esOperador: {
        type: Boolean,
        default: false,
    },
    eventosHoy: {
        type: Array,
        default: () => [],
    },
    eventosDisponibles: {
        type: Array,
        default: () => [],
    },
    ultimosRegistros: {
        type: Array,
        default: () => [],
    },
    totalHoy: {
        type: Number,
        default: 0,
    },
    sujetosManual: {
        type: Array,
        default: () => [],
    },
    resumenHoy: {
        type: Object,
        default: null,
    },
    fechaEscolar: {
        type: String,
        default: '',
    },
    permisosPerfil: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const usuario = computed(() => page.props.auth?.user ?? null);

// Operador siempre usa la terminal dedicada a pantalla completa (sin menú de Admin/Secretaría).
// Dirección también entra a esta terminal blindada cuando activa "Bloquear kiosco".
const usarTerminalExclusiva = computed(() => props.esOperador || props.kioscoBloqueado);

const puedeRegistrarManual = computed(
    () => Boolean(props.permisosPerfil?.asistencia_manual) && !props.esOperador && !props.kioscoBloqueado
);

const totalHoyAnimado = useCountUp(() => props.totalHoy, 340);
const alumnosPresentesAnimado = useCountUp(() => props.resumenHoy?.alumnos_presentes ?? 0, 340);
const alumnosPendientesAnimado = useCountUp(() => props.resumenHoy?.alumnos_pendientes ?? 0, 340);

// En panel de Dirección abre directo en Lista rápida (con lector USB activo en segundo plano);
// en Operador o kiosco bloqueado siempre inicia en Lector USB.
const modoLectura = ref(puedeRegistrarManual.value ? 'MANUAL' : 'USB'); // 'MANUAL' | 'USB' | 'CAMARA'
const usbBuffer = ref('');
const eventoId = ref('');
const procesando = ref(false);
const registrandoClave = ref('');
const ultimoResultado = ref(null);
const resultadoKey = ref(0);
const segundosResetVisor = ref(0);
const avisoCamara = ref('');
const camaraActiva = ref(false);
const iniciandoCamara = ref(false);
const modalDesbloqueo = ref(false);
const inputUsbHid = ref(null);
const inputBusquedaManual = ref(null);
const usbEnfocado = ref(false);
const horaActual = ref('');
const horaDigitos = ref('');
const horaMeridiano = ref('');
const fechaLegible = ref('');
const sonidoActivo = ref(true);

// Estado exclusivo de pase de lista interactivo (Solo Dirección)
const busquedaManual = ref('');
const filtroEstadoManual = ref('pendientes'); // 'pendientes' | 'presentes' | 'todos'
const filtroRolManual = ref('Todos');
const filtroGrupoManual = ref('');
const notaManual = ref('');
const mostrarOpcionesAvanzadas = ref(false);
const filtroFeed = ref('todos'); // 'todos' | 'QR' | 'MANUAL'

let html5QrCode = null;
let intervaloReloj = null;
let timeoutResetVisor = null;
let intervaloCountdownVisor = null;
let keydownBuffer = '';
let keydownTimer = null;

const formDesbloqueo = useForm({
    password: '',
    correo_autorizador: '',
});

const gruposDisponibles = computed(() => {
    if (!puedeRegistrarManual.value) return [];
    const set = new Set();
    for (const s of props.sujetosManual) {
        if (s.tipo_sujeto === 'Alumno' && s.grupo) {
            set.add(s.grupo);
        }
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b, 'es'));
});

const conteosPorRol = computed(() => {
    const base = { Todos: 0, Alumno: 0, Tutor: 0, Personal: 0 };
    if (!puedeRegistrarManual.value) return base;
    for (const s of props.sujetosManual) {
        base.Todos += 1;
        if (Object.prototype.hasOwnProperty.call(base, s.tipo_sujeto)) {
            base[s.tipo_sujeto] += 1;
        }
    }
    return base;
});

const sujetosPorRolYGrupo = computed(() => {
    if (!puedeRegistrarManual.value) return [];
    const q = busquedaManual.value.trim().toLowerCase();
    return props.sujetosManual.filter((s) => {
        if (filtroRolManual.value !== 'Todos' && s.tipo_sujeto !== filtroRolManual.value) {
            return false;
        }
        if (filtroGrupoManual.value && s.grupo !== filtroGrupoManual.value) {
            return false;
        }
        if (!q) return true;
        return (
            String(s.nombre || '').toLowerCase().includes(q) ||
            String(s.identificador_qr || '').toLowerCase().includes(q) ||
            String(s.subtitulo || '').toLowerCase().includes(q) ||
            String(s.grupo || '').toLowerCase().includes(q)
        );
    });
});

const conteosEstado = computed(() => {
    let pendientes = 0;
    let presentes = 0;
    for (const s of sujetosPorRolYGrupo.value) {
        if (s.asistio_hoy) {
            presentes += 1;
        } else {
            pendientes += 1;
        }
    }
    return {
        pendientes,
        presentes,
        todos: sujetosPorRolYGrupo.value.length,
    };
});

const sujetosFiltrados = computed(() => {
    const filtrados = sujetosPorRolYGrupo.value.filter((s) => {
        if (filtroEstadoManual.value === 'pendientes') return !s.asistio_hoy;
        if (filtroEstadoManual.value === 'presentes') return Boolean(s.asistio_hoy);
        return true;
    });

    // En vista "todos", coloca primero los pendientes para agilizar el pase de lista
    if (filtroEstadoManual.value === 'todos') {
        return [...filtrados]
            .sort((a, b) => Number(Boolean(a.asistio_hoy)) - Number(Boolean(b.asistio_hoy)))
            .slice(0, 60);
    }

    return filtrados.slice(0, 60);
});

const candidatoEnterRapido = computed(() => {
    if (!busquedaManual.value.trim()) return null;
    return sujetosFiltrados.value.find((s) => !s.en_enfriamiento) ?? null;
});

const registrosFeedFiltrados = computed(() => {
    if (filtroFeed.value === 'QR') {
        return props.ultimosRegistros.filter((r) => r.modo === 'QR' || r.modo === 'USB');
    }
    if (filtroFeed.value === 'MANUAL') {
        return props.ultimosRegistros.filter((r) => r.modo === 'MANUAL');
    }
    return props.ultimosRegistros;
});

const porcentajeAlumnosHoy = computed(() => {
    const total = props.resumenHoy?.alumnos_total ?? 0;
    if (total <= 0) return 0;
    return Math.min(100, Math.round(((props.resumenHoy?.alumnos_presentes ?? 0) / total) * 100));
});

const eventoForzadoNombre = computed(() => {
    if (!eventoId.value) return '';
    const encontrado = props.eventosDisponibles.find((e) => String(e.id) === String(eventoId.value));
    return encontrado?.nombre_evento ?? '';
});

const tieneOpcionesActivas = computed(() => Boolean(eventoId.value || notaManual.value.trim()));

watch(filtroRolManual, (nuevoRol) => {
    if (nuevoRol !== 'Todos' && nuevoRol !== 'Alumno') {
        filtroGrupoManual.value = '';
    }
});

const claseEstadoVisor = computed(() => {
    if (!ultimoResultado.value) return 'kiosk-visor-idle';
    if (ultimoResultado.value.status === 'success') return 'kiosk-visor-success';
    if (ultimoResultado.value.status === 'warning') return 'kiosk-visor-warning';
    return 'kiosk-visor-error';
});

const colorEsquinasVisor = computed(() => {
    if (!ultimoResultado.value) return 'border-sky-400';
    if (ultimoResultado.value.status === 'success') return 'border-emerald-400';
    if (ultimoResultado.value.status === 'warning') return 'border-amber-400';
    return 'border-rose-400';
});

const tituloResultadoVisor = computed(() => {
    if (!ultimoResultado.value) return '';
    if (ultimoResultado.value.status === 'success') return 'Acceso autorizado';
    if (ultimoResultado.value.status === 'warning') return 'Enfriamiento activo';
    return 'Acceso denegado';
});

const etiquetaEstadoLector = computed(() => {
    if (ultimoResultado.value) {
        if (ultimoResultado.value.status === 'success') return 'Acceso registrado';
        if (ultimoResultado.value.status === 'warning') return 'Enfriamiento activo';
        return 'Lectura rechazada';
    }
    if (procesando.value) return 'Validando credencial...';
    return usbEnfocado.value ? 'Lector listo' : 'Toca aquí para enfocar';
});

const codigoErrorFormateado = computed(() => {
    const raw = String(ultimoResultado.value?.codigo || 'qr_invalido')
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
    return raw.startsWith('ERR-') ? raw : `ERR-${raw || 'QR-403'}`;
});

const ambientGlowStyle = computed(() => {
    if (!ultimoResultado.value) {
        return {
            background:
                'radial-gradient(ellipse 60% 55% at 50% 35%, rgba(14, 165, 233, 0.28), transparent 72%)',
        };
    }
    if (ultimoResultado.value.status === 'success') {
        return {
            background:
                'radial-gradient(ellipse 65% 55% at 50% 35%, rgba(16, 185, 129, 0.38), transparent 72%)',
        };
    }
    if (ultimoResultado.value.status === 'warning') {
        return {
            background:
                'radial-gradient(ellipse 65% 55% at 50% 35%, rgba(245, 158, 11, 0.34), transparent 72%)',
        };
    }
    return {
        background:
            'radial-gradient(ellipse 65% 55% at 50% 35%, rgba(244, 63, 94, 0.36), transparent 72%)',
    };
});

const flashWaveStyle = computed(() => {
    if (!ultimoResultado.value) return {};
    if (ultimoResultado.value.status === 'success') {
        return {
            background: 'radial-gradient(circle at 50% 50%, rgba(16, 185, 129, 0.35), transparent 68%)',
        };
    }
    if (ultimoResultado.value.status === 'warning') {
        return {
            background: 'radial-gradient(circle at 50% 50%, rgba(245, 158, 11, 0.32), transparent 68%)',
        };
    }
    return {
        background: 'radial-gradient(circle at 50% 50%, rgba(244, 63, 94, 0.34), transparent 68%)',
    };
});

const ringAvatarResultado = computed(() => {
    if (!ultimoResultado.value) return 'border-white/20';
    if (ultimoResultado.value.status === 'success') {
        return 'border-emerald-400/80 ring-4 ring-emerald-500/20';
    }
    if (ultimoResultado.value.status === 'warning') {
        return 'border-amber-400/80 ring-4 ring-amber-500/20';
    }
    return 'border-rose-400/80 ring-4 ring-rose-500/20';
});

const actualizarReloj = () => {
    const ahora = new Date();
    const rawHora = ahora.toLocaleTimeString('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
        timeZone: 'America/Mexico_City',
    });
    const partes = rawHora.split(/\s+/);
    if (partes.length >= 2) {
        horaDigitos.value = partes[0];
        horaMeridiano.value = partes.slice(1).join(' ').replace(/\./g, '').toUpperCase();
    } else {
        horaDigitos.value = rawHora;
        horaMeridiano.value = '';
    }
    horaActual.value = rawHora;

    const rawFecha = ahora.toLocaleDateString('es-MX', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        timeZone: 'America/Mexico_City',
    });
    fechaLegible.value = rawFecha.charAt(0).toUpperCase() + rawFecha.slice(1);
};

const toggleSonido = () => {
    sonidoActivo.value = !sonidoActivo.value;
    try {
        localStorage.setItem('familylock_kiosco_audio', sonidoActivo.value ? '1' : '0');
    } catch {
        // Sin almacenamiento local disponible
    }
    if (sonidoActivo.value) {
        playKioskTone('ok');
    }
};

const reproducirTono = (status) => {
    if (!sonidoActivo.value) return;
    if (status === 'success') {
        playKioskTone('ok');
    } else if (status === 'warning') {
        playKioskTone('warning');
    } else {
        playKioskTone('error');
    }
};

const mantenerEnKiosco = () => {
    if (props.kioscoBloqueado) {
        window.history.pushState({ kioscoLock: true }, '', '/kiosco');
    }
};

const obtenerXsrfCookie = () => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
};

const construirHeadersJson = () => {
    const xsrfCookie = obtenerXsrfCookie();
    const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const headers = {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    if (xsrfCookie) {
        headers['X-XSRF-TOKEN'] = xsrfCookie;
    } else if (metaToken) {
        headers['X-CSRF-TOKEN'] = metaToken;
    }
    return headers;
};

const enfocarLectorUsb = () => {
    if (modoLectura.value === 'USB' && !modalDesbloqueo.value && !procesando.value) {
        nextTick(() => {
            inputUsbHid.value?.focus({ preventScroll: true });
        });
    }
};

const limpiarResultadoVisor = () => {
    if (timeoutResetVisor) {
        clearTimeout(timeoutResetVisor);
        timeoutResetVisor = null;
    }
    if (intervaloCountdownVisor) {
        clearInterval(intervaloCountdownVisor);
        intervaloCountdownVisor = null;
    }
    segundosResetVisor.value = 0;
    ultimoResultado.value = null;
    enfocarLectorUsb();
};

const mostrarResultado = (payload) => {
    if (timeoutResetVisor) {
        clearTimeout(timeoutResetVisor);
    }
    if (intervaloCountdownVisor) {
        clearInterval(intervaloCountdownVisor);
        intervaloCountdownVisor = null;
    }
    resultadoKey.value += 1;
    ultimoResultado.value = payload;
    segundosResetVisor.value = 4;
    reproducirTono(payload.status);

    intervaloCountdownVisor = setInterval(() => {
        if (segundosResetVisor.value > 1) {
            segundosResetVisor.value -= 1;
        } else if (intervaloCountdownVisor) {
            clearInterval(intervaloCountdownVisor);
            intervaloCountdownVisor = null;
        }
    }, 1000);

    timeoutResetVisor = setTimeout(() => {
        if (intervaloCountdownVisor) {
            clearInterval(intervaloCountdownVisor);
            intervaloCountdownVisor = null;
        }
        segundosResetVisor.value = 0;
        ultimoResultado.value = null;
        timeoutResetVisor = null;
        enfocarLectorUsb();
    }, 3900);
};

// Captura global de respaldo para lectores USB HID aunque el foco no esté en el input oculto
// En el panel de Dirección también escucha en segundo plano mientras no se escribe en un buscador
const manejarTecladoGlobalUsb = (event) => {
    if (modoLectura.value === 'CAMARA' || modalDesbloqueo.value || procesando.value) return;
    if (event.ctrlKey || event.altKey || event.metaKey) return;

    const target = event.target;
    const tag = target?.tagName;
    if (target === inputUsbHid.value) return;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target?.isContentEditable) {
        return;
    }
    if (target?.closest?.('button, a, [role="tab"], [role="button"]')) {
        return;
    }

    if (event.key === 'Enter') {
        const captura = keydownBuffer.trim();
        keydownBuffer = '';
        if (keydownTimer) {
            clearTimeout(keydownTimer);
            keydownTimer = null;
        }
        if (captura.length > 0) {
            event.preventDefault();
            enviarPayloadQr(captura, 'USB');
        }
        return;
    }

    if (event.key.length === 1) {
        keydownBuffer += event.key;
        if (keydownTimer) {
            clearTimeout(keydownTimer);
        }
        keydownTimer = setTimeout(() => {
            keydownBuffer = '';
            keydownTimer = null;
        }, 650);
    }
};

watch(
    () => props.kioscoBloqueado,
    (bloqueado) => {
        if (bloqueado) {
            if (modoLectura.value === 'MANUAL') {
                modoLectura.value = 'USB';
            }
            window.history.pushState({ kioscoLock: true }, '', '/kiosco');
            window.addEventListener('popstate', mantenerEnKiosco);
        } else {
            window.removeEventListener('popstate', mantenerEnKiosco);
        }
    },
    { immediate: true }
);

watch(usarTerminalExclusiva, () => {
    enfocarLectorUsb();
});

const detenerCamara = async () => {
    if (html5QrCode) {
        try {
            if (html5QrCode.isScanning) {
                await html5QrCode.stop();
            }
            html5QrCode.clear();
        } catch {
            // Limpieza silenciosa si el navegador ya cerró el stream
        }
        html5QrCode = null;
    }
    camaraActiva.value = false;
    iniciandoCamara.value = false;
};

const iniciarCamara = async () => {
    avisoCamara.value = '';
    iniciandoCamara.value = true;

    if (!window.isSecureContext || !navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
        iniciandoCamara.value = false;
        camaraActiva.value = false;
        avisoCamara.value =
            'El acceso a cámara requiere un dispositivo con cámara física y contexto seguro HTTPS (o localhost). Continúa con el modo Lector USB.';
        modoLectura.value = 'USB';
        enfocarLectorUsb();
        return;
    }

    await nextTick();

    try {
        const { Html5Qrcode } = await import('html5-qrcode');
        html5QrCode = new Html5Qrcode('kiosco-lector-camara');

        const config = {
            fps: 12,
            qrbox: { width: 240, height: 240 },
            aspectRatio: 1.5,
        };

        const onDecode = (decodedText) => {
            if (!procesando.value) {
                enviarPayloadQr(decodedText, 'QR');
            }
        };

        try {
            await html5QrCode.start({ facingMode: 'environment' }, config, onDecode, () => {});
            camaraActiva.value = true;
        } catch {
            await html5QrCode.start({ facingMode: 'user' }, config, onDecode, () => {});
            camaraActiva.value = true;
        }
    } catch {
        camaraActiva.value = false;
        avisoCamara.value =
            'No se detectó cámara física disponible o se denegó el permiso del navegador. Usa el modo Lector USB.';
        modoLectura.value = 'USB';
        enfocarLectorUsb();
    } finally {
        iniciandoCamara.value = false;
    }
};

const cambiarModoLectura = async (nuevoModo) => {
    if (nuevoModo === modoLectura.value) return;
    if (nuevoModo === 'MANUAL' && !puedeRegistrarManual.value) return;

    avisoCamara.value = '';

    if (modoLectura.value === 'CAMARA') {
        await detenerCamara();
    }

    modoLectura.value = nuevoModo;

    if (nuevoModo === 'CAMARA') {
        await iniciarCamara();
    } else if (nuevoModo === 'USB') {
        enfocarLectorUsb();
    }
};

const togglePantallaCompleta = () => {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen?.().catch(() => {});
    } else {
        document.exitFullscreen?.().catch(() => {});
    }
};

const modalCerrarSesion = ref(false);
const cerrandoSesionOperador = ref(false);

const solicitarCerrarSesionOperador = () => {
    if (props.kioscoBloqueado) return;
    modalCerrarSesion.value = true;
};

const confirmarCerrarSesionOperador = () => {
    if (props.kioscoBloqueado || cerrandoSesionOperador.value) return;
    cerrandoSesionOperador.value = true;
    detenerCamara();
    router.post('/logout', {}, {
        onFinish: () => {
            cerrandoSesionOperador.value = false;
            modalCerrarSesion.value = false;
        },
    });
};

onMounted(() => {
    try {
        const guardado = localStorage.getItem('familylock_kiosco_audio');
        if (guardado === '0') {
            sonidoActivo.value = false;
        }
    } catch {
        // Ignorar
    }

    actualizarReloj();
    intervaloReloj = setInterval(actualizarReloj, 1000);
    window.addEventListener('keydown', manejarTecladoGlobalUsb);
    enfocarLectorUsb();
});

onUnmounted(() => {
    if (intervaloReloj) {
        clearInterval(intervaloReloj);
        intervaloReloj = null;
    }
    if (timeoutResetVisor) {
        clearTimeout(timeoutResetVisor);
        timeoutResetVisor = null;
    }
    if (intervaloCountdownVisor) {
        clearInterval(intervaloCountdownVisor);
        intervaloCountdownVisor = null;
    }
    if (keydownTimer) {
        clearTimeout(keydownTimer);
        keydownTimer = null;
    }
    window.removeEventListener('keydown', manejarTecladoGlobalUsb);
    window.removeEventListener('popstate', mantenerEnKiosco);
    detenerCamara();
});

const manejarErrorHttp = (status) => {
    if (status === 419) {
        mostrarResultado({
            status: 'error',
            codigo: 'csrf_expirado',
            msg: 'La sesión de seguridad (CSRF) expiró. Recarga la terminal e intenta de nuevo.',
        });
        return true;
    }
    if (status === 403) {
        mostrarResultado({
            status: 'error',
            codigo: 'no_autorizado',
            msg: 'Tu perfil no tiene autorización para esta acción de asistencia.',
        });
        return true;
    }
    if (status === 401) {
        mostrarResultado({
            status: 'error',
            codigo: 'no_autenticado',
            msg: 'Sesión no autenticada. Inicia sesión nuevamente.',
        });
        return true;
    }
    if (status === 429) {
        mostrarResultado({
            status: 'warning',
            codigo: 'limite_tasa',
            msg: 'Demasiadas lecturas seguidas. Espera unos segundos antes de reintentar.',
        });
        return true;
    }
    return false;
};

const enviarPayloadQr = async (valorCrudo, modo = 'USB') => {
    const valor = String(valorCrudo || '').trim();
    if (!valor || procesando.value) return;

    procesando.value = true;
    try {
        const res = await fetch('/kiosco/procesar-qr', {
            method: 'POST',
            credentials: 'same-origin',
            headers: construirHeadersJson(),
            body: JSON.stringify({
                qr_data: valor,
                evento_id: !usarTerminalExclusiva.value && eventoId.value ? Number(eventoId.value) : null,
                modo,
            }),
        });

        if (manejarErrorHttp(res.status)) {
            return;
        }

        const data = await res.json().catch(() => ({}));
        const resultado = {
            status: data.status || (res.ok ? 'success' : 'error'),
            estado: data.estado || 'error',
            codigo: data.codigo || data.estado || 'error',
            msg: data.msg || data.message || 'Respuesta no reconocida del servidor.',
            persona: data.persona || null,
            rol: data.rol || null,
            identificador: data.identificador || null,
            foto_url: data.foto_url || null,
            hora: data.hora || null,
            evento_id: data.evento_id || null,
            evento_nombre: data.evento_nombre || null,
            asignacion_automatica_evento: Boolean(data.asignacion_automatica_evento),
        };

        mostrarResultado(resultado);

        if (resultado.status === 'success') {
            router.reload({
                only: props.esOperador
                    ? ['totalHoy', 'eventosHoy']
                    : ['ultimosRegistros', 'totalHoy', 'sujetosManual', 'resumenHoy', 'eventosHoy'],
            });
        }
    } catch {
        mostrarResultado({
            status: 'error',
            codigo: 'red',
            msg: 'No se pudo comunicar con el servidor de asistencias.',
        });
    } finally {
        procesando.value = false;
        usbBuffer.value = '';
        enfocarLectorUsb();
    }
};

const procesarLecturaUsb = () => {
    const captura = usbBuffer.value.trim();
    usbBuffer.value = '';
    if (!captura) return;
    enviarPayloadQr(captura, 'USB');
};

const claveSujeto = (sujeto) => `${sujeto.tipo_sujeto}-${sujeto.identificador_qr}`;

const registrarManualAdmin = async (sujeto, limpiarBusquedaAlExito = false) => {
    if (!puedeRegistrarManual.value || procesando.value) return;

    procesando.value = true;
    registrandoClave.value = claveSujeto(sujeto);
    try {
        const res = await fetch('/asistencias/manual', {
            method: 'POST',
            credentials: 'same-origin',
            headers: construirHeadersJson(),
            body: JSON.stringify({
                tipo_sujeto: sujeto.tipo_sujeto,
                identificador_qr: sujeto.identificador_qr,
                evento_id: eventoId.value ? Number(eventoId.value) : null,
                notas: notaManual.value.trim() || null,
            }),
        });

        if (manejarErrorHttp(res.status)) {
            return;
        }

        const data = await res.json().catch(() => ({}));
        const resultado = {
            status: data.status || (res.ok ? 'success' : 'error'),
            estado: data.estado || 'error',
            codigo: data.codigo || data.estado || 'error',
            msg: data.msg || data.message || 'No se pudo procesar el registro manual.',
            persona: data.persona || sujeto.nombre,
            rol: data.rol || sujeto.tipo_sujeto,
            identificador: data.identificador || sujeto.identificador_qr,
            foto_url: data.foto_url || sujeto.foto_url || null,
            hora: data.hora || null,
            evento_id: data.evento_id || null,
            evento_nombre: data.evento_nombre || null,
            asignacion_automatica_evento: Boolean(data.asignacion_automatica_evento),
        };

        mostrarResultado(resultado);

        if (resultado.status === 'success') {
            notaManual.value = '';
            if (limpiarBusquedaAlExito) {
                busquedaManual.value = '';
                nextTick(() => {
                    inputBusquedaManual.value?.focus({ preventScroll: true });
                });
            }
            router.reload({
                only: ['ultimosRegistros', 'totalHoy', 'sujetosManual', 'resumenHoy', 'eventosHoy'],
            });
        }
    } catch {
        mostrarResultado({
            status: 'error',
            codigo: 'red',
            msg: 'No se pudo registrar la asistencia manual.',
        });
    } finally {
        procesando.value = false;
        registrandoClave.value = '';
    }
};

const confirmarEnterRapido = () => {
    if (candidatoEnterRapido.value) {
        registrarManualAdmin(candidatoEnterRapido.value, true);
    }
};

const aplicarAtajoResumen = (rol, estado) => {
    if (!puedeRegistrarManual.value) return;
    if (modoLectura.value !== 'MANUAL') {
        cambiarModoLectura('MANUAL');
    }
    filtroRolManual.value = rol;
    filtroEstadoManual.value = estado;
    if (rol !== 'Todos' && rol !== 'Alumno') {
        filtroGrupoManual.value = '';
    }
};

const activarBloqueo = () => {
    detenerCamara();
    router.post('/kiosco/bloquear', {}, { preserveScroll: true });
};

const desbloquear = () => {
    formDesbloqueo.post('/kiosco/desbloquear', {
        preserveScroll: true,
        onSuccess: () => {
            modalDesbloqueo.value = false;
            formDesbloqueo.reset();
        },
        onError: () => {
            formDesbloqueo.reset('password');
        },
    });
};
</script>

<template>
    <div @keydown.escape="modalDesbloqueo = false">
        <Head :title="usarTerminalExclusiva ? 'Terminal de Accesos QR' : 'Pase de Lista'" />

        <!-- ====================================================================== -->
        <!-- VISTA 1: TERMINAL EXCLUSIVA A PANTALLA COMPLETA (OPERADOR / BLOQUEADO) -->
        <!-- Arquitectura 12 columnas estilo Material Dark · Cero captura manual    -->
        <!-- ====================================================================== -->
        <div
            v-if="usarTerminalExclusiva"
            class="min-h-screen bg-[#101418] text-[#DFE3E8] font-sans flex flex-col justify-between relative overflow-x-hidden antialiased selection:bg-[#93CCFF] selection:text-[#003351]"
            data-kiosco-layout="operador-terminal"
        >
            <!-- Resplandor ambiental sutil reactivo al resultado del escaneo -->
            <div class="kiosk-ambient-glow !opacity-30" :style="ambientGlowStyle" aria-hidden="true"></div>

            <!-- Cabecera dedicada de terminal (Superficie Container Low) -->
            <header class="w-full border-b border-[#3F4850] bg-[#181C20]/95 backdrop-blur-md sticky top-0 z-30">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-4">
                    <!-- Identidad institucional y operador -->
                    <div class="flex items-center gap-3.5 min-w-0">
                        <ApplicationLogo
                            variant="isotipo"
                            force-theme="dark"
                            size="w-12 h-12"
                            class="shrink-0 drop-shadow-[0_4px_12px_rgba(0,0,0,0.45)]"
                            alt="Emblema CAM #48 Tonalpouhqui"
                        />
                        <div class="flex flex-col gap-0.5 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-display font-bold text-[15px] sm:text-base text-[#DFE3E8] tracking-tight leading-tight">
                                    CAM #48 Tonalpouhqui
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full bg-[#262A2F] border border-[#3F4850] text-[#93CCFF] text-[11px] font-semibold tracking-wide">
                                    Terminal de Puerta · Solo QR
                                </span>
                            </div>
                            <p class="text-xs sm:text-[13px] text-[#BFC7D2] truncate">
                                Educación Especial<template v-if="usuario"> · {{ usuario.name }} · {{ usuario.role }}</template>
                            </p>
                        </div>
                    </div>

                    <!-- Controles de terminal y seguridad ECC -->
                    <div class="flex flex-wrap items-center gap-2.5">
                        <!-- Selector de modo (solo USB / Cámara) -->
                        <div
                            class="inline-flex items-center p-1 rounded-xl bg-[#1C2024] border border-[#3F4850] gap-1"
                            role="group"
                            aria-label="Modo de lectura"
                        >
                            <button
                                type="button"
                                class="min-h-[40px] px-3.5 py-2 rounded-lg inline-flex items-center justify-center gap-2 text-xs sm:text-[13px] font-semibold transition-[background-color,color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                :class="
                                    modoLectura === 'USB'
                                        ? 'bg-[#93CCFF] text-[#003351] shadow-xs'
                                        : 'bg-transparent text-[#BFC7D2] hover:bg-[#262A2F] hover:text-[#DFE3E8]'
                                "
                                @click="cambiarModoLectura('USB')"
                            >
                                <AppIcon name="barcode" size="w-4 h-4" />
                                <span>Lector USB</span>
                            </button>
                            <button
                                type="button"
                                class="min-h-[40px] px-3.5 py-2 rounded-lg inline-flex items-center justify-center gap-2 text-xs sm:text-[13px] font-semibold transition-[background-color,color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                :class="
                                    modoLectura === 'CAMARA'
                                        ? 'bg-[#93CCFF] text-[#003351] shadow-xs'
                                        : 'bg-transparent text-[#BFC7D2] hover:bg-[#262A2F] hover:text-[#DFE3E8]'
                                "
                                @click="cambiarModoLectura('CAMARA')"
                            >
                                <AppIcon name="camera" size="w-4 h-4" />
                                <span>Cámara Web</span>
                            </button>
                        </div>

                        <!-- Botones utilitarios (>=40px hit area) -->
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                class="w-10 h-10 rounded-lg bg-[#1C2024] text-[#BFC7D2] border border-[#3F4850] hover:bg-[#262A2F] hover:text-[#DFE3E8] flex items-center justify-center transition-[background-color,color,transform] duration-150 active:scale-[0.96] cursor-pointer"
                                :title="sonidoActivo ? 'Silenciar tonos' : 'Activar tonos'"
                                :aria-label="sonidoActivo ? 'Silenciar tonos' : 'Activar tonos'"
                                @click="toggleSonido"
                            >
                                <AppIcon :name="sonidoActivo ? 'volume-2' : 'volume-x'" size="w-4 h-4" />
                            </button>

                            <button
                                type="button"
                                class="w-10 h-10 rounded-lg bg-[#1C2024] text-[#BFC7D2] border border-[#3F4850] hover:bg-[#262A2F] hover:text-[#DFE3E8] flex items-center justify-center transition-[background-color,color,transform] duration-150 active:scale-[0.96] cursor-pointer"
                                title="Pantalla completa"
                                aria-label="Pantalla completa"
                                @click="togglePantallaCompleta"
                            >
                                <AppIcon name="expand" size="w-4 h-4" />
                            </button>
                        </div>

                        <!-- Bloqueo ECC / Sesión Operador -->
                        <div class="flex flex-wrap items-center gap-2 sm:pl-2.5 sm:border-l sm:border-[#3F4850]">
                            <template v-if="!kioscoBloqueado">
                                <button
                                    type="button"
                                    class="min-h-[40px] px-3.5 py-2 rounded-lg bg-[#3D2606] hover:bg-[#4d3008] border border-[#FBBF24]/30 text-[#FDE68A] text-xs font-semibold inline-flex items-center gap-1.5 transition-[background-color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                    @click="activarBloqueo"
                                >
                                    <AppIcon name="lock" size="w-4 h-4 text-[#FBBF24]" />
                                    <span class="hidden sm:inline">Bloquear</span>
                                </button>

                                <button
                                    type="button"
                                    class="min-h-[40px] px-3.5 py-2 rounded-lg bg-[#262A2F] hover:bg-[#31353A] border border-[#3F4850] text-[#FFB4AB] text-xs font-semibold inline-flex items-center gap-1.5 transition-[background-color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                    @click="solicitarCerrarSesionOperador"
                                >
                                    <AppIcon name="power" size="w-4 h-4" />
                                    <span class="hidden sm:inline">Cerrar Sesión</span>
                                </button>
                            </template>

                            <template v-else>
                                <span
                                    role="status"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-[#3D2606] text-[#FDE68A] border border-[#FBBF24]/30 text-xs font-semibold"
                                >
                                    <AppIcon name="lock" size="w-3.5 h-3.5 text-[#FBBF24]" />
                                    <span>Bloqueo ECC activo</span>
                                </span>
                                <button
                                    type="button"
                                    class="min-h-[40px] px-4 py-2 rounded-lg bg-[#262A2F] hover:bg-[#31353A] border border-[#3F4850] text-[#DFE3E8] text-xs sm:text-[13px] font-semibold inline-flex items-center gap-2 transition-[background-color,transform] duration-150 active:scale-[0.97] cursor-pointer"
                                    @click="modalDesbloqueo = true"
                                >
                                    <AppIcon name="shield" size="w-4 h-4 text-[#93CCFF]" />
                                    <span>Desbloquear con contraseña</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Espacio operativo 12 columnas (5 contexto + 7 visor óptico protagonista) -->
            <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 lg:py-8 flex flex-col justify-center gap-5 relative z-10">
                <!-- Aviso de respaldo si no hay cámara física -->
                <Transition name="toast-slide">
                    <div
                        v-if="avisoCamara"
                        role="alert"
                        class="w-full p-3.5 rounded-2xl bg-[#3D2606] border border-[#FBBF24]/35 text-[#FDE68A] text-xs sm:text-sm font-medium flex items-center justify-between gap-3"
                    >
                        <span>{{ avisoCamara }}</span>
                        <button
                            type="button"
                            class="w-8 h-8 rounded-lg hover:bg-white/10 text-[#FDE68A] flex items-center justify-center shrink-0 cursor-pointer"
                            aria-label="Ocultar aviso"
                            @click="avisoCamara = ''"
                        >
                            <AppIcon name="x" size="w-4 h-4" />
                        </button>
                    </div>
                </Transition>

                <div class="w-full grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-stretch">
                    <!-- Columna izquierda (5 cols): Reloj oficial + Métrica diaria + Junta automática -->
                    <section class="lg:col-span-5 flex flex-col justify-between gap-5 lg:gap-6">
                        <!-- Tarjeta 1: Reloj oficial y fecha -->
                        <div class="bg-[#181C20] border border-[#3F4850] rounded-3xl p-6 sm:p-8 flex flex-col gap-2">
                            <span class="text-xs font-semibold text-[#BFC7D2] uppercase tracking-[0.12em]">
                                Hora oficial de registro
                            </span>
                            <div class="flex items-baseline gap-2.5 flex-wrap">
                                <h1 class="font-mono font-semibold text-4xl sm:text-5xl xl:text-[58px] text-[#DFE3E8] tracking-[-0.04em] tabular-nums leading-[1.1]">
                                    {{ horaDigitos || horaActual }}
                                </h1>
                                <span v-if="horaMeridiano" class="font-mono font-semibold text-xl sm:text-2xl text-[#93CCFF] tracking-wide uppercase">
                                    {{ horaMeridiano }}
                                </span>
                            </div>
                            <p class="text-sm sm:text-base text-[#BFC7D2] mt-0.5 text-pretty">
                                {{ fechaLegible || fechaEscolar }}
                            </p>
                        </div>

                        <!-- Tarjeta 2: Métrica de accesos registrados hoy -->
                        <article class="bg-[#181C20] border border-[#3F4850] rounded-3xl p-6 flex items-center justify-between gap-4">
                            <div class="flex items-center gap-4 min-w-0">
                                <div class="w-12 h-12 rounded-2xl bg-[#0B3B2B] text-[#34D399] border border-[#34D399]/20 flex items-center justify-center shrink-0">
                                    <AppIcon name="check-circle" size="w-6 h-6" />
                                </div>
                                <div class="flex flex-col gap-0.5 min-w-0">
                                    <h2 class="text-xs font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                        Accesos registrados hoy
                                    </h2>
                                    <p class="text-xs sm:text-sm text-[#BFC7D2]/85">
                                        Entradas validadas en puerta
                                    </p>
                                </div>
                            </div>
                            <span
                                role="status"
                                class="inline-flex items-center justify-center min-w-[3.5rem] px-4 py-2 rounded-2xl font-mono font-semibold text-2xl sm:text-[30px] leading-none tabular-nums border shrink-0 transition-[background-color,color,border-color] duration-300"
                                :class="
                                    ultimoResultado?.status === 'success'
                                        ? 'bg-[#0B3B2B] text-[#A7F3D0] border-[#34D399]/35'
                                        : 'bg-[#262A2F] text-[#93CCFF] border-[#3F4850]'
                                "
                            >
                                {{ totalHoyAnimado }}
                            </span>
                        </article>

                        <!-- Tarjeta 3: Junta automática programada hoy -->
                        <article class="bg-[#181C20] border border-[#3F4850] rounded-3xl p-6 flex flex-col gap-3 flex-1 justify-center">
                            <header class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2 min-w-0">
                                    <AppIcon name="calendar" size="w-4 h-4 text-[#93CCFF] shrink-0" />
                                    <h2 class="text-xs font-semibold text-[#BFC7D2] uppercase tracking-[0.1em] truncate">
                                        Junta automática hoy
                                    </h2>
                                </div>
                                <span
                                    v-if="eventosHoy.length === 1 && eventosHoy[0].fecha_legible"
                                    class="px-2.5 py-1 rounded-full bg-[#2D4C66] text-[#9DBCDA] font-mono text-xs font-medium tabular-nums shrink-0"
                                >
                                    {{ eventosHoy[0].fecha_legible }}
                                </span>
                                <span
                                    v-else-if="eventosHoy.length > 1"
                                    class="px-2.5 py-1 rounded-full bg-[#2D4C66] text-[#9DBCDA] font-mono text-xs font-medium tabular-nums shrink-0"
                                >
                                    {{ eventosHoy.length }} activas
                                </span>
                                <span
                                    v-else
                                    class="px-2.5 py-1 rounded-full bg-[#262A2F] text-[#BFC7D2] font-mono text-[11px] font-medium shrink-0"
                                >
                                    Automático
                                </span>
                            </header>
                            <div class="flex flex-col gap-1">
                                <p class="font-display font-bold text-base text-[#DFE3E8] leading-snug text-balance">
                                    <template v-if="eventosHoy.length === 1">
                                        {{ eventosHoy[0].nombre_evento }}
                                    </template>
                                    <template v-else-if="eventosHoy.length > 1">
                                        {{ eventosHoy.length }} juntas activas en la jornada escolar
                                    </template>
                                    <template v-else>
                                        Sin juntas convocadas para hoy
                                    </template>
                                </p>
                                <p class="text-xs sm:text-sm text-[#BFC7D2] leading-relaxed text-pretty">
                                    La asistencia de padres convocados se registra automáticamente al escanear su credencial.
                                </p>
                            </div>
                        </article>
                    </section>

                    <!-- Columna derecha (7 cols): Zona focal principal de escaneo QR -->
                    <section class="lg:col-span-7 flex">
                        <!-- Visor USB HID -->
                        <article
                            v-show="modoLectura === 'USB'"
                            class="kiosk-terminal-card w-full rounded-3xl p-6 sm:p-8 flex flex-col justify-between gap-6 cursor-pointer min-h-[460px]"
                            :class="claseEstadoVisor"
                            @click="enfocarLectorUsb"
                        >
                            <!-- Onda radial cinematográfica al recibir un escaneo -->
                            <div
                                v-if="ultimoResultado"
                                :key="`op-flash-${resultadoKey}`"
                                class="kiosk-flash-wave"
                                :style="flashWaveStyle"
                                aria-hidden="true"
                            ></div>

                            <!-- Captura USB HID automática (única instancia activa en DOM) -->
                            <input
                                id="kiosco-usb-hid"
                                ref="inputUsbHid"
                                v-model="usbBuffer"
                                type="text"
                                autocomplete="off"
                                aria-label="Captura automática de lector USB QR"
                                class="sr-only"
                                :disabled="procesando"
                                @focus="usbEnfocado = true"
                                @blur="usbEnfocado = false"
                                @keydown.enter.prevent="procesarLecturaUsb"
                            />

                            <!-- Cabecera de tarjeta del escáner -->
                            <header class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-[#3F4850] relative z-10">
                                <div class="flex items-center gap-2.5">
                                    <AppIcon
                                        name="qr"
                                        size="w-5 h-5"
                                        :class="
                                            ultimoResultado?.status === 'success'
                                                ? 'text-[#34D399]'
                                                : ultimoResultado?.status === 'warning'
                                                  ? 'text-[#FBBF24]'
                                                  : ultimoResultado?.status === 'error'
                                                    ? 'text-[#FFB4AB]'
                                                    : 'text-[#93CCFF]'
                                        "
                                    />
                                    <h2 class="font-display font-bold text-base text-[#DFE3E8]">
                                        Lector USB automático
                                    </h2>
                                </div>

                                <span
                                    role="status"
                                    class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold border transition-[background-color,color,border-color] duration-200"
                                    :class="
                                        ultimoResultado?.status === 'success'
                                            ? 'bg-[#0B3B2B] text-[#A7F3D0] border-[#34D399]/30'
                                            : ultimoResultado?.status === 'warning'
                                              ? 'bg-[#3D2606] text-[#FDE68A] border-[#FBBF24]/30'
                                              : ultimoResultado?.status === 'error'
                                                ? 'bg-[#93000A] text-[#FFDAD6] border-[#FFB4AB]/35'
                                                : procesando
                                                  ? 'bg-[#2D4C66] text-[#93CCFF] border-[#93CCFF]/30'
                                                  : usbEnfocado
                                                    ? 'bg-[#0B3B2B] text-[#A7F3D0] border-[#34D399]/30'
                                                    : 'bg-[#262A2F] text-[#BFC7D2] border-[#3F4850]'
                                    "
                                >
                                    <span
                                        class="w-2 h-2 rounded-full"
                                        :class="
                                            ultimoResultado?.status === 'success'
                                                ? 'bg-[#34D399]'
                                                : ultimoResultado?.status === 'warning'
                                                  ? 'bg-[#FBBF24]'
                                                  : ultimoResultado?.status === 'error'
                                                    ? 'bg-[#FFB4AB]'
                                                    : procesando
                                                      ? 'bg-[#93CCFF] animate-pulse'
                                                      : usbEnfocado
                                                        ? 'bg-[#34D399]'
                                                        : 'bg-[#89929B]'
                                        "
                                        aria-hidden="true"
                                    ></span>
                                    <span>{{ etiquetaEstadoLector }}</span>
                                </span>
                            </header>

                            <!-- Escenario central: Retícula arquitectónica QR o Ficha de resultado -->
                            <div class="flex-1 flex flex-col items-center justify-center py-4 relative z-10">
                                <Transition name="kiosk-state" mode="out-in">
                                    <div v-if="!ultimoResultado" key="op-idle" class="flex flex-col items-center text-center gap-6">
                                        <!-- Retícula arquitectónica QR -->
                                        <div class="relative w-44 h-44 rounded-3xl bg-[#181C20] border border-[#3F4850] flex items-center justify-center">
                                            <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring !rounded-[28px]" aria-hidden="true"></span>
                                            <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring kiosk-sonar-ring-delayed !rounded-[28px]" aria-hidden="true"></span>

                                            <span class="kiosk-reticle-corner top-3 left-3 border-t-2 border-l-2 border-[#93CCFF]"></span>
                                            <span class="kiosk-reticle-corner top-3 right-3 border-t-2 border-r-2 border-[#93CCFF]"></span>
                                            <span class="kiosk-reticle-corner bottom-3 left-3 border-b-2 border-l-2 border-[#93CCFF]"></span>
                                            <span class="kiosk-reticle-corner bottom-3 right-3 border-b-2 border-r-2 border-[#93CCFF]"></span>

                                            <div class="kiosk-qr-orb w-24 h-24 rounded-2xl bg-[#262A2F] border border-[#3F4850]/80 text-[#93CCFF] flex items-center justify-center">
                                                <svg
                                                    v-if="procesando"
                                                    class="w-11 h-11 animate-spin text-[#93CCFF]"
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    aria-hidden="true"
                                                >
                                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="2.5" />
                                                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                                                </svg>
                                                <AppIcon v-else name="qr" size="w-12 h-12" />
                                                <div v-if="usbEnfocado && !procesando" class="kiosk-qr-laser" aria-hidden="true"></div>
                                            </div>
                                        </div>

                                        <div class="flex flex-col items-center gap-2 max-w-md">
                                            <h2 class="font-display font-bold text-2xl sm:text-[30px] text-[#DFE3E8] tracking-[-0.02em] leading-tight text-balance">
                                                {{ procesando ? 'Validando credencial...' : 'Pase su credencial QR' }}
                                            </h2>
                                            <p class="text-sm sm:text-base text-[#BFC7D2] leading-relaxed text-pretty">
                                                Acerque el código QR al lector óptico. Las juntas convocadas a padres se detectan automáticamente al escanear.
                                            </p>
                                        </div>
                                    </div>

                                    <div
                                        v-else
                                        :key="`op-res-${resultadoKey}`"
                                        role="status"
                                        class="w-full kiosk-pop-in flex flex-col items-center gap-5"
                                    >
                                        <!-- Encabezado de confirmación centrado -->
                                        <div class="flex flex-col items-center text-center gap-3">
                                            <div class="relative">
                                                <div
                                                    class="kiosk-badge-pop w-20 h-20 rounded-2xl border flex items-center justify-center overflow-hidden"
                                                    :class="
                                                        ultimoResultado.status === 'success'
                                                            ? 'bg-[#0B3B2B] border-[#34D399]/40 text-[#34D399]'
                                                            : ultimoResultado.status === 'warning'
                                                              ? 'bg-[#3D2606] border-[#FBBF24]/40 text-[#FBBF24]'
                                                              : 'bg-[#93000A]/80 border-[#FFB4AB]/45 text-[#FFB4AB]'
                                                    "
                                                >
                                                    <svg
                                                        v-if="ultimoResultado.status === 'success'"
                                                        class="w-11 h-11"
                                                        viewBox="0 0 24 24"
                                                        fill="none"
                                                        stroke="currentColor"
                                                        stroke-width="2.4"
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        aria-hidden="true"
                                                    >
                                                        <circle cx="12" cy="12" r="9.5" stroke-opacity="0.28" />
                                                        <path class="kiosk-check-path" d="M8 12.5l2.8 2.8L16.5 9.5" />
                                                    </svg>
                                                    <AppIcon v-else-if="ultimoResultado.status === 'warning'" name="alert-triangle" size="w-10 h-10" />
                                                    <AppIcon v-else name="x-circle" size="w-10 h-10" />
                                                </div>

                                                <img
                                                    v-if="ultimoResultado.foto_url"
                                                    :src="ultimoResultado.foto_url"
                                                    :alt="ultimoResultado.persona || 'Titular'"
                                                    class="absolute -bottom-2 -right-3 w-10 h-10 rounded-xl object-cover border-2 border-[#1C2024] outline outline-1 -outline-offset-1 outline-white/15 shadow-md"
                                                />
                                            </div>

                                            <div class="flex flex-col items-center gap-1">
                                                <h2 class="kiosk-stagger-1 font-display font-bold text-2xl sm:text-[30px] text-[#DFE3E8] tracking-[-0.02em] leading-tight text-balance">
                                                    {{ tituloResultadoVisor }}
                                                </h2>
                                                <p class="kiosk-stagger-2 text-sm sm:text-base text-[#BFC7D2] text-pretty max-w-md">
                                                    {{
                                                        ultimoResultado.status === 'error'
                                                            ? 'No fue posible validar la credencial QR presentada.'
                                                            : ultimoResultado.msg || 'Credencial verificada correctamente en puerta.'
                                                    }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Cuadrícula diagnóstica específica para Error / Acceso denegado -->
                                        <template v-if="ultimoResultado.status === 'error'">
                                            <div class="kiosk-stagger-3 w-full bg-[#181C20] border border-[#3F4850] rounded-2xl p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-left">
                                                <div class="sm:col-span-2 flex flex-col gap-1 min-w-0">
                                                    <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                        Motivo del rechazo
                                                    </span>
                                                    <span class="font-display font-bold text-base text-[#FFB4AB] leading-snug break-words">
                                                        {{ ultimoResultado.msg || 'Firma digital inválida o credencial fuera de vigencia' }}
                                                    </span>
                                                    <span class="text-xs sm:text-[13px] text-[#BFC7D2] text-pretty">
                                                        <template v-if="ultimoResultado.persona">
                                                            Titular detectado: {{ ultimoResultado.persona }}<template v-if="ultimoResultado.identificador"> (Folio {{ ultimoResultado.identificador }})</template>.
                                                        </template>
                                                        <template v-else>
                                                            El código leído no coincide con una credencial activa del padrón escolar.
                                                        </template>
                                                    </span>
                                                </div>

                                                <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                    <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                        Hora del intento
                                                    </span>
                                                    <span class="font-mono font-medium text-base text-[#DFE3E8] tabular-nums">
                                                        {{ ultimoResultado.hora || horaActual }}
                                                    </span>
                                                </div>

                                                <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                    <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                        Código de error
                                                    </span>
                                                    <span class="font-mono font-medium text-base text-[#DFE3E8] tabular-nums">
                                                        {{ codigoErrorFormateado }}
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Guía operativa para el visitante -->
                                            <div class="kiosk-stagger-4 w-full bg-[#3D2606] border border-[#FBBF24]/30 rounded-2xl p-4 flex items-start gap-3 text-left">
                                                <AppIcon name="alert-triangle" size="w-5 h-5 text-[#FBBF24] shrink-0 mt-0.5" />
                                                <div class="flex flex-col gap-0.5 min-w-0">
                                                    <span class="font-display font-bold text-sm sm:text-[15px] text-[#FDE68A]">
                                                        Acción recomendada para el visitante
                                                    </span>
                                                    <p class="text-xs sm:text-[13px] text-[#FDE68A]/90 text-pretty">
                                                        Acuda con el personal de Dirección en puerta para verificar su credencial o autorizar el acceso con contraseña.
                                                    </p>
                                                </div>
                                            </div>
                                        </template>

                                        <!-- Cuadrícula 2x2 de datos de la credencial (Éxito / Enfriamiento) -->
                                        <template v-else>
                                            <div
                                                v-if="ultimoResultado.persona || ultimoResultado.identificador || ultimoResultado.hora"
                                                class="kiosk-stagger-3 w-full bg-[#181C20] border border-[#3F4850] rounded-2xl p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-left"
                                            >
                                                <div class="flex flex-col gap-0.5 min-w-0">
                                                    <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                        {{ ultimoResultado.rol || 'Titular verificado' }}
                                                    </span>
                                                    <span class="font-display font-bold text-base text-[#DFE3E8] leading-snug break-words">
                                                        {{ ultimoResultado.persona || 'Sin titular asociado' }}
                                                    </span>
                                                    <span class="text-xs sm:text-[13px] text-[#BFC7D2]">
                                                        Padrón institucional CAM #48
                                                    </span>
                                                </div>

                                                <div class="flex flex-col gap-0.5 min-w-0">
                                                    <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                        Credencial verificada
                                                    </span>
                                                    <span class="font-mono font-semibold text-base text-[#DFE3E8] tabular-nums">
                                                        {{ ultimoResultado.identificador ? `Folio ${ultimoResultado.identificador}` : 'Validación óptica' }}
                                                    </span>
                                                    <span class="text-xs sm:text-[13px] text-[#BFC7D2]">
                                                        Firma digital HMAC · {{ ultimoResultado.rol || 'Acceso escolar' }}
                                                    </span>
                                                </div>

                                                <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                    <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                        Hora de entrada
                                                    </span>
                                                    <span class="font-mono font-medium text-base text-[#DFE3E8] tabular-nums">
                                                        {{ ultimoResultado.hora || horaActual }}
                                                    </span>
                                                </div>

                                                <div class="flex flex-col gap-0.5 pt-3 border-t border-[#3F4850]">
                                                    <span class="text-[11px] font-semibold text-[#BFC7D2] uppercase tracking-[0.1em]">
                                                        Estado de enfriamiento
                                                    </span>
                                                    <span
                                                        class="text-sm sm:text-base font-semibold"
                                                        :class="
                                                            ultimoResultado.status === 'success'
                                                                ? 'text-[#34D399]'
                                                                : 'text-[#FBBF24]'
                                                        "
                                                    >
                                                        {{
                                                            ultimoResultado.status === 'success'
                                                                ? 'Activo por 5 min'
                                                                : 'Lectura reciente (espera 5 min)'
                                                        }}
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Aviso de junta convocada detectada automáticamente -->
                                            <div
                                                v-if="ultimoResultado.evento_nombre"
                                                class="kiosk-stagger-4 w-full bg-[#2D4C66] border border-[#93CCFF]/30 rounded-2xl p-4 flex items-start gap-3 text-left"
                                            >
                                                <AppIcon name="calendar" size="w-5 h-5 text-[#93CCFF] shrink-0 mt-0.5" />
                                                <div class="flex flex-col gap-0.5 min-w-0">
                                                    <span class="font-display font-bold text-sm sm:text-[15px] text-[#DFE3E8]">
                                                        Junta convocada detectada automáticamente
                                                    </span>
                                                    <p class="text-xs sm:text-[13px] text-[#BFC7D2] text-pretty">
                                                        Asistencia confirmada para {{ ultimoResultado.evento_nombre }}.
                                                    </p>
                                                </div>
                                            </div>
                                        </template>

                                        <!-- Barra sutil de cuenta regresiva -->
                                        <div class="w-full h-1 rounded-full bg-[#262A2F] overflow-hidden">
                                            <div
                                                class="h-full kiosk-progress-bar rounded-full"
                                                :style="{ animationDuration: '3850ms' }"
                                                :class="
                                                    ultimoResultado.status === 'success'
                                                        ? 'bg-[#34D399]'
                                                        : ultimoResultado.status === 'warning'
                                                          ? 'bg-[#FBBF24]'
                                                          : 'bg-[#FFB4AB]'
                                                "
                                            ></div>
                                        </div>
                                    </div>
                                </Transition>
                            </div>

                            <!-- Pie de tarjeta del escáner -->
                            <footer class="pt-4 border-t border-[#3F4850] flex flex-wrap items-center justify-between gap-3 relative z-10">
                                <div class="flex items-center gap-2 text-xs font-medium text-[#BFC7D2]">
                                    <AppIcon
                                        name="shield"
                                        size="w-4 h-4 shrink-0"
                                        :class="
                                            ultimoResultado?.status === 'success'
                                                ? 'text-[#34D399]'
                                                : ultimoResultado?.status === 'warning'
                                                  ? 'text-[#FBBF24]'
                                                  : ultimoResultado?.status === 'error'
                                                    ? 'text-[#FFB4AB]'
                                                    : 'text-[#93CCFF]'
                                        "
                                    />
                                    <span>
                                        {{
                                            ultimoResultado?.status === 'error'
                                                ? 'Verificación digital CAM #48 · Registro bloqueado'
                                                : 'Verificación digital CAM #48 · Enfriamiento 5 min'
                                        }}
                                    </span>
                                </div>
                                <button
                                    v-if="ultimoResultado"
                                    type="button"
                                    class="font-mono text-xs font-medium text-[#93CCFF] hover:text-white tabular-nums cursor-pointer transition-colors"
                                    @click.stop="limpiarResultadoVisor"
                                >
                                    {{
                                        ultimoResultado.status === 'error'
                                            ? `Listo para reintentar en ${segundosResetVisor || 1} s`
                                            : `Listo para siguiente lectura en ${segundosResetVisor || 1} s`
                                    }}
                                </button>
                                <span v-else class="font-mono text-xs text-[#BFC7D2]">
                                    Puerto óptico activo
                                </span>
                            </footer>
                        </article>

                        <!-- Visor Cámara Web (misma tarjeta elevada de 7 columnas) -->
                        <article
                            v-if="modoLectura === 'CAMARA'"
                            class="kiosk-terminal-card w-full rounded-3xl p-6 sm:p-8 flex flex-col justify-between gap-5 min-h-[460px]"
                            :class="claseEstadoVisor"
                        >
                            <header class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-[#3F4850]">
                                <div class="flex items-center gap-2.5">
                                    <AppIcon name="camera" size="w-5 h-5 text-[#93CCFF]" />
                                    <h2 class="font-display font-bold text-base text-[#DFE3E8]">
                                        Cámara Web integrada
                                    </h2>
                                </div>
                                <span
                                    v-if="iniciandoCamara"
                                    class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#2D4C66] text-[#93CCFF] text-xs font-semibold"
                                >
                                    Iniciando cámara...
                                </span>
                                <span
                                    v-else-if="camaraActiva"
                                    class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#0B3B2B] text-[#A7F3D0] border border-[#34D399]/30 text-xs font-semibold"
                                >
                                    <span class="w-2 h-2 rounded-full bg-[#34D399]"></span>
                                    Cámara activa
                                </span>
                            </header>

                            <div class="rounded-2xl overflow-hidden bg-[#101418] border border-[#3F4850] flex-1 min-h-[300px] relative flex items-center justify-center">
                                <div id="kiosco-lector-camara" class="w-full"></div>
                                <div v-if="camaraActiva" class="kiosk-scan-beam"></div>

                                <Transition name="kiosk-state">
                                    <div
                                        v-if="ultimoResultado"
                                        :key="`op-cam-${resultadoKey}`"
                                        role="status"
                                        class="absolute inset-x-3 bottom-3 p-4 rounded-2xl bg-[#181C20]/95 backdrop-blur-md border text-xs sm:text-sm font-semibold"
                                        :class="
                                            ultimoResultado.status === 'success'
                                                ? 'border-[#34D399] text-[#A7F3D0]'
                                                : ultimoResultado.status === 'warning'
                                                  ? 'border-[#FBBF24] text-[#FDE68A]'
                                                  : 'border-[#FFB4AB] text-[#FFDAD6]'
                                        "
                                    >
                                        <p class="font-display font-bold uppercase">{{ ultimoResultado.persona || tituloResultadoVisor }}</p>
                                        <p class="mt-0.5 font-normal opacity-95">{{ ultimoResultado.msg }}</p>
                                    </div>
                                </Transition>
                            </div>

                            <footer class="pt-4 border-t border-[#3F4850] flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-2 text-xs font-medium text-[#BFC7D2]">
                                    <AppIcon name="shield" size="w-4 h-4 text-[#93CCFF] shrink-0" />
                                    <span>Enfoque el código QR al centro del encuadre</span>
                                </div>
                                <span class="font-mono text-xs text-[#BFC7D2]">Lectura óptica en vivo</span>
                            </footer>
                        </article>
                    </section>
                </div>
            </main>

            <!-- Pie inferior institucional -->
            <footer class="w-full border-t border-[#3F4850] bg-[#181C20] relative z-10">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs sm:text-[13px] text-[#BFC7D2]">
                        CAM #48 Tonalpouhqui · Terminal Exclusiva de Operador (Sin registro manual)
                    </p>
                    <span class="font-mono text-xs text-[#BFC7D2] tabular-nums">
                        Día escolar {{ fechaEscolar }}
                    </span>
                </div>
            </footer>
        </div>

        <!-- ====================================================================== -->
        <!-- VISTA 2: PANEL DE PASE DE LISTA PARA DIRECCIÓN (ADMIN CON APPSHELL)    -->
        <!-- ====================================================================== -->
        <AppShell v-else>
            <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto space-y-6" data-kiosco-layout="admin-panel">
                <!-- Cabecera operativa con selector claro de modo -->
                <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-semibold text-xl sm:text-2xl text-slate-900 dark:text-white tracking-tight text-balance">
                            Pase de Lista
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span>Dirección · {{ fechaLegible || fechaEscolar }}</span>
                            <span v-if="horaActual" class="font-mono font-bold text-sky-700 dark:text-sky-400 tabular-nums">
                                {{ horaActual }}
                            </span>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <div
                            class="inline-flex flex-wrap p-1 rounded-2xl bg-slate-200/80 dark:bg-slate-800/90 border border-slate-300/60 dark:border-white/10 text-xs font-bold"
                            role="tablist"
                            aria-label="Modo de pase de lista"
                        >
                            <button
                                v-if="puedeRegistrarManual"
                                type="button"
                                role="tab"
                                :aria-selected="modoLectura === 'MANUAL'"
                                class="min-h-[40px] px-3.5 py-2 rounded-xl inline-flex items-center gap-1.5 transition-[background-color,color,transform] active:scale-[0.98] cursor-pointer"
                                :class="
                                    modoLectura === 'MANUAL'
                                        ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                        : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                "
                                @click="cambiarModoLectura('MANUAL')"
                            >
                                <AppIcon name="list-checks" size="w-4 h-4" />
                                <span>Lista rápida</span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="modoLectura === 'USB'"
                                class="min-h-[40px] px-3.5 py-2 rounded-xl inline-flex items-center gap-1.5 transition-[background-color,color,transform] active:scale-[0.98] cursor-pointer"
                                :class="
                                    modoLectura === 'USB'
                                        ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                        : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                "
                                @click="cambiarModoLectura('USB')"
                            >
                                <AppIcon name="barcode" size="w-4 h-4" />
                                <span>Visor QR (USB)</span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="modoLectura === 'CAMARA'"
                                class="min-h-[40px] px-3.5 py-2 rounded-xl inline-flex items-center gap-1.5 transition-[background-color,color,transform] active:scale-[0.98] cursor-pointer"
                                :class="
                                    modoLectura === 'CAMARA'
                                        ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                        : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                "
                                @click="cambiarModoLectura('CAMARA')"
                            >
                                <AppIcon name="camera" size="w-4 h-4" />
                                <span>Cámara Web</span>
                            </button>
                        </div>

                        <button
                            type="button"
                            class="btn-icon"
                            :title="sonidoActivo ? 'Silenciar tonos de confirmación' : 'Activar tonos de confirmación'"
                            :aria-label="sonidoActivo ? 'Silenciar tonos de confirmación' : 'Activar tonos de confirmación'"
                            @click="toggleSonido"
                        >
                            <AppIcon :name="sonidoActivo ? 'volume-2' : 'volume-x'" size="w-4 h-4" />
                        </button>

                        <button
                            type="button"
                            class="btn-icon"
                            title="Alternar pantalla completa"
                            aria-label="Alternar pantalla completa"
                            @click="togglePantallaCompleta"
                        >
                            <AppIcon name="expand" size="w-4 h-4" />
                        </button>

                        <button
                            type="button"
                            class="btn-secondary text-xs"
                            @click="activarBloqueo"
                        >
                            <AppIcon name="lock" size="w-4 h-4" />
                            <span>Modo kiosco</span>
                        </button>
                    </div>
                </div>

                <!-- Franja de resumen interactiva del día escolar -->
                <div v-if="resumenHoy" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <button
                        type="button"
                        class="premium-card-static p-4 sm:p-5 text-left transition-[border-color,transform] hover:border-sky-300 dark:hover:border-sky-500/40 active:scale-[0.99] cursor-pointer group"
                        @click="aplicarAtajoResumen('Alumno', 'pendientes')"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    Alumnos hoy
                                </p>
                                <div class="mt-1 flex items-baseline gap-2">
                                    <span class="font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tabular-nums">
                                        {{ alumnosPresentesAnimado }}
                                        <span class="text-base font-bold text-slate-400 dark:text-slate-500">/ {{ resumenHoy.alumnos_total }}</span>
                                    </span>
                                    <span class="text-xs font-extrabold text-emerald-600 dark:text-emerald-400 tabular-nums">
                                        {{ porcentajeAlumnosHoy }}%
                                    </span>
                                </div>
                            </div>
                            <div class="w-10 h-10 rounded-xl bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                                <AppIcon name="graduation" size="w-5 h-5" />
                            </div>
                        </div>
                        <div class="mt-3 h-1.5 w-full rounded-full bg-slate-200/80 dark:bg-slate-800 overflow-hidden">
                            <div
                                class="h-full rounded-full bg-emerald-500 transition-[width] duration-300"
                                :style="{ width: `${porcentajeAlumnosHoy}%` }"
                            ></div>
                        </div>
                        <p class="mt-2 text-xs font-semibold text-slate-500 dark:text-slate-400 group-hover:text-sky-700 dark:group-hover:text-sky-300 transition-colors">
                            <template v-if="resumenHoy.alumnos_pendientes > 0">
                                {{ alumnosPendientesAnimado }} pendientes por pasar lista
                            </template>
                            <template v-else>
                                Todos los alumnos activos ya pasaron lista
                            </template>
                        </p>
                    </button>

                    <button
                        type="button"
                        class="premium-card-static p-4 sm:p-5 text-left transition-[border-color,transform] hover:border-emerald-300 dark:hover:border-emerald-500/40 active:scale-[0.99] cursor-pointer group"
                        @click="aplicarAtajoResumen('Todos', 'presentes')"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    Registros del día
                                </p>
                                <p class="mt-1 font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tabular-nums">
                                    {{ totalHoyAnimado }}
                                </p>
                            </div>
                            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                <AppIcon name="check-circle" size="w-5 h-5" />
                            </div>
                        </div>
                        <p class="mt-4 text-xs font-medium text-slate-500 dark:text-slate-400 tabular-nums">
                            {{ resumenHoy.alumnos_presentes }} alumnos · {{ resumenHoy.tutores_presentes }} tutores · {{ resumenHoy.personal_presente }} personal
                        </p>
                    </button>

                    <button
                        type="button"
                        class="premium-card-static p-4 sm:p-5 text-left transition-[border-color,transform] active:scale-[0.99]"
                        :class="
                            eventosHoy.length > 0
                                ? 'hover:border-sky-300 dark:hover:border-sky-500/40 cursor-pointer group'
                                : 'cursor-default'
                        "
                        :disabled="eventosHoy.length === 0"
                        @click="eventosHoy.length > 0 && aplicarAtajoResumen('Tutor', 'pendientes')"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    {{ eventosHoy.length > 0 ? 'Junta activa hoy (QR automático)' : 'Agenda escolar hoy' }}
                                </p>
                                <p
                                    v-if="eventosHoy.length > 0"
                                    class="mt-1 font-display font-black text-base sm:text-lg text-slate-900 dark:text-white leading-snug truncate"
                                >
                                    {{ eventosHoy[0].nombre_evento }}
                                </p>
                                <p v-else class="mt-1 font-display font-bold text-base text-slate-700 dark:text-slate-300">
                                    Jornada regular
                                </p>
                            </div>
                            <div
                                class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                                :class="
                                    eventosHoy.length > 0
                                        ? 'bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-400'
                                        : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
                                "
                            >
                                <AppIcon name="calendar" size="w-5 h-5" />
                            </div>
                        </div>
                        <p v-if="eventosHoy.length > 0" class="mt-3 text-xs font-semibold text-sky-700 dark:text-sky-300 tabular-nums">
                            {{ eventosHoy[0].asistentes_count }} / {{ eventosHoy[0].convocados_count }} convocados · {{ eventosHoy[0].fecha_legible }}
                            <span v-if="eventosHoy.length > 1" class="text-slate-500 dark:text-slate-400 font-normal">
                                (+{{ eventosHoy.length - 1 }} más)
                            </span>
                        </p>
                        <p v-else class="mt-3 text-xs text-slate-500 dark:text-slate-400">
                            Sin juntas de padres programadas para hoy
                        </p>
                    </button>
                </div>

                <Transition name="toast-slide">
                    <div
                        v-if="avisoCamara"
                        role="alert"
                        class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 text-amber-800 dark:text-amber-300 text-xs font-semibold flex items-center justify-between gap-3"
                    >
                        <span>{{ avisoCamara }}</span>
                        <button type="button" class="btn-icon shrink-0" aria-label="Ocultar aviso" @click="avisoCamara = ''">
                            <AppIcon name="x" size="w-4 h-4" />
                        </button>
                    </div>
                </Transition>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <!-- Columna principal: Lista rápida o Visor QR / Cámara -->
                    <section class="lg:col-span-7 space-y-5">
                        <!-- ====================================================== -->
                        <!-- MODO 1 (PREDETERMINADO ADMIN): LISTA RÁPIDA EN 1 CLIC -->
                        <!-- ====================================================== -->
                        <div
                            v-if="modoLectura === 'MANUAL' && puedeRegistrarManual"
                            class="premium-card-static overflow-hidden"
                            data-admin-mode="lista-rapida"
                        >
                            <!-- Barra superior de estado: Pendientes / Presentes / Todos + Lector USB en segundo plano -->
                            <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] bg-slate-50/70 dark:bg-slate-900/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="inline-flex p-1 rounded-xl bg-slate-200/75 dark:bg-slate-800/90 text-xs font-bold self-start">
                                    <button
                                        type="button"
                                        class="min-h-[38px] px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                                        :class="
                                            filtroEstadoManual === 'pendientes'
                                                ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                                : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                        "
                                        @click="filtroEstadoManual = 'pendientes'"
                                    >
                                        <span>Pendientes</span>
                                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono tabular-nums bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300">
                                            {{ conteosEstado.pendientes }}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        class="min-h-[38px] px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                                        :class="
                                            filtroEstadoManual === 'presentes'
                                                ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                                : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                        "
                                        @click="filtroEstadoManual = 'presentes'"
                                    >
                                        <span>Presentes</span>
                                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono tabular-nums bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300">
                                            {{ conteosEstado.presentes }}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        class="min-h-[38px] px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                                        :class="
                                            filtroEstadoManual === 'todos'
                                                ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs'
                                                : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
                                        "
                                        @click="filtroEstadoManual = 'todos'"
                                    >
                                        <span>Todos</span>
                                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono tabular-nums bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                                            {{ conteosEstado.todos }}
                                        </span>
                                    </button>
                                </div>

                                <span
                                    class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-500 dark:text-slate-400"
                                    title="Puedes escanear una credencial QR con lector USB en cualquier momento sin cambiar de pestaña"
                                >
                                    <AppIcon name="barcode" size="w-3.5 h-3.5 text-sky-600 dark:text-sky-400" />
                                    <span>Lector USB activo en segundo plano</span>
                                </span>
                            </div>

                            <!-- Buscador instantáneo, filtros por perfil/grupo y opciones avanzadas -->
                            <div class="p-4 sm:p-5 space-y-3.5 border-b border-slate-200/70 dark:border-white/[0.08]">
                                <div class="flex flex-col sm:flex-row gap-2.5">
                                    <div class="relative flex-1">
                                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <AppIcon name="search" size="w-4 h-4" />
                                        </span>
                                        <input
                                            ref="inputBusquedaManual"
                                            v-model="busquedaManual"
                                            type="search"
                                            aria-label="Buscar persona para pase de lista"
                                            :aria-describedby="candidatoEnterRapido ? 'kiosco-enter-hint' : undefined"
                                            placeholder="Buscar por nombre, matrícula, ID o grupo..."
                                            class="input-premium w-full pl-10 pr-9 text-sm"
                                            @keydown.enter.prevent="confirmarEnterRapido"
                                        />
                                        <button
                                            v-if="busquedaManual"
                                            type="button"
                                            class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                            aria-label="Limpiar búsqueda"
                                            @click="busquedaManual = ''"
                                        >
                                            <AppIcon name="x" size="w-4 h-4" />
                                        </button>
                                    </div>

                                    <button
                                        type="button"
                                        class="min-h-[44px] px-3.5 rounded-xl border text-xs font-bold inline-flex items-center justify-center gap-1.5 shrink-0 transition-colors cursor-pointer"
                                        :class="
                                            mostrarOpcionesAvanzadas || tieneOpcionesActivas
                                                ? 'bg-sky-50 dark:bg-sky-500/15 border-sky-300 dark:border-sky-500/40 text-sky-800 dark:text-sky-200'
                                                : 'bg-white dark:bg-slate-800/80 border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 hover:border-slate-300 dark:hover:border-white/20'
                                        "
                                        :aria-expanded="mostrarOpcionesAvanzadas"
                                        @click="mostrarOpcionesAvanzadas = !mostrarOpcionesAvanzadas"
                                    >
                                        <AppIcon name="sliders" size="w-4 h-4" />
                                        <span>Opciones</span>
                                    </button>
                                </div>

                                <p
                                    v-if="candidatoEnterRapido"
                                    id="kiosco-enter-hint"
                                    class="text-[11px] font-medium text-sky-700 dark:text-sky-300 flex items-center gap-1.5"
                                >
                                    <kbd class="px-1.5 py-0.5 rounded bg-sky-100 dark:bg-sky-500/20 font-mono text-[10px] font-bold">Enter</kbd>
                                    <span class="truncate">Marcar presente a {{ candidatoEnterRapido.nombre }}</span>
                                </p>

                                <div class="flex flex-wrap items-center justify-between gap-2.5">
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="rol in ['Todos', 'Alumno', 'Tutor', 'Personal']"
                                            :key="rol"
                                            type="button"
                                            :aria-pressed="filtroRolManual === rol"
                                            :class="filtroRolManual === rol ? 'filter-chip filter-chip-active' : 'filter-chip'"
                                            @click="filtroRolManual = rol"
                                        >
                                            <span>{{ rol === 'Todos' ? 'Todos' : rol === 'Alumno' ? 'Alumnos' : rol === 'Tutor' ? 'Tutores' : 'Personal' }}</span>
                                            <span class="font-mono text-[11px] tabular-nums ml-1">({{ conteosPorRol[rol] }})</span>
                                        </button>
                                    </div>

                                    <select
                                        v-if="gruposDisponibles.length > 1 && (filtroRolManual === 'Todos' || filtroRolManual === 'Alumno')"
                                        v-model="filtroGrupoManual"
                                        aria-label="Filtrar por nivel y grupo"
                                        class="input-premium py-2 text-xs min-h-[38px] max-w-full sm:max-w-[200px]"
                                    >
                                        <option value="">Todos los grupos</option>
                                        <option v-for="grupo in gruposDisponibles" :key="grupo" :value="grupo">
                                            {{ grupo }}
                                        </option>
                                    </select>
                                </div>

                                <!-- Aviso compacto si hay opciones avanzadas activas estando colapsado -->
                                <div
                                    v-if="!mostrarOpcionesAvanzadas && tieneOpcionesActivas"
                                    class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl bg-sky-50/80 dark:bg-sky-500/10 border border-sky-200/80 dark:border-sky-500/25 text-xs text-sky-900 dark:text-sky-200"
                                >
                                    <div class="flex flex-wrap items-center gap-2 min-w-0">
                                        <span v-if="eventoForzadoNombre" class="font-bold truncate">
                                            Junta forzada: {{ eventoForzadoNombre }}
                                        </span>
                                        <span v-if="notaManual.trim()" class="truncate opacity-85">
                                            Nota: "{{ notaManual.trim() }}"
                                        </span>
                                    </div>
                                    <button
                                        type="button"
                                        class="text-sky-700 dark:text-sky-300 font-bold underline text-[11px] cursor-pointer shrink-0"
                                        @click="eventoId = ''; notaManual = ''"
                                    >
                                        Restablecer
                                    </button>
                                </div>

                                <!-- Panel colapsable de nota opcional y junta manual -->
                                <Transition name="toast-slide">
                                    <div
                                        v-if="mostrarOpcionesAvanzadas"
                                        class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200/80 dark:border-white/[0.08]"
                                    >
                                        <div>
                                            <label for="kiosco-evento" class="field-label mb-1">Vinculación con junta</label>
                                            <select id="kiosco-evento" v-model="eventoId" class="input-premium w-full text-xs">
                                                <option value="">Detección automática según convocatoria del tutor (recomendado)</option>
                                                <option v-for="ev in eventosDisponibles" :key="ev.id" :value="ev.id">
                                                    Forzar evento: {{ ev.nombre_evento }} ({{ ev.fecha_legible }})
                                                </option>
                                            </select>
                                        </div>
                                        <div>
                                            <label for="kiosco-nota-manual" class="field-label mb-1">Observación (opcional)</label>
                                            <input
                                                id="kiosco-nota-manual"
                                                v-model="notaManual"
                                                type="text"
                                                maxlength="255"
                                                placeholder="Ej. Llegada con justificante..."
                                                class="input-premium w-full text-xs"
                                            />
                                        </div>
                                    </div>
                                </Transition>

                                <!-- Confirmación animada instantánea (manual o QR en segundo plano) -->
                                <Transition name="toast-slide">
                                    <div
                                        v-if="ultimoResultado"
                                        :key="`man-${resultadoKey}`"
                                        role="status"
                                        class="p-3.5 rounded-2xl border flex items-start justify-between gap-3"
                                        :class="
                                            ultimoResultado.status === 'success'
                                                ? 'bg-emerald-50 dark:bg-emerald-500/15 border-emerald-200 dark:border-emerald-500/35 text-emerald-900 dark:text-emerald-200'
                                                : ultimoResultado.status === 'warning'
                                                  ? 'bg-amber-50 dark:bg-amber-500/15 border-amber-200 dark:border-amber-500/35 text-amber-900 dark:text-amber-200'
                                                  : 'bg-rose-50 dark:bg-rose-500/15 border-rose-200 dark:border-rose-500/35 text-rose-900 dark:text-rose-200'
                                        "
                                    >
                                        <div class="flex items-start gap-3 min-w-0">
                                            <div
                                                class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 mt-0.5"
                                                :class="
                                                    ultimoResultado.status === 'success'
                                                        ? 'bg-emerald-500 text-white'
                                                        : ultimoResultado.status === 'warning'
                                                          ? 'bg-amber-500 text-slate-950'
                                                          : 'bg-rose-500 text-white'
                                                "
                                            >
                                                <AppIcon
                                                    :name="ultimoResultado.status === 'success' ? 'check-circle' : ultimoResultado.status === 'warning' ? 'alert-triangle' : 'x'"
                                                    size="w-5 h-5"
                                                />
                                            </div>
                                            <div class="min-w-0 text-xs">
                                                <p class="font-extrabold uppercase tracking-wide">
                                                    {{ ultimoResultado.persona || tituloResultadoVisor }}
                                                    <span v-if="ultimoResultado.hora" class="font-mono font-bold opacity-80 ml-1 tabular-nums">
                                                        · {{ ultimoResultado.hora }}
                                                    </span>
                                                </p>
                                                <p class="font-medium mt-0.5 opacity-95">{{ ultimoResultado.msg }}</p>
                                                <span
                                                    v-if="ultimoResultado.evento_nombre"
                                                    class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-600/15 dark:bg-emerald-400/20 text-[11px] font-bold"
                                                >
                                                    Junta: {{ ultimoResultado.evento_nombre }}
                                                </span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            class="p-1.5 rounded-lg opacity-70 hover:opacity-100 cursor-pointer shrink-0"
                                            aria-label="Cerrar aviso de asistencia"
                                            @click="limpiarResultadoVisor"
                                        >
                                            <AppIcon name="x" size="w-4 h-4" />
                                        </button>
                                    </div>
                                </Transition>
                            </div>

                            <!-- Lista de personas con estado visual real hoy -->
                            <div
                                v-auto-animate
                                class="divide-y divide-slate-200/70 dark:divide-white/[0.06] max-h-[470px] overflow-y-auto custom-scroll"
                            >
                                <div
                                    v-for="sujeto in sujetosFiltrados"
                                    :key="claveSujeto(sujeto)"
                                    class="p-3.5 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-colors hover:bg-slate-50/90 dark:hover:bg-slate-800/40"
                                >
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div
                                            class="w-11 h-11 rounded-xl overflow-hidden shrink-0 flex items-center justify-center ring-1 ring-black/10 dark:ring-white/10"
                                            :class="
                                                sujeto.foto_url
                                                    ? 'bg-slate-100 dark:bg-slate-800'
                                                    : sujeto.tipo_sujeto === 'Alumno'
                                                      ? 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                                      : sujeto.tipo_sujeto === 'Tutor'
                                                        ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                                        : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'
                                            "
                                        >
                                            <img
                                                v-if="sujeto.foto_url"
                                                :src="sujeto.foto_url"
                                                :alt="sujeto.nombre"
                                                class="w-full h-full object-cover"
                                            />
                                            <span v-else class="font-display font-black text-sm">
                                                {{ sujeto.nombre?.charAt(0)?.toUpperCase() || 'P' }}
                                            </span>
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <p class="font-bold text-sm text-slate-900 dark:text-white uppercase truncate">
                                                    {{ sujeto.nombre }}
                                                </p>
                                            </div>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400">
                                                <span class="font-mono font-bold text-sky-700 dark:text-sky-400">
                                                    {{ sujeto.identificador_qr }}
                                                </span>
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold text-[10px]">
                                                    {{ sujeto.tipo_sujeto }}
                                                </span>
                                                <span class="truncate">{{ sujeto.grupo || sujeto.subtitulo }}</span>
                                            </div>
                                            <p
                                                v-if="sujeto.convocado_hoy_evento && !sujeto.asistio_hoy"
                                                class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 text-[10px] font-bold"
                                            >
                                                <AppIcon name="calendar" size="w-3 h-3" />
                                                <span class="truncate">Convocado: {{ sujeto.convocado_hoy_evento }}</span>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Estado / Acción derecha -->
                                    <div class="flex items-center justify-end gap-2 shrink-0 sm:pl-2">
                                        <template v-if="!sujeto.asistio_hoy">
                                            <button
                                                type="button"
                                                class="btn-premium text-xs min-h-[40px] py-2 px-4 active:scale-[0.97]"
                                                :disabled="procesando"
                                                @click="registrarManualAdmin(sujeto)"
                                            >
                                                <AppIcon name="check-circle" size="w-4 h-4" />
                                                <span>{{ registrandoClave === claveSujeto(sujeto) ? 'Guardando...' : 'Presente' }}</span>
                                            </button>
                                        </template>

                                        <template v-else>
                                            <div class="text-right">
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-bold tabular-nums">
                                                    <AppIcon name="check-circle" size="w-3.5 h-3.5" />
                                                    <span>Presente · {{ sujeto.ultima_hora_hoy }}</span>
                                                </span>
                                                <p class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400">
                                                    {{ sujeto.ultimo_modo_hoy }}
                                                    <template v-if="sujeto.ultimo_evento_hoy"> · {{ sujeto.ultimo_evento_hoy }}</template>
                                                    <template v-else-if="sujeto.en_enfriamiento"> · Enfriamiento 5 min</template>
                                                </p>
                                            </div>
                                            <button
                                                v-if="!sujeto.en_enfriamiento"
                                                type="button"
                                                class="btn-ghost text-[11px] min-h-[38px] px-2.5 py-1.5 active:scale-[0.97]"
                                                :disabled="procesando"
                                                title="Registrar un nuevo pase para esta persona"
                                                @click="registrarManualAdmin(sujeto)"
                                            >
                                                <AppIcon name="plus" size="w-3.5 h-3.5" />
                                                <span>Otro pase</span>
                                            </button>
                                        </template>
                                    </div>
                                </div>

                                <!-- Estados vacíos útiles con acción directa -->
                                <div v-if="sujetosFiltrados.length === 0" class="p-8 text-center space-y-3">
                                    <template v-if="filtroEstadoManual === 'pendientes' && conteosEstado.presentes > 0 && !busquedaManual.trim()">
                                        <div class="w-12 h-12 rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mx-auto">
                                            <AppIcon name="check-circle" size="w-6 h-6" />
                                        </div>
                                        <div>
                                            <p class="font-display font-bold text-sm text-slate-900 dark:text-white">
                                                Pase de lista completado
                                            </p>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                                Todas las personas de este filtro ya tienen asistencia registrada hoy.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            class="btn-ghost text-xs min-h-[40px]"
                                            @click="filtroEstadoManual = 'presentes'"
                                        >
                                            Ver presentes ({{ conteosEstado.presentes }})
                                        </button>
                                    </template>

                                    <template v-else>
                                        <p class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                            No se encontraron personas activas con ese criterio.
                                        </p>
                                        <button
                                            v-if="busquedaManual || filtroGrupoManual || filtroRolManual !== 'Todos'"
                                            type="button"
                                            class="btn-ghost text-xs min-h-[40px]"
                                            @click="busquedaManual = ''; filtroGrupoManual = ''; filtroRolManual = 'Todos'; filtroEstadoManual = 'todos'"
                                        >
                                            Limpiar filtros
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- ====================================================== -->
                        <!-- MODO 2 & 3: VISOR QR (USB) Y CÁMARA WEB                -->
                        <!-- ====================================================== -->
                        <template v-else>
                            <div class="premium-card-static p-4 sm:p-5">
                                <label for="kiosco-evento" class="field-label">Vinculación con juntas y eventos</label>
                                <select id="kiosco-evento" v-model="eventoId" class="input-premium w-full">
                                    <option value="">Detección automática según convocatoria del tutor (recomendado)</option>
                                    <option v-for="ev in eventosDisponibles" :key="ev.id" :value="ev.id">
                                        Forzar evento: {{ ev.nombre_evento }} ({{ ev.fecha_legible }})
                                    </option>
                                </select>
                            </div>

                            <!-- Visor USB HID para Dirección -->
                            <div
                                v-show="modoLectura === 'USB'"
                                class="kiosk-visor p-6 sm:p-8 min-h-[360px] flex flex-col justify-between cursor-pointer"
                                :class="claseEstadoVisor"
                                @click="enfocarLectorUsb"
                            >
                                <div class="kiosk-reticle-corner top-3 left-3 border-t-2 border-l-2" :class="colorEsquinasVisor"></div>
                                <div class="kiosk-reticle-corner top-3 right-3 border-t-2 border-r-2" :class="colorEsquinasVisor"></div>
                                <div class="kiosk-reticle-corner bottom-3 left-3 border-b-2 border-l-2" :class="colorEsquinasVisor"></div>
                                <div class="kiosk-reticle-corner bottom-3 right-3 border-b-2 border-r-2" :class="colorEsquinasVisor"></div>
                                <div
                                    v-if="ultimoResultado"
                                    :key="`adm-flash-${resultadoKey}`"
                                    class="kiosk-flash-wave"
                                    :style="flashWaveStyle"
                                    aria-hidden="true"
                                ></div>

                                <input
                                    id="kiosco-usb-hid"
                                    ref="inputUsbHid"
                                    v-model="usbBuffer"
                                    type="text"
                                    autocomplete="off"
                                    aria-label="Captura automática de lector USB QR"
                                    class="sr-only"
                                    :disabled="procesando"
                                    @focus="usbEnfocado = true"
                                    @blur="usbEnfocado = false"
                                    @keydown.enter.prevent="procesarLecturaUsb"
                                />

                                <div class="flex items-center justify-between gap-2 text-xs text-slate-300 relative z-10">
                                    <span class="inline-flex items-center gap-2 font-bold uppercase tracking-wider text-[11px]">
                                        <AppIcon name="barcode" size="w-4 h-4 text-sky-400" />
                                        <span>Captura USB automática</span>
                                    </span>
                                    <span
                                        class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border"
                                        :class="
                                            procesando
                                                ? 'bg-sky-500/20 text-sky-200 border-sky-400/40'
                                                : usbEnfocado
                                                  ? 'bg-emerald-500/15 text-emerald-300 border-emerald-400/35'
                                                  : 'bg-white/10 text-slate-300 border-white/15'
                                        "
                                    >
                                        {{ procesando ? 'Validando firma...' : usbEnfocado ? 'Lector listo' : 'Clic para activar lector' }}
                                    </span>
                                </div>

                                <div class="my-6 flex-1 flex items-center justify-center relative z-10">
                                    <Transition name="kiosk-state" mode="out-in">
                                        <div v-if="!ultimoResultado" key="adm-idle" class="text-center space-y-4 max-w-md mx-auto">
                                            <div class="relative w-20 h-20 mx-auto flex items-center justify-center">
                                                <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring" aria-hidden="true"></span>
                                                <span v-if="usbEnfocado && !procesando" class="kiosk-sonar-ring kiosk-sonar-ring-delayed" aria-hidden="true"></span>
                                                <div class="kiosk-qr-orb w-20 h-20 rounded-3xl bg-sky-500/15 border border-sky-400/35 text-sky-300 flex items-center justify-center">
                                                    <svg
                                                        v-if="procesando"
                                                        class="w-9 h-9 animate-spin text-sky-300"
                                                        viewBox="0 0 24 24"
                                                        fill="none"
                                                        aria-hidden="true"
                                                    >
                                                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="2.5" />
                                                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                                                    </svg>
                                                    <AppIcon v-else name="qr" size="w-10 h-10" />
                                                    <div v-if="usbEnfocado && !procesando" class="kiosk-qr-laser" aria-hidden="true"></div>
                                                </div>
                                            </div>
                                            <div>
                                                <h2 class="font-display font-black text-2xl sm:text-3xl text-white tracking-tight">
                                                    {{ procesando ? 'Validando firma...' : 'Acerque su credencial QR' }}
                                                </h2>
                                                <p class="text-xs sm:text-sm text-slate-300 mt-2 leading-relaxed">
                                                    El lector óptico USB registra automáticamente la entrada y detecta las juntas convocadas a padres.
                                                </p>
                                            </div>
                                        </div>

                                        <div
                                            v-else
                                            :key="`adm-res-${resultadoKey}`"
                                            role="status"
                                            class="w-full max-w-lg mx-auto kiosk-pop-in space-y-4"
                                        >
                                            <div class="flex flex-col sm:flex-row items-center gap-4 text-center sm:text-left">
                                                <div class="relative shrink-0">
                                                    <div
                                                        class="w-20 h-20 rounded-2xl overflow-hidden bg-slate-800 border-2 flex items-center justify-center transition-all"
                                                        :class="ringAvatarResultado"
                                                    >
                                                        <img
                                                            v-if="ultimoResultado.foto_url"
                                                            :src="ultimoResultado.foto_url"
                                                            :alt="ultimoResultado.persona || 'Titular'"
                                                            class="w-full h-full object-cover"
                                                        />
                                                        <span v-else class="font-display font-black text-2xl text-sky-300">
                                                            {{ ultimoResultado.persona?.charAt(0)?.toUpperCase() || '!' }}
                                                        </span>
                                                    </div>

                                                    <span
                                                        class="kiosk-badge-pop absolute -bottom-2 -right-2 w-8 h-8 rounded-full flex items-center justify-center border-2 border-[#0b1628] shadow-md"
                                                        :class="
                                                            ultimoResultado.status === 'success'
                                                                ? 'bg-emerald-500 text-white'
                                                                : ultimoResultado.status === 'warning'
                                                                  ? 'bg-amber-500 text-slate-950'
                                                                  : 'bg-rose-500 text-white'
                                                        "
                                                    >
                                                        <svg
                                                            v-if="ultimoResultado.status === 'success'"
                                                            class="w-4 h-4"
                                                            viewBox="0 0 24 24"
                                                            fill="none"
                                                            stroke="currentColor"
                                                            stroke-width="3"
                                                            stroke-linecap="round"
                                                            stroke-linejoin="round"
                                                            aria-hidden="true"
                                                        >
                                                            <path class="kiosk-check-path" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                        <AppIcon v-else-if="ultimoResultado.status === 'warning'" name="alert-triangle" size="w-4 h-4" />
                                                        <AppIcon v-else name="x" size="w-4 h-4" />
                                                    </span>
                                                </div>

                                                <div class="min-w-0 flex-1 space-y-1">
                                                    <p
                                                        class="kiosk-stagger-1 text-[11px] font-black uppercase tracking-widest"
                                                        :class="
                                                            ultimoResultado.status === 'success'
                                                                ? 'text-emerald-300'
                                                                : ultimoResultado.status === 'warning'
                                                                  ? 'text-amber-300'
                                                                  : 'text-rose-300'
                                                        "
                                                    >
                                                        {{ tituloResultadoVisor }}
                                                    </p>
                                                    <h2
                                                        v-if="ultimoResultado.persona"
                                                        class="kiosk-stagger-2 font-display font-black text-xl sm:text-2xl text-white uppercase leading-tight break-words"
                                                    >
                                                        {{ ultimoResultado.persona }}
                                                    </h2>
                                                    <p class="kiosk-stagger-3 text-xs sm:text-sm text-slate-200 font-medium">
                                                        {{ ultimoResultado.msg }}
                                                    </p>
                                                    <div
                                                        v-if="ultimoResultado.rol || ultimoResultado.identificador || ultimoResultado.hora || ultimoResultado.evento_nombre"
                                                        class="kiosk-stagger-4 pt-1 flex flex-wrap items-center justify-center sm:justify-start gap-2 text-[11px] font-mono text-slate-300"
                                                    >
                                                        <span v-if="ultimoResultado.rol" class="px-2 py-0.5 rounded bg-white/10">
                                                            {{ ultimoResultado.rol }}
                                                        </span>
                                                        <span v-if="ultimoResultado.identificador" class="px-2 py-0.5 rounded bg-sky-500/20 text-sky-200">
                                                            ID: {{ ultimoResultado.identificador }}
                                                        </span>
                                                        <span v-if="ultimoResultado.hora" class="tabular-nums text-emerald-300 font-bold">
                                                            {{ ultimoResultado.hora }}
                                                        </span>
                                                        <span
                                                            v-if="ultimoResultado.evento_nombre"
                                                            class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-200 border border-emerald-400/30 font-sans font-bold"
                                                        >
                                                            Junta: {{ ultimoResultado.evento_nombre }}
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="w-full h-1 rounded-full bg-white/10 overflow-hidden">
                                                <div
                                                    class="h-full kiosk-progress-bar"
                                                    :class="
                                                        ultimoResultado.status === 'success'
                                                            ? 'bg-emerald-400'
                                                            : ultimoResultado.status === 'warning'
                                                              ? 'bg-amber-400'
                                                              : 'bg-rose-400'
                                                    "
                                                ></div>
                                            </div>
                                        </div>
                                    </Transition>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-white/10 text-[11px] text-slate-400 relative z-10">
                                    <span>Enfriamiento activo de 5 min por persona · Ceros iniciales preservados</span>
                                    <button
                                        v-if="ultimoResultado"
                                        type="button"
                                        class="text-sky-300 hover:text-white font-bold underline cursor-pointer"
                                        @click.stop="limpiarResultadoVisor"
                                    >
                                        Listo para siguiente
                                    </button>
                                </div>
                            </div>

                            <!-- Cámara Web para Dirección -->
                            <div v-if="modoLectura === 'CAMARA'" class="kiosk-visor p-5 space-y-3" :class="claseEstadoVisor">
                                <div class="flex items-center justify-between text-xs font-bold text-slate-200">
                                    <span class="inline-flex items-center gap-2">
                                        <AppIcon name="camera" size="w-4 h-4 text-sky-400" />
                                        <span>Escáner por cámara web (enfoque el QR al centro)</span>
                                    </span>
                                    <span v-if="iniciandoCamara" class="text-sky-300">Iniciando cámara...</span>
                                    <span v-else-if="camaraActiva" class="text-emerald-300">Cámara activa</span>
                                </div>

                                <div class="rounded-2xl overflow-hidden bg-slate-950 border border-white/15 min-h-[300px] relative flex items-center justify-center">
                                    <div id="kiosco-lector-camara" class="w-full"></div>
                                    <div v-if="camaraActiva" class="kiosk-scan-beam"></div>

                                    <Transition name="kiosk-state">
                                        <div
                                            v-if="ultimoResultado"
                                            :key="`adm-cam-${resultadoKey}`"
                                            role="status"
                                            class="absolute inset-x-3 bottom-3 p-3.5 rounded-2xl bg-slate-950/92 border text-xs font-semibold"
                                            :class="
                                                ultimoResultado.status === 'success'
                                                    ? 'border-emerald-400 text-emerald-200'
                                                    : ultimoResultado.status === 'warning'
                                                      ? 'border-amber-400 text-amber-200'
                                                      : 'border-rose-400 text-rose-200'
                                            "
                                        >
                                            <p class="font-black uppercase">{{ ultimoResultado.persona || tituloResultadoVisor }}</p>
                                            <p class="mt-0.5 opacity-95">{{ ultimoResultado.msg }}</p>
                                            <p v-if="ultimoResultado.evento_nombre" class="mt-1 text-emerald-300 font-bold">
                                                Junta: {{ ultimoResultado.evento_nombre }}
                                            </p>
                                        </div>
                                    </Transition>
                                </div>
                            </div>
                        </template>
                    </section>

                    <!-- Feed en vivo exclusivo para Dirección -->
                    <section class="lg:col-span-5 premium-card-static overflow-hidden flex flex-col">
                        <div class="p-4 sm:p-5 border-b border-slate-200/70 dark:border-white/[0.08] bg-slate-50/70 dark:bg-slate-900/40 space-y-3">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="font-display font-black text-base text-slate-900 dark:text-white">
                                        Actividad de hoy
                                    </h2>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        Últimos registros verificados en tiempo real
                                    </p>
                                </div>
                                <Link
                                    href="/historial"
                                    class="text-xs font-bold text-sky-700 dark:text-sky-400 hover:underline inline-flex items-center gap-1 shrink-0"
                                >
                                    <span>Historial</span>
                                    <AppIcon name="arrow-right" size="w-3.5 h-3.5" />
                                </Link>
                            </div>

                            <div class="inline-flex p-0.5 rounded-xl bg-slate-200/75 dark:bg-slate-800/90 text-[11px] font-bold">
                                <button
                                    type="button"
                                    class="min-h-[34px] px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                    :class="filtroFeed === 'todos' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                    @click="filtroFeed = 'todos'"
                                >
                                    Todos ({{ ultimosRegistros.length }})
                                </button>
                                <button
                                    type="button"
                                    class="min-h-[34px] px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                    :class="filtroFeed === 'QR' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                    @click="filtroFeed = 'QR'"
                                >
                                    QR / USB
                                </button>
                                <button
                                    type="button"
                                    class="min-h-[34px] px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                    :class="filtroFeed === 'MANUAL' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                    @click="filtroFeed = 'MANUAL'"
                                >
                                    Manual
                                </button>
                            </div>
                        </div>

                        <div
                            v-auto-animate
                            class="divide-y divide-slate-200/70 dark:divide-white/[0.06] flex-1 overflow-y-auto custom-scroll max-h-[540px]"
                        >
                            <div
                                v-for="reg in registrosFeedFiltrados"
                                :key="reg.id"
                                class="p-4 flex items-center justify-between gap-3"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-9 h-9 rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-800 ring-1 ring-black/10 dark:ring-white/10 flex items-center justify-center shrink-0">
                                        <img
                                            v-if="reg.foto_url"
                                            :src="reg.foto_url"
                                            :alt="reg.persona"
                                            class="w-full h-full object-cover"
                                        />
                                        <span v-else class="font-display font-black text-xs text-sky-600 dark:text-sky-400">
                                            {{ reg.persona?.charAt(0)?.toUpperCase() || 'A' }}
                                        </span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-800 dark:text-slate-100 text-xs uppercase truncate">
                                            {{ reg.persona }}
                                        </p>
                                        <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                            <span>{{ reg.rol }}</span>
                                            <span class="font-mono">{{ reg.identificador }}</span>
                                            <span
                                                class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                                                :class="
                                                    reg.modo === 'MANUAL'
                                                        ? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'
                                                        : 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                                "
                                            >
                                                {{ reg.modo }}
                                            </span>
                                        </div>
                                        <p v-if="reg.evento_nombre" class="text-[10px] font-bold text-emerald-700 dark:text-emerald-400 truncate mt-0.5">
                                            Junta: {{ reg.evento_nombre }}
                                        </p>
                                    </div>
                                </div>
                                <span class="font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400 shrink-0 tabular-nums">
                                    {{ reg.hora }}
                                </span>
                            </div>

                            <div v-if="registrosFeedFiltrados.length === 0" class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                                <template v-if="ultimosRegistros.length === 0">
                                    Aún no se registran asistencias en el día escolar actual.
                                </template>
                                <template v-else>
                                    Sin registros de este tipo hoy.
                                </template>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </AppShell>

        <!-- Modal desbloqueo de kiosco compartido para ambos layouts -->
        <Transition name="modal-pop">
            <div
                v-if="modalDesbloqueo"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                aria-label="Desbloquear modo kiosco"
            >
                <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-md" @click="modalDesbloqueo = false"></div>
                <div class="modal-panel relative w-full max-w-md bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-white/10 overflow-hidden z-10 text-slate-900 dark:text-white">
                    <div class="p-5 border-b border-slate-200/70 dark:border-white/[0.08] flex justify-between items-center">
                        <h3 class="font-display font-black text-base text-slate-900 dark:text-white">
                            Desbloquear Terminal de Kiosco
                        </h3>
                        <button type="button" class="btn-icon" aria-label="Cerrar" @click="modalDesbloqueo = false">
                            <AppIcon name="x" size="w-5 h-5" />
                        </button>
                    </div>

                    <form class="p-5 space-y-4" @submit.prevent="desbloquear">
                        <div>
                            <label for="unlock-email" class="field-label">Correo de Dirección (opcional si usas tu propia clave)</label>
                            <input
                                id="unlock-email"
                                v-model="formDesbloqueo.correo_autorizador"
                                type="email"
                                class="input-premium w-full"
                                placeholder="Dejar vacío para usar la sesión actual"
                            />
                        </div>
                        <div>
                            <label for="unlock-pass" class="field-label">Contraseña autorizada *</label>
                            <input
                                id="unlock-pass"
                                v-model="formDesbloqueo.password"
                                type="password"
                                class="input-premium w-full"
                                required
                                autofocus
                            />
                            <p v-if="formDesbloqueo.errors.password" class="field-error">{{ formDesbloqueo.errors.password }}</p>
                        </div>
                        <div class="pt-3 border-t border-slate-200/70 dark:border-white/[0.08] flex justify-end gap-2">
                            <button type="button" class="btn-ghost" @click="modalDesbloqueo = false">Cancelar</button>
                            <button type="submit" :disabled="formDesbloqueo.processing" class="btn-premium">
                                Desbloquear
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>

        <ConfirmDialog
            :show="modalCerrarSesion"
            title="¿Cerrar sesión de kiosco?"
            description="Se detendrá el lector y cerrarás la sesión activa del terminal de pase de lista."
            confirm-text="Sí, cerrar sesión"
            cancel-text="Cancelar"
            loading-text="Cerrando..."
            :loading="cerrandoSesionOperador"
            variant="danger"
            icon="power"
            @confirm="confirmarCerrarSesionOperador"
            @cancel="modalCerrarSesion = false"
        />
    </div>
</template>
