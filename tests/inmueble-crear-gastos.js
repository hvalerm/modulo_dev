'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const carpeta = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'MisPropiedades', 'Inmuebles', 'Crear');
const pagina = fs.readFileSync(path.join(carpeta, 'crear.php'), 'utf8');
assert.ok(pagina.includes('<script src="crear-gastos.js" data-siguiente-gasto='));
const script = fs.readFileSync(path.join(carpeta, 'crear-gastos.js'), 'utf8');
const control = datos => Object.assign({
    eventos: {}, addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
}, datos);
const check = control({checked: false});
const monto = {disabled: false, required: false, type: 'number'};
const filtro = {disabled: false, required: false, type: 'search'};
const camposGasto = {hidden: false, querySelectorAll: () => [monto, filtro]};
const fila = {querySelector: selector => selector === 'input[type=checkbox]' ? check : camposGasto};
const gastos = control({html: [], insertAdjacentHTML(posicion, html) {
    assert.equal(posicion, 'beforeend'); this.html.push(html);
}});
const agregar = control({});
const alojamiento = control({checked: false});
const camposAlojamiento = {style: {}, disabled: false};
const moneda = {required: false};
const precio = {required: false};
const ids = {'gastos-personalizados': gastos, 'agregar-gasto': agregar,
    'plantilla-gasto': {innerHTML: 'gasto[__INDEX__]'},
    esAlojamiento: alojamiento, camposAlojamiento, tipoMonedaAlojamiento: moneda, precioAlojamiento: precio};
vm.runInNewContext(script, {
    document: {
        currentScript: {dataset: {siguienteGasto: '9'}},
        querySelectorAll: selector => selector === '.gasto-fijo' ? [fila] : [],
        getElementById: id => ids[id],
    }, window: {},
});
assert.equal(camposGasto.hidden, true);
assert.equal(monto.disabled, true);
assert.equal(camposAlojamiento.disabled, true);
check.checked = true;
check.eventos.change();
assert.equal(camposGasto.hidden, false);
assert.equal(monto.required, true);
assert.equal(filtro.required, false);
agregar.eventos.click();
agregar.eventos.click();
assert.deepEqual(gastos.html, ['gasto[9]', 'gasto[10]']);
alojamiento.checked = true;
alojamiento.eventos.change();
assert.equal(camposAlojamiento.disabled, false);
assert.equal(moneda.required, true);
assert.equal(precio.required, true);
console.log('Crear inmueble: gastos y alojamiento opcional correctos. Sin BD.');
