'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const filtro = {
    value: '',
    addEventListener(tipo, listener) { this[tipo] = listener; },
};
const contenedor = { hidden: true };
const resultado = { textContent: '' };
const inmuebles = [
    { dataset: { nombreInmueble: 'Casa Álamo' }, hidden: false },
    { dataset: { nombreInmueble: 'Hotel Centro' }, hidden: false },
    { dataset: { nombreInmueble: 'Casa Norte' }, hidden: false },
];
const elementos = { filtroInmuebles: contenedor, buscarInmueble: filtro, resultadoFiltroInmuebles: resultado };
const document = {
    getElementById: id => elementos[id],
    querySelectorAll: selector => selector === '[data-nombre-inmueble]' ? inmuebles : [],
};
const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Nucleo', 'reservas-filtro.js');
vm.runInNewContext(fs.readFileSync(archivo, 'utf8'), { document, Array });
assert.equal(contenedor.hidden, false);
assert.equal(resultado.textContent, '3 de 3 inmuebles.');

filtro.value = '  ALAMO ';
filtro.input();
assert.deepEqual(inmuebles.map(inmueble => inmueble.hidden), [false, true, true]);
assert.equal(resultado.textContent, '1 de 3 inmuebles.');

filtro.value = 'casa';
filtro.input();
assert.deepEqual(inmuebles.map(inmueble => inmueble.hidden), [false, true, false]);

filtro.value = 'inexistente';
filtro.input();
assert.ok(inmuebles.every(inmueble => inmueble.hidden));
assert.equal(resultado.textContent, 'No hay inmuebles que coincidan con el filtro.');

filtro.value = '';
filtro.input();
assert.ok(inmuebles.every(inmueble => !inmueble.hidden));
assert.equal(resultado.textContent, '3 de 3 inmuebles.');
console.log('Filtro de inmuebles: correcto.');
