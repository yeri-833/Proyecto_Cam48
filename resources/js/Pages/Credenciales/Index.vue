<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { computed, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import CredencialCard from '@/Components/CredencialCard.vue';
import AppShell from '@/Layouts/AppShell.vue';

const props = defineProps({
    alumnos: {
        type: Array,
        default: () => [],
    },
    tutores: {
        type: Array,
        default: () => [],
    },
    personal: {
        type: Array,
        default: () => [],
    },
    cicloEscolar: {
        type: String,
        default: 'Ciclo Escolar 2025-2026',
    },
    puedeImprimir: {
        type: Boolean,
        default: true,
    },
    puedeRegenerar: {
        type: Boolean,
        default: true,
    },
    filtros: {
        type: Object,
        default: () => ({ filtro: 'alumnos', busqueda: '' }),
    },
});

const page = usePage();
const puedeVerPersonal = computed(() => Boolean(page.props.auth?.user?.can?.personal_consultar));

const filtro = ref(props.filtros?.filtro || 'alumnos');
const busqueda = ref(props.filtros?.busqueda || '');
const credencialActiva = ref(null);
const qrDataUrl = ref('');
const isCardFlipped = ref(false);
const modoImpresionIndividual = ref('ambas'); // 'ambas' | 'frente' | 'reverso'
const modoImpresionMasiva = ref(false);
const tipoImpresionMasiva = ref('ambas'); // 'ambas' | 'frentes' | 'reversos'
const qrMasivo = ref({});
const regenerando = ref(false);
const descargando = ref(false);
const mensajeAccion = ref(null);

const listaActual = computed(() => {
    if (filtro.value === 'tutores') return props.tutores;
    if (filtro.value === 'personal' && puedeVerPersonal.value) return props.personal;
    return props.alumnos;
});

const listaFiltrada = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    if (!q) return listaActual.value;
    return listaActual.value.filter(
        (item) =>
            String(item.id).toLowerCase().includes(q) ||
            String(item.nombre_completo).toLowerCase().includes(q) ||
            String(item.subtitulo || '').toLowerCase().includes(q)
    );
});

const obtenerXsrfCookie = () => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
};

// Contrato criptográfico histórico v1.4.8: exclusivamente id, rol y signature (sin secretos ni PII extra)
const construirPayloadQr = (item) =>
    JSON.stringify({
        id: String(item.id),
        rol: item.rol,
        signature: item.signature,
    });

const generarQr = async (item, ancho = 320) => {
    return QRCode.toDataURL(construirPayloadQr(item), {
        width: ancho,
        margin: 2,
        errorCorrectionLevel: 'M',
        color: { dark: '#231A14', light: '#ffffff' },
    });
};

const abrirVistaPrevia = async (item) => {
    mensajeAccion.value = null;
    isCardFlipped.value = false;
    modoImpresionIndividual.value = 'ambas';
    credencialActiva.value = { ...item };
    qrDataUrl.value = await generarQr(item, 320);
};

const cerrarVistaPrevia = () => {
    credencialActiva.value = null;
    mensajeAccion.value = null;
};

const prepararImpresionMasiva = async () => {
    const mapa = {};
    for (const item of listaFiltrada.value) {
        mapa[`${item.rol}:${item.id}`] = await generarQr(item, 320);
    }
    qrMasivo.value = mapa;
    tipoImpresionMasiva.value = 'ambas';
    modoImpresionMasiva.value = true;
};

const imprimir = () => {
    window.print();
};

const regenerarCredencial = async () => {
    if (!credencialActiva.value || regenerando.value) return;

    regenerando.value = true;
    mensajeAccion.value = null;

    try {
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

        const res = await fetch('/credenciales/regenerar', {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: JSON.stringify({
                id: String(credencialActiva.value.id),
                rol: credencialActiva.value.rol,
            }),
        });

        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
            mensajeAccion.value = {
                tipo: 'error',
                texto: data.msg || data.message || 'No fue posible regenerar la credencial.',
            };
            return;
        }

        credencialActiva.value = { ...data.credencial };
        qrDataUrl.value = await generarQr(data.credencial, 320);
        mensajeAccion.value = {
            tipo: 'ok',
            texto: data.msg || 'Firma verificada y credencial regenerada desde el servidor.',
        };
    } catch {
        mensajeAccion.value = {
            tipo: 'error',
            texto: 'Error de red al verificar la credencial con el servidor.',
        };
    } finally {
        regenerando.value = false;
    }
};

