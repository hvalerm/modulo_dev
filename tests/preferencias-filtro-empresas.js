'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'Preferencias', 'Confirmaciones', 'confirmaciones.php'), 'utf8');
assert.ok(pagina.includes('<script id="script-filtro-empresas" src="filtro-empresas.js"></script>'),
    'La página debe cargar el filtro de empresas.');
const script = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'Preferencias', 'Confirmaciones', 'filtro-empresas.js'), 'utf8');

function control(extra = {}) {
    return {
        value: '', hidden: false, textContent: '', listeners: {},
        addEventListener(tipo, callback) { this.listeners[tipo] = callback; },
        focus() { this.enfocado = true; },
        ...extra,
    };
}
function empresa(nombre, checked) {
    const casilla = { checked };
    return {
        hidden: false, casilla,
        querySelector(selector) {
            if (selector === 'span') return { textContent: nombre };
            if (selector === 'input' || selector === 'input[type=checkbox]') return casilla;
            throw new Error('Selector no esperado: ' + selector);
        },
    };
}
const opciones = [empresa('Casa Lima', true), empresa('Águila Norte', false), empresa('Río Azul', true)];
const filtro = control();
const limpiar = control();
const estado = control();
const controles = control({ hidden: true });
const elementos = {
    controlesFiltroEmpresas: controles,
    filtroEmpresas: filtro,
    limpiarFiltroEmpresas: limpiar,
    estadoFiltroEmpresas: estado,
};
vm.runInNewContext(script, {
    document: {
        getElementById: id => elementos[id],
        querySelectorAll: selector => selector === '#listaEmpresas .empresa-opcion' ? opciones : [],
    },
});
assert.equal(controles.hidden, false);
filtro.value = '  AGUILA ';
filtro.listeners.input();
assert.deepEqual(opciones.map(opcion => opcion.hidden), [true, false, true]);
assert.deepEqual(opciones.map(opcion => opcion.casilla.checked), [true, false, true]);
assert.match(estado.textContent, /^1 empresa coincide/);
opciones[1].casilla.checked = true;
filtro.value = 'sin resultado';
filtro.listeners.input();
assert.ok(opciones.every(opcion => opcion.hidden));
assert.match(estado.textContent, /^No hay empresas/);
assert.deepEqual(opciones.map(opcion => opcion.casilla.checked), [true, true, true]);
let prevenido = false;
filtro.listeners.keydown({ key: 'Enter', preventDefault() { prevenido = true; } });
assert.equal(prevenido, true);
limpiar.listeners.click();
assert.equal(filtro.value, '');
assert.equal(filtro.enfocado, true);
assert.ok(opciones.every(opcion => !opcion.hidden));
assert.deepEqual(opciones.map(opcion => opcion.casilla.checked), [true, true, true]);
console.log('Filtro de empresas: búsqueda y selecciones conservadas.');
