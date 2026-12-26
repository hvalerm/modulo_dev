'use strict';

(() => {
    const tabla = document.querySelector('.tabla-contenedor');
    document.querySelectorAll('a[id^="ver-gastos-"][data-inmueble]').forEach(enlace => {
        enlace.addEventListener('click', evento => {
            if (evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
            const destino = new URL(enlace.href);
            destino.hash = new URLSearchParams({
                inmueble: enlace.dataset.inmueble,
                x: String(window.scrollX),
                y: String(window.scrollY),
                tabla: String(tabla ? tabla.scrollLeft : 0),
            }).toString();
            enlace.href = destino.href;
        });
    });

    const gastos = document.getElementById('gastos-inmueble');
    if (!gastos) return;

    const cerrar = gastos.querySelector('[data-cerrar-gastos]');
    const enlace = document.getElementById('ver-gastos-' + gastos.dataset.inmueble);
    const datos = new URLSearchParams(window.location.hash.slice(1));
    const numero = nombre => {
        const valor = datos.get(nombre);
        if (valor === null || !/^-?\d+(?:\.\d+)?$/.test(valor)) return null;
        const resultado = Number(valor);
        return Number.isFinite(resultado) ? resultado : null;
    };
    const x = numero('x');
    const y = numero('y');
    const desplazamientoTabla = numero('tabla');
    const posicion = datos.get('inmueble') === gastos.dataset.inmueble
        && x !== null && y !== null && desplazamientoTabla !== null
        ? { x, y, tabla: desplazamientoTabla } : null;

    const restaurar = enfocar => {
        if (enfocar && enlace) enlace.focus({ preventScroll: true });
        if (posicion) {
            window.scrollTo(posicion.x, posicion.y);
            if (tabla) tabla.scrollLeft = posicion.tabla;
        } else if (enfocar && enlace) {
            enlace.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
    };

    gastos.removeAttribute('open');
    gastos.showModal();
    window.addEventListener('load', () => {
        if (gastos.open && posicion) restaurar(false);
    }, { once: true });
    cerrar.addEventListener('click', evento => {
        if (evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
        evento.preventDefault();
        gastos.close();
    });
    gastos.addEventListener('close', () => {
        window.history.replaceState(null, '', cerrar.href);
        restaurar(true);
    });
})();
