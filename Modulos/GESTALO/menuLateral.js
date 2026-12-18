const gestaloActualizacionesMenu = new Map();
window.addEventListener('message', async function (evento) {
    const marco = document.querySelector('iframe.embebida');
    if (evento.origin !== window.location.origin || !marco || evento.source !== marco.contentWindow
        || evento.data?.tipo !== 'gestalo-propiedades-actualizadas'
        || !Number.isSafeInteger(evento.data.empresa) || evento.data.empresa <= 0) return;

    const selector = '[data-lista-id="gestalo-propiedades-' + evento.data.empresa + '"]';
    const lista = document.querySelector(selector);
    if (!lista) return;
    const solicitud = Symbol();
    gestaloActualizacionesMenu.set(evento.data.empresa, solicitud);
    try {
        const respuesta = await fetch(window.location.href, {credentials: 'same-origin'});
        if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
        const pagina = document.createElement('template');
        pagina.innerHTML = await respuesta.text();
        const actualizada = pagina.content.querySelector(selector);
        if (!actualizada) throw new Error('No se encontró la lista actualizada.');
        if (gestaloActualizacionesMenu.get(evento.data.empresa) !== solicitud
            || document.querySelector(selector) !== lista
            || document.querySelector('iframe.embebida') !== marco || evento.source !== marco.contentWindow) return;

        for (const anterior of lista.querySelectorAll('[data-lista-id]')) {
            const nueva = Array.from(actualizada.querySelectorAll('[data-lista-id]'))
                .find(elemento => elemento.dataset.listaId === anterior.dataset.listaId);
            if (nueva && anterior.closest('.group')?.classList.contains('open')) {
                nueva.closest('.group').classList.add('open');
                nueva.closest('.group').querySelector(':scope > .item-btn').setAttribute('aria-expanded', 'true');
            }
        }
        lista.replaceChildren(...actualizada.childNodes);
    } catch (error) {
        if (gestaloActualizacionesMenu.get(evento.data.empresa) !== solicitud) return;
        console.error('GESTALO: no se pudo actualizar el menú de propiedades.', error);
        let aviso = lista.querySelector('[data-error-actualizacion]');
        if (!aviso) {
            aviso = document.createElement('li');
            aviso.className = 'sub-vacio';
            aviso.dataset.errorActualizacion = '1';
            aviso.setAttribute('role', 'alert');
            lista.append(aviso);
        }
        aviso.textContent = 'No se pudo actualizar el menú. Recarga la página.';
    }
});
