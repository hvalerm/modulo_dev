'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function elemento(extra = {}) {
    return {
        value: '', dataset: {}, hidden: false, listeners: {}, textContent: '',
        addEventListener(tipo, fn) {
            const anterior = this.listeners[tipo];
            this.listeners[tipo] = anterior ? evento => { anterior(evento); fn(evento); } : fn;
        },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        focus() {},
        ...extra,
    };
}
const radios = {
    reserva: elemento({ value: 'reserva', checked: true }),
    alojamiento: elemento({ value: 'alojamiento', checked: false }),
};
const modoHuesped = {
    existente: elemento({ value: 'existente', checked: true }),
    nuevo: elemento({ value: 'nuevo', checked: false }),
};
let modoHuespedActual = 'existente';
const camposHuesped = {
    nombres: elemento({ value: '' }),
    apellidos: elemento({ value: '' }),
};
const huesped = elemento({
    value: '1',
    options: [],
    selectedOptions: [{ dataset: { nombre: 'Ana Ejemplo', vetado: '0' }, textContent: 'Ana Ejemplo — DNI 1' }],
});
const cargosSimulados = [];
const elementos = {
    formularioReserva: elemento({
        querySelector: () => modoHuesped[modoHuespedActual],
        querySelectorAll: () => Object.values(modoHuesped),
    }),
    huespedExistente: elemento({ querySelectorAll: () => [] }),
    huespedNuevo: elemento({
        querySelector: selector => selector.includes('nombres') ? camposHuesped.nombres : camposHuesped.apellidos,
        querySelectorAll: () => Object.values(camposHuesped),
    }),
    idHuesped: huesped,
    estadoVetado: elemento(),
    avisoVetado: elemento(),
    buscarHuesped: elemento(),
    calendario: elemento({
        dataset: {
            precio: '19.99', moneda: 'PEN', horaEntrada: '15:00:00', horaSalida: '11:00:00',
            zonaHoraria: 'America/Lima',
        },
        dispatchEvent(evento) {
            this.evento = evento.type;
            if (evento.type === 'precio-cambiado') this.listeners['seleccion-actualizada']?.();
        },
    }),
    dialogoPrecio: elemento({
        showModal() { this.abierto = true; },
        close() { this.abierto = false; },
    }),
    formularioPrecio: elemento({
        querySelector(selector) {
            if (selector.endsWith(':checked')) return Object.values(radios).find(radio => radio.checked);
            return selector.includes('alojamiento') ? radios.alojamiento : radios.reserva;
        },
    }),
    nuevoPrecio: elemento({
        setCustomValidity(valor) { this.error = valor; },
        reportValidity() { this.informado = true; },
    }),
    alcanceTarifa: elemento({ value: 'actual' }),
    precioTarifa: elemento(),
    cambiarPrecio: elemento(),
    cancelarPrecio: elemento(),
    precioPorNoche: elemento({ textContent: 'PEN 19.99' }),
    totalReserva: elemento({ textContent: 'Selecciona las fechas para calcular el total.' }),
    fechaEntrada: elemento(),
    fechaSalida: elemento(),
    acompanantes: elemento({ dataset: { valores: '[]' } }),
    cargosExtra: elemento({ dataset: { valores: '[]' }, querySelectorAll: () => cargosSimulados }),
    avisoNochesCargos: elemento(),
    agregarAcompanante: elemento(),
    agregarCargo: elemento(),
    resumenFechas: elemento(),
    resumenHuesped: elemento(),
    resumenPrecio: elemento(),
    resumenTotal: elemento(),
    resumenAplicacion: elemento(),
    resumenAdvertencia: elemento(),
    anuncioResumen: elemento(),
    mensaje: elemento(),
};
const document = { getElementById: id => elementos[id] };
class Evento { constructor(tipo) { this.type = tipo; } }
const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Nucleo', 'reserva.js');
assert.equal(elementos.formularioReserva.querySelector('[name=tipoHuesped]:checked').value, 'existente');
vm.runInNewContext(fs.readFileSync(archivo, 'utf8'), { document, Event: Evento, Array, Intl, Date });
const abrir = () => elementos.cambiarPrecio.listeners.click();
const aplicar = () => elementos.formularioPrecio.listeners.submit({ preventDefault() {} });

abrir();
assert.equal(elementos.dialogoPrecio.abierto, true);
assert.equal(elementos.nuevoPrecio.value, '19.99');
elementos.nuevoPrecio.value = '27,5';
aplicar();
assert.equal(elementos.precioTarifa.value, '27.50');
assert.equal(elementos.alcanceTarifa.value, 'reserva');
assert.equal(elementos.precioPorNoche.textContent, 'PEN 27.50');
assert.equal(elementos.resumenPrecio.textContent, 'PEN 27.50');
assert.equal(elementos.resumenAplicacion.textContent, 'Solo esta reserva; no cambia el precio del alojamiento ni otras reservas.');
assert.equal(elementos.calendario.evento, 'precio-cambiado');
assert.equal(elementos.dialogoPrecio.abierto, false);

elementos.fechaEntrada.value = '2026-12-15';
elementos.fechaSalida.value = '2026-12-18';
elementos.totalReserva.textContent = '3 noches · Total: PEN 82.50';
elementos.calendario.listeners['seleccion-actualizada']();
assert.match(elementos.resumenFechas.textContent, /15 de diciembre de 2026 · 15:00; salida: 18 de diciembre de 2026 · 11:00 \(America\/Lima\)/);
assert.equal(elementos.resumenTotal.textContent, '3 noches · Total: PEN 82.50');
assert.match(elementos.anuncioResumen.textContent, /Fechas de reserva actualizadas.*3 noches/);
assert.equal(elementos.resumenHuesped.textContent, 'Ana Ejemplo');

cargosSimulados.push({
    querySelector: () => ({ value: '10.00' }),
    querySelectorAll: () => [{}, {}],
});
elementos.cargosExtra.listeners.input({ target: { matches: () => false } });
assert.equal(elementos.resumenTotal.textContent, '3 noches · Total: PEN 102.50');
cargosSimulados.length = 0;

modoHuesped.existente.checked = false;
modoHuesped.nuevo.checked = true;
modoHuespedActual = 'nuevo';
modoHuesped.nuevo.listeners.change();
assert.match(elementos.anuncioResumen.textContent, /Huésped titular actualizado.*Completa los nombres/);
camposHuesped.nombres.value = 'Luis';
camposHuesped.apellidos.value = 'Prueba';
camposHuesped.nombres.listeners.input();
assert.equal(elementos.resumenHuesped.textContent, 'Luis Prueba (nuevo huésped)');

abrir();
radios.reserva.checked = false;
radios.alojamiento.checked = true;
elementos.nuevoPrecio.value = '35.00';
elementos.cancelarPrecio.listeners.click();
assert.equal(elementos.precioTarifa.value, '27.50');
assert.equal(elementos.alcanceTarifa.value, 'reserva');
radios.reserva.checked = false;
radios.alojamiento.checked = true;
elementos.nuevoPrecio.value = '-1';
aplicar();
assert.match(elementos.nuevoPrecio.error, /Ingresa un precio/);
assert.equal(elementos.precioTarifa.value, '27.50');
elementos.nuevoPrecio.value = '35.00';
aplicar();
assert.equal(elementos.alcanceTarifa.value, 'alojamiento');
assert.equal(elementos.precioTarifa.value, '35.00');
assert.match(elementos.resumenAplicacion.textContent, /actualizará el precio del alojamiento/);
console.log('Precio de reserva: diálogo, alcance, cancelación y validación correctos.');
