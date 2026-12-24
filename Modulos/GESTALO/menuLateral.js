const gestaloEstilosMenu = document.createElement('style');
gestaloEstilosMenu.textContent = `
    :where(li.group:has(> .sub > ul > li.group > .sub > ul[data-lista-id^="gestalo-propiedades-"])) > .sub > ul > li:not(:last-child) > :is(.item-btn, a) > :is(.ico, .label),
    :where(li.group:has(> .sub > ul > li.group > .sub > ul[data-lista-id^="gestalo-propiedades-"])) > .sub > ul > li:last-child > .sub > ul > li > :is(.item-btn, a) > :is(.ico, .label) { color: #93c5fd; }
    :where(li.group:has(> .sub > ul > li.group > .sub > ul[data-lista-id^="gestalo-propiedades-"])) > .sub > ul > li:last-child > .item-btn > :is(.ico, .label) { color: #fcd34d; }
    ul[data-lista-id^="gestalo-propiedades-"] > li > a[href$="/disponibles"] > .label {
        min-width: 0; white-space: normal; overflow-wrap: anywhere;
    }
    ul[data-lista-id^="gestalo-propiedades-"] > .gestalo-titulo-seccion {
        margin: 10px 10px 6px 38px; padding: 9px 10px 9px 12px;
        border-left: 3px solid #93c5fd; border-radius: 6px; background: rgba(255,255,255,.07);
        color: #eef7ff; font-size: .875rem; font-weight: 700; line-height: 1.35;
        letter-spacing: .02em; white-space: normal; overflow-wrap: anywhere;
    }
`;
document.head.append(gestaloEstilosMenu);

function gestaloTitulosPropiedades(lista) {
    lista.querySelectorAll(':scope > .gestalo-titulo-seccion').forEach(titulo => titulo.remove());
    const separadores = lista.querySelectorAll(':scope > li.sep');
    if (separadores.length !== 2 || !separadores[0].previousElementSibling) {
        console.error('GESTALO: no se encontraron los separadores del menú de propiedades.');
        return;
    }
    const crearTitulo = texto => {
        const titulo = document.createElement('li');
        titulo.className = 'gestalo-titulo-seccion';
        titulo.textContent = texto;
        return titulo;
    };
    lista.prepend(crearTitulo('Disponibilidad y reservas'));
    separadores[0].after(crearTitulo('Gestión de estancias'));
    separadores[1].after(crearTitulo('Historial y reservas inactivas'));
}

function gestaloInicializarTitulosPropiedades() {
    document.querySelectorAll('ul[data-lista-id^="gestalo-propiedades-"]').forEach(gestaloTitulosPropiedades);
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', gestaloInicializarTitulosPropiedades, {once: true});
} else {
    gestaloInicializarTitulosPropiedades();
}
