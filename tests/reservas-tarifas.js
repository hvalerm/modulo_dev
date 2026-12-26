'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const carpeta = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'Reservas', 'Modificar');
const pagina = fs.readFileSync(path.join(carpeta, 'modificar.php'), 'utf8');
assert.ok(pagina.includes('<script src="tarifas-reserva.js"></script>'));
const script = fs.readFileSync(path.join(carpeta, 'tarifas-reserva.js'), 'utf8');

const control = datos => Object.assign({
    eventos: {}, addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
}, datos);
const entrada = control({value: '2025-01-01T15:00'});
const salida = control({value: '2025-01-05T11:00'});
const radio = control({required: false});
const tarifas = {
    hidden: true,
    dataset: {entrada: '2025-01-02', salida: '2025-01-04', moneda: 'PEN',
        precioReservado: '100.00', precioActual: '120.00',
        noches: JSON.stringify({'2025-01-02': '80.00', '2025-01-03': '80.00'}),
        cargos: JSON.stringify([{importe: '10.00', noches: ['2025-01-02']}])},
    querySelectorAll: () => [radio],
};
const total = {textContent: ''};
const nuevos = {value: JSON.stringify([{importe: '5.00', noches: ['2025-01-04']}])};
const formulario = {elements: {previstoCheckIn: entrada, previstoCheckOut: salida,
    opcionTarifa: {value: 'reservada'}}};
const ids = {tarifaNoches: tarifas, modificarReserva: formulario, campoPrecioManual: null,
    'cargos-extra-nuevos-datos': nuevos, totalProyectado: total};
let cambioCargos;
vm.runInNewContext(script, {document: {
    getElementById: id => ids[id],
    addEventListener(tipo, callback) { assert.equal(tipo, 'gestalo-cargos-extra-cambiados'); cambioCargos = callback; },
}});
assert.equal(tarifas.hidden, false);
assert.equal(radio.required, true);
assert.equal(total.textContent, 'Total estimado: PEN 375.00');
nuevos.value = 'incorrecto';
cambioCargos();
assert.match(total.textContent, /No se pudo verificar/);
entrada.value = '2025-01-02T15:00';
salida.value = '2025-01-04T11:00';
entrada.eventos.change();
assert.equal(tarifas.hidden, true);
assert.equal(radio.required, false);
console.log('Reserva: cálculo de tarifas y cargos extra correcto. Sin BD.');
