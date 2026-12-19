(function () {
    'use strict';
    const formulario = document.getElementById('formularioReserva');
    if (!formulario) return;
    const existente = document.getElementById('huespedExistente');
    const nuevo = document.getElementById('huespedNuevo');
    const combo = document.getElementById('idHuesped');
    const estado = document.getElementById('estadoVetado');
    const aviso = document.getElementById('avisoVetado');
    const filtro = document.getElementById('buscarHuesped');
    const opciones = Array.from(combo.options, opcion => opcion.cloneNode(true));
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
    const formatoFecha = new Intl.DateTimeFormat('es', {
        day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC',
    });
    let fechasAnteriores = null;
    let huespedAnterior = null;
    let tarifaAnterior = null;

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
    calendario.addEventListener('seleccion-actualizada', () => actualizarResumen(true));
    filtro.addEventListener('input', function () {
        const seleccionado = combo.value;
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        const busqueda = normalizar(filtro.value.trim());
        combo.replaceChildren(...opciones.filter(opcion => opcion.value === '' || opcion.value === seleccionado
            || normalizar(opcion.textContent).includes(busqueda)).map(opcion => opcion.cloneNode(true)));
        combo.value = seleccionado;
    });
    formulario.addEventListener('submit', function (evento) {
        if (!document.getElementById('fechaEntrada').value || !document.getElementById('fechaSalida').value) {
            evento.preventDefault();
            const mensaje = document.getElementById('mensaje');
            mensaje.textContent = 'Selecciona dos fechas para la reserva.';
            mensaje.hidden = false;
            return;
        }
    });
    actualizar();
}());
