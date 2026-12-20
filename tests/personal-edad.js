const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { execFileSync } = require('node:child_process');

const raiz = path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion');
const helper = path.join(raiz, 'util', 'nacionalidad.php');
const html = execFileSync('php', ['-r', `require ${JSON.stringify(helper)}; gestaloCamposNacionalidadNacimiento(null, null, null, true);`], { encoding: 'utf8' });
assert.match(html, /<label for="edadPersonal"/);
assert.match(html, /<input id="edadPersonal"[^>]*type="number"/);
assert.ok(!html.match(/<input id="edadPersonal"[^>]*name=/));
const fuente = fs.readFileSync(path.join(raiz, 'MiPersonal', 'Crear', 'crear.php'), 'utf8');
const script = fuente.match(/<script>([\s\S]*?)<\/script>/)[1];

function formulario(hoy = '2026-12-20', fecha = '') {
    const campo = value => ({
        value, validity: { badInput: false }, eventos: {}, error: '',
        addEventListener(tipo, callback) { this.eventos[tipo] = callback; },
        setCustomValidity(error) { this.error = error; },
        escribir(valor) { this.value = valor; this.eventos.input(); },
    });
    const nacimiento = campo(fecha);
    const edad = campo('');
    const advertencia = { hidden: true, textContent: '' };
    const elementos = { fechaNacimiento: nacimiento, edadPersonal: edad, advertenciaNacimiento: advertencia };
    class FechaFija extends Date {
        constructor(...args) { super(...(args.length ? args : [`${hoy}T12:00:00`])); }
    }
    vm.runInNewContext(script, { Date: FechaFija, document: { getElementById: id => elementos[id] ?? null } });
    return { nacimiento, edad, advertencia };
}

let f = formulario('2026-12-20', '1996-12-21');
assert.equal(f.edad.value, '29');
f.nacimiento.escribir('1996-12-20');
assert.equal(f.edad.value, '30');
f.nacimiento.escribir('1996-12-19');
assert.equal(f.edad.value, '30');
f.nacimiento.escribir('1996-12-21');
f.edad.escribir('35');
assert.equal(f.nacimiento.value, '1990-12-21');
assert.equal(f.advertencia.hidden, false);
assert.match(f.advertencia.textContent, /fecha anterior.*verifica/);
f.nacimiento.eventos.input();
assert.equal(f.edad.value, '35');
assert.equal(f.advertencia.hidden, true);

f = formulario();
f.edad.escribir('30');
assert.equal(f.nacimiento.value, '1996-12-20');
assert.match(f.advertencia.textContent, /día y mes de hoy/);
f.edad.escribir('');
assert.equal(f.nacimiento.value, '');
assert.equal(f.advertencia.hidden, true);
f.nacimiento.escribir('1980-06-12');
assert.equal(f.edad.value, '46');
f.nacimiento.escribir('');
assert.equal(f.edad.value, '');
f.edad.escribir('0');
assert.equal(f.nacimiento.value, '2026-12-20');

f = formulario('2026-02-28', '2004-02-29');
assert.equal(f.edad.value, '21');
f.edad.escribir('20');
assert.equal(f.nacimiento.value, '2006-02-28');
assert.match(f.advertencia.textContent, /último válido/);
f.nacimiento.eventos.input();
assert.equal(f.edad.value, '20');
f = formulario('2026-03-01', '2004-02-29');
assert.equal(f.edad.value, '22');
f.edad.escribir('22');
assert.equal(f.nacimiento.value, '2004-02-29');

for (const invalida of ['-1', '20.5', '2026']) {
    f = formulario('2026-12-20', '1990-05-10');
    f.edad.escribir(invalida);
    assert.equal(f.nacimiento.value, '1990-05-10');
    assert.notEqual(f.edad.error, '');
}
f = formulario();
f.nacimiento.escribir('2027-01-01');
assert.equal(f.edad.value, '');
assert.notEqual(f.nacimiento.error, '');
f.nacimiento.escribir('2026-12-20');
assert.equal(f.edad.value, '0');
assert.equal(f.nacimiento.error, '');
console.log('Edad personal: sincronización, cumpleaños, advertencias, bisiestos, vacíos e inválidos correctos. Sin BD.');
