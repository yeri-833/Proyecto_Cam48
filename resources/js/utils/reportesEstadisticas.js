/**
 * Generador ejecutivo de reportes estadísticos institucionales (CAM #48 Tonalpouhqui).
 * Mantiene `exceljs` como carga diferida (lazy dynamic import) para no inflar el bundle principal.
 */

const COLORES = {
    navy: 'FF102944',
    sky: 'FF006894',
    skyBright: 'FF009FE3',
    slateHeader: 'FF1E293B',
    slateText: 'FF334155',
    slateMuted: 'FF64748B',
    border: 'FFCBD5E1',
    zebra: 'FFF8FAFC',
    white: 'FFFFFFFF',
    emeraldBg: 'FFDCFCE7',
    emeraldText: 'FF166534',
    amberBg: 'FFFEF3C7',
    amberText: 'FF92400E',
    roseBg: 'FFFFE4E6',
    roseText: 'FF9F1239',
    goldBg: 'FFFDE68A',
    silverBg: 'FFE2E8F0',
    bronzeBg: 'FFFFEDD5',
    totalBg: 'FFEFF6FF',
};

const BORDE_FINO = {
    top: { style: 'thin', color: { argb: COLORES.border } },
    left: { style: 'thin', color: { argb: COLORES.border } },
    bottom: { style: 'thin', color: { argb: COLORES.border } },
    right: { style: 'thin', color: { argb: COLORES.border } },
};

const BORDE_TOTAL = {
    top: { style: 'medium', color: { argb: COLORES.navy } },
    left: { style: 'thin', color: { argb: COLORES.border } },
    bottom: { style: 'double', color: { argb: COLORES.navy } },
    right: { style: 'thin', color: { argb: COLORES.border } },
};

/**
 * Convierte `/isotipo-cam.svg` en PNG base64 usando un canvas fuera de pantalla
 * para incrustarlo como imagen oficial en el encabezado del libro Excel.
 */
async function rasterizarIsotipoPng(size = 140) {
    if (typeof window === 'undefined') return null;

    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
            try {
                const canvas = document.createElement('canvas');
                canvas.width = size;
                canvas.height = size;
                const ctx = canvas.getContext('2d');
                if (!ctx) {
                    resolve(null);
                    return;
                }
                ctx.clearRect(0, 0, size, size);
                ctx.drawImage(img, 0, 0, size, size);
                resolve(canvas.toDataURL('image/png'));
            } catch {
                resolve(null);
            }
        };
        img.onerror = () => resolve(null);
        img.src = '/isotipo-cam.svg';
    });
}

