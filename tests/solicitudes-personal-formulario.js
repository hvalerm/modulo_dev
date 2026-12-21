const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Solicitudes', 'solicitudes.php');
const html = fs.readFileSync(archivo, 'utf8');
const script = html.match(/<script>\s*([\s\S]*?)<\/script>/)[1];

function elemento(valor = '') {
    return {
        value: valor, hidden: false, required: false, eventos: {},
        addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
    };
}
const ids = Object.fromEntries([
    'tipoAccion', 'tipoMovimiento', 'idArticulo', 'articuloCampo', 'unidadesCampo',
    'cantidadCampo', 'destinoCampo', 'unidadAjusteCampo', 'tipoMovimientoCampo',
    'idUnidad', 'cantidadSolicitada', 'destino', 'solicitud-form', 'cargarOpciones',
].map(id => [id, elemento()]));
ids.tipoAccion.value = 'sin_inventario';
ids.tipoMovimiento.value = 'traslado';
ids.cargarOpciones.name = 'accion';
ids.cargarOpciones.value = 'cargar';
ids.destino.options = [
    { value: '', dataset: {} },
    { value: 'almacen:5', dataset: { tipo: 'almacen' } },
    { value: 'inmueble:6', dataset: { tipo: 'inmueble' } },
];
Object.defineProperty(ids.destino, 'selectedOptions', {
    get() { return ids.destino.options.filter(opcion => opcion.value === ids.destino.value); },
});
let envio;
ids['solicitud-form'].requestSubmit = boton => { envio = boton; };
vm.runInNewContext(script, {
    document: {
        getElementById(id) { return ids[id]; },
        querySelectorAll() { return []; },
    },
    window: { confirm() { return true; } },
});

assert.equal(ids.articuloCampo.hidden, true);
assert.equal(ids.cantidadCampo.hidden, true);
assert.equal(ids.unidadesCampo.hidden, true);
ids.tipoAccion.value = 'alta';
ids.tipoAccion.eventos.change();
assert.equal(ids.articuloCampo.hidden, false);
assert.equal(ids.cantidadCampo.hidden, false);
assert.equal(ids.cantidadSolicitada.required, true);
assert.equal(envio, ids.cargarOpciones);
ids.tipoAccion.value = 'movimiento';
ids.tipoMovimiento.value = 'asignacion_inmueble';
ids.destino.value = 'almacen:5';
ids.tipoAccion.eventos.change();
assert.equal(ids.unidadesCampo.hidden, false);
assert.equal(ids.destinoCampo.hidden, false);
assert.equal(ids.destino.required, true);
assert.equal(ids.destino.options[1].hidden, true);
assert.equal(ids.destino.value, '');
envio = undefined;
ids.idArticulo.eventos.change();
assert.equal(envio.value, 'cargar');
console.log('Solicitud de personal: opciones de inventario y recarga correctas. Sin BD.');
