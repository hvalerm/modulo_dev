'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'util', 'interacciones-filtros.php'), 'utf8');
const helper = fuente.match(/window\.gestaloFiltrarCombo = [\s\S]*?\n\s*};/);
assert.ok(helper, 'No se encontró el filtro compartido.');
class Evento { constructor(type) { this.type = type; } }
const contexto = {window: {}, Event: Evento};
vm.runInNewContext(helper[0], contexto);
function opcion(value, textContent) {
    return {value, textContent, disabled: false, cloneNode() { return opcion(value, textContent); }};
}
function controles(valor) {
    const filtro = {
        value: '', listeners: {},
        addEventListener(tipo, callback) { this.listeners[tipo] = callback; },
        input(texto) { this.value = texto; this.listeners.input(); },
    };
    const combo = {
        value: valor, options: [opcion('', 'Selecciona'), opcion('1', 'Directo'), opcion('2', 'Águila'), opcion('3', 'Booking')],
        cambios: 0,
        replaceChildren(...opciones) { this.options = opciones; },
        dispatchEvent() { this.cambios++; },
    };
    return {filtro, combo};
}

const actual = controles('1');
const cantidades = [];
const opcionesOriginales = [...actual.combo.options];
contexto.window.gestaloFiltrarCombo(actual.filtro, actual.combo, undefined, {
    conservarSeleccion: true, alFiltrar: cantidad => cantidades.push(cantidad),
});
actual.filtro.input('AGUI');
assert.deepEqual(actual.combo.options.map(elemento => elemento.value), ['', '2']);
assert.equal(actual.combo.value, '2');
assert.equal(actual.combo.cambios, 1);
assert.equal(cantidades.at(-1), 1);
actual.filtro.input('inexistente');
assert.deepEqual(actual.combo.options.map(elemento => elemento.value), ['', '2']);
assert.equal(actual.combo.value, '2');
assert.equal(cantidades.at(-1), 0);
actual.filtro.input('');
assert.deepEqual(actual.combo.options.map(elemento => elemento.value), ['', '1', '2', '3']);
assert.ok(actual.combo.options.every((opcion, i) => opcion === opcionesOriginales[i]),
    'Limpiar el filtro debe recuperar los nodos originales con sus datos y eventos.');
assert.equal(actual.combo.value, '2');
assert.equal(actual.combo.cambios, 1);

actual.filtro.input('o');
assert.deepEqual(actual.combo.options.map(elemento => elemento.value), ['', '1', '2', '3']);
assert.equal(actual.combo.value, '2');
actual.filtro.input('booking');
assert.equal(actual.combo.value, '3');
assert.equal(actual.combo.cambios, 2);
actual.filtro.input('booking');
assert.equal(actual.combo.cambios, 2);

const existente = controles('');
contexto.window.gestaloFiltrarCombo(existente.filtro, existente.combo);
existente.filtro.input('booking');
assert.equal(existente.combo.value, '3');
assert.equal(existente.combo.cambios, 1);
existente.combo.disabled = true;
existente.filtro.input('aguila');
assert.equal(existente.combo.value, '3', 'Un combo deshabilitado no debe cambiar al filtrar.');
assert.equal(existente.combo.cambios, 1);
existente.combo.disabled = false;
existente.filtro.disabled = true;
existente.filtro.input('aguila');
assert.equal(existente.combo.value, '3', 'Un filtro deshabilitado no debe cambiar el combo.');
existente.filtro.disabled = false;
existente.filtro.input('aguila');
assert.equal(existente.combo.value, '2', 'El filtro debe funcionar al volver a habilitarlo.');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'Plataformas', 'Configurar', 'configurar.php'), 'utf8');
assert.ok(pagina.includes('<script src="configurar-plataforma.js" data-cache-permitida='),
    'La página debe cargar el controlador de configuración.');
let script = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'Plataformas', 'Configurar', 'configurar-plataforma.js'), 'utf8');
script = script.replace(/    activar\(\);\s*\}\)\(\);\s*$/, `
    window.probarFiltroRestaurado = texto => { filtroActual = texto; activar(); };
})();`);
assert.ok(script.includes('window.probarFiltroRestaurado'), 'No se encontró la inicialización de plataformas.');

