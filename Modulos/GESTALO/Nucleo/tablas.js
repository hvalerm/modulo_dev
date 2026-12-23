document.querySelectorAll('table').forEach(tabla => {
    const encabezados = tabla.tHead?.rows[0];
    if (!encabezados || encabezados.cells.length === 0) return;

    const etiquetas = Array.from(encabezados.cells, celda => celda.textContent.trim());
    const filas = Array.from(tabla.tBodies).flatMap(cuerpo => Array.from(cuerpo.rows));
    if (etiquetas.some(etiqueta => etiqueta === '')
        || filas.some(fila => Array.from(fila.cells).some(celda => celda.rowSpan !== 1)
            || (fila.cells.length !== etiquetas.length
                && !(fila.cells.length === 1 && fila.cells[0].colSpan === etiquetas.length)))) {
        console.warn('GESTALO: no se pudo adaptar una tabla con encabezados o celdas no compatibles.');
        return;
    }

    for (const cuerpo of tabla.tBodies) {
        for (const fila of cuerpo.rows) {
            for (const celda of fila.cells) {
                if (celda.colSpan !== 1 || celda.rowSpan !== 1) continue;
                celda.dataset.etiqueta = etiquetas[celda.cellIndex];
                const contenido = document.createElement('div');
                contenido.className = 'gestalo-valor-celda';
                contenido.append(...celda.childNodes);
                celda.append(contenido);
            }
        }
    }

    tabla.style.setProperty('--gestalo-columnas', etiquetas.length);
    if (etiquetas.length === 1) tabla.dataset.gestaloUnaColumna = '';
    tabla.classList.add('gestalo-tabla-adaptada');
});
