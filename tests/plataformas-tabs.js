const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'util', 'pestanas_plataformas.php');
const script = fs.readFileSync(archivo, 'utf8').match(/<script>\s*([\s\S]*?)<\/script>/)[1];
let pulsacion;
let seleccionar = null;
let configurar = null;
let respuesta = false;
let confirmaciones = 0;
const document = {
    addEventListener(tipo, callback) { if (tipo === 'click') pulsacion = callback; },
    getElementById(id) { return id === 'form-elegir' ? seleccionar : configurar; },
};
const window = { confirm() { confirmaciones++; return respuesta; } };
class FormDataPrueba {
    constructor(formulario) { this.valores = [['condiciones', formulario.valor]]; }
    [Symbol.iterator]() { return this.valores[Symbol.iterator](); }
}
vm.runInNewContext(script, { document, window, FormData: FormDataPrueba, URLSearchParams, Array });
function cambiarPestana() {
    let cancelada = false;
    pulsacion({
        button: 0, target: { closest: () => ({}) },
        preventDefault() { cancelada = true; },
    });
    return cancelada;
}

const casilla = { checked: true, dataset: { guardada: '1' } };
seleccionar = { querySelectorAll: () => [casilla] };
assert.equal(cambiarPestana(), false);
assert.equal(confirmaciones, 0);
casilla.checked = false;
assert.equal(cambiarPestana(), true);
respuesta = true;
assert.equal(cambiarPestana(), false);
seleccionar = null;
configurar = { dataset: { gestaloEstadoInicial: 'condiciones=inicial', gestaloEdicionPendiente: '0' }, valor: 'inicial' };
respuesta = false;
assert.equal(cambiarPestana(), false);
configurar.valor = 'editada';
assert.equal(cambiarPestana(), true);
configurar.valor = 'inicial';
configurar.dataset.gestaloEdicionPendiente = '1';
assert.equal(cambiarPestana(), true);
console.log('Pestañas de plataformas: cambios sin guardar protegidos.');
