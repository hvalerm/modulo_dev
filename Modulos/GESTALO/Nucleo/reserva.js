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
