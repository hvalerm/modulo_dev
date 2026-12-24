'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'util', 'interacciones.php'), 'utf8');
const helper = fuente.match(/window\.gestaloFiltrarCombo = [\s\S]*?\n\s*};/);
assert.ok(helper, 'No se encontró el filtro compartido.');
class Evento { constructor(type) { this.type = type; } }
const contexto = {window: {}, Event: Evento};
vm.runInNewContext(helper[0], contexto);
function opcion(value, textContent) {
    return {value, textContent, disabled: false, cloneNode() { return opcion(value, textContent); }};
}
function controles(valor) {
    const filtro = {
        value: '', listeners: {},
        addEventListener(tipo, callback) { this.listeners[tipo] = callback; },
        input(texto) { this.value = texto; this.listeners.input(); },
    };
    const combo = {
        value: valor, options: [opcion('', 'Selecciona'), opcion('1', 'Directo'), opcion('2', 'Águila'), opcion('3', 'Booking')],
        cambios: 0,
        replaceChildren(...opciones) { this.options = opciones; },
        dispatchEvent() { this.cambios++; },
    };
    return {filtro, combo};
}

const actual = controles('1');
const cantidades = [];
contexto.window.gestaloFiltrarCombo(actual.filtro, actual.combo, undefined, {
    conservarSeleccion: true, alFiltrar: cantidad => cantidades.push(cantidad),
});
actual.filtro.input('AGUI');
assert.deepEqual(actual.combo.options.map(elemento => elemento.value), ['', '1', '2']);
assert.equal(actual.combo.value, '1');
assert.equal(actual.combo.cambios, 0);
assert.equal(cantidades.at(-1), 1);
actual.filtro.input('inexistente');
assert.deepEqual(actual.combo.options.map(elemento => elemento.value), ['', '1']);
assert.equal(actual.combo.value, '1');
assert.equal(cantidades.at(-1), 0);
actual.filtro.input('');
assert.deepEqual(actual.combo.options.map(elemento => elemento.value), ['', '1', '2', '3']);
assert.equal(actual.combo.value, '1');

const existente = controles('');
contexto.window.gestaloFiltrarCombo(existente.filtro, existente.combo);
existente.filtro.input('booking');
assert.equal(existente.combo.value, '3');
assert.equal(existente.combo.cambios, 1);
console.log('Filtro de plataformas: coincidencias y selección conservada.');
