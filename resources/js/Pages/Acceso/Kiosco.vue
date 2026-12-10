<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import KioscoPanelDireccion from '@/Components/KioscoPanelDireccion.vue';
import KioscoTerminalPuerta from '@/Components/KioscoTerminalPuerta.vue';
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

// En panel de Dirección abre directo en Lista rápida (con lector USB activo en segundo plano);
// en Operador o kiosco bloqueado siempre inicia en Lector USB.
const modoLectura = ref(puedeRegistrarManual.value ? 'MANUAL' : 'USB'); // 'MANUAL' | 'USB' | 'CAMARA'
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
const modalCerrarSesion = ref(false);
const cerrandoSesionOperador = ref(false);
const usbEnfocado = ref(false);
const horaActual = ref('');
const horaDigitos = ref('');
const horaMeridiano = ref('');
const fechaLegible = ref('');
const sonidoActivo = ref(true);

const terminalPuertaRef = ref(null);
const panelDireccionRef = ref(null);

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
            if (usarTerminalExclusiva.value) {
                terminalPuertaRef.value?.enfocarUsb();
            } else {
                panelDireccionRef.value?.enfocarUsb();
            }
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
const manejarTecladoGlobalUsb = (event) => {
    if (modoLectura.value === 'CAMARA' || modalDesbloqueo.value || procesando.value) return;
    if (event.ctrlKey || event.altKey || event.metaKey) return;

    const target = event.target;
    const tag = target?.tagName;
    if (target?.id === 'kiosco-usb-hid') return;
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
        terminalPuertaRef.value?.limpiarBufferUsb();
        panelDireccionRef.value?.limpiarBufferUsb();
        enfocarLectorUsb();
    }
};

const registrarManualAdmin = async ({ sujeto, nota, limpiarBusquedaAlExito }) => {
    if (!puedeRegistrarManual.value || procesando.value) return;

    procesando.value = true;
    registrandoClave.value = `${sujeto.tipo_sujeto}-${sujeto.identificador_qr}`;
    try {
        const res = await fetch('/asistencias/manual', {
            method: 'POST',
            credentials: 'same-origin',
            headers: construirHeadersJson(),
            body: JSON.stringify({
                tipo_sujeto: sujeto.tipo_sujeto,
                identificador_qr: sujeto.identificador_qr,
                evento_id: eventoId.value ? Number(eventoId.value) : null,
                notas: nota || null,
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
            panelDireccionRef.value?.alExitoManual(Boolean(limpiarBusquedaAlExito));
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

        <KioscoTerminalPuerta
            v-if="usarTerminalExclusiva"
            ref="terminalPuertaRef"
            :usuario="usuario"
            :kiosco-bloqueado="kioscoBloqueado"
            :modo-lectura="modoLectura"
            :sonido-activo="sonidoActivo"
            :aviso-camara="avisoCamara"
            :hora-actual="horaActual"
            :hora-digitos="horaDigitos"
            :hora-meridiano="horaMeridiano"
            :fecha-legible="fechaLegible"
            :fecha-escolar="fechaEscolar"
            :total-hoy="totalHoy"
            :eventos-hoy="eventosHoy"
            :procesando="procesando"
            :ultimo-resultado="ultimoResultado"
            :resultado-key="resultadoKey"
            :segundos-reset-visor="segundosResetVisor"
            :usb-enfocado="usbEnfocado"
            :iniciando-camara="iniciandoCamara"
            :camara-activa="camaraActiva"
            @cambiar-modo="cambiarModoLectura"
            @toggle-sonido="toggleSonido"
            @toggle-fullscreen="togglePantallaCompleta"
            @activar-bloqueo="activarBloqueo"
            @abrir-desbloqueo="modalDesbloqueo = true"
            @solicitar-cerrar-sesion="solicitarCerrarSesionOperador"
            @cerrar-aviso-camara="avisoCamara = ''"
            @procesar-usb="(val) => enviarPayloadQr(val, 'USB')"
            @limpiar-resultado="limpiarResultadoVisor"
            @usb-focus-change="(val) => (usbEnfocado = val)"
            @enfocar-usb="enfocarLectorUsb"
        />

        <KioscoPanelDireccion
            v-else
            ref="panelDireccionRef"
            v-model:evento-id="eventoId"
            :puede-registrar-manual="puedeRegistrarManual"
            :modo-lectura="modoLectura"
            :eventos-hoy="eventosHoy"
            :eventos-disponibles="eventosDisponibles"
            :ultimos-registros="ultimosRegistros"
            :total-hoy="totalHoy"
            :sujetos-manual="sujetosManual"
            :resumen-hoy="resumenHoy"
            :fecha-escolar="fechaEscolar"
            :fecha-legible="fechaLegible"
            :hora-actual="horaActual"
            :sonido-activo="sonidoActivo"
            :aviso-camara="avisoCamara"
            :procesando="procesando"
            :registrando-clave="registrandoClave"
            :ultimo-resultado="ultimoResultado"
            :resultado-key="resultadoKey"
            :usb-enfocado="usbEnfocado"
            :iniciando-camara="iniciandoCamara"
            :camara-activa="camaraActiva"
            @cambiar-modo="cambiarModoLectura"
            @toggle-sonido="toggleSonido"
            @toggle-fullscreen="togglePantallaCompleta"
            @activar-bloqueo="activarBloqueo"
            @cerrar-aviso-camara="avisoCamara = ''"
            @procesar-usb="(val) => enviarPayloadQr(val, 'USB')"
            @registrar-manual="registrarManualAdmin"
            @limpiar-resultado="limpiarResultadoVisor"
            @usb-focus-change="(val) => (usbEnfocado = val)"
            @enfocar-usb="enfocarLectorUsb"
        />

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
