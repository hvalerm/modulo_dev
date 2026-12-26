
(() => {
    const confirmarDestachar = document.getElementById('confirmar-destachar');
    const confirmarGuardar = document.getElementById('confirmar-guardar');
    let dialogoActivo = null;
    let casillaPendiente = null;
    document.querySelectorAll('.acceso-tareas').forEach(boton => {
        boton.addEventListener('click', () => {
            dialogoActivo = document.getElementById(boton.dataset.dialogo);
            dialogoActivo.showModal();
        });
    });
    document.querySelectorAll('.dialogo-tareas').forEach(dialogo => {
        const formulario = dialogo.querySelector('.formulario-progreso');
        dialogo.addEventListener('change', evento => {
            const casilla = evento.target;
            if (casilla.matches('.estado-instruccion, .estado-manual') && !casilla.checked) {
                casilla.checked = true;
                casillaPendiente = casilla;
                confirmarDestachar.showModal();
            }
        });
        const salir = () => confirmarGuardar.showModal();
        dialogo.querySelector('.salir-tareas').addEventListener('click', salir);
        dialogo.addEventListener('cancel', evento => { evento.preventDefault(); salir(); });
        formulario.addEventListener('submit', evento => {
            if (formulario.dataset.confirmado !== '1') {
                evento.preventDefault();
                salir();
                return;
            }
            const cambios = Array.from(dialogo.querySelectorAll('.tarea-progreso'), tarea => {
                const instrucciones = Array.from(tarea.querySelectorAll('.estado-instruccion'), campo => ({
                    id: Number(campo.dataset.id),
                    antes: Number(campo.dataset.inicial),
                    ahora: campo.checked ? 1 : 0,
                }));
                const manual = tarea.querySelector('.estado-manual');
                return {
                    id: Number(tarea.dataset.id),
                    inmueble: Number(tarea.dataset.inmueble),
                    alojamiento: Number(tarea.dataset.alojamiento),
                    estado: tarea.dataset.estado,
                    instrucciones,
                    manual: manual ? (manual.checked ? 1 : 0) : null,
                };
            });
            formulario.elements.cambios.value = JSON.stringify(cambios);
        });
    });
    document.getElementById('aceptar-destachar').addEventListener('click', () => {
        casillaPendiente.checked = false;
        confirmarDestachar.close();
        casillaPendiente.focus();
        casillaPendiente = null;
    });
    const volverDestachar = () => {
        confirmarDestachar.close();
        if (casillaPendiente) casillaPendiente.focus();
        casillaPendiente = null;
    };
    document.getElementById('volver-destachar').addEventListener('click', volverDestachar);
    confirmarDestachar.addEventListener('cancel', evento => { evento.preventDefault(); volverDestachar(); });
    document.getElementById('guardar-progreso').addEventListener('click', () => {
        const formulario = dialogoActivo.querySelector('.formulario-progreso');
        formulario.dataset.confirmado = '1';
        confirmarGuardar.close();
        formulario.requestSubmit();
    });
    const cancelarProgreso = () => {
        confirmarGuardar.close();
        const formulario = dialogoActivo.querySelector('.formulario-progreso');
        formulario.reset();
        delete formulario.dataset.confirmado;
        dialogoActivo.close();
        dialogoActivo = null;
    };
    document.getElementById('cancelar-progreso').addEventListener('click', cancelarProgreso);
    confirmarGuardar.addEventListener('cancel', evento => { evento.preventDefault(); confirmarGuardar.close(); });
})();
