
    document.querySelectorAll('.grupo-sugerencias').forEach(grupo => {
        const control = grupo.querySelector('.sugerencia-seleccionar-todas');
        const seleccionarTodas = control.querySelector('input');
        const opciones = Array.from(grupo.querySelectorAll('input[name="' + document.currentScript.dataset.sugerencias + '"]'));
        const actualizarSeleccion = () => {
            const cantidad = opciones.filter(opcion => opcion.checked).length;
            seleccionarTodas.checked = cantidad === opciones.length;
            seleccionarTodas.indeterminate = cantidad > 0 && cantidad < opciones.length;
        };
        seleccionarTodas.addEventListener('change', () => {
            opciones.forEach(opcion => { opcion.checked = seleccionarTodas.checked; });
            actualizarSeleccion();
        });
        opciones.forEach(opcion => opcion.addEventListener('change', actualizarSeleccion));
        actualizarSeleccion();
        control.hidden = false;
    });
    const panelSugerencias = document.querySelector('.sugerencias');
    if (panelSugerencias) {
        const cerrarSugerencias = panelSugerencias.querySelector('.cerrar-sugerencias');
        cerrarSugerencias.addEventListener('click', () => {
            panelSugerencias.open = false;
            panelSugerencias.querySelector('summary').focus();
        });
        cerrarSugerencias.hidden = false;
    }