const cargarImagen = (src) =>
    new Promise((resolve) => {
        if (!src) {
            resolve(null);
            return;
        }
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });

const dibujarTextoMultilinea = (ctx, texto, x, y, maxWidth, lineHeight, maxLines = 2) => {
    const palabras = String(texto || '').split(/\s+/).filter(Boolean);
    const lineas = [];
    let actual = '';

    for (const palabra of palabras) {
        const prueba = actual ? `${actual} ${palabra}` : palabra;
        if (ctx.measureText(prueba).width <= maxWidth) {
            actual = prueba;
        } else {
            if (actual) lineas.push(actual);
            actual = palabra;
        }
    }
    if (actual) lineas.push(actual);

    const visibles = lineas.slice(0, maxLines);
    visibles.forEach((linea, idx) => {
        ctx.fillText(linea, x, y + idx * lineHeight, maxWidth);
    });
};

const colorAcentoRol = (rol) => {
    if (rol === 'Alumno') return '#006A6A';
    if (rol === 'Tutor') return '#9F6D00';
    return '#962315';
};

const dispararDescargaPng = (dataUrl, nombreArchivo) => {
    const enlace = document.createElement('a');
    enlace.href = dataUrl;
    enlace.download = nombreArchivo;
    document.body.appendChild(enlace);
    enlace.click();
    document.body.removeChild(enlace);
};

/**
 * Descarga una credencial PNG legible en alta resolución (frente y reverso lado a lado)
 * con QR de alto contraste y zona de silencio real escaneable por lectores ópticos.
 */
