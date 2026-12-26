document.querySelectorAll('table').forEach(tabla => {
    const encabezados = tabla.tHead?.rows[0];
    if (!encabezados || encabezados.cells.length === 0) return;

    const etiquetas = Array.from(encabezados.cells, celda => celda.textContent.trim());
    const filas = () => tabla.querySelectorAll(':scope > tbody > tr');
    if (etiquetas.some(etiqueta => etiqueta === '')
        || Array.prototype.some.call(filas(), fila => fila.cells.length !== etiquetas.length
            && !(fila.cells.length === 1 && fila.cells[0].colSpan === etiquetas.length))
        || Array.from(tabla.querySelectorAll(':scope > tbody > tr > [rowspan]')).some(celda => celda.rowSpan !== 1)) {
        console.warn('GESTALO: no se pudo adaptar una tabla con encabezados o celdas no compatibles.');
        return;
    }

    tabla.style.setProperty('--gestalo-columnas', etiquetas.length);
    if (etiquetas.length === 1) tabla.dataset.gestaloUnaColumna = '';
    tabla.classList.add('gestalo-tabla-adaptada');

    const prepararTarjetas = () => {
        const foco = document.activeElement;
        for (const fila of filas()) {
            for (const celda of fila.cells) {
                if (celda.colSpan !== 1 || celda.rowSpan !== 1) continue;
                celda.dataset.etiqueta = etiquetas[celda.cellIndex];
                const contenido = document.createElement('div');
                contenido.className = 'gestalo-valor-celda';
                while (celda.firstChild) contenido.appendChild(celda.firstChild);
                celda.appendChild(contenido);
            }
        }
        if (tabla.contains(foco) && document.activeElement !== foco) foco.focus({ preventScroll: true });
    };
    const movil = window.matchMedia('(max-width: 760px)');
    if (movil.matches) prepararTarjetas();
    else movil.addEventListener('change', prepararTarjetas, { once: true });
});
