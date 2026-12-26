
(() => {
    const catalogo = JSON.parse(document.getElementById('catalogo-acciones').textContent);
    const categoria = document.getElementById('idCategoria');
    const articulo = document.getElementById('idArticulo');
    const tipo = document.getElementById('tipoMovimiento');
    const boton = document.getElementById('cargar-acciones');
    const resultado = document.getElementById('resultado-acciones');
    const ayuda = document.getElementById('ayuda-seleccion');
    const agregarOpcion = (select, valor, etiqueta) => {
        const opcion = document.createElement('option');
        opcion.value = valor;
        opcion.textContent = etiqueta;
        select.appendChild(opcion);
    };
    const actualizarAyuda = texto => {
        resultado.hidden = true;
        ayuda.hidden = false;
        ayuda.textContent = texto;
        boton.textContent = 'Cargar unidades disponibles';
        boton.disabled = !categoria.value || !articulo.value || !tipo.value;
    };
    boton.disabled = !categoria.value || !articulo.value || !tipo.value;
    boton.textContent = 'Cargar unidades disponibles';
    categoria.addEventListener('change', () => {
        articulo.replaceChildren();
        const articulos = catalogo.articulos.filter(item => item.categoria === categoria.value);
        agregarOpcion(articulo, '', categoria.value ? 'Selecciona un artículo' : 'Primero selecciona una categoría');
        articulos.forEach(item => agregarOpcion(articulo, item.id, item.etiqueta));
        articulo.disabled = !categoria.value;
        tipo.replaceChildren();
        agregarOpcion(tipo, '', 'Primero selecciona un artículo');
        tipo.disabled = true;
        actualizarAyuda(!categoria.value ? 'Selecciona una categoría.'
            : articulos.length ? 'Selecciona un artículo para ver sus operaciones.'
                : 'No hay artículos registrados en esta categoría. Puedes crear un artículo nuevo.');
    });
    articulo.addEventListener('change', () => {
        tipo.replaceChildren();
        const elegido = catalogo.articulos.find(item => item.id === articulo.value && item.categoria === categoria.value);
        agregarOpcion(tipo, '', elegido ? 'Selecciona una operación' : 'Primero selecciona un artículo');
        if (elegido) {
            Object.entries(catalogo.tipos[elegido.tipo]).forEach(([valor, etiqueta]) => agregarOpcion(tipo, valor, etiqueta));
        }
        tipo.disabled = !elegido;
        actualizarAyuda(elegido ? 'Selecciona una operación y carga las unidades disponibles.'
            : 'Selecciona un artículo para ver sus operaciones.');
    });
    tipo.addEventListener('change', () => {
        actualizarAyuda(tipo.value ? 'Carga las unidades disponibles para continuar.' : 'Selecciona una operación.');
    });
})();
