const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Faltas', 'faltas.php'), 'utf8');
const campos = [{ disabled: false, required: false }, { disabled: false, required: false }];
const intervalo = { hidden: false, querySelectorAll: () => campos };
const hoy = { hidden: false };
const radios = ['hoy', 'intervalo'].map(value => ({
    value, addEventListener(evento, callback) { this.cambiar = callback; },
}));
let seleccionado = radios[0];
vm.runInNewContext(fuente.match(/<script>([\s\S]*?)<\/script>/)[1], {
    document: {
        getElementById(id) { return id === 'intervaloFalta' ? intervalo : hoy; },
        querySelector() { return seleccionado; },
        querySelectorAll() { return radios; },
    },
});
assert.equal(intervalo.hidden, true);
assert.equal(hoy.hidden, false);
assert.ok(campos.every(c => c.disabled && !c.required));
seleccionado = radios[1];
seleccionado.cambiar();
assert.equal(intervalo.hidden, false);
assert.equal(hoy.hidden, true);
assert.ok(campos.every(c => !c.disabled && c.required));
seleccionado = radios[0];
seleccionado.cambiar();
assert.ok(campos.every(c => c.disabled && !c.required));
console.log('Faltas: Por hoy/Por intervalo muestran y exigen las fechas adecuadas.');
