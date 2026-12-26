const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pagina = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'Reservas', 'Listar', 'listar.php'), 'utf8');
const scripts = Array.from(pagina.matchAll(/<script>([\s\S]*?)<\/script>/g), coincidencia => coincidencia[1].trim());
const script = scripts.find(contenido => contenido.startsWith("document.querySelectorAll('tr[data-reserva-url]')"));
assert.ok(script, 'El historial debe permitir abrir la reserva desde su fila.');

let click;
let seleccion = '';
const fila = {
    dataset: { reservaUrl: '../Modificar/modificar.php?idEstancia=4&historial=1' },
    addEventListener(tipo, callback) { assert.equal(tipo, 'click'); click = callback; },
};
const window = { location: { href: '' }, getSelection: () => ({ toString: () => seleccion }) };
vm.runInNewContext(script, {
    window,
    document: { querySelectorAll: selector => {
        assert.equal(selector, 'tr[data-reserva-url]');
        return [fila];
    } },
});

click({ target: { closest: () => null } });
assert.equal(window.location.href, fila.dataset.reservaUrl);
window.location.href = '';
click({ target: { closest: () => ({}) } });
assert.equal(window.location.href, '', 'Los controles de acciones deben conservar su comportamiento.');
seleccion = 'texto seleccionado';
click({ target: { closest: () => null } });
assert.equal(window.location.href, '', 'Seleccionar texto no debe abrir la reserva.');

assert.ok(pagina.includes('<script src="anular-reserva.js"></script>'),
    'Historial debe cargar el controlador del popup de Anular.');
const scriptAnular = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion',
    'Reservas', 'Listar', 'anular-reserva.js'), 'utf8');

function prepararPopupAnular() {
    const formulario = {
        action: 'https://gestalo.test/listar.php?empresa=7&embed=1&historial=1&buscar=Ana',
        target: '',
        eventos: {},
        enviado: false,
        addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
        submit() { this.enviado = true; },
    };
    const marco = { name: 'marco-anular-reserva', contentWindow: {}, src: 'about:blank' };
    const aviso = { textContent: '', hidden: true };
    const dialogo = {
        abierto: false,
        eventos: {},
        showModal() { this.abierto = true; },
        close() {
            this.abierto = false;
            this.eventos.close();
        },
        addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
    };
    const mensajes = {};
    let recargas = 0;
    const window = {
        location: { href: formulario.action, origin: 'https://gestalo.test', reload() { recargas++; } },
        addEventListener(tipo, callback) { mensajes[tipo] = callback; },
    };
    const document = {
        getElementById(id) {
            if (id === 'dialogo-anular-reserva') return dialogo;
            if (id === 'error-anular-reserva') return aviso;
            return null;
        },
        querySelector(selector) {
            assert.equal(selector, 'iframe[name="marco-anular-reserva"]');
            return marco;
        },
        querySelectorAll(selector) {
            assert.equal(selector, 'form[data-anular-reserva]');
            return [formulario];
        },
    };
    vm.runInNewContext(scriptAnular, { document, window, URL });
    return { formulario, marco, aviso, dialogo, mensajes, recargas: () => recargas };
}

for (const resultado of ['cancelada', 'completada', 'error']) {
    const popup = prepararPopupAnular();
    let prevenido = false;
    popup.formulario.eventos.submit({ preventDefault() { prevenido = true; } });
    const destino = new URL(popup.formulario.action);
    assert.ok(prevenido && popup.dialogo.abierto && popup.formulario.enviado,
        'Anular debe abrir el popup y enviar el POST a su iframe.');
    assert.equal(popup.formulario.target, popup.marco.name);
    assert.equal(destino.searchParams.get('modalAnular'), '1');
    assert.equal(destino.searchParams.get('buscar'), 'Ana');

    popup.mensajes.message({
        origin: 'https://otro.test',
        source: popup.marco.contentWindow,
        data: { tipo: 'gestalo-anular-reserva', resultado },
    });
    assert.ok(popup.dialogo.abierto, 'Debe ignorar mensajes de otro origen.');
    popup.mensajes.message({
        origin: 'https://gestalo.test',
        source: popup.marco.contentWindow,
        data: { tipo: 'gestalo-anular-reserva', resultado },
    });
    assert.ok(!popup.dialogo.abierto && popup.marco.src === 'about:blank',
        'La respuesta debe cerrar el popup y limpiar su iframe.');
    assert.equal(popup.recargas(), resultado === 'completada' ? 1 : 0);
    assert.equal(popup.aviso.hidden, resultado !== 'error');
}
console.log('Historial: selección de fila y controles correcta.');