const descargarCredencialPng = async () => {
    if (!credencialActiva.value || descargando.value) return;
    descargando.value = true;
    mensajeAccion.value = null;

    try {
        const item = credencialActiva.value;
        const acento = colorAcentoRol(item.rol);
        const qrHighRes = await generarQr(item, 440);
        const [imgQr, imgLogo, imgFoto] = await Promise.all([
            cargarImagen(qrHighRes),
            cargarImagen('/isotipo-cam.svg'),
            cargarImagen(item.foto_url),
        ]);

        const cardW = 540;
        const cardH = 856;
        const gap = 48;
        const pad = 40;
        const canvas = document.createElement('canvas');
        canvas.width = pad * 2 + cardW * 2 + gap;
        canvas.height = pad * 2 + cardH;

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            throw new Error('Canvas no disponible');
        }

        // Fondo hoja limpia Papel Amate
        ctx.fillStyle = '#F5EFE4';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        const dibujarMarcoTarjeta = (x, y) => {
            ctx.fillStyle = '#FFF8F5';
            ctx.fillRect(x, y, cardW, cardH);
            ctx.strokeStyle = '#E0BFB9';
            ctx.lineWidth = 3;
            ctx.strokeRect(x, y, cardW, cardH);
            ctx.fillStyle = acento;
            ctx.fillRect(x, y, cardW, 14);
        };

        // ---- CARA FRONTAL ----
        const fx = pad;
        const fy = pad;
        dibujarMarcoTarjeta(fx, fy);

        ctx.fillStyle = '#231A14';
        ctx.fillRect(fx, fy + 14, cardW, 136);
        ctx.fillStyle = '#D99B26';
        ctx.fillRect(fx, fy + 150, cardW, 6);

        if (imgLogo) {
            ctx.drawImage(imgLogo, fx + 28, fy + 38, 86, 86);
        }

        ctx.fillStyle = '#FFF8F5';
        ctx.font = 'bold 21px "Segoe UI", sans-serif';
        ctx.textAlign = 'left';
        ctx.fillText('CENTRO DE ATENCIÓN MÚLTIPLE #48', fx + 130, fy + 68, cardW - 150);
        ctx.fillStyle = '#9FF1F0';
        ctx.font = 'bold 20px "Segoe UI", sans-serif';
        ctx.fillText('TONALPOUHQUI', fx + 130, fy + 98, cardW - 150);
        ctx.fillStyle = '#FFDEAE';
        ctx.font = '600 15px "Segoe UI", sans-serif';
        ctx.fillText('NANCHITAL, VERACRUZ', fx + 130, fy + 124, cardW - 150);

        // Marco de fotografía
        const photoW = 200;
        const photoH = 228;
        const photoX = fx + (cardW - photoW) / 2;
        const photoY = fy + 195;
        ctx.fillStyle = '#FFF8F5';
        ctx.fillRect(photoX, photoY, photoW, photoH);
        if (imgFoto) {
            ctx.drawImage(imgFoto, photoX, photoY, photoW, photoH);
        } else {
            ctx.fillStyle = '#745B56';
            ctx.font = 'bold 18px "Segoe UI", sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('SIN FOTO', fx + cardW / 2, photoY + photoH / 2 + 6);
        }
        ctx.strokeStyle = '#231A14';
        ctx.lineWidth = 4;
        ctx.strokeRect(photoX, photoY, photoW, photoH);

        // Nombre del titular
        ctx.fillStyle = '#231A14';
        ctx.font = 'bold 26px "Segoe UI", sans-serif';
        ctx.textAlign = 'center';
        dibujarTextoMultilinea(ctx, String(item.nombre_completo || '').toUpperCase(), fx + cardW / 2, fy + 480, cardW - 60, 34, 2);

        if (item.subtitulo) {
            ctx.fillStyle = '#59413D';
            ctx.font = '600 18px "Segoe UI", sans-serif';
            ctx.fillText(String(item.subtitulo), fx + cardW / 2, fy + 558, cardW - 60);
        }

        // Matrícula / ID con ceros iniciales preservados
        ctx.fillStyle = '#E6F8F7';
        ctx.fillRect(fx + 80, fy + 590, cardW - 160, 56);
        ctx.strokeStyle = '#67B8B8';
        ctx.lineWidth = 2;
        ctx.strokeRect(fx + 80, fy + 590, cardW - 160, 56);
        ctx.fillStyle = '#004F50';
        ctx.font = 'bold 17px "Segoe UI", sans-serif';
        ctx.fillText(`MATRÍCULA / ID: ${item.id}`, fx + cardW / 2, fy + 625, cardW - 180);

        // Etiqueta de rol
        ctx.fillStyle = acento;
        ctx.fillRect(fx + 145, fy + 675, cardW - 290, 52);
        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 20px "Segoe UI", sans-serif';
        ctx.fillText(String(item.etiqueta_rol || item.rol).toUpperCase(), fx + cardW / 2, fy + 708);

        // Pie frente
        ctx.fillStyle = '#231A14';
        ctx.fillRect(fx, fy + cardH - 64, cardW, 64);
        ctx.fillStyle = '#D99B26';
        ctx.fillRect(fx, fy + cardH - 66, cardW, 4);
        ctx.fillStyle = '#F5EFE4';
        ctx.font = 'bold 15px "Segoe UI", sans-serif';
        ctx.textAlign = 'left';
        ctx.fillText(props.cicloEscolar.toUpperCase(), fx + 24, fy + cardH - 26);
        ctx.fillStyle = '#FFDEAE';
        ctx.textAlign = 'right';
        ctx.fillText('FAMILYLOCK', fx + cardW - 24, fy + cardH - 26);

        // ---- CARA POSTERIOR (REVERSO CON QR ESCANEABLE) ----
        const bx = pad + cardW + gap;
        const by = pad;
        dibujarMarcoTarjeta(bx, by);

        ctx.fillStyle = '#231A14';
        ctx.fillRect(bx, by + 14, cardW, 114);
        ctx.fillStyle = '#D99B26';
        ctx.fillRect(bx, by + 128, cardW, 6);

        if (imgLogo) {
            ctx.drawImage(imgLogo, bx + 26, by + 34, 68, 68);
        }

        ctx.fillStyle = '#FFF8F5';
        ctx.font = 'bold 19px "Segoe UI", sans-serif';
        ctx.textAlign = 'left';
        ctx.fillText('CAM #48 TONALPOUHQUI', bx + 110, by + 64);
        ctx.fillStyle = '#9FF1F0';
        ctx.font = 'bold 15px "Segoe UI", sans-serif';
        ctx.fillText('IDENTIFICACIÓN Y CONTROL DE ACCESO', bx + 110, by + 92);

        // Caja blanca amplia de alto contraste para el QR (zona de silencio garantizada)
        const qrBoxSize = 376;
        const qrBoxX = bx + (cardW - qrBoxSize) / 2;
        const qrBoxY = by + 178;
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(qrBoxX, qrBoxY, qrBoxSize, qrBoxSize);
        ctx.strokeStyle = '#231A14';
        ctx.lineWidth = 4;
        ctx.strokeRect(qrBoxX, qrBoxY, qrBoxSize, qrBoxSize);

        if (imgQr) {
            ctx.drawImage(imgQr, qrBoxX + 18, qrBoxY + 18, qrBoxSize - 36, qrBoxSize - 36);
        }

        ctx.fillStyle = '#231A14';
        ctx.font = 'bold 22px "Segoe UI", sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('ACCESO DIGITAL ESCOLAR', bx + cardW / 2, by + 602);

        ctx.fillStyle = '#59413D';
        ctx.font = '500 16px "Segoe UI", sans-serif';
        ctx.fillText('Presenta este código en el lector óptico de', bx + cardW / 2, by + 636);
        ctx.fillText('FamilyLock para validar tu ingreso al plantel.', bx + cardW / 2, by + 660);

        ctx.fillStyle = '#F5EFE4';
        ctx.fillRect(bx + 90, by + 694, cardW - 180, 44);
        ctx.strokeStyle = '#E0BFB9';
        ctx.lineWidth = 2;
        ctx.strokeRect(bx + 90, by + 694, cardW - 180, 44);
        ctx.fillStyle = '#231A14';
        ctx.font = 'bold 16px Consolas, monospace';
        ctx.fillText(`TITULAR: ${item.id} · ${item.rol}`, bx + cardW / 2, by + 722);

        // Pie reverso
        ctx.fillStyle = '#231A14';
        ctx.fillRect(bx, by + cardH - 64, cardW, 64);
        ctx.fillStyle = '#D99B26';
        ctx.fillRect(bx, by + cardH - 66, cardW, 4);
        ctx.fillStyle = '#F5EFE4';
        ctx.font = 'bold 14px "Segoe UI", sans-serif';
        ctx.textAlign = 'left';
        ctx.fillText('DOCUMENTO OFICIAL INTRANSFERIBLE', bx + 24, by + cardH - 26);
        ctx.fillStyle = '#FFDEAE';
        ctx.textAlign = 'right';
        ctx.fillText(props.cicloEscolar.toUpperCase(), bx + cardW - 24, by + cardH - 26);

        const safeId = String(item.id).replace(/[^a-zA-Z0-9_-]/g, '_');
        dispararDescargaPng(canvas.toDataURL('image/png'), `credencial-${item.rol.toLowerCase()}-${safeId}.png`);

        mensajeAccion.value = {
            tipo: 'ok',
            texto: 'Credencial PNG descargada (frente y reverso con QR escaneable).',
        };
    } catch {
        mensajeAccion.value = {
            tipo: 'error',
            texto: 'No se pudo generar la descarga PNG de la credencial.',
        };
    } finally {
        descargando.value = false;
    }
};

