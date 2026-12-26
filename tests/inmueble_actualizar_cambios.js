'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'MisPropiedades', 'Inmuebles', 'Actualizar', 'actualizar.php'), 'utf8');
const script = pagina.match(/<script id="script-editar-inmueble">([\s\S]*?)<\/script>/);
assert.ok(script, 'No se encontró el controlador de cambios pendientes.');

function control(extra = {}) {
    return {
        listeners: {},
        dataset: {},
        addEventListener(tipo, callback) { this.listeners[tipo] = callback; },
        ...extra,
    };
}
const original = { value: '12', cloneNode() { return { ...this }; } };
const combo = control({ value: '12', selectedOptions: [original], options: [original],
    add(opcion) { this.options.push(opcion); } });
const selector = control();
const general = control();
const gasto = control();
let confirmar = false;
const ventana = control({ gestaloFiltrarCombo() {}, confirm() { return confirmar; } });
const elementos = { idInmueble: combo, seleccionarInmueble: selector, filtroInmueble: {} };
vm.runInNewContext(script[1], {
    window: ventana,
    document: {
        getElementById: id => elementos[id],
        querySelectorAll: selector => selector === '[data-limpiar]' ? [] : [general, gasto],
    },
});

function evento() {
    return { defaultPrevented: false, returnValue: undefined,
        preventDefault() { this.defaultPrevented = true; } };
}
gasto.listeners.input({ target: { matches: () => false } });
let salida = evento();
ventana.listeners.beforeunload(salida);
assert.equal(salida.defaultPrevented, true, 'Salir debe advertir de cambios pendientes.');

let envio = evento();
general.listeners.submit(envio);
assert.equal(envio.defaultPrevented, true, 'Cancelar la advertencia debe impedir guardar otro formulario.');
salida = evento();
ventana.listeners.beforeunload(salida);
assert.equal(salida.defaultPrevented, true, 'Cancelar debe conservar la protección al salir.');

confirmar = true;
envio = evento();
general.listeners.submit(envio);
assert.equal(envio.defaultPrevented, false);
salida = evento();
ventana.listeners.beforeunload(salida);
assert.equal(salida.defaultPrevented, false, 'El envío aceptado no debe mostrar una segunda advertencia.');

ventana.listeners.pageshow();
confirmar = false;
combo.options = [{ value: '99' }];
combo.value = '99';
envio = evento();
selector.listeners.submit(envio);
assert.equal(envio.defaultPrevented, true);
assert.equal(combo.value, '12', 'Cancelar debe restaurar el inmueble cargado.');
assert.ok(combo.options.some(opcion => opcion.value === '12'));
salida = evento();
ventana.listeners.beforeunload(salida);
assert.equal(salida.defaultPrevented, true, 'La protección debe seguir activa tras cancelar.');

const nuevoGasto = control();
ventana.gestaloRegistrarFormularioGasto(nuevoGasto);
nuevoGasto.listeners.input({ target: { matches: () => false } });
assert.equal(ventana.gestaloDescartarFormularioGasto(nuevoGasto), false,
    'No se debe quitar un gasto editado si se cancela la advertencia.');
confirmar = true;
assert.equal(ventana.gestaloDescartarFormularioGasto(nuevoGasto), true);
assert.equal(ventana.gestaloDescartarFormularioGasto(gasto), true);
salida = evento();
ventana.listeners.beforeunload(salida);
assert.equal(salida.defaultPrevented, false, 'Los borradores descartados no deben impedir salir.');

const restaurado = control({ dataset: { cambiosPendientes: '1' } });
const otro = control();
const ventanaRestaurada = control({ gestaloFiltrarCombo() {}, confirm() { return false; } });
vm.runInNewContext(script[1], {
    window: ventanaRestaurada,
    document: {
        getElementById: id => elementos[id],
        querySelectorAll: selector => selector === '[data-limpiar]' ? [] : [restaurado, otro],
    },
});
salida = evento();
ventanaRestaurada.listeners.beforeunload(salida);
assert.equal(salida.defaultPrevented, true, 'Los datos restaurados deben protegerse al salir.');
envio = evento();
otro.listeners.submit(envio);
assert.equal(envio.defaultPrevented, true, 'Los datos restaurados deben protegerse al guardar otro formulario.');
assert.equal(ventanaRestaurada.gestaloDescartarFormularioGasto(restaurado), false,
    'No se deben descartar datos restaurados sin confirmación.');
console.log('Actualizar inmueble: protección de cambios pendientes correcta.');
