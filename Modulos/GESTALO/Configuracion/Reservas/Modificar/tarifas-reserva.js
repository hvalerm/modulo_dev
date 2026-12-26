    const tarifas = document.getElementById('tarifaNoches');
    if (tarifas) {
        const formulario = document.getElementById('modificarReserva');
        const entrada = formulario.elements.previstoCheckIn;
        const salida = formulario.elements.previstoCheckOut;
        const fechaLocal = valor => valor ? valor.slice(0, 10) : '';
        const inicioAnterior = fechaLocal(tarifas.dataset.entrada);
        const finAnterior = fechaLocal(tarifas.dataset.salida);
        const manual = document.getElementById('campoPrecioManual');
        const noches = JSON.parse(tarifas.dataset.noches);
        const cargos = JSON.parse(tarifas.dataset.cargos);
        const cargosNuevosEntrada = document.getElementById('cargos-extra-nuevos-datos');
        const totalProyectado = document.getElementById('totalProyectado');
        const centavos = valor => {
            const normalizado = valor.trim().replace(',', '.');
            if (!/^\d{1,11}(?:\.\d{1,2})?$/.test(normalizado)) return null;
            const partes = normalizado.split('.');
            return BigInt(partes[0]) * 100n + BigInt((partes[1] || '').padEnd(2, '0'));
        };
        const actualizarTarifas = () => {
            const inicio = fechaLocal(entrada.value);
            const fin = fechaLocal(salida.value);
            const agregadas = inicio && fin && inicio < fin && inicioAnterior && finAnterior
                && (inicio < inicioAnterior || fin > finAnterior);
            tarifas.hidden = !agregadas;
            const radios = tarifas.querySelectorAll('input[name=opcionTarifa]');
            radios.forEach(radio => { radio.required = Boolean(agregadas); });
            if (manual) {
                const visible = agregadas && formulario.elements.opcionTarifa.value === 'manual';
                manual.hidden = !visible;
                manual.querySelector('input').required = Boolean(visible);
            }
            if (!agregadas) return;
            const opcion = formulario.elements.opcionTarifa.value;
            const valor = opcion === 'reservada' ? tarifas.dataset.precioReservado
                : opcion === 'actual' ? tarifas.dataset.precioActual
                    : opcion === 'manual' && manual ? manual.querySelector('input').value : '';
            const precio = centavos(valor);
            if (precio === null) {
                totalProyectado.textContent = 'Selecciona una tarifa válida para calcular el total.';
                return;
            }
            let cargosNuevos;
            try {
                cargosNuevos = JSON.parse(cargosNuevosEntrada.value);
                if (!Array.isArray(cargosNuevos) || !cargosNuevos.every(cargo =>
                    cargo && Array.isArray(cargo.noches) && typeof cargo.importe === 'string')) throw new Error();
            } catch {
                totalProyectado.textContent = 'No se pudo verificar el total de los cargos nuevos.';
                return;
            }
            const cantidad = (Date.parse(fin + 'T00:00:00Z') - Date.parse(inicio + 'T00:00:00Z')) / 86400000;
            let total = BigInt(cantidad) * precio;
            for (const [fecha, tarifa] of Object.entries(noches)) {
                if (fecha >= inicio && fecha < fin) total += centavos(tarifa) - precio;
            }
            for (const cargo of [...cargos, ...cargosNuevos]) {
                for (const fecha of cargo.noches) {
                    if (fecha >= inicio && fecha < fin) total += centavos(cargo.importe);
                }
            }
            totalProyectado.textContent = total > 999999999999999n
                ? 'El total supera el máximo permitido.'
                : 'Total estimado: ' + tarifas.dataset.moneda + ' ' + (total / 100n) + '.' + String(total % 100n).padStart(2, '0');
        };
        [entrada, salida, ...tarifas.querySelectorAll('input[name=opcionTarifa]')]
            .forEach(elemento => elemento.addEventListener('change', actualizarTarifas));
        if (manual) manual.querySelector('input').addEventListener('input', actualizarTarifas);
        document.addEventListener('gestalo-cargos-extra-cambiados', actualizarTarifas);
        actualizarTarifas();
    }
