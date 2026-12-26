'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'MisPropiedades', 'Inmuebles', 'Actualizar', 'actualizar.php'), 'utf8');
assert.ok(pagina.includes('<script id="script-gastos-inmueble" src="editar-gastos.js"></script>'),
    'La página debe cargar el controlador de gastos.');
const script = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'MisPropiedades', 'Inmuebles', 'Actualizar', 'editar-gastos.js'), 'utf8');

function control(extra = {}) {
    return {
        hidden: false, disabled: false, listeners: {},
        addEventListener(tipo, callback) { this.listeners[tipo] = callback; },
        ...extra,
    };
}
function gasto(marcado) {
    const check = control({ checked: marcado });
    const inputs = [control(), control()];
    const campos = control({ querySelectorAll: () => inputs });
    const botonesGuardar = [control()];
    const guardar = control({ querySelectorAll: () => botonesGuardar });
    const decisiones = [control(), control()];
    const desactivar = control({ querySelectorAll: () => decisiones });
    const elementos = { '.gasto-activo': check, '.gasto-campos': campos,
        '.gasto-guardar': guardar, '.gasto-desactivar': desactivar };
    return { check, inputs, campos, guardar, botonesGuardar, decisiones, desactivar,
        querySelector(selector) { return elementos[selector]; } };
}
const fijoActivo = gasto(true);
const fijoInactivo = gasto(false);
const nombre = control({ focus() { this.enfocado = true; } });
const quitarPrimero = control({ hidden: true });
const nuevo = control({ dataset: { abrir: '0' }, isConnected: true,
    querySelector: selector => selector === '.quitar-gasto-nuevo' ? quitarPrimero : nombre });
const boton = control({ hidden: true });
const agregados = [];
const registrados = [];
const plantilla = { innerHTML: '<form>__INDEX__</form>' };
const lista = control({
    contains: () => true,
    insertAdjacentHTML(posicion, html) {
        const formulario = control();
        const nombreNuevo = control({ focus() { this.enfocado = true; } });
        const elemento = { html, formulario, nombreNuevo, eliminado: false,
            querySelector(selector) { return selector === 'form' ? formulario : nombreNuevo; },
            remove() { this.eliminado = true; } };
        agregados.push(elemento);
        this.lastElementChild = elemento;
    },
});
const iniciados = [];
let permitirEliminar = true;
vm.runInNewContext(script, {
    document: {
        querySelectorAll: () => [fijoActivo, fijoInactivo],
        getElementById: id => ({ 'agregar-gasto': boton, 'nuevo-gasto': nuevo,
            'gastos-nuevos': lista, 'plantilla-gasto-nuevo': plantilla }[id]),
    },
    window: { gestaloIniciarFiltrosMoneda: campos => iniciados.push(campos),
        gestaloRegistrarFormularioGasto: formulario => registrados.push(formulario),
        gestaloDescartarFormularioGasto: () => permitirEliminar },
});
assert.equal(fijoActivo.campos.hidden, false);
assert.equal(fijoActivo.desactivar.hidden, true);
assert.ok(fijoActivo.decisiones.every(control => control.disabled));
assert.equal(fijoInactivo.campos.hidden, true);
assert.ok(fijoInactivo.inputs.every(control => control.disabled));

fijoActivo.check.checked = false;
fijoActivo.check.listeners.change();
assert.equal(fijoActivo.campos.hidden, true);
assert.equal(fijoActivo.guardar.hidden, true);
assert.ok(fijoActivo.botonesGuardar.every(control => control.disabled));
assert.equal(fijoActivo.desactivar.hidden, false);
assert.ok(fijoActivo.inputs.every(control => control.disabled));
assert.ok(fijoActivo.decisiones.every(control => !control.disabled));

fijoInactivo.check.checked = true;
fijoInactivo.check.listeners.change();
assert.equal(fijoInactivo.campos.hidden, false);
assert.equal(fijoInactivo.guardar.hidden, false);
assert.ok(fijoInactivo.botonesGuardar.every(control => !control.disabled));
assert.ok(fijoInactivo.inputs.every(control => !control.disabled));
assert.ok(iniciados.includes(fijoInactivo.campos), 'La moneda debe poder filtrarse al mostrar el gasto.');

assert.equal(nuevo.hidden, true);
assert.equal(boton.hidden, false);
boton.listeners.click();
assert.equal(nuevo.hidden, false);
assert.equal(nombre.enfocado, true);
assert.equal(quitarPrimero.hidden, false);
boton.listeners.click();
boton.listeners.click();
assert.deepEqual(agregados.map(elemento => elemento.html), ['<form>0</form>', '<form>1</form>']);
assert.equal(registrados.length, 2);
assert.ok(iniciados.includes(agregados[1].formulario));
const quitar = { closest: () => agregados[0] };
const eventoQuitar = { target: { closest: () => quitar } };
permitirEliminar = false;
lista.listeners.click(eventoQuitar);
assert.equal(agregados[0].eliminado, false);
permitirEliminar = true;
lista.listeners.click(eventoQuitar);
assert.equal(agregados[0].eliminado, true);
console.log('Actualizar inmueble: casillas y botón de gastos correctos.');
