'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function elemento(extra = {}) {
    return {
        value: '', dataset: {}, hidden: false, listeners: {}, textContent: '',
        addEventListener(tipo, fn) {
            const anterior = this.listeners[tipo];
            this.listeners[tipo] = anterior ? evento => { anterior(evento); fn(evento); } : fn;
        },
        querySelector() { return null; },
        querySelectorAll() { return []; },
        setAttribute(nombre, valor) { this[nombre] = valor; },
        dispatchEvent(evento) { this.listeners[evento.type]?.(evento); },
        focus() { this.enfocado = true; },
        ...extra,
    };
}
const radios = {
    reserva: elemento({ value: 'reserva', checked: true }),
    alojamiento: elemento({ value: 'alojamiento', checked: false }),
};
const modoHuesped = {
    existente: elemento({ value: 'existente', checked: true }),
    nuevo: elemento({ value: 'nuevo', checked: false }),
};
let modoHuespedActual = 'existente';
const camposHuesped = {
    nombres: elemento({ value: '' }),
    apellidos: elemento({ value: '' }),
};
const huesped = elemento({
    value: '1',
    options: [
        opcion('', 'Selecciona un huésped'),
        opcion('1', 'Ana López — DNI 123', { vetado: '0' }),
        opcion('2', 'José Pérez — DNI 456', { vetado: '1' }),
    ],
    selectedOptions: [{ dataset: { nombre: 'Ana Ejemplo', vetado: '0' }, textContent: 'Ana Ejemplo — DNI 1' }],
});
const cargosSimulados = [];
const acompanantesSimulados = [];

function opcion(value, textContent, dataset = {}) {
    return {
        value, textContent, dataset, disabled: false,
        cloneNode() { return opcion(this.value, this.textContent, { ...this.dataset }); },
    };
}

function selector(nombre, opciones, valor = '') {
    const control = elemento({ dataset: { campo: nombre }, options: opciones });
    let seleccionado = valor;
    Object.defineProperties(control, {
        value: { get: () => seleccionado, set: valor => { seleccionado = valor; } },
        selectedOptions: { get: () => control.options.filter(item => item.value === seleccionado) },
    });
    control.replaceChildren = (...nuevas) => { control.options = nuevas; };
    control.append = opcion => control.options.push(opcion);
    return control;
}

