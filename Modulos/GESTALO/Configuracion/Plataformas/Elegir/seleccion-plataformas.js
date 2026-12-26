
    const filtroPlataformas = document.getElementById('filtro-plataformas');
    if (filtroPlataformas) {
        const opcionesPlataformas = Array.from(document.querySelectorAll('#lista-plataformas .opcion'));
        const casillasEditables = Array.from(document.querySelectorAll('#lista-plataformas input[type="checkbox"]:not(:disabled)'));
        const casillasPlataformas = Array.from(document.querySelectorAll('#lista-plataformas input[type="checkbox"]'));
        const seleccionarTodas = document.getElementById('seleccionar-todas');
        const estadoSeleccion = document.getElementById('estado-seleccion-general');
        const sinResultados = document.getElementById('sin-resultados-plataformas');
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        const actualizarSeleccionGeneral = () => {
            const seleccionadas = casillasEditables.filter(casilla => casilla.checked).length;
            seleccionarTodas.disabled = casillasEditables.length === 0;
            seleccionarTodas.checked = casillasEditables.length > 0 && seleccionadas === casillasEditables.length;
            seleccionarTodas.indeterminate = seleccionadas > 0 && seleccionadas < casillasEditables.length;
            estadoSeleccion.textContent = casillasEditables.length === 0 ? 'No hay plataformas modificables.'
                : seleccionarTodas.checked ? 'Todas seleccionadas.'
                : seleccionarTodas.indeterminate ? 'Selección parcial.' : 'Ninguna seleccionada.';
        };
        seleccionarTodas.addEventListener('change', () => {
            casillasEditables.forEach(casilla => { casilla.checked = seleccionarTodas.checked; });
            actualizarSeleccionGeneral();
        });
        casillasEditables.forEach(casilla => casilla.addEventListener('change', actualizarSeleccionGeneral));
        const formularioElegir = document.getElementById('form-elegir');
        const botonRecargar = formularioElegir.querySelector('.cargar-guardadas');
        const dialogoRecarga = document.getElementById('dialogo-recarga-local');
        const avisoRecarga = document.getElementById('aviso-recarga-local');
        if (dialogoRecarga && typeof dialogoRecarga.showModal === 'function') {
            const nombresSeleccion = condicion => casillasPlataformas.filter(condicion)
                .map(casilla => casilla.closest('.opcion').querySelector('.nombre-plataforma').textContent.trim())
                .join(', ') || 'Ninguna';
            let cerrandoRecarga = false;
            const cerrarRecarga = aceptar => {
                if (cerrandoRecarga) return;
                cerrandoRecarga = true;
                dialogoRecarga.querySelectorAll('button').forEach(boton => { boton.disabled = true; });
                let terminado = false;
                const terminar = () => {
                    if (terminado) return;
                    terminado = true;
                    dialogoRecarga.removeEventListener('animationend', alTerminarAnimacion);
                    dialogoRecarga.close();
                    dialogoRecarga.classList.remove('cerrando');
                    dialogoRecarga.querySelectorAll('button').forEach(boton => { boton.disabled = false; });
                    cerrandoRecarga = false;
                    if (aceptar) {
                        casillasEditables.forEach(casilla => { casilla.checked = casilla.dataset.guardada === '1'; });
                        actualizarSeleccionGeneral();
                    }
                    document.querySelectorAll('.gestalo-notificacion:not(.gestalo-procesando):not(#aviso-recarga-local)')
                        .forEach(aviso => aviso.remove());
                    avisoRecarga.hidden = true;
                    avisoRecarga.textContent = aceptar ? 'Se cargó la selección guardada.' : 'Acción cancelada. No se realizaron cambios.';
                    avisoRecarga.classList.toggle('cancelada', !aceptar);
                    void avisoRecarga.offsetWidth;
                    avisoRecarga.hidden = false;
                };
                const alTerminarAnimacion = evento => {
                    if (evento.target === dialogoRecarga && evento.animationName === 'gestalo-cerrar') terminar();
                };
                dialogoRecarga.addEventListener('animationend', alTerminarAnimacion);
                dialogoRecarga.classList.add('cerrando');
                setTimeout(terminar, 1000);
            };
            formularioElegir.addEventListener('submit', evento => {
                if (evento.submitter !== botonRecargar) return;
                evento.preventDefault();
                document.getElementById('seleccion-actual-local').textContent = nombresSeleccion(casilla => casilla.checked);
                document.getElementById('seleccion-guardada-local').textContent = nombresSeleccion(casilla => casilla.dataset.guardada === '1');
                dialogoRecarga.showModal();
                dialogoRecarga.querySelector('[value="cancelar"]').focus();
            });
            dialogoRecarga.querySelector('[value="aceptar"]').addEventListener('click', () => cerrarRecarga(true));
            dialogoRecarga.querySelector('[value="cancelar"]').addEventListener('click', () => cerrarRecarga(false));
            dialogoRecarga.addEventListener('cancel', evento => {
                evento.preventDefault();
                cerrarRecarga(false);
            });
        }
        actualizarSeleccionGeneral();
        document.getElementById('seleccion-general').hidden = false;
        document.getElementById('controles-filtro').hidden = false;
        filtroPlataformas.addEventListener('input', () => {
            const texto = normalizar(filtroPlataformas.value.trim());
            let visibles = 0;
            opcionesPlataformas.forEach(opcion => {
                opcion.hidden = !normalizar(opcion.querySelector('.nombre-plataforma').textContent).includes(texto);
                if (!opcion.hidden) visibles++;
            });
            sinResultados.hidden = visibles !== 0;
        });
        filtroPlataformas.dispatchEvent(new Event('input'));
        filtroPlataformas.addEventListener('keydown', evento => {
            if (evento.key === 'Enter') evento.preventDefault();
        });
        document.getElementById('limpiar-filtro-plataformas').addEventListener('click', () => {
            filtroPlataformas.value = '';
            filtroPlataformas.dispatchEvent(new Event('input', { bubbles: true }));
            filtroPlataformas.focus();
        });
    }
