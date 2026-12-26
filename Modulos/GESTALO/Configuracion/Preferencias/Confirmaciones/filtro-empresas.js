
(() => {
    const controles = document.getElementById('controlesFiltroEmpresas');
    const filtro = document.getElementById('filtroEmpresas');
    const limpiar = document.getElementById('limpiarFiltroEmpresas');
    const estado = document.getElementById('estadoFiltroEmpresas');
    const opciones = Array.from(document.querySelectorAll('#listaEmpresas .empresa-opcion'));
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    const filtrar = () => {
        const busqueda = normalizar(filtro.value.trim());
        let visibles = 0;
        opciones.forEach(opcion => {
            opcion.hidden = !normalizar(opcion.querySelector('span').textContent).includes(busqueda);
            if (!opcion.hidden) visibles++;
        });
        estado.textContent = visibles === 0
            ? 'No hay empresas que coincidan. Las empresas seleccionadas se mantienen.'
            : `${visibles} ${visibles === 1 ? 'empresa coincide' : 'empresas coinciden'}. Las empresas seleccionadas se mantienen, aunque no estén visibles.`;
    };
    filtro.addEventListener('input', filtrar);
    filtro.addEventListener('keydown', evento => {
        if (evento.key === 'Enter') evento.preventDefault();
    });
    limpiar.addEventListener('click', () => {
        filtro.value = '';
        filtrar();
        filtro.focus();
    });
    controles.hidden = false;
    filtrar();
})();
