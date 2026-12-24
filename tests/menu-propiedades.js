const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const menuPhp = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'menuLateral.php'), 'utf8');
assert.match(menuPhp, /\['En curso', null, '\.\.\/Modulos\/GESTALO\/Nucleo\/reservas\.php\?estado=confirmada'/);

function elemento(texto = '', clase = '') {
    return {
        textContent: texto,
        className: clase,
        get previousElementSibling() { return this.padre.hijos[this.padre.hijos.indexOf(this) - 1] ?? null; },
        before(nuevo) { this.padre.insertarAntes(this, nuevo); },
        after(nuevo) { this.padre.insertarDespues(this, nuevo); },
        remove() { this.padre.hijos.splice(this.padre.hijos.indexOf(this), 1); },
    };
}
function lista(textos) {
    return {
        hijos: [],
        get childNodes() { return this.hijos; },
        replaceChildren(...hijos) {
            this.hijos = hijos;
            hijos.forEach(hijo => { hijo.padre = this; });
        },
        prepend(hijo) { hijo.padre = this; this.hijos.unshift(hijo); },
        insertarAntes(anterior, hijo) {
            hijo.padre = this;
            this.hijos.splice(this.hijos.indexOf(anterior), 0, hijo);
        },
        insertarDespues(anterior, hijo) {
            hijo.padre = this;
            this.hijos.splice(this.hijos.indexOf(anterior) + 1, 0, hijo);
        },
        querySelectorAll(selector) {
            if (selector === ':scope > li.sep') return this.hijos.filter(hijo => hijo.className === 'sep');
            if (selector === ':scope > .gestalo-titulo-seccion') return this.hijos.filter(hijo => hijo.className === 'gestalo-titulo-seccion');
            if (selector === '[data-lista-id]') return [];
            throw new Error(`Selector inesperado: ${selector}`);
        },
        iniciar() {
            this.replaceChildren(...textos.map(texto => texto === '-' ? elemento('', 'sep') : elemento(texto)));
            return this;
        },
    }.iniciar();
}
const original = lista(['Reservar', 'Disponible para hoy', '-', 'Check-in', 'Check-out', 'En curso', 'Anulados', 'Cancelados', 'Historial', '-', 'Casa']);
const actualizada = lista(['Reservar', 'Disponible para hoy', '-', 'Check-in', 'Check-out', 'En curso', 'Anulados', 'Cancelados', 'Historial', '-', 'Casa nueva']);
const marco = { contentWindow: {} };
const window = {
    location: { origin: 'https://localhost', href: 'https://localhost/panel' },
    addEventListener(tipo, callback) { this[tipo] = callback; },
};
const document = {
    readyState: 'complete',
    head: { append() {} },
    querySelectorAll() { return [original]; },
    querySelector(selector) { return selector === 'iframe.embebida' ? marco : original; },
    createElement(tag) {
        if (tag === 'template') return { content: { querySelector: () => actualizada } };
        return elemento();
    },
};
const codigo = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'menuLateral.js'), 'utf8');
const contexto = { document, window, console, Map, Symbol, fetch: async () => ({ ok: true, text: async () => '' }) };
vm.runInNewContext(codigo, contexto);
const textos = () => original.hijos.map(hijo => hijo.textContent);
const esperado = ['Reservar', 'Disponibilidad y reservas', 'Disponible para hoy', '',
    'Check-in', 'Check-out', 'En curso', 'Anulados', 'Cancelados', 'Historial', '', 'Acceso a inmuebles', 'Casa'];
assert.deepEqual(textos(), esperado);
vm.runInNewContext('gestaloTitulosPropiedades(document.querySelector("lista"))', contexto);
assert.deepEqual(textos(), esperado);

(async () => {
    await window.message({
        origin: window.location.origin,
        source: marco.contentWindow,
        data: { tipo: 'gestalo-propiedades-actualizadas', empresa: 1 },
    });
    assert.deepEqual(textos(), [...esperado.slice(0, -1), 'Casa nueva']);
    console.log('Menú de propiedades: títulos iniciales y actualización correctos.');
})().catch(error => { console.error(error); process.exitCode = 1; });
