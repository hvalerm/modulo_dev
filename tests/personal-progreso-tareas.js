'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const carpeta = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Solicitudes');
const pagina = fs.readFileSync(path.join(carpeta, 'solicitudes.php'), 'utf8');
assert.match(pagina, /if \(\$seccion === 'tareas' && \$tareas\): \?>\s*<script src="progreso-tareas\.js"><\/script>/);
const script = fs.readFileSync(path.join(carpeta, 'progreso-tareas.js'), 'utf8');
const elemento = extra => Object.assign({
    eventos: {},
    addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
}, extra);
const confirmarDestachar = elemento({ showModal() { this.abierto = true; }, close() { this.abierto = false; } });
const confirmarGuardar = elemento({ showModal() { this.abierto = true; }, close() { this.abierto = false; } });
const campo = {dataset: {id: '2', inicial: '1'}, checked: false,
    matches: () => true, focus() { this.enfocado = true; }};
const tarea = {dataset: {id: '4', inmueble: '5', alojamiento: '6', estado: 'pendiente'},
    querySelectorAll: () => [campo], querySelector: () => null};
const formulario = elemento({
    dataset: {}, elements: {cambios: {value: ''}},
    reset() { this.reiniciado = true; },
    requestSubmit() { this.eventos.submit({preventDefault() { throw new Error('Envío no confirmado'); }}); },
});
const dialogo = elemento({
    showModal() { this.abierto = true; }, close() { this.abierto = false; },
    querySelector(selector) { return selector === '.formulario-progreso' ? formulario : salir; },
    querySelectorAll: () => [tarea],
});
const salir = elemento({});
const abrir = elemento({dataset: {dialogo: 'tareas-1'}});
const botones = Object.fromEntries(['aceptar-destachar', 'volver-destachar', 'guardar-progreso',
    'cancelar-progreso'].map(id => [id, elemento({})]));
const ids = {'confirmar-destachar': confirmarDestachar, 'confirmar-guardar': confirmarGuardar,
    'tareas-1': dialogo, ...botones};
vm.runInNewContext(script, {document: {
    getElementById: id => ids[id],
    querySelectorAll: selector => selector === '.acceso-tareas' ? [abrir] : [dialogo],
}});

abrir.eventos.click();
assert.equal(dialogo.abierto, true);
dialogo.eventos.change({target: campo});
assert.equal(campo.checked, true);
assert.equal(confirmarDestachar.abierto, true);
botones['aceptar-destachar'].eventos.click();
assert.equal(campo.checked, false);
assert.equal(campo.enfocado, true);
let prevenido = false;
formulario.eventos.submit({preventDefault() { prevenido = true; }});
assert.equal(prevenido, true);
assert.equal(confirmarGuardar.abierto, true);
botones['guardar-progreso'].eventos.click();
assert.deepEqual(JSON.parse(formulario.elements.cambios.value), [{
    id: 4, inmueble: 5, alojamiento: 6, estado: 'pendiente',
    instrucciones: [{id: 2, antes: 1, ahora: 0}], manual: null,
}]);
assert.equal(confirmarGuardar.abierto, false);
salir.eventos.click();
botones['cancelar-progreso'].eventos.click();
assert.equal(formulario.reiniciado, true);
assert.equal(formulario.dataset.confirmado, undefined);
assert.equal(dialogo.abierto, false);
console.log('Progreso de tareas: confirmación, guardado y descarte correctos. Sin BD.');
