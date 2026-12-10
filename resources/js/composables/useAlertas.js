import { readonly, ref } from 'vue';

const MAX_ALERTAS = 4;
const VENTANA_DEDUPLICACION_MS = 1400;

const DURACION_POR_TIPO = {
    success: 4600,
    info: 4600,
    warning: 5600,
    error: 6500,
};

const TITULO_POR_TIPO = {
    success: 'Operación completada',
    info: 'Aviso del sistema',
    warning: 'Atención',
    error: 'No se pudo completar',
};

const alertas = ref([]);
let secuenciaId = 0;
let ultimaFirma = '';
let ultimaMarca = 0;

function normalizarTipo(tipo) {
    if (tipo === 'success' || tipo === 'error' || tipo === 'warning' || tipo === 'info') {
        return tipo;
    }

    return 'info';
}

export function cerrarAlerta(id) {
    alertas.value = alertas.value.filter((item) => item.id !== id);
}

export function limpiarAlertas() {
    alertas.value = [];
}

export function actualizarRestanteAlerta(id, restanteMs) {
    const idx = alertas.value.findIndex((item) => item.id === id);
    if (idx === -1) {
        return;
    }
    const restante = Math.max(0, Math.round(restanteMs));
    if (restante <= 50) {
        cerrarAlerta(id);
        return;
    }
    const copia = [...alertas.value];
    copia[idx] = { ...copia[idx], restanteMs: restante };
    alertas.value = copia;
}

function mostrarAlerta(opciones = {}) {
    const mensaje = String(opciones.mensaje ?? '').trim();
    if (!mensaje) {
        return null;
    }

    const tipo = normalizarTipo(opciones.tipo);
    const titulo = String(opciones.titulo ?? '').trim() || TITULO_POR_TIPO[tipo];
    const duracion =
        typeof opciones.duracion === 'number' ? opciones.duracion : DURACION_POR_TIPO[tipo];

    const ahora = Date.now();
    const firma = `${tipo}|${titulo}|${mensaje}`;
    if (firma === ultimaFirma && ahora - ultimaMarca < VENTANA_DEDUPLICACION_MS) {
        return null;
    }

    ultimaFirma = firma;
    ultimaMarca = ahora;

    const id = `alerta-${++secuenciaId}-${ahora}`;
    const nueva = {
        id,
        tipo,
        titulo,
        mensaje,
        duracion,
        restanteMs: duracion,
    };

    const lista = [...alertas.value, nueva];
    alertas.value = lista.length > MAX_ALERTAS ? lista.slice(lista.length - MAX_ALERTAS) : lista;

    return id;
}

export function useAlertas() {
    return {
        alertas: readonly(alertas),
        mostrarAlerta,
        cerrarAlerta,
        limpiarAlertas,
        exito: (mensaje, titulo = 'Operación completada', duracion) =>
            mostrarAlerta({ tipo: 'success', titulo, mensaje, duracion }),
        error: (mensaje, titulo = 'Error de validación', duracion) =>
            mostrarAlerta({ tipo: 'error', titulo, mensaje, duracion }),
        advertencia: (mensaje, titulo = 'Atención', duracion) =>
            mostrarAlerta({ tipo: 'warning', titulo, mensaje, duracion }),
        info: (mensaje, titulo = 'Aviso del sistema', duracion) =>
            mostrarAlerta({ tipo: 'info', titulo, mensaje, duracion }),
    };
}
