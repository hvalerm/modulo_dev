'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Elemento {
    constructor() {
        this.children = [];
        this.listeners = {};
        this.attributes = {};
        this.dataset = {};
        this.textContent = '';
        this.disabled = false;
        this.hidden = false;
        this.classes = new Set();
        this.classList = {
            toggle: (nombre, activo) => activo ? this.classes.add(nombre) : this.classes.delete(nombre),
        };
    }

    addEventListener(tipo, funcion) { this.listeners[tipo] = funcion; }
    dispatchEvent(evento) { this.listeners[evento.type]?.(evento); }
    setAttribute(nombre, valor) { this.attributes[nombre] = valor; }
    append(elemento) { this.children.push(elemento); }
    replaceChildren(...elementos) { this.children = elementos; }
    click() {
        if (!this.disabled && this.listeners.click) this.listeners.click();
    }
}

const ids = ['calendario', 'dias', 'mes-actual', 'mes-anterior', 'mes-siguiente', 'seleccion', 'mensaje', 'limpiar', 'fechaEntrada', 'fechaSalida', 'totalReserva'];
const elementos = Object.fromEntries(ids.map(id => [id, new Elemento()]));
elementos.calendario.dataset.hoy = '2026-12-10';
elementos.calendario.dataset.horaEntrada = '15:00:00';
elementos.calendario.dataset.horaSalida = '11:00:00';
elementos.calendario.dataset.zonaHoraria = 'America/Lima';
elementos.calendario.dataset.precio = '19.99';
elementos.calendario.dataset.moneda = 'PEN';
elementos.calendario.dataset.reservas = JSON.stringify([{
    inicio: '2026-12-20', fin: '2026-12-22',
    inicioUTC: Date.parse('2026-12-20T20:00:00Z') / 1000, finUTC: Date.parse('2026-12-22T16:00:00Z') / 1000,
}]);
const document = {
    getElementById: id => elementos[id],
    createElement: () => new Elemento(),
};
class Evento { constructor(tipo) { this.type = tipo; } }
const script = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Nucleo', 'calendario.js'), 'utf8');
vm.runInNewContext(script, {document, Intl, Date, JSON, Event: Evento});

const dia = numero => {
    const boton = elementos.dias.children.find(elemento => String(elemento.textContent) === numero.toString());
    assert.ok(boton, 'No se encontró el día ' + numero);
    return boton;
};
const limpiar = () => elementos.limpiar.click();
const texto = () => elementos.seleccion.textContent;

assert.match(dia(9).attributes['aria-label'], /sin noche reservada, fecha pasada/);
assert.match(dia(19).attributes['aria-label'], /sin noche reservada$/);
assert.match(dia(20).attributes['aria-label'], /noche reservada$/);

const seleccionado = dia(18);
seleccionado.click();
assert.equal(dia(18), seleccionado, 'Al seleccionar debe conservarse el botón que recibe el foco.');
assert.equal(seleccionado.attributes['aria-pressed'], 'true');
assert.match(texto(), /^Fecha seleccionada:/);
dia(15).click();
const seleccionInversa = texto();
assert.match(seleccionInversa, /^Check-in: 15 de diciembre.*Check-out: 18 de diciembre/);
assert.equal(elementos.fechaEntrada.value, '2026-12-15');
assert.equal(elementos.fechaSalida.value, '2026-12-18');
assert.equal(elementos.totalReserva.textContent, '3 noches · Total: PEN 59.97');
elementos.calendario.dataset.precio = '25.50';
elementos.calendario.listeners['precio-cambiado']();
assert.equal(elementos.totalReserva.textContent, '3 noches · Total: PEN 76.50');
assert.equal(dia(18), seleccionado, 'El precio no debe reconstruir el calendario.');
elementos.calendario.dataset.precio = '19.99';
elementos.calendario.listeners['precio-cambiado']();
assert.ok(dia(16).classes.has('rango'));
limpiar();
assert.equal(seleccionado.attributes['aria-pressed'], 'false');
assert.ok(!dia(16).classes.has('rango'));
assert.equal(elementos.totalReserva.textContent, 'Selecciona las fechas para calcular el total.');
dia(15).click();
dia(18).click();
assert.equal(texto(), seleccionInversa);

