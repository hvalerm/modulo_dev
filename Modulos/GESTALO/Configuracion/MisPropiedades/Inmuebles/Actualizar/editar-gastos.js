
    document.querySelectorAll('#gastos-mensuales .gasto-fijo').forEach(formulario => {
        const check = formulario.querySelector('.gasto-activo');
        const campos = formulario.querySelector('.gasto-campos');
        const guardar = formulario.querySelector('.gasto-guardar');
        const desactivar = formulario.querySelector('.gasto-desactivar');
        const actualizar = () => {
            campos.hidden = !check.checked;
            guardar.hidden = !check.checked;
            desactivar.hidden = check.checked;
            campos.querySelectorAll('input, select, button').forEach(control => { control.disabled = !check.checked; });
            guardar.querySelectorAll('button').forEach(control => { control.disabled = !check.checked; });
            desactivar.querySelectorAll('select, button').forEach(control => { control.disabled = check.checked; });
            if (check.checked) window.gestaloIniciarFiltrosMoneda?.(campos);
        };
        check.addEventListener('change', actualizar);
        actualizar();
    });
    const agregarGasto = document.getElementById('agregar-gasto');
    const nuevoGasto = document.getElementById('nuevo-gasto');
    const gastosNuevos = document.getElementById('gastos-nuevos');
    const plantillaGasto = document.getElementById('plantilla-gasto-nuevo');
    if (agregarGasto && nuevoGasto && gastosNuevos && plantillaGasto) {
        let siguienteGasto = 0;
        nuevoGasto.hidden = nuevoGasto.dataset.abrir !== '1';
        agregarGasto.hidden = false;
        nuevoGasto.querySelector('.quitar-gasto-nuevo').hidden = false;
        agregarGasto.addEventListener('click', () => {
            let gasto;
            if (nuevoGasto.isConnected && nuevoGasto.hidden) {
                nuevoGasto.hidden = false;
                gasto = nuevoGasto;
            } else {
                const plantilla = plantillaGasto.innerHTML.replaceAll('__INDEX__', String(siguienteGasto++));
                gastosNuevos.insertAdjacentHTML('beforeend', plantilla);
                gasto = gastosNuevos.lastElementChild;
                const formulario = gasto.querySelector('form');
                window.gestaloRegistrarFormularioGasto(formulario);
                window.gestaloIniciarFiltrosMoneda?.(formulario);
            }
            gasto.querySelector('input[name="nombre"]').focus();
        });
        gastosNuevos.addEventListener('click', evento => {
            const boton = evento.target.closest('.quitar-gasto-nuevo');
            if (!boton || !gastosNuevos.contains(boton)) return;
            const gasto = boton.closest('.gasto-personalizado');
            if (window.gestaloDescartarFormularioGasto(gasto.querySelector('form'))) gasto.remove();
        });
    }
