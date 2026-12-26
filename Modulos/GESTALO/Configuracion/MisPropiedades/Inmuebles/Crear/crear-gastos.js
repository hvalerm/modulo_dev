
(() => {
    document.querySelectorAll('.gasto-fijo').forEach(fila => {
        const check = fila.querySelector('input[type=checkbox]');
        const campos = fila.querySelector('.gasto-campos');
        const actualizarGasto = () => {
            campos.hidden = !check.checked;
            campos.querySelectorAll('input, select').forEach(campo => {
                campo.disabled = !check.checked;
                campo.required = check.checked && campo.type !== 'search';
            });
            if (check.checked) window.gestaloIniciarFiltrosMoneda?.(campos);
        };
        check.addEventListener('change', actualizarGasto);
        actualizarGasto();
    });
    const listaGastos = document.getElementById('gastos-personalizados');
    let siguienteGasto = Number(document.currentScript.dataset.siguienteGasto);
    document.getElementById('agregar-gasto').addEventListener('click', () => {
        const plantilla = document.getElementById('plantilla-gasto').innerHTML.replaceAll('__INDEX__', String(siguienteGasto++));
        listaGastos.insertAdjacentHTML('beforeend', plantilla);
        window.gestaloIniciarFiltrosMoneda?.(listaGastos);
    });
    listaGastos.addEventListener('click', evento => {
        if (evento.target.matches('.quitar-gasto')) evento.target.closest('.gasto-personalizado').remove();
    });
    const esAlojamiento = document.getElementById('esAlojamiento');
    const campos = document.getElementById('camposAlojamiento');
    const actualizar = () => {
        campos.style.display = esAlojamiento.checked ? 'block' : 'none';
        campos.disabled = !esAlojamiento.checked;
        document.getElementById('tipoMonedaAlojamiento').required = esAlojamiento.checked;
        document.getElementById('precioAlojamiento').required = esAlojamiento.checked;
        if (esAlojamiento.checked) window.gestaloIniciarFiltrosMoneda?.(campos);
    };
    esAlojamiento.addEventListener('change', actualizar);
    actualizar();
})();
