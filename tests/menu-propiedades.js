const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const menuPhp = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'menuLateral.php'), 'utf8');
assert.match(menuPhp, /\['En curso', null, '\.\.\/Modulos\/GESTALO\/Nucleo\/reservas\.php\?estado=confirmada'/);
assert.match(menuPhp, /'-',\s*\['Historial', null,/);
assert.match(menuPhp, /\['Historial', null, [^\n]+\n[^\n]+\n\s*\['Anulados', null,/);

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
const original = lista(['Reservar', 'Disponible para hoy', '-', 'Check-in', 'Check-out', 'En curso', '-', 'Historial', 'Anulados', 'Cancelados']);
const document = {
    readyState: 'complete',
    head: { append() {} },
    querySelectorAll() { return [original]; },
    querySelector() { return original; },
    createElement() { return elemento(); },
};
const codigo = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'menuLateral.js'), 'utf8');
const contexto = { document, console };
vm.runInNewContext(codigo, contexto);
const textos = () => original.hijos.map(hijo => hijo.textContent);
const esperado = ['Disponibilidad y reservas', 'Reservar', 'Disponible para hoy', '',
    'Gestión de estancias', 'Check-in', 'Check-out', 'En curso', '',
    'Historial y reservas inactivas', 'Historial', 'Anulados', 'Cancelados'];
assert.deepEqual(textos(), esperado);
vm.runInNewContext('gestaloTitulosPropiedades(document.querySelector("lista"))', contexto);
assert.deepEqual(textos(), esperado);

console.log('Menú de propiedades: orden y título correctos.');
