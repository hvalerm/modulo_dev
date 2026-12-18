'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function elemento(extra = {}) {
    return {
        value: '', dataset: {}, hidden: false, listeners: {}, ...extra,
        addEventListener(tipo, fn) { this.listeners[tipo] = fn; },
        focus() {},
    };
}
const radios = {
    reserva: elemento({ value: 'reserva', checked: true }),
    alojamiento: elemento({ value: 'alojamiento', checked: false }),
};
const elementos = {
    formularioReserva: elemento({
        querySelector: () => ({ value: 'existente' }),
        querySelectorAll: () => [],
    }),
    huespedExistente: elemento({ querySelectorAll: () => [] }),
    huespedNuevo: elemento({ querySelectorAll: () => [] }),
    idHuesped: elemento({ options: [], selectedOptions: [] }),
    estadoVetado: elemento(),
    avisoVetado: elemento(),
    buscarHuesped: elemento(),
    calendario: elemento({
        dataset: { precio: '19.99', moneda: 'PEN' },
        dispatchEvent(evento) { this.evento = evento.type; },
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
    precioPorNoche: elemento(),
};
const document = { getElementById: id => elementos[id] };
class Evento { constructor(tipo) { this.type = tipo; } }
const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Nucleo', 'reserva.js');
vm.runInNewContext(fs.readFileSync(archivo, 'utf8'), { document, Event: Evento, Array });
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
assert.equal(elementos.calendario.evento, 'precio-cambiado');
assert.equal(elementos.dialogoPrecio.abierto, false);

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
console.log('Precio de reserva: diálogo, alcance, cancelación y validación correctos.');
