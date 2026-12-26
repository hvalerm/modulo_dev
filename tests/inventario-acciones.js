'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Inventario',
    'RegistrarMovimiento', 'registrarmovimiento.php'), 'utf8');
assert.ok(fuente.includes('<script src="seleccion-acciones.js"></script>'),
    'La página debe cargar el controlador de selección.');
const script = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Inventario',
    'RegistrarMovimiento', 'seleccion-acciones.js'), 'utf8');
const selector = valor => ({
    value: valor, disabled: false, options: [],
    addEventListener(tipo, callback) { this[tipo] = callback; },
    replaceChildren() { this.options = []; this.value = ''; },
    appendChild(opcion) { this.options.push(opcion); },
});
const categoria = selector('10');
const articulo = selector('1');
const tipo = selector('consumo');
const boton = {disabled: false, textContent: ''};
const resultado = {hidden: false};
const ayuda = {hidden: true, textContent: ''};
const catalogo = {
    articulos: [
        {id: '1', categoria: '10', tipo: 'consumible', etiqueta: 'Jabón'},
        {id: '3', categoria: '10', tipo: 'consumible', etiqueta: 'Esponja'},
        {id: '2', categoria: '20', tipo: 'duradero', etiqueta: 'Silla'},
    ],
    tipos: {
        consumible: {traslado: 'Traslado', consumo: 'Consumo'},
        duradero: {traslado: 'Traslado', inicio_mantenimiento: 'Mantenimiento'},
    },
};
const elementos = {
    'catalogo-acciones': {textContent: JSON.stringify(catalogo)}, idCategoria: categoria,
    idArticulo: articulo, tipoMovimiento: tipo, 'cargar-acciones': boton,
    'resultado-acciones': resultado, 'ayuda-seleccion': ayuda,
};
vm.runInNewContext(script, {document: {
    getElementById: id => elementos[id],
    createElement: etiqueta => { assert.equal(etiqueta, 'option'); return {}; },
}});

categoria.value = '20';
categoria.change();
assert.deepEqual(articulo.options.map(opcion => opcion.value), ['', '2']);
assert.equal(articulo.value, '');
assert.equal(tipo.disabled, true);
assert.equal(resultado.hidden, true);
assert.equal(boton.disabled, true);

articulo.value = '2';
articulo.change();
assert.deepEqual(tipo.options.map(opcion => opcion.value), ['', 'traslado', 'inicio_mantenimiento']);
assert.equal(tipo.disabled, false);
assert.equal(boton.disabled, true);
tipo.value = 'inicio_mantenimiento';
tipo.change();
assert.equal(boton.disabled, false);

categoria.value = '10';
categoria.change();
assert.deepEqual(articulo.options.map(opcion => opcion.value), ['', '1', '3']);
articulo.value = '3';
articulo.change();
assert.deepEqual(tipo.options.map(opcion => opcion.value), ['', 'traslado', 'consumo']);
categoria.value = '30';
categoria.change();
assert.deepEqual(articulo.options.map(opcion => opcion.value), ['']);
assert.match(ayuda.textContent, /No hay artículos/);
assert.equal(boton.disabled, true);
categoria.value = '';
categoria.change();
assert.equal(articulo.disabled, true);
assert.equal(tipo.disabled, true);
console.log('Selección de acciones: filtrado local y limpieza correctos.');

