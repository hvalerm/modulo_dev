const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const fuente = fs.readFileSync(path.join(__dirname, '..', 'Modulos', 'GESTALO', 'Configuracion', 'MiPersonal', 'Crear', 'crear.php'), 'utf8');
const script = fuente.match(/const copiarAccesoCreado[\s\S]*?(?=<\/script>)/)[0];

async function comprobarCopia(falla) {
    const ruta = '/Modulos/GESTALO/Personal/Solicitudes/acceso.php?empresa=cifrado&personal=cifrado&expira=123&token=firma';
    const esperado = 'https://gestalo.example.test' + ruta;
    const enlace = { textContent: ruta };
    const estado = { textContent: '' };
    const boton = { addEventListener(tipo, callback) { this.copiar = callback; } };
    let copiado;
    vm.runInNewContext(script, {
        URL,
        window: { location: { origin: 'https://gestalo.example.test' } },
        document: {
            getElementById(id) {
                if (id === 'claveTemporalCreada') throw new Error('No debe leer ni copiar la contraseña.');
                return { copiarAccesoCreado: boton, enlaceTemporalCreado: enlace, estadoAccesoCreado: estado }[id];
            },
        },
        navigator: {
            clipboard: {
                async writeText(texto) {
                    if (falla) throw new Error('Portapapeles no disponible');
                    copiado = texto;
                },
            },
        },
    });
    assert.equal(enlace.textContent, esperado);
    await boton.copiar();
    if (falla) {
        assert.equal(copiado, undefined);
        assert.equal(estado.textContent, 'Selecciona el enlace de acceso para copiarlo.');
    } else {
        assert.equal(copiado, esperado);
        assert.equal(estado.textContent, 'Enlace de acceso copiado.');
    }
}

(async () => {
    await comprobarCopia(false);
    await comprobarCopia(true);
    console.log('Crear personal: copia solo el enlace con dominio; copia manual disponible si falla el portapapeles.');
})().catch(error => { console.error(error); process.exitCode = 1; });
