(function () {
    'use strict';
    const formulario = document.getElementById('formularioReserva');
    if (!formulario) return;
    const existente = document.getElementById('huespedExistente');
    const nuevo = document.getElementById('huespedNuevo');
    const combo = document.getElementById('idHuesped');
    const opcionesHuesped = Array.from(combo.options);
    const estado = document.getElementById('estadoVetado');
    const aviso = document.getElementById('avisoVetado');
    const filtro = document.getElementById('buscarHuesped');
    const calendario = document.getElementById('calendario');
    const dialogoPrecio = document.getElementById('dialogoPrecio');
    const formularioPrecio = document.getElementById('formularioPrecio');
    const nuevoPrecio = document.getElementById('nuevoPrecio');
    const alcanceTarifa = document.getElementById('alcanceTarifa');
    const precioTarifa = document.getElementById('precioTarifa');
    const botonPrecio = document.getElementById('cambiarPrecio');
    const resumenFechas = document.getElementById('resumenFechas');
    const resumenHuesped = document.getElementById('resumenHuesped');
    const resumenPrecio = document.getElementById('resumenPrecio');
    const resumenTotal = document.getElementById('resumenTotal');
    const resumenAplicacion = document.getElementById('resumenAplicacion');
    const resumenAdvertencia = document.getElementById('resumenAdvertencia');
    const anuncioResumen = document.getElementById('anuncioResumen');
    const precioPorNoche = document.getElementById('precioPorNoche');
    const totalReserva = document.getElementById('totalReserva');
    const fechaEntrada = document.getElementById('fechaEntrada');
    const fechaSalida = document.getElementById('fechaSalida');
    const acompanantes = document.getElementById('acompanantes');
    const cargosExtra = document.getElementById('cargosExtra');
    const avisoNochesCargos = document.getElementById('avisoNochesCargos');
    const formatoFecha = new Intl.DateTimeFormat('es', {
        day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC',
    });
    let fechasAnteriores = null;
    let huespedAnterior = null;
    let tarifaAnterior = null;
    let indiceAcompanante = 0;
    let indiceCargo = 0;

    function agregarAcompanante(valores = {}) {
        const indice = indiceAcompanante++;
        const campo = document.getElementById('plantillaAcompanante').content.firstElementChild.cloneNode(true);
        const comboAcompanante = campo.querySelector('[data-campo=idHuesped]');
        for (const opcion of opcionesHuesped) {
            const copia = opcion.cloneNode(true);
            copia.defaultSelected = false;
            copia.selected = false;
            comboAcompanante.append(copia);
        }
        comboAcompanante.value = '';
        campo.querySelectorAll('[data-campo]').forEach(elemento => {
            const nombre = elemento.dataset.campo;
            elemento.name = 'acompanantes[' + indice + '][' + nombre + ']';
            if (typeof valores[nombre] === 'string') elemento.value = valores[nombre];
        });
        const tipo = campo.querySelector('[data-campo=tipo]');
        const existente = campo.querySelector('[data-existente]');
        const nuevo = campo.querySelector('[data-nuevo]');
        const actualizarAcompanante = () => {
            const esNuevo = tipo.value === 'nuevo';
            existente.hidden = esNuevo;
            nuevo.hidden = !esNuevo;
            existente.querySelectorAll('input, select, textarea, button').forEach(elemento => { elemento.disabled = esNuevo; });
            nuevo.querySelectorAll('input, select, textarea, button').forEach(elemento => { elemento.disabled = !esNuevo; });
            const vetado = comboAcompanante.selectedOptions[0]?.dataset.vetado || '';
            campo.querySelector('[data-campo=estadoVetado]').value = vetado;
            campo.querySelector('[data-aviso-vetado]').hidden = esNuevo || vetado !== '1';
        };
        tipo.addEventListener('change', actualizarAcompanante);
        comboAcompanante.addEventListener('change', actualizarAcompanante);
        campo.querySelectorAll('[data-filtro]').forEach(filtro => {
            const nombre = filtro.dataset.filtro;
            const selector = campo.querySelector('[data-campo="' + nombre + '"]');
            const limpiar = campo.querySelector('[data-limpiar-filtro="' + nombre + '"]');
            filtro.id = 'filtroAcompanante' + indice + '-' + nombre;
            selector.id = 'acompanante' + indice + '-' + nombre;
            filtro.setAttribute('aria-controls', selector.id);
            campo.querySelector('[data-etiqueta-filtro="' + nombre + '"]').htmlFor = filtro.id;
            window.gestaloFiltrarCombo(filtro, selector, opcion =>
                opcion.textContent + ' ' + opcion.value + ' ' + (opcion.dataset.busqueda || ''));
            limpiar.addEventListener('click', () => {
                filtro.value = '';
                filtro.dispatchEvent(new Event('input', { bubbles: true }));
                filtro.focus();
            });
        });
        campo.querySelector('[data-quitar]').addEventListener('click', () => campo.remove());
        acompanantes.append(campo);
        actualizarAcompanante();
    }

    function fechasSeleccionadas() {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(fechaEntrada.value)
            || !/^\d{4}-\d{2}-\d{2}$/.test(fechaSalida.value)) return [];
        let instante = Date.parse(fechaEntrada.value + 'T00:00:00Z');
        const fin = Date.parse(fechaSalida.value + 'T00:00:00Z');
        if (!Number.isFinite(instante) || !Number.isFinite(fin) || instante >= fin) return [];
        const fechas = [];
        while (instante < fin) {
            fechas.push(new Date(instante).toISOString().slice(0, 10));
            instante += 86400000;
        }
        return fechas;
    }

    let fechas = fechasSeleccionadas();

    function actualizarNochesCargo(campo, seleccionadas) {
        const contenedor = campo.querySelector('[data-noches]');
        const indice = campo.dataset.indice;
        const marcadas = new Set(seleccionadas);
        if (seleccionadas.some(fecha => !fechas.includes(fecha))) {
            avisoNochesCargos.textContent = 'Se retiró la selección de cargos en noches fuera de las fechas actuales. Revisa los cargos antes de guardar.';
            avisoNochesCargos.hidden = false;
        }
        contenedor.replaceChildren();
        if (!fechas.length) {
            contenedor.textContent = 'Selecciona primero las fechas de la reserva.';
            return;
        }
        fechas.forEach(fecha => {
            const etiqueta = document.createElement('label');
            const casilla = document.createElement('input');
            casilla.type = 'checkbox';
            casilla.name = 'cargosExtra[' + indice + '][noches][]';
            casilla.value = fecha;
            casilla.checked = marcadas.has(fecha);
            etiqueta.append(casilla, document.createTextNode(' ' + fecha));
            contenedor.append(etiqueta);
        });
    }

    function actualizarTotalConExtras() {
        const precio = calendario.dataset.precio.replace(',', '.');
        if (!fechas.length || !/^\d+(?:\.\d{1,2})?$/.test(precio)) return;
        const centavos = valor => {
            const [entero, decimal = ''] = valor.replace(',', '.').split('.');
            return BigInt(entero) * 100n + BigInt(decimal.padEnd(2, '0'));
        };
        let total = centavos(precio) * BigInt(fechas.length);
        let incompleto = false;
        cargosExtra.querySelectorAll('fieldset[data-indice]').forEach(campo => {
            const importe = campo.querySelector('[data-campo=importe]').value.trim();
            const noches = campo.querySelectorAll('[data-noches] input:checked').length;
            if (!/^\d{1,11}(?:[.,]\d{1,2})?$/.test(importe) || !noches || centavos(importe) === 0n) {
                incompleto = true;
                return;
            }
            total += centavos(importe) * BigInt(noches);
        });
        totalReserva.textContent = total > 999999999999999n
            ? 'El total de la reserva supera el máximo permitido.'
            : fechas.length + ' noches · Total: ' + calendario.dataset.moneda + ' '
                + (total / 100n) + '.' + String(total % 100n).padStart(2, '0')
                + (incompleto ? ' (completa los cargos extra para calcular el total)' : '');
    }

    function agregarCargo(valores = {}) {
        const indice = indiceCargo++;
        const campo = document.getElementById('plantillaCargo').content.firstElementChild.cloneNode(true);
        campo.dataset.indice = indice;
        campo.querySelectorAll('[data-campo]').forEach(elemento => {
            const nombre = elemento.dataset.campo;
            elemento.name = 'cargosExtra[' + indice + '][' + nombre + ']';
            if (typeof valores[nombre] === 'string') elemento.value = valores[nombre];
        });
        campo.querySelector('[data-quitar]').addEventListener('click', () => {
            campo.remove();
            actualizarTotalConExtras();
            actualizarResumen(true);
        });
        cargosExtra.append(campo);
        actualizarNochesCargo(campo, Array.isArray(valores.noches) ? valores.noches : []);
        actualizarTotalConExtras();
        actualizarResumen();
    }

    function actualizarResumen(anunciarCambios = false) {
        const entrada = fechaEntrada.value;
        const salida = fechaSalida.value;
        const horaEntrada = calendario.dataset.horaEntrada;
        const horaSalida = calendario.dataset.horaSalida;
        const fechaValida = valor => /^\d{4}-\d{2}-\d{2}$/.test(valor)
            && Number.isFinite(Date.parse(valor + 'T00:00:00Z'));
        if (fechaValida(entrada) && fechaValida(salida)) {
            resumenFechas.textContent = 'Entrada: ' + formatoFecha.format(new Date(entrada + 'T00:00:00Z'))
                + ' · ' + horaEntrada.slice(0, 5) + '; salida: '
                + formatoFecha.format(new Date(salida + 'T00:00:00Z')) + ' · ' + horaSalida.slice(0, 5)
                + ' (' + calendario.dataset.zonaHoraria + ').';
        } else {
            resumenFechas.textContent = 'Selecciona dos fechas distintas en el calendario.';
        }

        const esNuevo = formulario.querySelector('[name=tipoHuesped]:checked').value === 'nuevo';
        const opcion = combo.selectedOptions[0];
        if (esNuevo) {
            const nombres = nuevo.querySelector('[name=nombres]').value.trim();
            const apellidos = nuevo.querySelector('[name=apellidos]').value.trim();
            resumenHuesped.textContent = nombres || apellidos
                ? (nombres + ' ' + apellidos).trim() + ' (nuevo huésped)'
                : 'Completa los nombres y apellidos del nuevo huésped.';
            resumenAdvertencia.hidden = true;
        } else if (combo.value && opcion) {
            resumenHuesped.textContent = (opcion.dataset.nombre || opcion.textContent.split(' — ')[0]).trim();
            resumenAdvertencia.hidden = opcion.dataset.vetado !== '1';
        } else {
            resumenHuesped.textContent = 'Selecciona un huésped.';
            resumenAdvertencia.hidden = true;
        }

        resumenPrecio.textContent = precioPorNoche.textContent;
        resumenTotal.textContent = totalReserva.textContent;
        resumenAplicacion.textContent = alcanceTarifa.value === 'alojamiento'
            ? 'Esta reserva y futuras reservas; al guardar también actualizará el precio del alojamiento.'
            : alcanceTarifa.value === 'reserva'
                ? 'Solo esta reserva; no cambia el precio del alojamiento ni otras reservas.'
                : 'Precio actual del alojamiento; no cambia reservas existentes.';

        const fechasActuales = fechaValida(entrada) && fechaValida(salida) ? entrada + '|' + salida : '';
        const huespedActual = esNuevo
            ? 'nuevo|' + resumenHuesped.textContent
            : 'existente|' + (combo.value || '');
        const tarifaActual = [resumenPrecio.textContent, resumenTotal.textContent, resumenAplicacion.textContent].join('|');
        if (anunciarCambios) {
            if (fechasAnteriores !== null && fechasActuales !== fechasAnteriores) {
                anuncioResumen.textContent = fechasActuales === ''
                    ? 'Se borraron las fechas de reserva. Selecciona de nuevo las fechas de entrada y salida.'
                    : 'Fechas de reserva actualizadas. ' + resumenFechas.textContent + ' ' + resumenTotal.textContent;
            } else if (huespedAnterior !== null && huespedActual !== huespedAnterior) {
                anuncioResumen.textContent = 'Huésped titular actualizado: ' + resumenHuesped.textContent
                    + (resumenAdvertencia.hidden ? '' : '. Atención: está marcado como vetado.');
            } else if (tarifaAnterior !== null && tarifaActual !== tarifaAnterior) {
                anuncioResumen.textContent = 'Precio actualizado: ' + resumenPrecio.textContent + '. '
                    + resumenTotal.textContent + '. ' + resumenAplicacion.textContent;
            }
        }
        fechasAnteriores = fechasActuales;
        huespedAnterior = huespedActual;
        tarifaAnterior = tarifaActual;
    }

    botonPrecio.addEventListener('click', () => {
        nuevoPrecio.value = calendario.dataset.precio;
        const alcance = alcanceTarifa.value === 'alojamiento' ? 'alojamiento' : 'reserva';
        formularioPrecio.querySelector('[name=aplicacionPrecio][value=' + alcance + ']').checked = true;
        dialogoPrecio.showModal();
        nuevoPrecio.focus();
    });
    document.getElementById('cancelarPrecio').addEventListener('click', () => dialogoPrecio.close());
    formularioPrecio.addEventListener('submit', evento => {
        evento.preventDefault();
        const importe = nuevoPrecio.value.trim().replace(',', '.');
        if (!/^[0-9]{1,11}(?:\.[0-9]{1,2})?$/.test(importe)) {
            nuevoPrecio.setCustomValidity('Ingresa un precio entre 0 y 99999999999.99, con hasta dos decimales.');
            nuevoPrecio.reportValidity();
            return;
        }
        nuevoPrecio.setCustomValidity('');
        const [entero, decimal = ''] = importe.split('.');
        const precio = (entero.replace(/^0+(?=\d)/, '') || '0') + '.' + decimal.padEnd(2, '0');
        alcanceTarifa.value = formularioPrecio.querySelector('[name=aplicacionPrecio]:checked').value;
        precioTarifa.value = precio;
        calendario.dataset.precio = precio;
        document.getElementById('precioPorNoche').textContent = calendario.dataset.moneda + ' ' + precio;
        calendario.dispatchEvent(new Event('precio-cambiado'));
        dialogoPrecio.close();
    });
    nuevoPrecio.addEventListener('input', () => nuevoPrecio.setCustomValidity(''));

    function actualizar(anunciarCambios = false) {
        const esNuevo = formulario.querySelector('[name=tipoHuesped]:checked').value === 'nuevo';
        existente.hidden = esNuevo;
        nuevo.hidden = !esNuevo;
        existente.querySelectorAll('input, select, textarea, button').forEach(elemento => { elemento.disabled = esNuevo; });
        nuevo.querySelectorAll('input, select, textarea, button').forEach(elemento => { elemento.disabled = !esNuevo; });
        const vetado = combo.selectedOptions[0]?.dataset.vetado || '';
        estado.value = vetado;
        aviso.hidden = esNuevo || vetado !== '1';
        actualizarResumen(anunciarCambios);
    }

    formulario.querySelectorAll('[name=tipoHuesped]').forEach(radio => radio.addEventListener('change', () => actualizar(true)));
    combo.addEventListener('change', () => actualizar(true));
    nuevo.querySelectorAll('[name=nombres], [name=apellidos]').forEach(campo => campo.addEventListener('input', actualizarResumen));
    calendario.addEventListener('seleccion-actualizada', () => {
        const intervalo = fechaEntrada.value && fechaSalida.value ? fechaEntrada.value + '|' + fechaSalida.value : '';
        if (intervalo !== fechasAnteriores) {
            fechas = fechasSeleccionadas();
            cargosExtra.querySelectorAll('fieldset[data-indice]').forEach(campo => {
                const seleccionadas = Array.from(campo.querySelectorAll('[data-noches] input:checked'), casilla => casilla.value);
                actualizarNochesCargo(campo, seleccionadas);
            });
        }
        actualizarTotalConExtras();
        actualizarResumen(true);
    });
    cargosExtra.addEventListener('input', () => { actualizarTotalConExtras(); actualizarResumen(true); });
    document.getElementById('agregarAcompanante').addEventListener('click', () => agregarAcompanante());
    document.getElementById('agregarCargo').addEventListener('click', () => agregarCargo());
    window.gestaloFiltrarCombo(filtro, combo);
    formulario.addEventListener('submit', function (evento) {
        if (!document.getElementById('fechaEntrada').value || !document.getElementById('fechaSalida').value) {
            evento.preventDefault();
            const mensaje = document.getElementById('mensaje');
            mensaje.textContent = 'Selecciona dos fechas para la reserva.';
            mensaje.hidden = false;
            return;
        }
        for (const cargo of cargosExtra.querySelectorAll('fieldset[data-indice]')) {
            const importe = cargo.querySelector('[data-campo=importe]');
            if (!cargo.querySelector('[data-noches] input:checked')) {
                evento.preventDefault();
                avisoNochesCargos.textContent = 'Selecciona al menos una noche para cada cargo extra.';
                avisoNochesCargos.hidden = false;
                cargo.scrollIntoView({ block: 'center' });
                return;
            }
            if (/^0+(?:[.,]0{1,2})?$/.test(importe.value.trim())) {
                evento.preventDefault();
                importe.setCustomValidity('El importe debe ser mayor que cero.');
                importe.reportValidity();
                return;
            }
        }
    });
    cargosExtra.addEventListener('input', evento => {
        if (evento.target.matches('[data-campo=importe]')) evento.target.setCustomValidity('');
    });
    JSON.parse(acompanantes.dataset.valores).forEach(valor => agregarAcompanante(valor || {}));
    JSON.parse(cargosExtra.dataset.valores).forEach(valor => agregarCargo(valor || {}));
    actualizarTotalConExtras();
    actualizar();
}());
