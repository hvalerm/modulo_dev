const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Personal', 'Tareas', 'tareas.php');
const pagina = fs.readFileSync(archivo, 'utf8');
function crearCombo(nombre, valores, indiceInicial) {
    const combo = pagina.match(new RegExp(`<select name="${nombre}"[^>]*>([\\s\\S]*?)<\\/select>`));
    assert.ok(combo, `Falta el combo ${nombre}`);
    const opciones = [...combo[1].matchAll(/<option value="([^"]+)" data-descripcion="([^"]+)"( selected)?>([^<]+)<\/option>/g)];
    assert.deepEqual(opciones.map(opcion => opcion[1]), valores);
    const seleccionada = opciones.findIndex(opcion => opcion[3]);
    assert.equal(seleccionada === -1 ? 0 : seleccionada, indiceInicial);
    const selector = {
        selectedOptions: [{ dataset: { descripcion: opciones[indiceInicial][2] } }],
        addEventListener(evento, callback) {
            if (evento === 'change') this.cambio = callback;
        },
    };
    return { opciones, selector, descripcion: { textContent: '' } };
}
const tipo = crearCombo('tipoTarea', [
    'operativas', 'mantenimiento', 'limpieza', 'recepcion',
    'inventario', 'administrativas', 'personalizadas',
], 0);
const prioridad = crearCombo('prioridad', ['baja', 'normal', 'alta', 'urgente'], 1);
const document = {
    getElementById(id) {
        return {
            crearTipoTarea: tipo.selector,
            descripcionTipoTarea: tipo.descripcion,
            crearPrioridad: prioridad.selector,
            descripcionPrioridad: prioridad.descripcion,
        }[id] || null;
    },
    querySelectorAll() { return []; },
};
const script = pagina.match(/<script>\s*([\s\S]*?)<\/script>/)[1]
    .replace(/<\?=[\s\S]*?\?>/g, '[]');
vm.runInNewContext(script, { document });
function comprobarDescripciones(combo, esperadas, indiceInicial) {
    assert.equal(combo.descripcion.textContent, esperadas[indiceInicial]);
    esperadas.forEach((esperado, indice) => {
        combo.selector.selectedOptions = [{ dataset: { descripcion: combo.opciones[indice][2] } }];
        combo.selector.cambio();
        assert.equal(combo.descripcion.textContent, esperado);
    });
}
comprobarDescripciones(tipo, [
    'Actividades habituales para que todo funcione bien.',
    'Revisar o reparar instalaciones, equipos y muebles.',
    'Limpiar y ordenar espacios.',
    'Recibir, orientar o ayudar a los huéspedes.',
    'Revisar o contar materiales y suministros.',
    'Organizar documentos, pagos u otras gestiones.',
    'Una tarea que no encaja en las otras opciones.',
], 0);
comprobarDescripciones(prioridad, [
    'Puede hacerse otro día.',
    'Dentro del horario habitual.',
    'Necesita atención hoy.',
    'Debe hacerse de inmediato.',
], 1);
console.log('Tareas: descripciones de tipo y urgencia actualizadas correctamente.');