function crearAcompanante() {
    const campos = {
        tipo: selector('tipo', [opcion('existente', 'Existente'), opcion('nuevo', 'Nuevo')], 'existente'),
        idHuesped: selector('idHuesped', []),
        estadoVetado: elemento({ dataset: { campo: 'estadoVetado' } }),
        tipoDocumento: selector('tipoDocumento', [
            opcion('', 'Selecciona una opción'),
            opcion('DNI - Perú', 'DNI - Perú', { busqueda: 'Documento Nacional de Identidad' }),
            opcion('PAS - Perú', 'PAS - Perú', { busqueda: 'Pasaporte' }),
        ]),
        nacionalidad: selector('nacionalidad', [
            opcion('', 'Sin especificar'),
            opcion('Peruana - Perú', 'Peruana - Perú'),
            opcion('Española - España', 'Española - España'),
        ]),
    };
    const nombresFiltros = ['idHuesped', 'tipoDocumento', 'nacionalidad'];
    const filtros = Object.fromEntries(nombresFiltros.map(nombre => [nombre, elemento({ dataset: { filtro: nombre } })]));
    const botones = Object.fromEntries(nombresFiltros.map(nombre => [nombre, elemento()]));
    const etiquetas = Object.fromEntries(nombresFiltros.map(nombre => [nombre, elemento()]));
    const aviso = elemento({ hidden: true });
    const existente = elemento({ querySelectorAll: () => [campos.idHuesped, campos.estadoVetado, filtros.idHuesped, botones.idHuesped] });
    const nuevo = elemento({ querySelectorAll: () => [campos.tipoDocumento, campos.nacionalidad, filtros.tipoDocumento,
        filtros.nacionalidad, botones.tipoDocumento, botones.nacionalidad] });
    const quitar = elemento();
    const campo = elemento({
        campos, filtros, botones, etiquetas, aviso, existente, nuevo,
        querySelectorAll(consulta) {
            if (consulta === '[data-campo]') return Object.values(campos);
            if (consulta === '[data-filtro]') return Object.values(filtros);
            return [];
        },
        querySelector(consulta) {
            if (consulta === '[data-existente]') return existente;
            if (consulta === '[data-nuevo]') return nuevo;
            if (consulta === '[data-aviso-vetado]') return aviso;
            if (consulta === '[data-quitar]') return quitar;
            const encontrado = consulta.match(/^\[data-(campo|limpiar-filtro|etiqueta-filtro)=["']?([^"'\]]+)["']?\]$/);
            if (!encontrado) return null;
            const grupos = { campo: campos, 'limpiar-filtro': botones, 'etiqueta-filtro': etiquetas };
            return grupos[encontrado[1]][encontrado[2]];
        },
        remove() { acompanantesSimulados.splice(acompanantesSimulados.indexOf(this), 1); },
    });
    return campo;
}
const elementos = {
    formularioReserva: elemento({
        querySelector: () => modoHuesped[modoHuespedActual],
        querySelectorAll: () => Object.values(modoHuesped),
    }),
    huespedExistente: elemento({ querySelectorAll: () => [] }),
    huespedNuevo: elemento({
        querySelector: selector => selector.includes('nombres') ? camposHuesped.nombres : camposHuesped.apellidos,
        querySelectorAll: () => Object.values(camposHuesped),
    }),
    idHuesped: huesped,
    estadoVetado: elemento(),
    avisoVetado: elemento(),
    buscarHuesped: elemento(),
    calendario: elemento({
        dataset: {
            precio: '19.99', moneda: 'PEN', horaEntrada: '15:00:00', horaSalida: '11:00:00',
            zonaHoraria: 'America/Lima',
        },
        dispatchEvent(evento) {
            this.evento = evento.type;
            if (evento.type === 'precio-cambiado') this.listeners['seleccion-actualizada']?.();
        },
    }),
    dialogoPrecio: elemento({
        showModal() { this.abierto = true; },
        close() { this.abierto = false; },
    }),
    formularioPrecio: elemento({
        querySelector(selector) {
            if (selector.endsWith(':checked')) return Object.values(radios).find(radio => radio.checked);
            return selector.includes('alojamiento') ? radios.alojamiento : radios.reserva;
        },
    }),
    nuevoPrecio: elemento({
        setCustomValidity(valor) { this.error = valor; },
        reportValidity() { this.informado = true; },
    }),
    alcanceTarifa: elemento({ value: 'actual' }),
    precioTarifa: elemento(),
    cambiarPrecio: elemento(),
    cancelarPrecio: elemento(),
    precioPorNoche: elemento({ textContent: 'PEN 19.99' }),
    totalReserva: elemento({ textContent: 'Selecciona las fechas para calcular el total.' }),
    fechaEntrada: elemento(),
    fechaSalida: elemento(),
    acompanantes: elemento({
        dataset: { valores: '[{"tipo":"existente","idHuesped":"2"},{"tipo":"nuevo","tipoDocumento":"DNI - Perú","nacionalidad":"Española - España"}]' },
        append(campo) { acompanantesSimulados.push(campo); },
    }),
    plantillaAcompanante: { content: { firstElementChild: { cloneNode: crearAcompanante } } },
    cargosExtra: elemento({ dataset: { valores: '[]' }, querySelectorAll: () => cargosSimulados }),
    avisoNochesCargos: elemento(),
    agregarAcompanante: elemento(),
    agregarCargo: elemento(),
    resumenFechas: elemento(),
    resumenHuesped: elemento(),
    resumenPrecio: elemento(),
    resumenTotal: elemento(),
    resumenAplicacion: elemento(),
    resumenAdvertencia: elemento(),
    anuncioResumen: elemento(),
    mensaje: elemento(),
};
const document = { getElementById: id => elementos[id] };
class Evento { constructor(tipo) { this.type = tipo; } }
const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Nucleo', 'reserva.js');
assert.equal(elementos.formularioReserva.querySelector('[name=tipoHuesped]:checked').value, 'existente');
const contexto = { document, window: {}, Event: Evento, Array, Intl, Date };
const interacciones = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'util', 'interacciones-filtros.php'), 'utf8');
const filtroCompartido = interacciones.match(/window\.gestaloFiltrarCombo = [\s\S]*?\n\s*};/);
assert.ok(filtroCompartido, 'Debe existir el filtro compartido');
vm.runInNewContext(filtroCompartido[0], contexto);
vm.runInNewContext(fs.readFileSync(archivo, 'utf8'), contexto);
const abrir = () => elementos.cambiarPrecio.listeners.click();
const aplicar = () => elementos.formularioPrecio.listeners.submit({ preventDefault() {} });

