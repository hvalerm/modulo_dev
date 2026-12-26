'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const carpeta = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'Plataformas', 'Elegir');
const pagina = fs.readFileSync(path.join(carpeta, 'elegir.php'), 'utf8');
assert.ok(pagina.includes('<script src="seleccion-plataformas.js"></script>'),
    'La página debe cargar el controlador de selección.');
const script = fs.readFileSync(path.join(carpeta, 'seleccion-plataformas.js'), 'utf8');
const control = datos => Object.assign({
    listeners: {}, hidden: true, value: '',
    addEventListener(tipo, callback) { this.listeners[tipo] = callback; },
    dispatchEvent(evento) { this.listeners[evento.type](evento); },
    focus() { this.enfocado = true; },
}, datos);
const opciones = ['Águila', 'Directo', 'Reserva'].map(nombre => ({
    hidden: false, querySelector: () => ({textContent: nombre}),
}));
const casillas = [control({checked: false}), control({checked: true}), control({checked: true, disabled: true})];
const filtro = control({});
const seleccionar = control({});
const estado = control({});
const sinResultados = control({});
const limpiar = control({});
const ids = {'filtro-plataformas': filtro, 'seleccionar-todas': seleccionar,
    'estado-seleccion-general': estado, 'sin-resultados-plataformas': sinResultados,
    'form-elegir': {querySelector: () => ({})}, 'dialogo-recarga-local': null,
    'seleccion-general': control({}), 'controles-filtro': control({}),
    'limpiar-filtro-plataformas': limpiar};
vm.runInNewContext(script, {
    Event: class { constructor(type) { this.type = type; } },
    document: {
        getElementById: id => ids[id],
        querySelectorAll: selector => selector.endsWith('.opcion') ? opciones
            : selector.includes(':not(:disabled)') ? casillas.slice(0, 2) : casillas,
    },
});
assert.equal(seleccionar.indeterminate, true);
seleccionar.checked = true;
seleccionar.listeners.change();
assert.ok(casillas.every(casilla => casilla.checked));
casillas[0].checked = false;
casillas[0].listeners.change();
assert.equal(seleccionar.indeterminate, true);
filtro.value = 'agui';
filtro.dispatchEvent({type: 'input'});
assert.deepEqual(opciones.map(opcion => opcion.hidden), [false, true, true]);
assert.equal(casillas[1].checked, true);
filtro.value = 'no existe';
filtro.dispatchEvent({type: 'input'});
assert.equal(sinResultados.hidden, false);
limpiar.listeners.click();
assert.ok(opciones.every(opcion => !opcion.hidden));
assert.equal(filtro.enfocado, true);
let prevenido = false;
filtro.listeners.keydown({key: 'Enter', preventDefault() { prevenido = true; }});
assert.equal(prevenido, true);
console.log('Plataformas: filtro y selección general correctos. Sin BD.');
