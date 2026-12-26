'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Listar/gastos-posicion.js'), 'utf8');

function preparar(hash = '', mostrarDialogo = true) {
    const eventos = objeto => {
        objeto.eventos = {};
        objeto.addEventListener = (nombre, funcion) => { objeto.eventos[nombre] = funcion; };
        return objeto;
    };
    const tabla = { scrollLeft: 35 };
    const enlace = eventos({
        href: 'https://ejemplo.test/listar.php?empresa=1&gastos=12',
        dataset: { inmueble: '12' },
        focus(opciones) { this.foco = opciones; },
        scrollIntoView(opciones) { this.desplazado = opciones; },
    });
    const cerrar = eventos({ href: 'https://ejemplo.test/listar.php?empresa=1#ver-gastos-12' });
    const dialogo = eventos({
        dataset: { inmueble: '12' },
        open: true,
        querySelector() { return cerrar; },
        removeAttribute() { this.open = false; },
        showModal() { this.open = true; },
        close() { this.open = false; this.eventos.close(); },
    });
    const ventana = eventos({
        location: { hash },
        scrollX: 4,
        scrollY: 680,
        scrollTo(x, y) { this.desplazamiento = [x, y]; },
        history: { replaceState(estado, titulo, url) { this.url = url; } },
    });
    const documento = {
        querySelector(selector) { return selector === '.tabla-contenedor' ? tabla : null; },
        querySelectorAll() { return [enlace]; },
        getElementById(id) {
            if (id === 'gastos-inmueble') return mostrarDialogo ? dialogo : null;
            return id === 'ver-gastos-12' ? enlace : null;
        },
    };
    vm.runInNewContext(fuente, { document: documento, window: ventana, URL, URLSearchParams });
    return { tabla, enlace, cerrar, dialogo, ventana };
}

const listado = preparar('', false);
listado.enlace.eventos.click({ button: 0 });
const destino = new URL(listado.enlace.href);
const guardado = new URLSearchParams(destino.hash.slice(1));
assert.equal(guardado.get('inmueble'), '12');
assert.equal(guardado.get('y'), '680');
assert.equal(guardado.get('tabla'), '35');

const popup = preparar(destino.hash);
popup.ventana.eventos.load();
assert.deepEqual(popup.ventana.desplazamiento, [4, 680]);
assert.equal(popup.tabla.scrollLeft, 35);
let cancelado = false;
popup.cerrar.eventos.click({ button: 0, preventDefault() { cancelado = true; } });
assert.equal(cancelado, true);
assert.equal(popup.dialogo.open, false);
assert.equal(popup.enlace.foco.preventScroll, true);
assert.equal(popup.ventana.history.url, popup.cerrar.href);
assert.deepEqual(popup.ventana.desplazamiento, [4, 680]);

const directo = preparar('#inmueble=otro&x=4&y=680&tabla=35');
directo.dialogo.close();
assert.equal(directo.enlace.foco.preventScroll, true);
assert.equal(directo.enlace.desplazado.block, 'nearest');
assert.equal(directo.ventana.desplazamiento, undefined);

console.log('Posición y foco al cerrar gastos: correctos.');
