
    const combo = document.getElementById('idInmueble');
    const opcionInmuebleInicial = combo.selectedOptions[0]?.cloneNode(true);
    window.gestaloFiltrarCombo(document.getElementById('filtroInmueble'), combo);
    combo.addEventListener('change', () => {
        if (combo.value !== '') document.getElementById('seleccionarInmueble').requestSubmit();
    });
    document.querySelectorAll('[data-limpiar]').forEach(boton => {
        boton.addEventListener('click', () => {
            const campo = document.getElementById(boton.dataset.limpiar);
            campo.value = '';
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.focus();
        });
    });
    const formulariosEditables = Array.from(document.querySelectorAll('#editarInmueble, #gastos-mensuales form'));
    const modificados = new WeakSet();
    const formularioInmueble = document.getElementById('editarInmueble');
    const campoLote = document.getElementById('gastosLote');
    if (campoLote) campoLote.disabled = false;
    let navegacionAutorizada = false;
    const prepararLote = () => {
        if (campoLote.dataset.incompleto === '1') {
            window.alert('No se pudieron restaurar todos los gastos. Copia los datos pendientes y vuelve a cargar el inmueble.');
            return null;
        }
        const lote = [];
        const campos = new Set(['idGasto', 'revision', 'gastoActivo', 'nombre', 'importe', 'moneda',
            'diaCobro', 'periodoCargo', 'versionCargo', 'decisionCargo']);
        for (const formulario of formulariosEditables) {
            if (!formulario.dataset.lote || !modificados.has(formulario)) continue;
            const tipo = formulario.dataset.lote;
            if (tipo === 'nuevo' && formulario.closest('.gasto-personalizado').hidden) continue;
            let accion;
            if (tipo === 'fijo') {
                const marcado = formulario.querySelector('.gasto-activo').checked;
                if (!marcado && formulario.dataset.activo !== '1') continue;
                accion = marcado ? (formulario.dataset.configurado === '1' && formulario.dataset.activo !== '1'
                    ? 'reactivar' : 'actualizar') : 'deshabilitar';
            } else if (tipo === 'personalizado') {
                accion = formulario.dataset.activo === '1' ? 'actualizar' : 'reactivar';
            } else if (tipo === 'decision') {
                accion = formulario.elements.namedItem('accionPendiente').value;
                if (!accion) {
                    window.alert('Selecciona la acción conjunta para el gasto personalizado.');
                    formulario.elements.namedItem('accionPendiente').focus();
                    return null;
                }
            } else {
                accion = 'crear_personalizado';
            }
            if (!formulario.reportValidity()) return null;
            if (accion === 'deshabilitar' || accion === 'eliminar_personalizado') {
                const decision = formulario.elements.namedItem('decisionCargo');
                if (!decision.value) {
                    decision.setCustomValidity('Elige qué hacer con el cargo del mes actual.');
                    decision.reportValidity();
                    decision.setCustomValidity('');
                    return null;
                }
            }
            const datos = { accionGasto: accion };
            for (const [nombre, valor] of new FormData(formulario)) {
                if (campos.has(nombre) && typeof valor === 'string') datos[nombre] = valor;
            }
            lote.push(datos);
        }
        return lote;
    };
    const registrarFormularioEditable = formulario => {
        if (formulario.dataset.cambiosPendientes === '1') modificados.add(formulario);
        const marcar = evento => {
            if (evento.target.matches('input[type="search"]')) return;
            modificados.add(formulario);
        };
        formulario.addEventListener('input', marcar);
        formulario.addEventListener('change', marcar);
        formulario.addEventListener('submit', evento => {
            if (formulario === formularioInmueble && campoLote) {
                const lote = prepararLote();
                if (lote === null) {
                    evento.preventDefault();
                    return;
                }
                campoLote.value = JSON.stringify(lote);
                navegacionAutorizada = true;
                return;
            }
            if (formulariosEditables.some(otro => otro !== formulario && modificados.has(otro))
                && !window.confirm('Hay cambios sin guardar en otro formulario. Si continúas, se perderán. ¿Deseas continuar?')) {
                evento.preventDefault();
                return;
            }
            navegacionAutorizada = true;
        });
    };
    formulariosEditables.forEach(registrarFormularioEditable);
    window.gestaloRegistrarFormularioGasto = formulario => {
        formulariosEditables.push(formulario);
        registrarFormularioEditable(formulario);
    };
    window.gestaloDescartarFormularioGasto = formulario => {
        if (modificados.has(formulario)
            && !window.confirm('Se perderán los datos de este gasto sin guardar. ¿Deseas quitarlo?')) return false;
        modificados.delete(formulario);
        const indice = formulariosEditables.indexOf(formulario);
        if (indice !== -1) formulariosEditables.splice(indice, 1);
        return true;
    };
    document.getElementById('seleccionarInmueble').addEventListener('submit', evento => {
        if (formulariosEditables.some(formulario => modificados.has(formulario))
            && !window.confirm('Hay cambios sin guardar. Si cambias de inmueble, se perderán. ¿Deseas continuar?')) {
            evento.preventDefault();
            if (opcionInmuebleInicial) {
                if (!Array.from(combo.options).some(opcion => opcion.value === opcionInmuebleInicial.value)) {
                    combo.add(opcionInmuebleInicial.cloneNode(true));
                }
                combo.value = opcionInmuebleInicial.value;
            }
            return;
        }
        navegacionAutorizada = true;
    });
    window.addEventListener('beforeunload', evento => {
        if (!navegacionAutorizada && formulariosEditables.some(formulario => modificados.has(formulario))) {
            evento.preventDefault();
            evento.returnValue = '';
        }
    });
    window.addEventListener('pageshow', () => { navegacionAutorizada = false; });
