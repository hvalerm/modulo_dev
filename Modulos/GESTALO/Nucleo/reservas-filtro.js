(function () {
    'use strict';
    const contenedor = document.getElementById('filtroInmuebles');
    const filtro = document.getElementById('buscarInmueble');
    const resultado = document.getElementById('resultadoFiltroInmuebles');
    const inmuebles = Array.from(document.querySelectorAll('[data-nombre-inmueble]'));
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');

    function filtrar() {
        const busqueda = normalizar(filtro.value.trim());
        let visibles = 0;
        inmuebles.forEach(inmueble => {
            inmueble.hidden = !normalizar(inmueble.dataset.nombreInmueble).includes(busqueda);
            if (!inmueble.hidden) visibles++;
        });
        resultado.textContent = visibles === 0
            ? 'No hay inmuebles que coincidan con el filtro.'
            : visibles + ' de ' + inmuebles.length + ' inmuebles.';
    }

    filtro.addEventListener('input', filtrar);
    filtrar();
    contenedor.hidden = false;
}());
