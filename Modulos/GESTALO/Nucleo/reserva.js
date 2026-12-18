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

    function actualizar() {
        const esNuevo = formulario.querySelector('[name=tipoHuesped]:checked').value === 'nuevo';
        existente.hidden = esNuevo;
        nuevo.hidden = !esNuevo;
        existente.querySelectorAll('input, select, textarea, button').forEach(elemento => { elemento.disabled = esNuevo; });
        nuevo.querySelectorAll('input, select, textarea, button').forEach(elemento => { elemento.disabled = !esNuevo; });
        const vetado = combo.selectedOptions[0]?.dataset.vetado || '';
        estado.value = vetado;
        aviso.hidden = esNuevo || vetado !== '1';
    }

    formulario.querySelectorAll('[name=tipoHuesped]').forEach(radio => radio.addEventListener('change', actualizar));
    combo.addEventListener('change', actualizar);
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
        }
    });
    actualizar();
}());
