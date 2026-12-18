const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'Estancias', 'Listar', 'listar.php');
const codigo = fs.readFileSync(archivo, 'utf8').match(/<script>([\s\S]*?)<\/script>/)[1];
const controles = Object.fromEntries(['buscar', 'estado', 'desde', 'hasta'].map(id => [id, {
    value: '',
    addEventListener(tipo, callback) { this[tipo] = callback; },
}]));
const resultados = { textContent: '' };
const dialogos = [{ abierto: 0, showModal() { this.abierto++; } }, { abierto: 0, showModal() { this.abierto++; } }];
const botones = dialogos.map((dialogo, indice) => ({
    dataset: { dialogo: `estancia-${indice}` },
    addEventListener(tipo, callback) { this[`${tipo}Evento`] = callback; },
    click() { this.clickEvento(); },
}));
const filas = [
    { dataset: { busqueda: 'Ángela Habitación Sol Casa', estado: 'reservada', ingreso: '2026-12-17' }, boton: botones[0] },
    { dataset: { busqueda: 'Luis Suite Mar', estado: 'en curso', ingreso: '2026-12-18' }, boton: botones[1] },
].map(fila => Object.assign(fila, {
    hidden: false,
    addEventListener(tipo, callback) { this[tipo] = callback; },
    querySelector() { return this.boton; },
}));
const document = {
    querySelectorAll(selector) { return selector === 'tbody tr' ? filas : botones; },
    getElementById(id) {
        if (id === 'resultados') return resultados;
        if (id.startsWith('estancia-')) return dialogos[Number(id.slice(9))];
        return controles[id];
    },
};
vm.runInNewContext(codigo, { document });
controles.buscar.value = 'habitacion';
controles.buscar.input();
assert.deepEqual(filas.map(fila => fila.hidden), [false, true]);
assert.equal(resultados.textContent, '1 de 2 estancias.');
controles.buscar.value = '';
controles.estado.value = 'en curso';
controles.desde.value = '2026-12-18';
controles.hasta.value = '2026-12-18';
controles.estado.input();
assert.deepEqual(filas.map(fila => fila.hidden), [true, false]);
controles.hasta.value = '2026-12-17';
controles.hasta.input();
assert.deepEqual(filas.map(fila => fila.hidden), [true, true]);
assert.equal(resultados.textContent, '0 de 2 estancias.');
filas[0].click({ target: { closest: () => null } });
assert.equal(dialogos[0].abierto, 1);
filas[0].click({ target: { closest: () => botones[0] } });
assert.equal(dialogos[0].abierto, 1);
botones[1].click();
assert.equal(dialogos[1].abierto, 1);
vm.runInNewContext(codigo, { document: { querySelectorAll: () => [], getElementById: () => null } });
console.log('Listado de estancias: filtros y selección correctos.');