const scripts = [...fuente.matchAll(/<script>\s*(\(\(\) => \{[\s\S]*?\}\)\(\);)\s*<\/script>/g)];
const scriptPopup = scripts.find(coincidencia => coincidencia[1].includes("getElementById('dialogo-crear')"));
assert.ok(scriptPopup, 'No se encontró el controlador del popup.');
const listener = objeto => Object.assign(objeto, {
    addEventListener(tipoEvento, callback) { this[tipoEvento] = callback; },
});
const dialogo = listener({
    abierto: false, showModal() { this.abierto = true; }, close() { this.abierto = false; this.closeHandler(); },
    closeHandler() { this.closeEvent(); },
});
dialogo.addEventListener = function (nombre, callback) { this[nombre + 'Event'] = callback; };
const marco = {contentWindow: {}, removeAttribute(nombre) { if (nombre === 'src') delete this.src; }};
const titulo = {textContent: ''};
const cerrar = listener({});
const enlaceCategoria = listener({dataset: {crear: 'categoria'}, href: 'https://local.test/categorias?empresa=1&embed=1'});
const enlaceArticulo = listener({dataset: {crear: 'articulo'}, href: 'https://local.test/articulos?empresa=1&embed=1'});
const ventana = listener({
    location: {href: 'https://local.test/acciones?empresa=1&embed=1&idCategoria=10&idArticulo=1&tipoMovimiento=consumo',
        origin: 'https://local.test', assign(valor) { this.nuevo = valor; }},
});
const nodos = {
    'dialogo-crear': dialogo, 'formulario-crear': marco, 'titulo-dialogo-crear': titulo,
    'cerrar-dialogo-crear': cerrar, idCategoria: {value: '10'},
};
vm.runInNewContext(scriptPopup[1].replace('<?= $idEmpresa ?>', '1'), {
    URL, Number, String, window: ventana,
    document: {getElementById: id => nodos[id], querySelectorAll: () => [enlaceCategoria, enlaceArticulo]},
});
let prevenido = false;
enlaceArticulo.click({preventDefault() { prevenido = true; }});
assert.equal(prevenido, true);
assert.equal(dialogo.abierto, true);
assert.equal(titulo.textContent, 'Crear artículo');
assert.equal(new URL(marco.src).searchParams.get('idCategoria'), '10');
assert.equal(new URL(marco.src).searchParams.get('popup'), 'acciones');
ventana.message({origin: 'https://ajeno.test', source: marco.contentWindow,
    data: {tipo: 'gestalo-popup-creado', empresa: 1, categoria: 10, articulo: 42}});
assert.equal(ventana.location.nuevo, undefined);
ventana.message({origin: ventana.location.origin, source: {}, data: {tipo: 'gestalo-popup-cancelar', empresa: 1}});
assert.equal(dialogo.abierto, true);
ventana.message({origin: ventana.location.origin, source: marco.contentWindow,
    data: {tipo: 'gestalo-popup-creado', empresa: 2, categoria: 10, articulo: 42}});
ventana.message({origin: ventana.location.origin, source: marco.contentWindow,
    data: {tipo: 'gestalo-popup-creado', empresa: 1, categoria: 10, articulo: -1}});
assert.equal(ventana.location.nuevo, undefined);
ventana.message({origin: ventana.location.origin, source: marco.contentWindow,
    data: {tipo: 'gestalo-popup-creado', empresa: 1, categoria: 10, articulo: 42}});
const regreso = new URL(ventana.location.nuevo);
assert.equal(regreso.searchParams.get('empresa'), '1');
assert.equal(regreso.searchParams.get('embed'), '1');
assert.equal(regreso.searchParams.get('idCategoria'), '10');
assert.equal(regreso.searchParams.get('idArticulo'), '42');
assert.equal(regreso.searchParams.has('tipoMovimiento'), false);
enlaceCategoria.click({preventDefault() {}});
ventana.message({origin: ventana.location.origin, source: marco.contentWindow,
    data: {tipo: 'gestalo-popup-cancelar', empresa: 1}});
assert.equal(dialogo.abierto, false);
assert.equal(marco.src, undefined);
enlaceCategoria.click({preventDefault() {}});
ventana.message({origin: ventana.location.origin, source: marco.contentWindow,
    data: {tipo: 'gestalo-popup-creado', empresa: 1, categoria: 30}});
const regresoCategoria = new URL(ventana.location.nuevo);
assert.equal(regresoCategoria.searchParams.get('idCategoria'), '30');
assert.equal(regresoCategoria.searchParams.has('idArticulo'), false);
console.log('Popup de acciones: apertura, origen, selección y cancelación correctos.');
