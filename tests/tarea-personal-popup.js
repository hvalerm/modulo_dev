const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { execFileSync } = require('node:child_process');

const raiz = path.join(__dirname, '..', 'Modulos', 'GESTALO');
const helper = path.join(raiz, 'Configuracion', 'util', 'tarea_personal.php');
const html = execFileSync('php', ['-r', `
require ${JSON.stringify(helper)};
gestaloMostrarCrearTareaPersonal(1, 'csrf-prueba',
    [['idEstancia' => 10, 'nombreAlojamiento' => 'Unidad', 'nombreInmueble' => 'Casa']],
    [['idAlojamiento' => 20, 'nombreAlojamiento' => 'Unidad', 'nombreInmueble' => 'Casa']],
    [['idInmueble' => 30, 'nombreInmueble' => 'Casa']],
    '../Tareas/tareas.php?empresa=1&crear=1&embed=1');
`], { encoding: 'utf8' });
assert.ok(html.includes('action="../Tareas/tareas.php?empresa=1&amp;crear=1&amp;embed=1"'));
assert.ok(html.includes('name="accion" value="personal_tarea_crear"'));
assert.ok(html.includes('type="date" name="fecha"'));
assert.ok(html.includes('name="titulo" maxlength="150" required'));
assert.ok(html.includes('name="descripcion" maxlength="500" required'));
assert.ok(html.indexOf('name="titulo"') < html.indexOf('name="descripcion"'));
assert.ok(html.indexOf('name="titulo"') < html.indexOf('name="instrucciones[0][descripcion]"'));
assert.ok(html.indexOf('name="instrucciones[0][descripcion]"') < html.indexOf('name="descripcion"'));
assert.match(html, /name="instrucciones\[0\]\[incluida\]" value="1" checked/);
for (const pagina of ['Situacion', 'Tareas']) {
    const fuente = fs.readFileSync(path.join(raiz, 'Personal', pagina, `${pagina.toLowerCase()}.php`), 'utf8');
    assert.ok(fuente.includes('gestaloMostrarCrearTareaPersonal('));
    assert.match(fuente, /<tr class="acceso-personal abrir-tarea-personal" tabindex="0" role="button"/);
}

function elemento() {
    return {
        value: '', textContent: '', eventos: {},
        addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
        click() { this.eventos.click(); },
    };
}
const filas = [elemento(), elemento()];
filas[0].dataset = { id: '1', nombre: 'Ana Prueba' };
filas[1].dataset = { id: '2', nombre: 'Luis Prueba' };
const radios = ['reserva', 'alojamiento', 'inmueble'].map(value => ({ ...elemento(), value }));
const ids = Object.fromEntries([
    'dialogoCrearTarea', 'crearIdPersonal', 'crearNombrePersonal', 'crearTipoDestino',
    'crearIdDestino', 'crearSeleccionDestino', 'cancelarCrearTarea', 'crearInstrucciones',
].map(id => [id, elemento()]));
const dialogo = ids.dialogoCrearTarea;
dialogo.showModal = () => { dialogo.abierto = true; };
dialogo.close = () => { dialogo.abierto = false; };
const combo = ids.crearSeleccionDestino;
combo.appendChild = opcion => { combo.opciones.push(opcion); };
Object.defineProperty(combo, 'innerHTML', { set() { combo.opciones = []; } });
vm.runInNewContext(html.match(/<script>\s*([\s\S]*?)<\/script>/)[1], {
    document: {
        getElementById(id) { return ids[id]; },
        querySelectorAll(selector) { return selector === '.abrir-tarea-personal' ? filas : radios; },
        createElement() { return elemento(); },
    },
});
filas[0].click();
assert.equal(dialogo.abierto, true);
assert.equal(ids.crearIdPersonal.value, '1');
assert.equal(ids.crearNombrePersonal.textContent, 'Ana Prueba');
assert.equal(ids.crearTipoDestino.value, 'reserva');
assert.equal(combo.opciones[0].value, '10');
for (const [indice, destino] of [[1, '20'], [2, '30']]) {
    radios[indice].checked = true;
    radios[indice].eventos.change();
    assert.equal(combo.opciones[0].value, destino);
    combo.value = destino;
    combo.eventos.change();
    assert.equal(ids.crearIdDestino.value, destino);
}
ids.cancelarCrearTarea.click();
assert.equal(dialogo.abierto, false);
for (const key of ['Enter', ' ']) {
    let evitado = false;
    filas[1].eventos.keydown({ key, preventDefault() { evitado = true; } });
    assert.equal(evitado, true);
    assert.equal(ids.crearIdPersonal.value, '2');
    assert.equal(ids.crearNombrePersonal.textContent, 'Luis Prueba');
    assert.equal(ids.crearTipoDestino.value, 'reserva');
    assert.equal(ids.crearIdDestino.value, '');
    assert.equal(dialogo.abierto, true);
}
console.log('Popup compartido: persona, clic/teclado, destinos, cancelación y envío correctos. Sin BD.');
