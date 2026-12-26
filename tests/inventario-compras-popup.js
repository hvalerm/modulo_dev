'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Inventario',
    'ComprasRecepcion', 'comprasrecepcion.php'), 'utf8');
assert.ok(fuente.includes('<script src="proveedor-popup.js"></script>'),
    'La página debe cargar el controlador del popup de proveedores.');
const script = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Inventario',
    'ComprasRecepcion', 'proveedor-popup.js'), 'utf8');
const listener = objeto => Object.assign(objeto, {
    addEventListener(tipo, callback) { this[tipo + 'Handler'] = callback; },
});
const enlace = listener({href: 'https://local.test/proveedores/crear.php?empresa=7&embed=1'});
const marco = {contentWindow: {}, removeAttribute(nombre) { if (nombre === 'src') delete this.src; }};
const dialogo = listener({
    dataset: {empresa: '7'}, abierto: false,
    showModal() { this.abierto = true; },
    close() { this.abierto = false; this.closeHandler(); },
});
const selector = {
    options: [{value: '1', textContent: 'Anterior'}], value: '1',
    appendChild(opcion) { this.options.push(opcion); },
};
const estado = {textContent: ''};
const cerrar = listener({});
const ventana = listener({
    location: {origin: 'https://local.test', href: 'https://local.test/compras?empresa=7&embed=1&modo=crear'},
    crypto: {getRandomValues: bytes => bytes.fill(10)},
});
const datosCompra = {observaciones: 'Entrega por la mañana', cantidad: '3'};
const elementos = {
    'crear-proveedor': enlace, 'dialogo-proveedor': dialogo, 'formulario-proveedor': marco,
    idProveedor: selector, 'estado-proveedor': estado, 'cerrar-dialogo-proveedor': cerrar,
};
vm.runInNewContext(script, {
    URL, Number, String, Array, Uint8Array, window: ventana,
    document: {getElementById: id => elementos[id], createElement: nombre => {
        assert.equal(nombre, 'option'); return {};
    }},
});

enlace.clickHandler({preventDefault() {}});
assert.equal(dialogo.abierto, true);
assert.equal(new URL(marco.src).searchParams.get('popup'), 'compras');
assert.equal(new URL(marco.src).searchParams.get('empresa'), '7');
assert.equal(new URL(marco.src).searchParams.get('embed'), '1');
assert.equal(new URL(marco.src).searchParams.get('flujo'), '0a'.repeat(16));
const creado = {tipo: 'gestalo-proveedor-creado', empresa: 7, id: 50, nombre: 'Proveedor <especial>'};
ventana.messageHandler({origin: 'https://ajeno.test', source: marco.contentWindow, data: creado});
ventana.messageHandler({origin: ventana.location.origin, source: {}, data: creado});
ventana.messageHandler({origin: ventana.location.origin, source: marco.contentWindow, data: {...creado, empresa: 8}});
assert.equal(selector.value, '1');
assert.equal(dialogo.abierto, true);
ventana.messageHandler({origin: ventana.location.origin, source: marco.contentWindow, data: creado});
assert.equal(selector.value, '50');
assert.equal(selector.options[1].textContent, 'Proveedor <especial>');
assert.equal(dialogo.abierto, false);
assert.equal(marco.src, undefined);
assert.match(estado.textContent, /seleccionado/);
assert.deepEqual(datosCompra, {observaciones: 'Entrega por la mañana', cantidad: '3'});
enlace.clickHandler({preventDefault() {}});
ventana.messageHandler({origin: ventana.location.origin, source: marco.contentWindow,
    data: {tipo: 'gestalo-proveedor-cancelar', empresa: 7}});
assert.equal(selector.value, '50');
assert.equal(dialogo.abierto, false);
console.log('Popup de proveedor: apertura, selección y conservación de compra correctas.');
