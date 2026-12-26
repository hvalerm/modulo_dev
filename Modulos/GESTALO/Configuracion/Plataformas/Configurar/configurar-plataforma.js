
(() => {
    const principal = document.querySelector('main');
    const cachePermitida = document.currentScript.dataset.cachePermitida === '1';
    const paginas = new Map();
    let urlActual = new URL(window.location.href);
    let secuencia = 0;
    let filtroActual = '';
    if (cachePermitida) paginas.set(urlActual.searchParams.get('idPlataforma') || '', principal.innerHTML);

    const activarCampos = () => {
        const modalidad = document.getElementById('modalidadCobro');
        if (!modalidad || modalidad.matches(':disabled')) return;
        const frecuencia = document.getElementById('frecuenciaCobro');
        const porcentajes = document.getElementById('campo-porcentaje');
        const montos = document.getElementById('campos-monto');
        const moneda = document.getElementById('moneda');
        const campoFrecuencia = document.getElementById('campo-frecuencia');
        const camposPago = document.getElementById('campos-pago');
        const camposVigencia = document.getElementById('campos-vigencia');
        const opciones = { porcentaje: ['por_reserva'], monto_fijo: ['por_reserva'], suscripcion: ['mensual', 'anual'], gratuito: [] };
        const actualizar = () => {
            const tipo = modalidad.value;
            const permitidas = opciones[tipo] || [];
            porcentajes.hidden = tipo !== 'porcentaje';
            montos.hidden = tipo !== 'monto_fijo' && tipo !== 'suscripcion';
            if (!montos.hidden && moneda.value === '' && !moneda.dataset.modificada) {
                moneda.value = moneda.dataset.monedaSugerida;
            }
            campoFrecuencia.hidden = tipo === 'gratuito' || tipo === '';
            camposPago.hidden = tipo === 'gratuito' || tipo === '';
            camposVigencia.hidden = tipo !== 'suscripcion';
            porcentajes.querySelectorAll('input').forEach(campo => { campo.disabled = porcentajes.hidden; campo.required = !porcentajes.hidden; });
            montos.querySelectorAll('input, select').forEach(campo => {
                campo.disabled = montos.hidden;
                campo.required = !montos.hidden && campo.type !== 'search';
            });
            if (!montos.hidden) window.gestaloIniciarFiltrosMoneda(montos);
            frecuencia.disabled = campoFrecuencia.hidden;
            camposPago.querySelectorAll('input, select').forEach(campo => { campo.disabled = camposPago.hidden; });
            frecuencia.required = !campoFrecuencia.hidden;
            Array.from(frecuencia.options).forEach(opcion => {
                if (opcion.value !== '') {
                    opcion.hidden = !permitidas.includes(opcion.value);
                    opcion.disabled = opcion.hidden;
                }
            });
            if (!permitidas.includes(frecuencia.value)) frecuencia.value = permitidas.length === 1 ? permitidas[0] : '';
        };
        modalidad.addEventListener('change', actualizar);
        moneda.addEventListener('change', () => { moneda.dataset.modificada = '1'; });
        actualizar();
    };

    const activar = () => {
        const selector = document.getElementById('seleccionar-plataforma');
        if (selector) {
            const controlesFiltro = document.getElementById('controles-filtro-plataforma');
            const filtro = document.getElementById('filtro-plataforma');
            const resultado = document.getElementById('resultado-filtro-plataforma');
            const limpiar = document.getElementById('limpiar-filtro-plataforma');
            const plataformaCargada = selector.value;
            controlesFiltro.hidden = false;
            const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
            const textoSeleccionado = selector.selectedOptions[0]?.textContent || '';
            if (filtroActual && (!plataformaCargada
                || !normalizar(textoSeleccionado).includes(normalizar(filtroActual.trim())))) filtroActual = '';
            filtro.value = filtroActual;
            filtro.addEventListener('input', () => { filtroActual = filtro.value; });
            window.gestaloFiltrarCombo(filtro, selector, undefined, {
                conservarSeleccion: true,
                alFiltrar: cantidad => {
                    resultado.textContent = cantidad === 1
                        ? '1 plataforma coincide con el filtro y se seleccionó automáticamente.'
                        : `${cantidad} plataformas coinciden con el filtro.`;
                    if (cantidad !== 1 && selector.value !== '') resultado.textContent += ' La selección actual se conserva.';
                },
            });
            if (filtroActual !== '') filtro.dispatchEvent(new Event('input'));
            limpiar.addEventListener('click', () => {
                filtro.value = '';
                filtro.dispatchEvent(new Event('input', { bubbles: true }));
                filtro.focus();
            });
            selector.addEventListener('change', () => {
                if (selector.value === '' || selector.value === plataformaCargada) return;
                const configurar = document.getElementById('form-configurar');
                const modificado = configurar && (
                    configurar.dataset.gestaloEdicionPendiente === '1'
                    || (configurar.dataset.gestaloEstadoInicial !== undefined
                        && new URLSearchParams(new FormData(configurar)).toString() !== configurar.dataset.gestaloEstadoInicial)
                );
                if (modificado && !window.confirm('Hay cambios sin guardar. ¿Deseas descartarlos y cambiar de plataforma?')) {
                    filtro.value = '';
                    filtro.dispatchEvent(new Event('input'));
                    selector.value = plataformaCargada;
                }
            });
            if (!cachePermitida) {
                selector.addEventListener('change', () => {
                    if (selector.value !== '' && selector.value !== plataformaCargada) selector.form.requestSubmit();
                });
            } else {
                const aviso = document.createElement('p');
                aviso.textContent = 'Las plataformas consultadas se conservan temporalmente. Actualiza los datos para ver cambios de otra sesión.';
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.textContent = 'Actualizar datos';
                boton.addEventListener('click', () => window.location.reload());
                const error = document.createElement('p');
                error.className = 'error';
                error.setAttribute('role', 'alert');
                error.hidden = true;
                const progreso = document.createElement('p');
                progreso.setAttribute('role', 'status');
                progreso.textContent = 'Cargando plataforma...';
                progreso.hidden = true;
                selector.form.append(aviso, boton, progreso, error);
                selector.addEventListener('change', async () => {
                    if (selector.value === '' || selector.value === plataformaCargada) return;
                    const destino = new URL(selector.form.action);
                    destino.search = new URLSearchParams(new FormData(selector.form)).toString();
                    const configurar = document.getElementById('form-configurar');
                    if (configurar) configurar.inert = true;
                    selector.disabled = true;
                    filtro.disabled = true;
                    limpiar.disabled = true;
                    progreso.hidden = false;
                    error.hidden = true;
                    const solicitud = ++secuencia;
                    try {
                        await cargar(destino, true, solicitud);
                    } catch (fallo) {
                        if (solicitud !== secuencia) return;
                        console.error('GESTALO: no se pudo cargar la plataforma.', fallo);
                        selector.disabled = false;
                        filtro.disabled = false;
                        limpiar.disabled = false;
                        if (configurar) configurar.inert = false;
                        progreso.hidden = true;
                        filtro.value = '';
                        filtro.dispatchEvent(new Event('input'));
                        selector.value = plataformaCargada;
                        error.textContent = 'No se pudo cargar la plataforma. Inténtalo de nuevo o actualiza los datos.';
                        error.hidden = false;
                    }
                });
            }
        }
        activarCampos();
        const formularioConfiguracion = document.getElementById('form-configurar');
        if (formularioConfiguracion) {
            formularioConfiguracion.dataset.gestaloEstadoInicial = new URLSearchParams(new FormData(formularioConfiguracion)).toString();
        }
    };

    const cargar = async (destino, agregarHistorial, solicitud) => {
        const clave = destino.searchParams.get('idPlataforma') || '';
        if (!paginas.has(clave)) {
            const respuesta = await fetch(destino, { credentials: 'same-origin', cache: 'no-store' });
            if (!respuesta.ok) throw new Error('Respuesta HTTP ' + respuesta.status);
            const pagina = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
            const contenido = pagina.querySelector('main');
            if (!contenido || contenido.querySelector('.error') || !contenido.querySelector('#seleccionar-plataforma')) {
                throw new Error('La respuesta no contiene una configuración válida.');
            }
            if (solicitud !== secuencia) return;
            paginas.set(clave, contenido.innerHTML);
        }
        if (solicitud !== secuencia) return;
        principal.innerHTML = paginas.get(clave);
        urlActual = destino;
        if (agregarHistorial) window.history.pushState(null, '', destino);
        activar();
    };

    if (cachePermitida) {
        window.addEventListener('popstate', async () => {
            const solicitud = ++secuencia;
            try {
                await cargar(new URL(window.location.href), false, solicitud);
            } catch (fallo) {
                if (solicitud !== secuencia) return;
                console.error('GESTALO: no se pudo restaurar la plataforma.', fallo);
                window.location.reload();
            }
        });
        window.addEventListener('pagehide', () => { paginas.clear(); secuencia++; });
    }
    activar();
})();
