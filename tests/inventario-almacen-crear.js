'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'Inventario', 'Almacenes', 'Crear', 'crear.php'), 'utf8');
const script = fuente.match(/<script>\s*(\(\(\) => \{[\s\S]*?\}\)\(\);)\s*<\/script>/);
assert.ok(script, 'No se encontró el controlador del formulario.');
const control = propiedades => Object.assign({
    addEventListener(tipo, callback) { this[tipo] = callback; },
}, propiedades);
const opcion = control({checked: false});
const selector = control({value: '', selectedOptions: [{dataset: {}}]});
const independiente = {};
const inmueble = {};
const nombre = {};
const direccion = {};
const detalles = {};
const nombreInmueble = {};
const direccionInmueble = {};
const elementos = {
    esInmueble: opcion, 'almacen-independiente': independiente, 'almacen-inmueble': inmueble,
    nombreAlmacen: nombre, direccion, idInmueble: selector, 'datos-inmueble': detalles,
    'nombre-inmueble': nombreInmueble, 'direccion-inmueble': direccionInmueble,
};
vm.runInNewContext(script[1], {document: {getElementById: id => elementos[id]}});

assert.equal(independiente.hidden, false);
assert.equal(inmueble.hidden, true);
assert.equal(nombre.required, true);
assert.equal(selector.disabled, true);

opcion.checked = true;
opcion.change();
assert.equal(independiente.hidden, true);
assert.equal(inmueble.hidden, false);
assert.equal(nombre.disabled, true);
assert.equal(selector.required, true);
assert.equal(detalles.hidden, true);

selector.value = '6';
selector.selectedOptions = [{dataset: {nombre: '<Casa>', direccion: 'Calle & 1'}}];
selector.change();
assert.equal(detalles.hidden, false);
assert.equal(nombreInmueble.textContent, '<Casa>');
assert.equal(direccionInmueble.textContent, 'Calle & 1');
selector.value = '';
selector.change();
assert.equal(detalles.hidden, true);
assert.equal(nombreInmueble.textContent, '');

opcion.checked = false;
opcion.change();
assert.equal(nombre.disabled, false);
assert.equal(direccion.disabled, false);
assert.equal(selector.disabled, true);
assert.equal(independiente.hidden, false);
console.log('Crear almacén: cambio de tipo y datos del inmueble correctos.');
