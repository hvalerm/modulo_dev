const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const archivo = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'MiPersonal', 'Listar', 'listar.php');
const fuente = fs.readFileSync(archivo, 'utf8');
assert.ok(fuente.includes('<script src="acciones-personal.js"></script>'));
const acciones = fs.readFileSync(path.join(path.dirname(archivo), 'acciones-personal.js'), 'utf8');
const inicioCopia = acciones.indexOf("document.querySelectorAll('[data-copiar-vista-personal]:not([disabled])')");
assert.notEqual(inicioCopia, -1, 'No se encontró la acción de copiar.');
const script = acciones.slice(inicioCopia);

function crearBoton(token) {
    const campo = { value: '', seleccionado: false, select() { this.seleccionado = true; } };
    const manual = { hidden: true, querySelector() { return campo; } };
    const estado = { textContent: '' };
    const dialogo = {
        querySelector(selector) {
            return { '[data-estado-vista-personal]': estado, '[data-enlace-manual]': manual }[selector];
        },
    };
    const boton = {
        dataset: { copiarVistaPersonal: `../../../Personal/Solicitudes/acceso.php?vista=${token}` },
        closest() { return dialogo; },
        addEventListener(tipo, callback) { this.copiar = callback; },
    };
    return { boton, campo, manual, estado };
}

const primera = crearBoton('tokenCifradoPrimero');
const segunda = crearBoton('tokenCifradoSegundo');
let copia;
let fallar = false;
const navegador = { clipboard: { async writeText(texto) {
    if (fallar) throw new Error('Portapapeles no disponible');
    copia = texto;
} } };
vm.runInNewContext(script, {
    URL,
    window: { location: { href: 'https://gestalo.example.test/Modulos/GESTALO/Configuracion/MiPersonal/Listar/listar.php?empresa=123' } },
    document: {
        querySelectorAll(selector) {
            assert.equal(selector, '[data-copiar-vista-personal]:not([disabled])');
            return [primera.boton, segunda.boton];
        },
    },
    navigator: navegador,
});

(async () => {
    await primera.boton.copiar();
    const enlace = new URL(copia);
    assert.equal(enlace.origin, 'https://gestalo.example.test');
    assert.equal(enlace.pathname, '/Modulos/GESTALO/Personal/Solicitudes/acceso.php');
    assert.deepEqual([...enlace.searchParams.keys()], ['vista']);
    assert.equal(enlace.searchParams.get('vista'), 'tokenCifradoPrimero');
    assert.equal(primera.estado.textContent, 'Enlace de la vista de personal copiado.');
    assert.equal(primera.manual.hidden, true);

    fallar = true;
    await segunda.boton.copiar();
    assert.equal(segunda.manual.hidden, false);
    assert.equal(segunda.campo.seleccionado, true);
    assert.equal(new URL(segunda.campo.value).searchParams.get('vista'), 'tokenCifradoSegundo');
    assert.match(segunda.estado.textContent, /copia el enlace manualmente/);
    assert.equal(primera.manual.hidden, true);

    fallar = false;
    await segunda.boton.copiar();
    assert.equal(segunda.manual.hidden, true);
    assert.equal(new URL(copia).searchParams.get('vista'), 'tokenCifradoSegundo');
    navegador.clipboard = undefined;
    await primera.boton.copiar();
    assert.equal(primera.manual.hidden, false);
    assert.equal(primera.campo.seleccionado, true);
    console.log('Vista de personal: copia y alternativa manual correctas. Sin BD.');
})().catch(error => { console.error(error); process.exitCode = 1; });