abrir();
assert.equal(elementos.dialogoPrecio.abierto, true);
assert.equal(elementos.nuevoPrecio.value, '19.99');
elementos.nuevoPrecio.value = '27,5';
aplicar();
assert.equal(elementos.precioTarifa.value, '27.50');
assert.equal(elementos.alcanceTarifa.value, 'reserva');
assert.equal(elementos.precioPorNoche.textContent, 'PEN 27.50');
assert.equal(elementos.resumenPrecio.textContent, 'PEN 27.50');
assert.equal(elementos.resumenAplicacion.textContent, 'Solo esta reserva; no cambia el precio del alojamiento ni otras reservas.');
assert.equal(elementos.calendario.evento, 'precio-cambiado');
assert.equal(elementos.dialogoPrecio.abierto, false);

elementos.fechaEntrada.value = '2026-12-15';
elementos.fechaSalida.value = '2026-12-18';
elementos.totalReserva.textContent = '3 noches · Total: PEN 82.50';
elementos.calendario.listeners['seleccion-actualizada']();
assert.match(elementos.resumenFechas.textContent, /15 de diciembre de 2026 · 15:00; salida: 18 de diciembre de 2026 · 11:00 \(America\/Lima\)/);
assert.equal(elementos.resumenTotal.textContent, '3 noches · Total: PEN 82.50');
assert.match(elementos.anuncioResumen.textContent, /Fechas de reserva actualizadas.*3 noches/);
assert.equal(elementos.resumenHuesped.textContent, 'Ana Ejemplo');

cargosSimulados.push({
    querySelector: selector => {
        assert.notEqual(selector, '[data-noches]', 'Cambiar la tarifa no debe reemplazar las noches del cargo.');
        return { value: '10.00' };
    },
    querySelectorAll: () => [{}, {}],
});
elementos.cargosExtra.listeners.input({ target: { matches: () => false } });
assert.equal(elementos.resumenTotal.textContent, '3 noches · Total: PEN 102.50');
elementos.calendario.dataset.precio = '30.00';
elementos.calendario.listeners['seleccion-actualizada']();
assert.equal(elementos.resumenTotal.textContent, '3 noches · Total: PEN 110.00');
elementos.calendario.dataset.precio = '27.50';
cargosSimulados.length = 0;

modoHuesped.existente.checked = false;
modoHuesped.nuevo.checked = true;
modoHuespedActual = 'nuevo';
modoHuesped.nuevo.listeners.change();
assert.match(elementos.anuncioResumen.textContent, /Huésped titular actualizado.*Completa los nombres/);
camposHuesped.nombres.value = 'Luis';
camposHuesped.apellidos.value = 'Prueba';
camposHuesped.nombres.listeners.input();
assert.equal(elementos.resumenHuesped.textContent, 'Luis Prueba (nuevo huésped)');