function crearFolioReporte(ahora = new Date()) {
    const pad = (n) => String(n).padStart(2, '0');
    const fechaIso = `${ahora.getFullYear()}-${pad(ahora.getMonth() + 1)}-${pad(ahora.getDate())}`;
    const folio = `CAM48-EST-${ahora.getFullYear()}${pad(ahora.getMonth() + 1)}${pad(ahora.getDate())}`;
    const fechaLegible = ahora.toLocaleDateString('es-MX', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
    const horaLegible = ahora.toLocaleTimeString('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    });
    return { fechaIso, folio, fechaLegible, horaLegible };
}

function aplicarMembreteHoja(sheet, lastColLetter, titulo, subtitulo, metadatos, logoImageId, workbook) {
    sheet.mergeCells(`A1:${lastColLetter}1`);
    sheet.getRow(1).height = 28;
    const cellInst = sheet.getCell('A1');
    cellInst.value = 'CENTRO DE ATENCIÓN MÚLTIPLE #48 "TONALPOUHQUI" · EDUCACIÓN ESPECIAL';
    cellInst.font = { name: 'Calibri', size: 11, bold: true, color: { argb: 'FFE0F2FE' } };
    cellInst.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.navy } };
    cellInst.alignment = { vertical: 'middle', horizontal: 'center' };

    sheet.mergeCells(`A2:${lastColLetter}2`);
    sheet.getRow(2).height = 26;
    const cellTitle = sheet.getCell('A2');
    cellTitle.value = titulo;
    cellTitle.font = { name: 'Calibri', size: 15, bold: true, color: { argb: COLORES.white } };
    cellTitle.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.navy } };
    cellTitle.alignment = { vertical: 'middle', horizontal: 'center' };

    sheet.mergeCells(`A3:${lastColLetter}3`);
    sheet.getRow(3).height = 5;
    sheet.getCell('A3').fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.skyBright } };

    sheet.mergeCells(`A4:${lastColLetter}4`);
    sheet.getRow(4).height = 20;
    const cellMeta = sheet.getCell('A4');
    cellMeta.value = `${subtitulo}  |  Folio: ${metadatos.folio}  |  Emitido: ${metadatos.fechaLegible} ${metadatos.horaLegible}  |  Por: ${metadatos.emisor}`;
    cellMeta.font = { name: 'Calibri', size: 9.5, italic: true, color: { argb: COLORES.slateMuted } };
    cellMeta.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.zebra } };
    cellMeta.alignment = { vertical: 'middle', horizontal: 'center' };

    if (logoImageId !== null && workbook) {
        sheet.addImage(logoImageId, {
            tl: { col: 0.15, row: 0.15 },
            ext: { width: 46, height: 46 },
        });
    }

    sheet.addRow([]);
    sheet.getRow(5).height = 8;
}

function estilizarEncabezadoTabla(row) {
    row.height = 25;
    row.eachCell((cell) => {
        cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.white } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.slateHeader } };
        cell.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
        cell.border = BORDE_FINO;
    });
}

function configurarPaginaImpresion(sheet, orientacion = 'landscape') {
    sheet.pageSetup = {
        paperSize: 1, // Letter
        orientation: orientacion,
        fitToPage: true,
        fitToWidth: 1,
        fitToHeight: 0,
        margins: {
            left: 0.45,
            right: 0.45,
            top: 0.55,
            bottom: 0.55,
            header: 0.25,
            footer: 0.25,
        },
    };
    sheet.headerFooter = {
        oddFooter: '&LFamillyLock CAM #48 · Uso Institucional Confidencial&RPágina &P de &N',
    };
}

/**
 * Captura un canvas Chart.js con fondo blanco nítido (ideal para Excel y PDF en modo claro).
 */
export function capturarGraficaConFondoBlanco(canvasEl) {
    if (!canvasEl || typeof canvasEl.width !== 'number' || canvasEl.width === 0 || canvasEl.height === 0) {
        return null;
    }
    try {
        const out = document.createElement('canvas');
        out.width = canvasEl.width;
        out.height = canvasEl.height;
        const ctx = out.getContext('2d');
        if (!ctx) return null;
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, out.width, out.height);
        ctx.drawImage(canvasEl, 0, 0);
        return out.toDataURL('image/png', 1.0);
    } catch {
        return null;
    }
}

