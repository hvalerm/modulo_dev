<?php
function gestaloNotificarCambioMenu(int $idEmpresa, bool $cambio): void
{
    if ($cambio && ($_GET['embed'] ?? null) === '1') {
        echo '<script>window.parent.postMessage({tipo: "gestalo-propiedades-actualizadas", empresa: '
            . $idEmpresa . '}, window.location.origin);</script>';
    }
}

function gestaloMostrarFiltroResultadosCargados(): void
{
    ?>
    <style>
        .gestalo-resultados-filtrables tr[hidden] { display: none !important; }
    </style>
    <script>
    (() => {
        const contenedor = document.querySelector('.tabla-contenedor');
        const cuerpo = contenedor?.querySelector('table tbody');
        if (!cuerpo) return;
        const filas = Array.from(cuerpo.rows);
        if (filas.length === 0 || filas.length > 500 || filas.some(fila => fila.querySelector('td[colspan]'))) return;
        contenedor.classList.add('gestalo-resultados-filtrables');
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        let textos;
        const textoFila = fila => {
            const nodos = document.createTreeWalker(fila, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
                acceptNode: nodo => nodo.nodeType === Node.ELEMENT_NODE && nodo.matches('form, a, button')
                    ? NodeFilter.FILTER_REJECT
                    : nodo.nodeType === Node.TEXT_NODE ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP,
            });
            let texto = '';
            while (nodos.nextNode()) texto += nodos.currentNode.nodeValue;
            return normalizar(texto);
        };
        const controles = document.createElement('div');
        const etiqueta = document.createElement('label');
        const filtro = document.createElement('input');
        const estado = document.createElement('p');
        etiqueta.htmlFor = 'gestalo-filtro-resultados-cargados';
        etiqueta.textContent = 'Filtrar resultados cargados';
        filtro.id = etiqueta.htmlFor;
        filtro.type = 'search';
        filtro.autocomplete = 'off';
        filtro.setAttribute('aria-describedby', 'gestalo-estado-resultados-cargados');
        estado.id = 'gestalo-estado-resultados-cargados';
        estado.setAttribute('role', 'status');
        controles.append(etiqueta, filtro, estado);
        contenedor.before(controles);
        const filtrar = () => {
            const busqueda = normalizar(filtro.value.trim());
            if (busqueda) textos ??= filas.map(textoFila);
            let visibles = 0;
            filas.forEach((fila, indice) => {
                const ocultar = busqueda !== '' && !textos[indice].includes(busqueda);
                if (fila.hidden !== ocultar) fila.hidden = ocultar;
                if (!fila.hidden) visibles++;
            });
            estado.textContent = `${visibles} de ${filas.length} resultados cargados. Usa el botón de actualizar para consultar cambios recientes.`;
        };
        filtro.addEventListener('input', filtrar);
        filtrar();
    })();
    </script>
    <?php
}

function gestaloMostrarScriptFiltrarCombo(): void
{
    ?>
    <script>
        window.gestaloFiltrarCombo = (filtro, combo, obtenerTexto = opcion => opcion.textContent || '',
            { conservarSeleccion = false, alFiltrar = null } = {}) => {
            if (!filtro || !combo || filtro.disabled || combo.disabled) return;
            const opciones = Array.from(combo.options);
            let textos;
            const normalizar = texto => String(texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
            filtro.addEventListener('input', () => {
                if (filtro.disabled || combo.disabled) return;
                const seleccionado = combo.value;
                const texto = normalizar(filtro.value.trim());
                textos ??= opciones.map(opcion => opcion.value === '' ? '' : normalizar(obtenerTexto(opcion)));
                const coincidencias = opciones.filter((opcion, indice) => opcion.value !== '' && !opcion.disabled
                    && textos[indice].includes(texto));
                const incluidas = new Set(coincidencias);
                const visibles = opciones.filter(opcion => opcion.value === '' || incluidas.has(opcion)
                    || (conservarSeleccion && coincidencias.length !== 1 && opcion.value === seleccionado));
                if (visibles.length !== combo.options.length || visibles.some((opcion, i) => combo.options[i] !== opcion)) {
                    combo.replaceChildren(...visibles);
                }
                const nuevoValor = coincidencias.length === 1 ? coincidencias[0].value
                    : conservarSeleccion ? seleccionado
                        : coincidencias.some(opcion => opcion.value === seleccionado) ? seleccionado : '';
                combo.value = nuevoValor;
                if (nuevoValor !== seleccionado) combo.dispatchEvent(new Event('change', { bubbles: true }));
                if (alFiltrar && texto === normalizar(filtro.value.trim())) alFiltrar(coincidencias.length);
            });
        };
        (() => {
            const inicializados = new WeakSet();
            window.gestaloIniciarFiltrosMoneda = (raiz = document) => {
                const selectores = Array.from(raiz.querySelectorAll('.gestalo-selector-moneda'));
                if (raiz.matches?.('.gestalo-selector-moneda')) selectores.unshift(raiz);
                selectores.forEach(selector => {
                    if (inicializados.has(selector)) return;
                    const controles = selector.querySelector('.gestalo-controles-moneda');
                    const filtro = selector.querySelector('input[type=search]');
                    const combo = selector.querySelector('select');
                    const estado = selector.querySelector('.gestalo-estado-moneda');
                    const limpiar = selector.querySelector('.gestalo-limpiar-moneda');
                    if (filtro.matches(':disabled') || combo.matches(':disabled')) return;
                    window.gestaloFiltrarCombo(filtro, combo, undefined, {
                        conservarSeleccion: true,
                        alFiltrar: cantidad => {
                            estado.textContent = cantidad === 0
                                ? 'No hay monedas que coincidan. La selección actual se conserva.'
                                : cantidad === 1
                                    ? '1 moneda coincide y se seleccionó automáticamente.'
                                    : `${cantidad} monedas coinciden. La selección actual se conserva.`;
                        },
                    });
                    limpiar.addEventListener('click', () => {
                        filtro.value = '';
                        filtro.dispatchEvent(new Event('input', { bubbles: true }));
                        filtro.focus();
                    });
                    controles.hidden = false;
                    inicializados.add(selector);
                });
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => window.gestaloIniciarFiltrosMoneda());
            } else {
                window.gestaloIniciarFiltrosMoneda();
            }
        })();
    </script>
    <?php
}