abrir();
radios.reserva.checked = false;
radios.alojamiento.checked = true;
elementos.nuevoPrecio.value = '35.00';
elementos.cancelarPrecio.listeners.click();
assert.equal(elementos.precioTarifa.value, '27.50');
assert.equal(elementos.alcanceTarifa.value, 'reserva');
radios.reserva.checked = false;
radios.alojamiento.checked = true;
elementos.nuevoPrecio.value = '-1';
aplicar();
assert.match(elementos.nuevoPrecio.error, /Ingresa un precio/);
assert.equal(elementos.precioTarifa.value, '27.50');
elementos.nuevoPrecio.value = '35.00';
aplicar();
assert.equal(elementos.alcanceTarifa.value, 'alojamiento');
assert.equal(elementos.precioTarifa.value, '35.00');
assert.match(elementos.resumenAplicacion.textContent, /actualizará el precio del alojamiento/);

const primero = acompanantesSimulados[0];
assert.equal(primero.campos.idHuesped.value, '2');
assert.equal(primero.aviso.hidden, false);
assert.equal(primero.campos.estadoVetado.value, '1');
const restauradoNuevo = acompanantesSimulados[1];
assert.equal(restauradoNuevo.campos.tipoDocumento.value, 'DNI - Perú');
assert.equal(restauradoNuevo.campos.nacionalidad.value, 'Española - España');
restauradoNuevo.filtros.nacionalidad.value = 'peru';
restauradoNuevo.filtros.nacionalidad.dispatchEvent(new Evento('input'));
assert.equal(restauradoNuevo.campos.nacionalidad.value, 'Peruana - Perú');
huesped.options = huesped.options.slice(0, 2);
elementos.agregarAcompanante.listeners.click();
const segundo = acompanantesSimulados[2];
assert.equal(segundo.campos.idHuesped.value, '');
assert.notEqual(primero.campos.idHuesped.options[2], segundo.campos.idHuesped.options[2]);
assert.notEqual(primero.filtros.idHuesped.id, segundo.filtros.idHuesped.id);
assert.equal(segundo.etiquetas.idHuesped.htmlFor, segundo.filtros.idHuesped.id);
assert.equal(segundo.filtros.idHuesped['aria-controls'], segundo.campos.idHuesped.id);
segundo.filtros.idHuesped.value = 'jose';
segundo.filtros.idHuesped.dispatchEvent(new Evento('input'));
assert.equal(segundo.campos.idHuesped.value, '2');
assert.equal(segundo.aviso.hidden, false);
assert.equal(primero.campos.idHuesped.value, '2');
segundo.filtros.idHuesped.value = 'sin coincidencia';
segundo.filtros.idHuesped.dispatchEvent(new Evento('input'));
assert.equal(segundo.campos.idHuesped.value, '');
assert.equal(segundo.aviso.hidden, true);
segundo.botones.idHuesped.dispatchEvent(new Evento('click'));
assert.equal(segundo.filtros.idHuesped.value, '');
assert.equal(segundo.filtros.idHuesped.enfocado, true);

segundo.campos.tipo.value = 'nuevo';
segundo.campos.tipo.dispatchEvent(new Evento('change'));
assert.equal(segundo.filtros.idHuesped.disabled, true);
assert.equal(segundo.filtros.tipoDocumento.disabled, false);
segundo.filtros.tipoDocumento.value = 'identidad';
segundo.filtros.tipoDocumento.dispatchEvent(new Evento('input'));
assert.equal(segundo.campos.tipoDocumento.value, 'DNI - Perú');
segundo.filtros.nacionalidad.value = 'espana';
segundo.filtros.nacionalidad.dispatchEvent(new Evento('input'));
assert.equal(segundo.campos.nacionalidad.value, 'Española - España');
segundo.botones.tipoDocumento.dispatchEvent(new Evento('click'));
assert.equal(segundo.campos.tipoDocumento.value, 'DNI - Perú');
assert.equal(segundo.campos.nacionalidad.value, 'Española - España');
assert.equal(segundo.campos.tipoDocumento.name, 'acompanantes[2][tipoDocumento]');
console.log('Acompañantes: filtros independientes, selección y advertencias correctos.');
console.log('Precio de reserva: diálogo, alcance, cancelación y validación correctos.');
