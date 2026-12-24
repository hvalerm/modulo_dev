'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'Inventario', 'Articulos', 'Crear', 'crear.php'), 'utf8');
const scripts = [...fuente.matchAll(/<script>\s*(\(\(\) => \{[\s\S]*?\}\)\(\);)\s*<\/script>/g)];
const script = scripts.find(item => item[1].includes("getElementById('dialogo-categoria')"));
assert.ok(script, 'Falta el controlador del popup de categorías.');
const listener = objeto => Object.assign(objeto, {
    addEventListener(tipo, callback) { this[tipo + 'Handler'] = callback; },
});
const enlace = listener({href: 'https://local.test/categorias/crear.php?empresa=7&embed=1'});
const marco = {contentWindow: {}, removeAttribute(nombre) { if (nombre === 'src') delete this.src; }};
const dialogo = listener({
    dataset: {empresa: '7'}, abierto: false,
    showModal() { this.abierto = true; }, close() { this.abierto = false; this.closeHandler(); },
});
const selector = {
    options: [{value: '', textContent: 'Selecciona'}], value: '',
    appendChild(opcion) { this.options.push(opcion); },
};
const estado = {textContent: ''};
const aviso = {hidden: false};
const cerrar = listener({});
const nombre = {value: 'Jabón'};
const descripcion = {value: 'Para limpieza'};
const ventana = listener({
    location: {origin: 'https://local.test', href: 'https://local.test/articulos/crear.php?empresa=7&embed=1'},
    crypto: {getRandomValues: bytes => bytes.fill(10)},
});
const elementos = {
    'crear-categoria': enlace, 'dialogo-categoria': dialogo, 'formulario-categoria': marco,
    idCategoria: selector, 'estado-categoria': estado, 'cerrar-dialogo-categoria': cerrar,
    'sin-categorias': aviso, nombreArticulo: nombre, descripcion,
};
vm.runInNewContext(script[1], {
    URL, Number, String, Array, Uint8Array, window: ventana,
    document: {getElementById: id => elementos[id], createElement: nombreElemento => {
        assert.equal(nombreElemento, 'option'); return {};
    }},
});

enlace.clickHandler({preventDefault() {}});
assert.equal(dialogo.abierto, true);
const destino = new URL(marco.src);
assert.equal(destino.searchParams.get('popup'), 'articulo');
assert.equal(destino.searchParams.get('empresa'), '7');
assert.equal(destino.searchParams.get('embed'), '1');
assert.equal(destino.searchParams.get('flujo'), '0a'.repeat(16));
const creada = {tipo: 'gestalo-categoria-articulo-creada', empresa: 7, id: 30, nombre: 'A <B>', tipoArticulo: 'duradero'};
ventana.messageHandler({origin: 'https://ajeno.test', source: marco.contentWindow, data: creada});
ventana.messageHandler({origin: ventana.location.origin, source: {}, data: creada});
ventana.messageHandler({origin: ventana.location.origin, source: marco.contentWindow, data: {...creada, empresa: 8}});
ventana.messageHandler({origin: ventana.location.origin, source: marco.contentWindow, data: {...creada, tipoArticulo: 'otro'}});
assert.equal(selector.value, '');
ventana.messageHandler({origin: ventana.location.origin, source: marco.contentWindow, data: creada});
assert.equal(selector.value, '30');
assert.equal(selector.options[1].textContent, 'A <B> — Duradero');
assert.equal(nombre.value, 'Jabón');
assert.equal(descripcion.value, 'Para limpieza');
assert.equal(aviso.hidden, true);
assert.equal(dialogo.abierto, false);
assert.equal(marco.src, undefined);
assert.match(estado.textContent, /seleccionada/);
enlace.clickHandler({preventDefault() {}});
ventana.messageHandler({origin: ventana.location.origin, source: marco.contentWindow,
    data: {tipo: 'gestalo-categoria-articulo-cancelar', empresa: 7}});
assert.equal(selector.value, '30');
assert.equal(dialogo.abierto, false);
console.log('Popup de categoría: selección, cancelación y conservación del artículo correctas.');