limpiar();
assert.ok(dia(20).disabled && dia(20).classes.has('reservado'));
assert.ok(dia(21).disabled && dia(21).classes.has('reservado'));
assert.ok(!dia(19).disabled && !dia(22).disabled);
const sinSeleccion = texto();
dia(20).click();
assert.equal(texto(), sinSeleccion);
dia(19).click();
const primeraSeleccion = texto();
assert.match(primeraSeleccion, /^Fecha seleccionada: 19 de diciembre/);
dia(20).click();
dia(21).click();
assert.equal(texto(), primeraSeleccion);
assert.equal(elementos.fechaEntrada.value, '');
assert.equal(elementos.fechaSalida.value, '');
limpiar();
dia(22).click();
dia(23).click();
assert.match(texto(), /^Check-in: 22 de diciembre.*Check-out: 23 de diciembre/);
limpiar();
dia(22).click();
dia(19).click();
assert.match(elementos.mensaje.textContent, /noches reservadas/);
limpiar();
dia(19).click();
dia(22).click();
assert.match(elementos.mensaje.textContent, /noches reservadas/);
limpiar();
dia(21).click();
assert.equal(texto(), sinSeleccion);
limpiar();
dia(15).click();
dia(15).click();
assert.match(elementos.mensaje.textContent, /dos fechas distintas/);
assert.ok(dia(9).disabled);

limpiar();
elementos['mes-siguiente'].click();
assert.notEqual(dia(18), seleccionado, 'Al cambiar de mes deben renovarse los días.');
dia(3).click();
elementos['mes-anterior'].click();
dia(30).click();
assert.match(texto(), /^Check-in: 30 de diciembre.*Check-out: 3 de enero/);
assert.equal(elementos.totalReserva.textContent, '4 noches · Total: PEN 79.96');
elementos['mes-siguiente'].click();
assert.equal(dia(3).attributes['aria-pressed'], 'true');
assert.ok(dia(1).classes.has('rango'));
elementos['mes-anterior'].click();
limpiar();
assert.equal(texto(), 'Selecciona una fecha.');

elementos.calendario.dataset.precio = '99999999999.99';
dia(23).click();
for (let i = 0; i < 4; i++) elementos['mes-siguiente'].click();
dia(3).click();
assert.match(elementos.totalReserva.textContent, /supera el máximo permitido/);
limpiar();
for (let i = 0; i < 4; i++) elementos['mes-anterior'].click();
elementos.calendario.dataset.precio = '19.99';

elementos.calendario.dataset.reservas = JSON.stringify([{
    inicio: '2026-12-20', fin: '2026-12-22',
    inicioUTC: Date.parse('2026-12-20T14:00:00Z') / 1000, finUTC: Date.parse('2026-12-22T21:00:00Z') / 1000,
}]);
vm.runInNewContext(script, {document, Intl, Date, JSON, Event: Evento});
dia(19).click();
dia(20).click();
assert.match(texto(), /^Fecha seleccionada: 19 de diciembre/);
assert.ok(dia(20).disabled);
limpiar();
dia(22).click();
assert.match(elementos.mensaje.textContent, /reservada/);

elementos.fechaEntrada.value = '2026-12-19';
elementos.fechaSalida.value = '2026-12-20';
vm.runInNewContext(script, {document, Intl, Date, JSON, Event: Evento});
assert.equal(elementos.fechaEntrada.value, '');
assert.equal(elementos.fechaSalida.value, '');
assert.match(elementos.mensaje.textContent, /ya está reservada/);
assert.equal(texto(), 'Selecciona una fecha.');

elementos.calendario.dataset.reservas = JSON.stringify([{
    inicio: '2026-12-20', fin: null,
    inicioUTC: Date.parse('2026-12-20T20:00:00Z') / 1000, finUTC: null,
}]);
vm.runInNewContext(script, {document, Intl, Date, JSON, Event: Evento});
assert.ok(dia(20).disabled && dia(22).disabled);
dia(19).click();
dia(22).click();
assert.equal(elementos.fechaSalida.value, '');
limpiar();
elementos['mes-siguiente'].click();
assert.ok(dia(3).disabled, 'La ocupación abierta debe bloquear también meses posteriores.');

console.log('Pruebas de selección del calendario: correctas.');