export async function generarExcelEjecutivo({
    kpis,
    graficaDias = [],
    graficaRoles = [],
    participacionEventos = [],
    rankingTutores = [],
    periodoLabel = 'últimas 7 jornadas con actividad',
    emisorNombre = 'Dirección Escolar',
    emisorRol = 'Director',
    barChartImg = null,
    doughnutChartImg = null,
    onProgress = () => {},
}) {
    onProgress(0.12);

    const modulo = await import('exceljs');
    const ExcelJS = modulo?.default?.Workbook
        ? modulo.default
        : modulo?.Workbook
          ? modulo
          : globalThis.ExcelJS;

    if (!ExcelJS?.Workbook) {
        throw new Error('Módulo ExcelJS no disponible en este navegador.');
    }

    onProgress(0.32);

    const meta = crearFolioReporte(new Date());
    const emisor = `${emisorNombre} (${emisorRol})`;
    const metadatos = { ...meta, emisor };

    const workbook = new ExcelJS.Workbook();
    workbook.creator = `FamilyLock CAM #48 · ${emisor}`;
    workbook.lastModifiedBy = emisor;
    workbook.created = new Date();
    workbook.modified = new Date();
    workbook.properties.date1904 = false;

    const logoBase64 = await rasterizarIsotipoPng(140);
    const logoImageId = logoBase64
        ? workbook.addImage({ base64: logoBase64, extension: 'png' })
        : null;

    onProgress(0.46);

    // =========================================================================
    // HOJA 1: RESUMEN EJECUTIVO (KPIs + Distribución por Rol + Gráficas HD)
    // =========================================================================
    const hojaResumen = workbook.addWorksheet('Resumen Ejecutivo', {
        views: [{ showGridLines: false }],
    });
    hojaResumen.columns = [
        { width: 6 },
        { width: 34 },
        { width: 18 },
        { width: 18 },
        { width: 22 },
        { width: 24 },
    ];
    aplicarMembreteHoja(
        hojaResumen,
        'F',
        'REPORTE EJECUTIVO DE ASISTENCIA Y ANÁLISIS',
        `Periodo analizado: ${periodoLabel}`,
        metadatos,
        logoImageId,
        workbook
    );

    // Sección KPIs
    hojaResumen.mergeCells('A6:F6');
    const secKpi = hojaResumen.getCell('A6');
    secKpi.value = '1. INDICADORES CLAVE DE OPERACIÓN ESCOLAR';
    secKpi.font = { name: 'Calibri', size: 11, bold: true, color: { argb: COLORES.navy } };
    secKpi.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.totalBg } };
    secKpi.alignment = { vertical: 'middle', horizontal: 'left', indent: 1 };
    hojaResumen.getRow(6).height = 22;

    const hdrKpi = hojaResumen.addRow(['#', 'Indicador Institucional', 'Valor Actual', 'Unidad', 'Referencia', 'Estado']);
    estilizarEncabezadoTabla(hdrKpi);

    const kpiFilas = [
        [1, 'Días escolares con actividad', Number(kpis?.diasActivos ?? 0), 'Jornadas', 'Ciclo vigente', 'Activo'],
        [2, 'Asistencia promedio hoy', Number(kpis?.promedioAsistenciaHoy ?? 0) / 100, '%', `${kpis?.asistenciasHoy ?? 0} de ${kpis?.totalAlumnos ?? 0} alumnos`, (kpis?.promedioAsistenciaHoy ?? 0) >= 80 ? 'Óptimo' : 'Seguimiento'],
        [3, 'Alumnos activos en padrón', Number(kpis?.totalAlumnos ?? 0), 'Alumnos', 'Matrícula vigente', 'Vigente'],
        [4, 'Asistencias de alumnos hoy', Number(kpis?.asistenciasHoy ?? 0), 'Registros', 'Pase QR / Manual', 'Hoy'],
        [5, 'Tutores sin alumno vinculado', Number(kpis?.tutoresInactivos ?? 0), 'Tutores', 'Pendientes de vínculo', (kpis?.tutoresInactivos ?? 0) === 0 ? 'Al día' : 'Por atender'],
        [6, 'Total de perfiles autorizados', Number(kpis?.totalRegistros ?? 0), 'Personas', 'Alumnos, tutores y personal', 'Autorizado'],
    ];

    kpiFilas.forEach((datos, i) => {
        const row = hojaResumen.addRow(datos);
        row.height = 21;
        row.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, color: { argb: COLORES.slateText } };
            cell.border = BORDE_FINO;
            if (i % 2 === 1) {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.zebra } };
            }
            if (colNumber === 1 || colNumber === 4 || colNumber === 6) {
                cell.alignment = { vertical: 'middle', horizontal: 'center' };
            } else if (colNumber === 3) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.font = { name: 'Calibri', size: 11, bold: true, color: { argb: COLORES.navy } };
                cell.numFmt = datos[3] === '%' ? '0.0%' : '#,##0';
            } else {
                cell.alignment = { vertical: 'middle', horizontal: 'left' };
            }
        });
        const estCell = row.getCell(6);
        if (datos[5] === 'Óptimo' || datos[5] === 'Al día') {
            estCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.emeraldBg } };
            estCell.font = { name: 'Calibri', size: 10, bold: true, color: { argb: COLORES.emeraldText } };
        } else if (datos[5] === 'Por atender' || datos[5] === 'Seguimiento') {
            estCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.amberBg } };
            estCell.font = { name: 'Calibri', size: 10, bold: true, color: { argb: COLORES.amberText } };
        }
    });

    hojaResumen.addRow([]);

    // Sección Distribución por Rol con fórmulas %
    const startRolSection = hojaResumen.lastRow.number + 1;
    hojaResumen.mergeCells(`A${startRolSection}:F${startRolSection}`);
    const secRol = hojaResumen.getCell(`A${startRolSection}`);
    secRol.value = '2. DISTRIBUCIÓN DEL PADRÓN POR ROL AUTORIZADO';
    secRol.font = { name: 'Calibri', size: 11, bold: true, color: { argb: COLORES.navy } };
    secRol.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.totalBg } };
    secRol.alignment = { vertical: 'middle', horizontal: 'left', indent: 1 };
    hojaResumen.getRow(startRolSection).height = 22;

    const hdrRol = hojaResumen.addRow(['#', 'Rol Institucional', 'Registros', 'Participación', 'Alcance', 'Observación']);
    estilizarEncabezadoTabla(hdrRol);

    const firstRolRow = hojaResumen.lastRow.number + 1;
    const lastRolRow = firstRolRow + Math.max(0, graficaRoles.length - 1);
    const totalRolRow = lastRolRow + 1;

    graficaRoles.forEach((rol, idx) => {
        const filaNum = firstRolRow + idx;
        const row = hojaResumen.addRow([
            idx + 1,
            rol.tipo,
            Number(rol.total ?? 0),
            { formula: `IF(C${totalRolRow}>0,C${filaNum}/$C$${totalRolRow},0)` },
            'Padrón activo CAM #48',
            rol.tipo === 'Alumnos' ? 'Sujetos de pase diario' : rol.tipo === 'Tutores' ? 'Contactos y juntas' : 'Personal escolar',
        ]);
        row.height = 20;
        row.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, color: { argb: COLORES.slateText } };
            cell.border = BORDE_FINO;
            if (idx % 2 === 1) {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.zebra } };
            }
            if (colNumber === 1) cell.alignment = { vertical: 'middle', horizontal: 'center' };
            if (colNumber === 3) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '#,##0';
                cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.navy } };
            }
            if (colNumber === 4) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '0.0%';
                cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.sky } };
            }
        });
    });

    if (graficaRoles.length > 0) {
        const totRow = hojaResumen.addRow([
            '',
            'TOTAL AUTORIZADO',
            { formula: `SUM(C${firstRolRow}:C${lastRolRow})` },
            { formula: `SUM(D${firstRolRow}:D${lastRolRow})` },
            '100% del padrón visible',
            '',
        ]);
        totRow.height = 23;
        totRow.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.navy } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.totalBg } };
            cell.border = BORDE_TOTAL;
            if (colNumber === 3) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '#,##0';
            } else if (colNumber === 4) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '0.0%';
            }
        });
    }

    // Incrustar capturas HD de las gráficas Chart.js debajo de las tablas
    if (barChartImg || doughnutChartImg) {
        hojaResumen.addRow([]);
        const chartHeaderRow = hojaResumen.lastRow.number + 1;
        hojaResumen.mergeCells(`A${chartHeaderRow}:F${chartHeaderRow}`);
        const secChart = hojaResumen.getCell(`A${chartHeaderRow}`);
        secChart.value = '3. VISUALIZACIÓN GRÁFICA DEL PERIODO';
        secChart.font = { name: 'Calibri', size: 11, bold: true, color: { argb: COLORES.navy } };
        secChart.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.totalBg } };
        secChart.alignment = { vertical: 'middle', horizontal: 'left', indent: 1 };
        hojaResumen.getRow(chartHeaderRow).height = 22;

        const imgStartRow = chartHeaderRow + 0.5;
        if (barChartImg) {
            const barId = workbook.addImage({ base64: barChartImg, extension: 'png' });
            hojaResumen.addImage(barId, {
                tl: { col: 0.1, row: imgStartRow },
                ext: { width: 470, height: 240 },
            });
        }
        if (doughnutChartImg) {
            const donutId = workbook.addImage({ base64: doughnutChartImg, extension: 'png' });
            hojaResumen.addImage(donutId, {
                tl: { col: 3.7, row: imgStartRow },
                ext: { width: 280, height: 240 },
            });
        }
    }

    configurarPaginaImpresion(hojaResumen, 'landscape');
    onProgress(0.62);

    // =========================================================================
    // HOJA 2: ACCESOS POR JORNADA (Serie histórica + fórmulas)
    // =========================================================================
    const hojaDias = workbook.addWorksheet('Accesos por Jornada', {
        views: [{ state: 'frozen', ySplit: 6, showGridLines: false }],
    });
    hojaDias.columns = [
        { width: 8 },
        { width: 16 },
        { width: 18 },
        { width: 24 },
        { width: 20 },
    ];
    aplicarMembreteHoja(
        hojaDias,
        'E',
        'SERIE HISTÓRICA DE ACCESOS POR JORNADA',
        `Periodo: ${periodoLabel}`,
        metadatos,
        logoImageId,
        workbook
    );

    const hdrDias = hojaDias.addRow(['#', 'Día', 'Fecha Escolar', 'Accesos Registrados', 'Participación']);
    estilizarEncabezadoTabla(hdrDias);
    hojaDias.autoFilter = 'A6:E6';

    const firstDiaRow = 7;
    const lastDiaRow = firstDiaRow + Math.max(0, graficaDias.length - 1);
    const totalDiaRow = lastDiaRow + 1;

    graficaDias.forEach((d, idx) => {
        const filaNum = firstDiaRow + idx;
        const row = hojaDias.addRow([
            idx + 1,
            d.dia,
            d.fecha,
            Number(d.total ?? 0),
            { formula: `IF(D${totalDiaRow}>0,D${filaNum}/$D$${totalDiaRow},0)` },
        ]);
        row.height = 20;
        row.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, color: { argb: COLORES.slateText } };
            cell.border = BORDE_FINO;
            if (idx % 2 === 1) {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.zebra } };
            }
            if (colNumber <= 3) cell.alignment = { vertical: 'middle', horizontal: 'center' };
            if (colNumber === 4) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '#,##0';
                cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.navy } };
            }
            if (colNumber === 5) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '0.0%';
                cell.font = { name: 'Calibri', size: 10.5, color: { argb: COLORES.sky } };
            }
        });
    });

    if (graficaDias.length > 0) {
        const totDias = hojaDias.addRow([
            '',
            'TOTAL',
            `${graficaDias.length} jornadas`,
            { formula: `SUM(D${firstDiaRow}:D${lastDiaRow})` },
            { formula: `SUM(E${firstDiaRow}:E${lastDiaRow})` },
        ]);
        totDias.height = 23;
        totDias.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.navy } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.totalBg } };
            cell.border = BORDE_TOTAL;
            if (colNumber <= 3) cell.alignment = { vertical: 'middle', horizontal: 'center' };
            if (colNumber === 4) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '#,##0';
            }
            if (colNumber === 5) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '0.0%';
            }
        });

        const avgDias = hojaDias.addRow([
            '',
            'PROMEDIO',
            'Por jornada',
            { formula: `AVERAGE(D${firstDiaRow}:D${lastDiaRow})` },
            { formula: `MAX(D${firstDiaRow}:D${lastDiaRow})` },
        ]);
        avgDias.height = 21;
        avgDias.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10, italic: true, color: { argb: COLORES.slateMuted } };
            cell.border = BORDE_FINO;
            if (colNumber <= 3) cell.alignment = { vertical: 'middle', horizontal: 'center' };
            if (colNumber === 4) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '#,##0.0';
            }
            if (colNumber === 5) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '"Máx: "#,##0';
            }
        });
    }

    configurarPaginaImpresion(hojaDias, 'landscape');
    onProgress(0.75);

    // =========================================================================
    // HOJA 3: JUNTAS Y EVENTOS (Semáforo de participación + fórmulas)
    // =========================================================================
    const hojaEventos = workbook.addWorksheet('Juntas y Eventos', {
        views: [{ state: 'frozen', ySplit: 6, showGridLines: false }],
    });
    hojaEventos.columns = [
        { width: 38 },
        { width: 15 },
        { width: 20 },
        { width: 20 },
        { width: 18 },
        { width: 18 },
    ];
    aplicarMembreteHoja(
        hojaEventos,
        'F',
        'PARTICIPACIÓN DE FAMILIAS EN JUNTAS Y EVENTOS',
        'Familias únicas convocadas vs familias asistentes registradas',
        metadatos,
        logoImageId,
        workbook
    );

    const hdrEv = hojaEventos.addRow([
        'Nombre del Evento',
        'Fecha',
        'Familias Convocadas',
        'Familias Asistentes',
        'Tutores Presentes',
        '% Participación',
    ]);
    estilizarEncabezadoTabla(hdrEv);
    hojaEventos.autoFilter = 'A6:F6';

    const firstEvRow = 7;
    const lastEvRow = firstEvRow + Math.max(0, participacionEventos.length - 1);

    participacionEventos.forEach((ev, idx) => {
        const filaNum = firstEvRow + idx;
        const pctNum = Number(ev.porcentaje ?? 0);
        const row = hojaEventos.addRow([
            ev.nombre,
            ev.fecha,
            Number(ev.convocados ?? 0),
            Number(ev.asistentes ?? 0),
            Number(ev.tutores_asistentes ?? 0),
            { formula: `IF(C${filaNum}>0,D${filaNum}/C${filaNum},0)` },
        ]);
        row.height = 21;
        row.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, color: { argb: COLORES.slateText } };
            cell.border = BORDE_FINO;
            if (idx % 2 === 1) {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.zebra } };
            }
            if (colNumber === 2) cell.alignment = { vertical: 'middle', horizontal: 'center' };
            if (colNumber >= 3 && colNumber <= 5) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '#,##0';
            }
            if (colNumber === 6) {
                cell.alignment = { vertical: 'middle', horizontal: 'center' };
                cell.numFmt = '0.0%';
                if (pctNum >= 80) {
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.emeraldBg } };
                    cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.emeraldText } };
                } else if (pctNum >= 50) {
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.amberBg } };
                    cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.amberText } };
                } else {
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.roseBg } };
                    cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.roseText } };
                }
            }
        });
    });

    if (participacionEventos.length > 0) {
        const totEv = hojaEventos.addRow([
            'TOTAL / PROMEDIO GENERAL',
            `${participacionEventos.length} eventos`,
            { formula: `SUM(C${firstEvRow}:C${lastEvRow})` },
            { formula: `SUM(D${firstEvRow}:D${lastEvRow})` },
            { formula: `SUM(E${firstEvRow}:E${lastEvRow})` },
            { formula: `IF(C${lastEvRow + 1}>0,D${lastEvRow + 1}/C${lastEvRow + 1},0)` },
        ]);
        totEv.height = 24;
        totEv.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.navy } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.totalBg } };
            cell.border = BORDE_TOTAL;
            if (colNumber === 2 || colNumber === 6) cell.alignment = { vertical: 'middle', horizontal: 'center' };
            if (colNumber >= 3 && colNumber <= 5) {
                cell.alignment = { vertical: 'middle', horizontal: 'right' };
                cell.numFmt = '#,##0';
            }
            if (colNumber === 6) cell.numFmt = '0.0%';
        });
    }

    configurarPaginaImpresion(hojaEventos, 'landscape');
    onProgress(0.86);

    // =========================================================================
    // HOJA 4: RANKING PADRES COMPROMETIDOS (Top 20 con medallas y totales)
    // =========================================================================
    const hojaRanking = workbook.addWorksheet('Ranking Padres', {
        views: [{ state: 'frozen', ySplit: 6, showGridLines: false }],
    });
    hojaRanking.columns = [
        { width: 10 },
        { width: 34 },
        { width: 22 },
        { width: 38 },
        { width: 16 },
    ];
    aplicarMembreteHoja(
        hojaRanking,
        'E',
        'TOP PADRES Y TUTORES COMPROMETIDOS',
        'Ordenado por sesiones de asistencia escolar y juntas registradas',
        metadatos,
        logoImageId,
        workbook
    );

    const hdrRank = hojaRanking.addRow([
        'Lugar',
        'Nombre del Tutor',
        'Contacto / Teléfono',
        'Alumno Vinculado',
        'Asistencias',
    ]);
    estilizarEncabezadoTabla(hdrRank);
    hojaRanking.autoFilter = 'A6:E6';

    const firstRankRow = 7;
    const lastRankRow = firstRankRow + Math.max(0, rankingTutores.length - 1);

    rankingTutores.forEach((tutor, index) => {
        const row = hojaRanking.addRow([
            index + 1,
            tutor.nombre_tutor,
            tutor.telefono || 'Sin teléfono',
            tutor.nombre_alumno,
            Number(tutor.asistencias ?? 0),
        ]);
        row.height = 21;
        row.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, color: { argb: COLORES.slateText } };
            cell.border = BORDE_FINO;
            if (index % 2 === 1) {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.zebra } };
            }
            if (colNumber === 1) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
                cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.navy } };
                if (index === 0) {
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.goldBg } };
                } else if (index === 1) {
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.silverBg } };
                } else if (index === 2) {
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.bronzeBg } };
                }
            } else if (colNumber === 3) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            } else if (colNumber === 5) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
                cell.numFmt = '#,##0';
                cell.font = { name: 'Calibri', size: 11, bold: true, color: { argb: COLORES.emeraldText } };
            } else {
                cell.alignment = { horizontal: 'left', vertical: 'middle' };
            }
        });
    });

    if (rankingTutores.length > 0) {
        const totRank = hojaRanking.addRow([
            '',
            `TOTAL TOP ${rankingTutores.length} TUTORES`,
            '',
            { formula: `"Promedio: "&TEXT(AVERAGE(E${firstRankRow}:E${lastRankRow}),"0.0")&" asistencias"` },
            { formula: `SUM(E${firstRankRow}:E${lastRankRow})` },
        ]);
        totRank.height = 24;
        totRank.eachCell((cell, colNumber) => {
            cell.font = { name: 'Calibri', size: 10.5, bold: true, color: { argb: COLORES.navy } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLORES.totalBg } };
            cell.border = BORDE_TOTAL;
            if (colNumber === 5) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
                cell.numFmt = '#,##0';
            }
        });
    }

    configurarPaginaImpresion(hojaRanking, 'landscape');
    onProgress(0.94);

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const url = URL.createObjectURL(blob);
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = `Reporte_Estadistico_CAM48_${meta.fechaIso}.xlsx`;
    document.body.appendChild(enlace);
    enlace.click();
    enlace.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 4000);

    onProgress(1);
    return meta;
}
