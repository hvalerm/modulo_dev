const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'Reservas', 'Listar', 'listar.php'), 'utf8');
const script = pagina.match(/<script>\s*(document\.querySelectorAll\('tr\[data-reserva-url\]'\)[\s\S]*?)<\/script>/);
assert.ok(script, 'El historial debe permitir abrir la reserva desde su fila.');

let click;
let seleccion = '';
const fila = {
    dataset: { reservaUrl: '../Modificar/modificar.php?idEstancia=4&historial=1' },
    addEventListener(tipo, callback) { assert.equal(tipo, 'click'); click = callback; },
};
const window = { location: { href: '' }, getSelection: () => ({ toString: () => seleccion }) };
vm.runInNewContext(script[1], {
    window,
    document: { querySelectorAll: selector => {
        assert.equal(selector, 'tr[data-reserva-url]');
        return [fila];
    } },
});

click({ target: { closest: () => null } });
assert.equal(window.location.href, fila.dataset.reservaUrl);
window.location.href = '';
click({ target: { closest: () => ({}) } });
assert.equal(window.location.href, '', 'Los controles de acciones deben conservar su comportamiento.');
seleccion = 'texto seleccionado';
click({ target: { closest: () => null } });
assert.equal(window.location.href, '', 'Seleccionar texto no debe abrir la reserva.');
console.log('Historial: selección de fila y controles correcta.');
