'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'MisPropiedades', 'Inmuebles', 'Actualizar', 'actualizar.php'), 'utf8');
const inicioFormulario = pagina.indexOf('<form method="post" id="editarInmueble"');
const cierreFormulario = pagina.indexOf('</form>', inicioFormulario);
const seccionGastos = pagina.indexOf("require __DIR__ . '/gastos.php'", cierreFormulario);
const botonActualizar = pagina.indexOf('<button type="submit" class="guardar" form="editarInmueble"');
assert.ok(inicioFormulario !== -1 && cierreFormulario > inicioFormulario && seccionGastos > cierreFormulario
    && botonActualizar > seccionGastos, 'Actualizar datos debe quedar después de los gastos y enviar el formulario del inmueble.');
assert.ok(pagina.includes('<script id="script-editar-inmueble" src="editar-inmueble.js"></script>'),
    'La página debe cargar el controlador de cambios pendientes.');
const script = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'MisPropiedades', 'Inmuebles', 'Actualizar', 'editar-inmueble.js'), 'utf8');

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
vm.runInNewContext(script, {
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
vm.runInNewContext(script, {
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

const editar = control();
const campoLote = { dataset: {}, disabled: true, value: '' };
const alquiler = control({
    dataset: { lote: 'fijo', activo: '1', configurado: '1' },
    querySelector: () => ({ checked: true }), reportValidity: () => true,
    entradas: [['idGasto', '5'], ['revision', '2'], ['gastoActivo', '1'], ['importe', '12.50'],
        ['moneda', 'PEN'], ['diaCobro', '1'], ['csrf', 'no enviar']],
});
const nuevoFijo = control({
    dataset: { lote: 'fijo', activo: '0', configurado: '0' },
    querySelector: () => ({ checked: true }), reportValidity: () => true,
    entradas: [['idGasto', '8'], ['revision', '0'], ['gastoActivo', '1'], ['importe', '20'],
        ['moneda', 'PEN'], ['diaCobro', '15']],
});
const decision = { value: 'eliminar_personalizado', focus() {} };
const cargo = { value: '', setCustomValidity() {}, reportValidity() {} };
const personalizado = control({
    dataset: { lote: 'decision' }, reportValidity: () => true,
    elements: { namedItem: nombre => nombre === 'accionPendiente' ? decision : cargo },
    entradas: [['idGasto', '6'], ['revision', '1'], ['periodoCargo', '2026-01'],
        ['versionCargo', 'ausente'], ['decisionCargo', 'sin_cargo']],
});
const ventanaLote = control({ gestaloFiltrarCombo() {}, alert() {}, confirm: () => false });
vm.runInNewContext(script, {
    window: ventanaLote,
    document: {
        getElementById: id => ({ ...elementos, editarInmueble: editar, gastosLote: campoLote })[id],
        querySelectorAll: selector => selector === '[data-limpiar]' ? [] : [editar, alquiler, nuevoFijo, personalizado],
    },
    FormData: class { constructor(formulario) { return formulario.entradas; } },
});
assert.equal(campoLote.disabled, false);
alquiler.listeners.input({ target: { matches: () => false } });
nuevoFijo.listeners.change({ target: { matches: () => false } });
personalizado.listeners.change({ target: { matches: () => false } });
nuevoFijo.reportValidity = () => false;
envio = evento();
editar.listeners.submit(envio);
assert.equal(envio.defaultPrevented, true, 'Un gasto nuevo incompleto debe impedir el envío conjunto.');
nuevoFijo.reportValidity = () => true;
envio = evento();
editar.listeners.submit(envio);
assert.equal(envio.defaultPrevented, true, 'No debe omitirse la decisión sobre el cargo.');
cargo.value = 'sin_cargo';
envio = evento();
editar.listeners.submit(envio);
const lote = JSON.parse(campoLote.value);
assert.equal(envio.defaultPrevented, false);
assert.deepEqual(lote.map(gasto => gasto.accionGasto), ['actualizar', 'actualizar', 'eliminar_personalizado']);
assert.equal(lote[0].importe, '12.50');
assert.equal(lote[1].idGasto, '8', 'Un gasto no configurado debe activarse mediante el lote.');
assert.equal(lote[1].gastoActivo, '1');
assert.equal(lote[1].revision, '0', 'Debe conservarse la revisión inicial del gasto.');
assert.equal(lote[2].decisionCargo, 'sin_cargo');
assert.equal('csrf' in lote[0], false);
campoLote.dataset.incompleto = '1';
envio = evento();
editar.listeners.submit(envio);
assert.equal(envio.defaultPrevented, true, 'No debe enviarse un lote parcialmente recuperado.');
console.log('Actualizar inmueble: protección de cambios pendientes correcta.');
