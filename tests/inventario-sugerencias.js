'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const base = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'Inventario');
for (const [area, nombre] of [['Articulos', 'articulosSugeridos[]'], ['Categorias', 'categoriasSugeridas[]']]) {
    const pagina = fs.readFileSync(path.join(base, area, 'Listar', 'listar.php'), 'utf8');
    assert.ok(pagina.includes(`<script src="../../sugerencias.js" data-sugerencias="${nombre}"></script>`),
        `Falta el controlador de ${area}.`);
    const script = fs.readFileSync(path.join(base, 'sugerencias.js'), 'utf8');
    const elemento = datos => Object.assign({
        eventos: {}, addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
    }, datos);
    const todas = elemento({checked: false, indeterminate: false});
    const opciones = [elemento({checked: true}), elemento({checked: false})];
    const control = {hidden: true, querySelector: () => todas};
    const grupo = {
        querySelector: () => control,
        querySelectorAll(selector) { assert.equal(selector, `input[name="${nombre}"]`); return opciones; },
    };
    const cerrar = elemento({hidden: true});
    const resumen = {focus() { this.enfocado = true; }};
    const panel = {open: true, querySelector: selector => selector === 'summary' ? resumen : cerrar};
    vm.runInNewContext(script, {document: {
        currentScript: {dataset: {sugerencias: nombre}},
        querySelectorAll: selector => selector === '.grupo-sugerencias' ? [grupo] : [],
        querySelector: () => panel,
    }});
    assert.equal(todas.indeterminate, true);
    assert.equal(control.hidden, false);
    todas.checked = true;
    todas.eventos.change();
    assert.ok(opciones.every(opcion => opcion.checked));
    opciones[0].checked = false;
    opciones[0].eventos.change();
    assert.equal(todas.indeterminate, true);
    cerrar.eventos.click();
    assert.equal(panel.open, false);
    assert.equal(resumen.enfocado, true);
}
console.log('Sugerencias de artículos y categorías: selección y cierre correctos. Sin BD.');
