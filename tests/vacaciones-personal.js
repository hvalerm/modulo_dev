const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Vacaciones', 'vacaciones.php'), 'utf8');
const script = pagina.match(/<script>\s*([\s\S]*?)<\/script>/)[1];
function opcion(value, textContent) {
    return { value, textContent, cloneNode() { return opcion(this.value, this.textContent); } };
}
const personal = {
    value: '',
    options: [
        opcion('', 'Selecciona una persona'),
        opcion('1', 'Ána Pérez — DNI 123'),
        opcion('2', 'Luis Torres — PAS 456'),
    ],
    replaceChildren(...opciones) { this.options = opciones; },
};
let filtrar;
const filtro = {
    value: '',
    addEventListener(evento, callback) {
        if (evento === 'input') filtrar = callback;
    },
};
vm.runInNewContext(script, {
    document: { getElementById(id) { return { personalVacaciones: personal, filtroPersonal: filtro }[id]; } },
});
const buscar = texto => {
    filtro.value = texto;
    filtrar();
    return personal.options.map(opcion => opcion.value);
};
assert.deepEqual(buscar(' ANA '), ['', '1']);
assert.deepEqual(buscar('torres'), ['', '2']);
assert.deepEqual(buscar('456'), ['', '2']);
assert.deepEqual(buscar('sin coincidencias'), ['']);
assert.deepEqual(buscar(''), ['', '1', '2']);
personal.value = '1';
assert.deepEqual(buscar('Luis'), ['', '1', '2']);
assert.equal(personal.value, '1');
assert.deepEqual(buscar('sin coincidencias'), ['', '1']);
assert.equal(personal.value, '1');
assert.deepEqual(buscar(''), ['', '1', '2']);
vm.runInNewContext(script, { document: { getElementById() { return null; } } });
console.log('Vacaciones: filtro de personal correcto y selección conservada.');