const descargarSoloQrPng = async () => {
    if (!credencialActiva.value) return;
    const item = credencialActiva.value;
    const qrHighRes = await generarQr(item, 480);
    const safeId = String(item.id).replace(/[^a-zA-Z0-9_-]/g, '_');
    dispararDescargaPng(qrHighRes, `qr-${item.rol.toLowerCase()}-${safeId}.png`);
    mensajeAccion.value = {
        tipo: 'ok',
        texto: 'Imagen QR PNG descargada lista para escaneo.',
    };
};
</script>

<template>
    <div @keydown.escape="cerrarVistaPrevia(); modoImpresionMasiva = false">
        <Head title="Credenciales QR" />

        <AppShell>
            <!-- Espacio de trabajo normal -->
            <div v-show="!modoImpresionMasiva" class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto no-print">
                <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 class="font-display font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tracking-tight">
                            Credenciales <span class="text-gradient-primary">Institucionales</span>
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                            Tarjetas institucionales CR80 doble cara con código QR firmado y compatible con credenciales anteriores.
                        </p>
                    </div>

                    <button
                        v-if="puedeImprimir"
                        type="button"
                        class="btn-premium self-start sm:self-auto"
                        :disabled="listaFiltrada.length === 0"
                        @click="prepararImpresionMasiva"
                    >
                        <AppIcon name="printer" size="w-4 h-4" />
                        <span>Imprimir {{ listaFiltrada.length }} tarjetas</span>
                    </button>
                </div>

                <!-- Filtros y búsqueda -->
                <div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            :class="filtro === 'alumnos' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                            @click="filtro = 'alumnos'"
                        >
                            Alumnos ({{ alumnos.length }})
                        </button>
                        <button
                            type="button"
                            :class="filtro === 'tutores' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                            @click="filtro = 'tutores'"
                        >
                            Tutores ({{ tutores.length }})
                        </button>
                        <button
                            v-if="puedeVerPersonal"
                            type="button"
                            :class="filtro === 'personal' ? 'filter-chip filter-chip-active' : 'filter-chip'"
                            @click="filtro = 'personal'"
                        >
                            Personal ({{ personal.length }})
                        </button>
                    </div>

                    <div class="relative w-full md:w-80">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <AppIcon name="search" size="w-4 h-4" />
                        </span>
                        <input
                            v-model="busqueda"
                            type="search"
                            aria-label="Buscar credencial por ID o nombre"
                            placeholder="Buscar por ID o nombre..."
                            class="input-premium w-full pl-10 pr-4 py-2 text-xs"
                        />
                    </div>
                </div>

                <!-- Catálogo de tarjetas -->
                <div v-auto-animate class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <article
                        v-for="item in listaFiltrada"
                        :key="`${item.rol}-${item.id}`"
                        class="premium-card p-5 flex items-center justify-between gap-4"
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-11 h-11 rounded-2xl overflow-hidden bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center shrink-0">
                                <img
                                    v-if="item.foto_url"
                                    :src="item.foto_url"
                                    :alt="item.nombre_completo"
                                    class="w-full h-full object-cover"
                                />
                                <span v-else class="font-display font-black text-sm text-[#006A6A] dark:text-[#9FF1F0]">
                                    {{ item.nombre_completo?.charAt(0) || 'C' }}
                                </span>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-[#006A6A] dark:text-[#9FF1F0]">{{ item.id }}</span>
                                    <span
                                        class="badge text-[10px]"
                                        :class="{
                                            'badge-blue': item.rol === 'Alumno',
                                            'badge-amber': item.rol === 'Tutor',
                                            'badge-slate': item.rol === 'Docente',
                                        }"
                                    >
                                        {{ item.etiqueta_rol }}
                                    </span>
                                </div>
                                <p class="font-bold text-slate-900 dark:text-white text-xs uppercase truncate mt-1">
                                    {{ item.nombre_completo }}
                                </p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                    {{ item.subtitulo }}
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="btn-secondary text-xs shrink-0"
                            @click="abrirVistaPrevia(item)"
                        >
                            <AppIcon name="id-card" size="w-4 h-4" />
                            <span>Ver QR</span>
                        </button>
                    </article>
                </div>

                <div v-if="listaFiltrada.length === 0" class="premium-card-static p-10 text-center">
                    <p class="font-bold text-slate-700 dark:text-slate-200">No hay credenciales para mostrar</p>
                    <p class="text-xs text-slate-500 mt-1">Ajusta el filtro o registra personas activas en el padrón.</p>
                </div>
            </div>

            <!-- Hoja de impresión masiva doble cara A4 -->
            <div v-if="modoImpresionMasiva" class="p-4 sm:p-6 max-w-6xl mx-auto">
                <div class="mb-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4 no-print">
                    <div>
                        <h2 class="font-display font-black text-lg text-slate-900 dark:text-white">
                            Impresión Masiva Doble Cara (CR80 en A4)
                        </h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ listaFiltrada.length }} credenciales listas en cuadrícula 3 x 3 (53.98 x 85.60 mm).
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="inline-flex p-1 rounded-xl bg-slate-200/80 dark:bg-slate-800 text-xs font-bold">
                            <button
                                type="button"
                                class="px-3 py-1.5 rounded-lg transition-all"
                                :class="tipoImpresionMasiva === 'ambas' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                @click="tipoImpresionMasiva = 'ambas'"
                            >
                                Frentes y Reversos
                            </button>
                            <button
                                type="button"
                                class="px-3 py-1.5 rounded-lg transition-all"
                                :class="tipoImpresionMasiva === 'frentes' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                @click="tipoImpresionMasiva = 'frentes'"
                            >
                                Solo Frentes
                            </button>
                            <button
                                type="button"
                                class="px-3 py-1.5 rounded-lg transition-all"
                                :class="tipoImpresionMasiva === 'reversos' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-600 dark:text-slate-300'"
                                @click="tipoImpresionMasiva = 'reversos'"
                            >
                                Solo Reversos
                            </button>
                        </div>

                        <button type="button" class="btn-secondary text-xs" @click="modoImpresionMasiva = false">
                            Volver al catálogo
                        </button>
                        <button type="button" class="btn-premium text-xs" @click="imprimir">
                            <AppIcon name="printer" size="w-4 h-4" />
                            <span>Imprimir en A4</span>
                        </button>
                    </div>
                </div>

                <!-- Frentes -->
                <div
                    v-if="tipoImpresionMasiva === 'ambas' || tipoImpresionMasiva === 'frentes'"
                    class="mb-10 print:mb-0"
                    :class="{ 'page-break': tipoImpresionMasiva === 'ambas' }"
                >
                    <h3 class="text-xs font-black uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-4 no-print">
                        Frentes (Identidad y Fotografía)
                    </h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 justify-items-center print:block">
                        <CredencialCard
                            v-for="item in listaFiltrada"
                            :key="`mass-frente-${item.rol}-${item.id}`"
                            :item="item"
                            :qr-src="qrMasivo[`${item.rol}:${item.id}`]"
                            :ciclo="cicloEscolar"
                            mode="frente"
                            :is-mass-print="true"
                        />
                    </div>
                </div>

                <!-- Reversos -->
                <div v-if="tipoImpresionMasiva === 'ambas' || tipoImpresionMasiva === 'reversos'" class="mb-10 print:mb-0">
                    <h3 class="text-xs font-black uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-4 no-print">
                        Reversos (Códigos QR Firmados)
                    </h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 justify-items-center print:block">
                        <CredencialCard
                            v-for="item in listaFiltrada"
                            :key="`mass-reverso-${item.rol}-${item.id}`"
                            :item="item"
                            :qr-src="qrMasivo[`${item.rol}:${item.id}`]"
                            :ciclo="cicloEscolar"
                            mode="reverso"
                            :is-mass-print="true"
                        />
                    </div>
                </div>
            </div>
        </AppShell>

        <!-- Modal vista previa individual 3D CR80 + descarga + regeneración -->
        <div
            v-if="credencialActiva"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Vista previa de credencial QR"
        >
            <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-md no-print" @click="cerrarVistaPrevia"></div>

            <div class="relative w-full max-w-lg max-h-[92vh] overflow-y-auto bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-white/10 z-10 p-5 sm:p-6 no-print space-y-4">
                <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100 dark:border-white/[0.08]">
                    <div>
                        <h3 class="font-display font-black text-base text-slate-900 dark:text-white">
                            Vista Previa de Credencial
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Estándar CR80 doble cara · Perfil QR: <span class="font-mono font-bold">{{ credencialActiva.rol }}</span>
                        </p>
                    </div>
                    <button type="button" class="btn-icon" aria-label="Cerrar" @click="cerrarVistaPrevia">
                        <AppIcon name="x" size="w-5 h-5" />
                    </button>
                </div>

                <!-- Control de giro 3D -->
                <div class="py-2 px-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-white/10 flex items-center justify-between gap-2">
                    <span
                        class="badge text-[10px]"
                        :class="isCardFlipped ? 'badge-amber' : 'badge-blue'"
                    >
                        <AppIcon :name="isCardFlipped ? 'qr' : 'user'" size="w-3.5 h-3.5" />
                        <span>{{ isCardFlipped ? 'Cara Posterior (QR)' : 'Cara Frontal' }}</span>
                    </span>

                    <button type="button" class="btn-secondary text-xs py-1.5" @click="isCardFlipped = !isCardFlipped">
                        <AppIcon name="refresh" size="w-3.5 h-3.5" />
                        <span>Girar credencial</span>
                    </button>
                </div>

                <!-- Tarjeta interactiva 3D -->
                <div class="flex flex-col items-center gap-2.5">
                    <CredencialCard
                        :item="credencialActiva"
                        :qr-src="qrDataUrl"
                        :ciclo="cicloEscolar"
                        :is-flipped="isCardFlipped"
                        mode="interactive"
                        @update:is-flipped="isCardFlipped = $event"
                    />
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#59413D] dark:text-[#CBBAB2] hover:text-[#006A6A] dark:hover:text-[#9FF1F0] transition-colors cursor-pointer"
                        @click="isCardFlipped = !isCardFlipped"
                    >
                        <AppIcon name="refresh" size="w-3.5 h-3.5" />
                        <span>Haz clic en la credencial para girarla</span>
                    </button>
                </div>

                <!-- Mensaje de estado de regeneración o descarga -->
                <div
                    v-if="mensajeAccion"
                    role="status"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-semibold border"
                    :class="
                        mensajeAccion.tipo === 'ok'
                            ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-800 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30'
                            : 'bg-rose-50 dark:bg-rose-500/15 text-rose-800 dark:text-rose-300 border-rose-200 dark:border-rose-500/30'
                    "
                >
                    {{ mensajeAccion.texto }}
                </div>

                <!-- Selector modo impresión individual -->
                <div class="pt-2 border-t border-slate-100 dark:border-white/[0.08] space-y-2">
                    <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                        <span class="font-bold uppercase tracking-wider">Impresión CR80 (53.98 x 85.60 mm)</span>
                    </div>
                    <div class="grid grid-cols-3 gap-1.5 p-1 rounded-xl bg-slate-100 dark:bg-slate-800 text-xs font-bold">
                        <button
                            type="button"
                            class="py-1.5 rounded-lg transition-all"
                            :class="modoImpresionIndividual === 'ambas' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500'"
                            @click="modoImpresionIndividual = 'ambas'"
                        >
                            Ambas Caras
                        </button>
                        <button
                            type="button"
                            class="py-1.5 rounded-lg transition-all"
                            :class="modoImpresionIndividual === 'frente' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500'"
                            @click="modoImpresionIndividual = 'frente'"
                        >
                            Solo Frente
                        </button>
                        <button
                            type="button"
                            class="py-1.5 rounded-lg transition-all"
                            :class="modoImpresionIndividual === 'reverso' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500'"
                            @click="modoImpresionIndividual = 'reverso'"
                        >
                            Solo Reverso
                        </button>
                    </div>
                </div>

                <!-- Acciones: Regenerar, Descargar PNG, Solo QR, Imprimir -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                    <button
                        type="button"
                        class="btn-secondary text-xs justify-center"
                        :disabled="descargando"
                        @click="descargarCredencialPng"
                    >
                        <AppIcon name="download" size="w-4 h-4" />
                        <span>{{ descargando ? 'Generando PNG...' : 'Descargar credencial PNG' }}</span>
                    </button>

                    <button
                        type="button"
                        class="btn-secondary text-xs justify-center"
                        @click="descargarSoloQrPng"
                    >
                        <AppIcon name="qr" size="w-4 h-4" />
                        <span>Descargar solo QR PNG</span>
                    </button>

                    <button
                        v-if="puedeRegenerar"
                        type="button"
                        class="btn-secondary text-xs justify-center"
                        :disabled="regenerando"
                        @click="regenerarCredencial"
                    >
                        <AppIcon name="refresh" size="w-4 h-4" />
                        <span>{{ regenerando ? 'Verificando...' : 'Regenerar firma QR' }}</span>
                    </button>

                    <button
                        v-if="puedeImprimir"
                        type="button"
                        class="btn-premium text-xs justify-center"
                        @click="imprimir"
                    >
                        <AppIcon name="printer" size="w-4 h-4" />
                        <span>Imprimir tarjeta</span>
                    </button>
                </div>
            </div>

            <!-- Shell plano exclusivo para impresión individual CR80 -->
            <div class="hidden print:block print:fixed print:inset-0 print:m-0 print:p-0 print:bg-white z-[9999]">
                <template v-if="modoImpresionIndividual === 'ambas'">
                    <div class="print:block page-break">
                        <CredencialCard :item="credencialActiva" :qr-src="qrDataUrl" :ciclo="cicloEscolar" mode="frente" />
                    </div>
                    <div class="print:block">
                        <CredencialCard :item="credencialActiva" :qr-src="qrDataUrl" :ciclo="cicloEscolar" mode="reverso" />
                    </div>
                </template>
                <template v-else-if="modoImpresionIndividual === 'frente'">
                    <div class="print:block">
                        <CredencialCard :item="credencialActiva" :qr-src="qrDataUrl" :ciclo="cicloEscolar" mode="frente" />
                    </div>
                </template>
                <template v-else>
                    <div class="print:block">
                        <CredencialCard :item="credencialActiva" :qr-src="qrDataUrl" :ciclo="cicloEscolar" mode="reverso" />
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>

<style>
@media print {
    .no-print {
        display: none !important;
    }
    body {
        background-color: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    @page {
        size: A4 portrait;
        margin: 8mm 6mm;
    }
    .page-break {
        page-break-after: always !important;
        break-after: page !important;
    }
}
</style>
