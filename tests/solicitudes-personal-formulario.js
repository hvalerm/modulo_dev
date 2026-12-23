const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Solicitudes', 'solicitudes.php');
const html = fs.readFileSync(archivo, 'utf8');
const coincidencia = html.match(/<\?php if \(\$seccion === 'solicitudes'\): \?>\s*<script>([\s\S]*?)<\/script>/);
assert.ok(coincidencia, 'No se encontró el script de solicitudes.');

const formulario = {
    addEventListener(tipo, callback) {
        assert.equal(tipo, 'submit');
        this.enviar = callback;
    },
};
let confirmar = false;
let mensaje;
vm.runInNewContext(coincidencia[1], {
    document: {
        querySelectorAll(selector) {
            assert.equal(selector, '.cancelar-form');
            return [formulario];
        },
    },
    window: { confirm(texto) { mensaje = texto; return confirmar; } },
});

let prevenido = false;
const evento = { preventDefault() { prevenido = true; } };
formulario.enviar(evento);
assert.equal(prevenido, true);
assert.match(mensaje, /Cancelar esta solicitud pendiente/);
confirmar = true;
prevenido = false;
formulario.enviar(evento);
assert.equal(prevenido, false);
console.log('Solicitud de personal: confirmación de cancelación correcta. Sin BD.');
