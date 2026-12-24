'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Inventario',
    'RegistrarMovimiento', 'registrarmovimiento.php'), 'utf8');
const script = fuente.match(/<script>\s*(\(\(\) => \{[\s\S]*?\}\)\(\);)\s*<\/script>/);
assert.ok(script, 'No se encontró el controlador de selección.');
const selector = valor => ({
    value: valor, disabled: false,
    addEventListener(tipo, callback) { this[tipo] = callback; },
});
const categoria = selector('10');
const articulo = selector('1');
const tipo = selector('consumo');
const envios = [];
const formulario = {
    requestSubmit() {
        envios.push({
            categoria: categoria.value, articulo: articulo.value, articuloDeshabilitado: articulo.disabled,
            tipo: tipo.value, tipoDeshabilitado: tipo.disabled,
        });
    },
};
const elementos = {
    'selector-acciones': formulario, idCategoria: categoria, idArticulo: articulo, tipoMovimiento: tipo,
};
vm.runInNewContext(script[1], {document: {getElementById: id => elementos[id]}});

categoria.value = '20';
categoria.change();
assert.deepEqual(envios[0], {
    categoria: '20', articulo: '', articuloDeshabilitado: true, tipo: '', tipoDeshabilitado: true,
});
articulo.value = '2';
articulo.disabled = false;
tipo.value = 'consumo';
tipo.disabled = false;
articulo.change();
assert.deepEqual(envios[1], {
    categoria: '20', articulo: '2', articuloDeshabilitado: false, tipo: '', tipoDeshabilitado: true,
});
console.log('Selección de acciones: carga y limpieza correctas.');
