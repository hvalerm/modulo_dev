const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'Estancias', 'Listar', 'listar.php');
const plantilla = fs.readFileSync(archivo, 'utf8');
const script = plantilla.match(/<script>\s*([\s\S]*?)<\/script>/)[1]
    .replace('<?= $ahora->getTimestamp() ?>', '1706702400')
    .replace('<?= $sinSalida ?>', '1');
let reloj = 1706702400000;
class Fecha extends Date { static now() { return reloj; } }
function elemento(extra = {}) {
    return {
        hidden: false, value: '', textContent: '', listeners: {}, ...extra,
        addEventListener(tipo, callback) { this.listeners[tipo] = callback; },
        setAttribute(nombre, valor) { this[nombre] = valor; },
        removeAttribute(nombre) { delete this[nombre]; },
    };
}
const filas = [
    elemento({ dataset: { busqueda: 'Ana', estado: 'en curso', ingreso: '2024-01-31', entradaUtc: '1706702340', salidaUtc: '1706702460' } }),
    elemento({ dataset: { busqueda: 'Luis', estado: 'finalizada', ingreso: '2024-01-29', entradaUtc: '1706529600', salidaUtc: '1706616000' } }),
    elemento({ dataset: { busqueda: 'Eva', estado: 'reservada', ingreso: '2024-02-01', entradaUtc: '', salidaUtc: '1706875200' } }),
];
const pestanas = ['todas', 'actuales', 'anteriores'].map(vista => elemento({
    dataset: { vista }, href: `https://example.test/listar.php?empresa=1&embed=1&vista=${vista}`,
}));
const elementos = Object.fromEntries(['buscar', 'estado', 'desde', 'hasta', 'resultados', 'listado', 'sin-estancias',
    'aviso-anteriores', 'error-actuales', 'error-anteriores'].map(id => [id, elemento()]));
const eventos = {};
const window = {
    location: { href: pestanas[0].href, reload() { throw new Error('Recarga inesperada'); } },
    addEventListener(tipo, callback) { eventos[tipo] = callback; },
    setInterval(callback) { eventos.intervalo = callback; },
};
const history = { pushState(_estado, _titulo, href) { window.location.href = href; } };
const document = {
    querySelectorAll(selector) {
        if (selector === 'tbody tr') return filas;
        if (selector === '.pestanas [data-vista]') return pestanas;
        if (selector === '[data-dialogo]') return [];
        throw new Error('Selector inesperado: ' + selector);
    },
    querySelector(selector) {
        if (selector === '.pestanas [aria-current="page"]') return pestanas[0];
        throw new Error('Selector inesperado: ' + selector);
    },
    getElementById(id) { return elementos[id]; },
};
vm.runInNewContext(script, { document, window, history, URL, Date: Fecha });
function seleccionar(indice) {
    let prevenido = false;
    pestanas[indice].listeners.click({ button: 0, preventDefault() { prevenido = true; } });
    assert.equal(prevenido, true);
}
function visibles() { return filas.map((fila, i) => fila.hidden ? null : i).filter(i => i !== null); }

seleccionar(1);
assert.deepEqual(visibles(), [0]);
assert.equal(elementos.resultados.textContent, '1 de 1 estancias.');
assert.match(window.location.href, /empresa=1&embed=1&vista=actuales/);
elementos.buscar.value = 'Luis';
elementos.buscar.listeners.input();
assert.deepEqual(visibles(), []);
seleccionar(2);
assert.deepEqual(visibles(), [1]);
assert.equal(elementos['aviso-anteriores'].hidden, false);
window.location.href = pestanas[1].href;
eventos.popstate();
assert.deepEqual(visibles(), []);
elementos.buscar.value = '';
elementos.buscar.listeners.input();
assert.deepEqual(visibles(), [0]);
reloj += 61000;
eventos.intervalo();
assert.deepEqual(visibles(), []);
assert.equal(elementos['sin-estancias'].hidden, false);
elementos['error-anteriores'].textContent = 'Error de prueba';
seleccionar(2);
assert.equal(elementos.listado.hidden, true);
assert.equal(elementos['error-anteriores'].hidden, false);
seleccionar(0);
assert.equal(elementos.listado.hidden, false);
assert.deepEqual(visibles(), [0, 1, 2]);
console.log('Pestañas de estancias: navegación, filtros, tiempo y errores correctos.');
