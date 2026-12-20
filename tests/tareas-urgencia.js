const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Tareas', 'tareas.php');
const pagina = fs.readFileSync(archivo, 'utf8');
const combo = pagina.match(/<select name="prioridad"[^>]*>([\s\S]*?)<\/select>/);
assert.ok(combo, 'Falta el combo de urgencia');
const opciones = [...combo[1].matchAll(/<option value="([^"]+)" data-descripcion="([^"]+)"( selected)?>([^<]+)<\/option>/g)];
assert.deepEqual(opciones.map(opcion => opcion[1]), ['baja', 'normal', 'alta', 'urgente']);
assert.equal(opciones.find(opcion => opcion[3])[1], 'normal');

let cambio;
const prioridad = {
    selectedOptions: [{ dataset: { descripcion: opciones[1][2] } }],
    addEventListener(evento, callback) {
        if (evento === 'change') cambio = callback;
    },
};
const descripcion = { textContent: '' };
const document = {
    getElementById(id) {
        return { crearPrioridad: prioridad, descripcionPrioridad: descripcion }[id] || null;
    },
    querySelectorAll() { return []; },
};
const script = pagina.match(/<script>\s*([\s\S]*?)<\/script>/)[1]
    .replace(/<\?=[\s\S]*?\?>/g, '[]');
vm.runInNewContext(script, { document });
assert.equal(descripcion.textContent, 'Dentro del horario habitual.');
for (const [indice, esperado] of [
    [0, 'Puede hacerse otro día.'],
    [2, 'Necesita atención hoy.'],
    [3, 'Debe hacerse de inmediato.'],
    [1, 'Dentro del horario habitual.'],
]) {
    prioridad.selectedOptions = [{ dataset: { descripcion: opciones[indice][2] } }];
    cambio();
    assert.equal(descripcion.textContent, esperado);
}
console.log('Tareas: descripción de urgencia actualizada correctamente.');
