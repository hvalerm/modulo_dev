'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const carpeta = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Tareas');
const pagina = fs.readFileSync(path.join(carpeta, 'tareas.php'), 'utf8');
assert.match(pagina, /<script src="reasignar-tarea\.js"><\/script>/);
const script = fs.readFileSync(path.join(carpeta, 'reasignar-tarea.js'), 'utf8');
const elemento = datos => Object.assign({
    eventos: {},
    addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
}, datos);
const dialogo = elemento({ showModal() { this.abierto = true; }, close() { this.abierto = false; } });
const tarea = {value: ''};
const personal = {value: '', selectedIndex: 0, focus() { this.enfocado = true; }};
const cancelar = elemento({});
const abrir = elemento({dataset: {tarea: '42', personal: '7'}});
const ids = {dialogoReasignarTarea: dialogo, reasignarIdTarea: tarea,
    reasignarIdPersonal: personal, cancelarReasignarTarea: cancelar};
vm.runInNewContext(script, {document: {
    getElementById: id => ids[id], querySelectorAll: () => [abrir],
}});
abrir.eventos.click();
assert.equal(tarea.value, '42');
assert.equal(personal.value, '7');
assert.equal(personal.enfocado, true);
assert.equal(dialogo.abierto, true);
let prevenido = false;
dialogo.eventos.keydown({key: 'Escape', preventDefault() { prevenido = true; }});
assert.equal(prevenido, true);
assert.equal(dialogo.abierto, false);
personal.selectedIndex = -1;
abrir.eventos.click();
assert.equal(personal.value, '');
cancelar.eventos.click();
assert.equal(dialogo.abierto, false);
console.log('Reasignación: selección y cierre del diálogo correctos. Sin BD.');