function restaurarFiltro(valor, texto) {
    function control(extra = {}) {
        return {
            value: '', listeners: {},
            addEventListener(tipo, fn) { (this.listeners[tipo] ??= []).push(fn); },
            dispatchEvent(evento) { (this.listeners[evento.type] ?? []).forEach(fn => fn(evento)); },
            focus() {},
            ...extra,
        };
    }
    const filtro = control();
    const selector = control({
        value: valor,
        options: [opcion('', 'Selecciona'), opcion('2', 'Águila'), opcion('3', 'Booking')],
        form: { requestSubmit() {} },
        replaceChildren(...nuevas) { this.options = nuevas; },
        get selectedOptions() { return this.options.filter(item => item.value === this.value); },
    });
    const elementos = {
        'seleccionar-plataforma': selector,
        'controles-filtro-plataforma': control(),
        'filtro-plataforma': filtro,
        'resultado-filtro-plataforma': control(),
        'limpiar-filtro-plataforma': control(),
    };
    const ventana = {
        location: { href: 'https://ejemplo.test/configurar.php' },
        gestaloFiltrarCombo: contexto.window.gestaloFiltrarCombo,
    };
    vm.runInNewContext(script, {
        window: ventana, URL, Event: Evento,
        document: { currentScript: {dataset: {cachePermitida: '0'}},
            querySelector: () => ({ innerHTML: '' }), getElementById: id => elementos[id] || null },
    });
    ventana.probarFiltroRestaurado(texto);
    return { filtro, selector };
}
const inicial = restaurarFiltro('', 'booking');
assert.equal(inicial.selector.value, '', 'Volver a la página inicial no debe seleccionar una plataforma sin cargarla.');
assert.equal(inicial.filtro.value, '', 'El filtro debe limpiarse al restaurar la página inicial.');
const coincidente = restaurarFiltro('3', 'booking');
assert.equal(coincidente.selector.value, '3');
assert.equal(coincidente.filtro.value, 'booking');
const distinta = restaurarFiltro('2', 'booking');
assert.equal(distinta.selector.value, '2');
assert.equal(distinta.filtro.value, '');

async function comprobarCargaFallida() {
    function control(extra = {}) {
        return {
            value: '', listeners: {}, disabled: false, hidden: false,
            addEventListener(tipo, fn) { (this.listeners[tipo] ??= []).push(fn); },
            dispatchEvent(evento) { (this.listeners[evento.type] ?? []).forEach(fn => fn(evento)); },
            setAttribute() {},
            focus() {},
            ...extra,
        };
    }
    const filtro = control();
    const limpiar = control();
    const formulario = { action: 'https://ejemplo.test/configurar.php', append() {} };
    const configuracion = { dataset: {}, inert: false };
    const selector = control({
        value: '2', form: formulario,
        options: [opcion('', 'Selecciona'), opcion('2', 'Águila'), opcion('3', 'Booking')],
        replaceChildren(...nuevas) { this.options = nuevas; },
    });
    Object.defineProperty(selector, 'selectedOptions', {
        get: () => selector.options.filter(item => item.value === selector.value),
    });
    const elementos = {
        'seleccionar-plataforma': selector,
        'controles-filtro-plataforma': control(),
        'filtro-plataforma': filtro,
        'resultado-filtro-plataforma': control(),
        'limpiar-filtro-plataforma': limpiar,
        'form-configurar': configuracion,
    };
    let fallar;
    const ventana = {
        location: { href: 'https://ejemplo.test/configurar.php?idPlataforma=2' },
        gestaloFiltrarCombo: contexto.window.gestaloFiltrarCombo,
        addEventListener() {},
    };
    const documento = {
        currentScript: {dataset: {cachePermitida: '1'}},
        querySelector: () => ({ innerHTML: '' }),
        getElementById: id => elementos[id] || null,
        createElement: () => control(),
    };
    vm.runInNewContext(script, {
        window: ventana, document: documento, URL, URLSearchParams, Event: Evento,
        FormData: function (form) {
            return [['empresa', '1'], ['idPlataforma', form === formulario ? selector.value : '2']];
        },
        fetch: () => new Promise((resolve, reject) => { fallar = reject; }),
        console: { error() {} },
    });
    ventana.probarFiltroRestaurado('');
    filtro.value = 'booking';
    filtro.dispatchEvent(new Evento('input'));
    assert.equal(selector.disabled, true);
    assert.equal(filtro.disabled, true);
    assert.equal(limpiar.disabled, true);
    assert.equal(configuracion.inert, true, 'No se debe permitir editar durante la carga.');
    fallar(new Error('Fallo simulado'));
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(selector.value, '2');
    assert.equal(filtro.value, '');
    assert.equal(selector.disabled, false);
    assert.equal(filtro.disabled, false);
    assert.equal(limpiar.disabled, false);
    assert.equal(configuracion.inert, false, 'La edición debe recuperarse después de un error.');
}

comprobarCargaFallida().then(() => {
    console.log('Filtro de combos y recuperación de plataformas: correctos.');
}).catch(error => {
    console.error(error);
    process.exitCode = 1;
});
