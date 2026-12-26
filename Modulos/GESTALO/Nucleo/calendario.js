(function () {
    'use strict';

    const calendario = document.getElementById('calendario');
    if (!calendario) return;

    const reservas = JSON.parse(calendario.dataset.reservas);
    const hoy = calendario.dataset.hoy;
    const horaEntrada = calendario.dataset.horaEntrada;
    const horaSalida = calendario.dataset.horaSalida;
    const zonaHoraria = calendario.dataset.zonaHoraria;
    const campoEntrada = document.getElementById('fechaEntrada');
    const campoSalida = document.getElementById('fechaSalida');
    const dias = document.getElementById('dias');
    const mesActual = document.getElementById('mes-actual');
    const anterior = document.getElementById('mes-anterior');
    const siguiente = document.getElementById('mes-siguiente');
    const seleccion = document.getElementById('seleccion');
    const mensaje = document.getElementById('mensaje');
    const botones = new Map();
    const partesHoy = hoy.split('-').map(Number);
    let anio = partesHoy[0];
    let mes = partesHoy[1] - 1;
    let inicio = campoEntrada?.value || null;
    let fin = campoSalida?.value || null;
    const formatoMes = new Intl.DateTimeFormat('es', { month: 'long', year: 'numeric', timeZone: 'UTC' });
    const formatoDia = new Intl.DateTimeFormat('es', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
    const formatoLocal = new Intl.DateTimeFormat('en-CA', {
        year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
        second: '2-digit', hourCycle: 'h23', timeZone: zonaHoraria,
    });

    function fechaISO(ano, numeroMes, dia) {
        return ano + '-' + String(numeroMes + 1).padStart(2, '0') + '-' + String(dia).padStart(2, '0');
    }

    function fechaLegible(fecha) {
        const partes = fecha.split('-').map(Number);
        return formatoDia.format(new Date(Date.UTC(partes[0], partes[1] - 1, partes[2])));
    }

    function reservada(fecha) {
        return reservas.some(reserva => reserva.inicio <= fecha && (reserva.fin === null || fecha < reserva.fin || reserva.inicio === reserva.fin));
    }

    function instanteLocal(fecha, hora) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha) || !/^\d{2}:\d{2}:\d{2}$/.test(hora)) return null;
        const partes = (fecha + '-' + hora.replace(/:/g, '-')).split('-').map(Number);
        const local = Date.UTC(partes[0], partes[1] - 1, partes[2], partes[3], partes[4], partes[5]);
        const enZona = instante => {
            const datos = Object.fromEntries(formatoLocal.formatToParts(new Date(instante))
                .filter(parte => parte.type !== 'literal').map(parte => [parte.type, Number(parte.value)]));
            return Date.UTC(datos.year, datos.month - 1, datos.day, datos.hour, datos.minute, datos.second);
        };
        const desplazamientos = new Set();
        for (let horas = -72; horas <= 72; horas += 6) {
            const muestra = local + horas * 3600000;
            desplazamientos.add(enZona(muestra) - muestra);
        }
        const candidatos = Array.from(desplazamientos, desplazamiento => local - desplazamiento)
            .filter(instante => enZona(instante) === local);
        return candidatos.length === 1 ? candidatos[0] / 1000 : null;
    }

    function mostrarMensaje(texto) {
        mensaje.textContent = texto;
        mensaje.hidden = texto === '';
    }

    if ((inicio !== null && reservada(inicio)) || (fin !== null && reservada(fin))) {
        inicio = null;
        fin = null;
        mostrarMensaje('Una fecha seleccionada ya está reservada. Elige otras fechas.');
    }

    function elegir(fecha) {
        mostrarMensaje('');
        if (inicio === null || fin !== null) {
            const entrada = horaEntrada && horaSalida ? instanteLocal(fecha, horaEntrada) : null;
            const salida = horaEntrada && horaSalida ? instanteLocal(fecha, horaSalida) : null;
            const entradaOcupada = entrada === null || reservas.some(reserva => reserva.inicioUTC <= entrada && (reserva.finUTC === null || entrada < reserva.finUTC));
            const salidaOcupada = salida === null || reservas.some(reserva => reserva.inicioUTC < salida && (reserva.finUTC === null || salida <= reserva.finUTC));
            if ((horaEntrada && horaSalida && entradaOcupada && salidaOcupada)
                || ((!horaEntrada || !horaSalida) && reservada(fecha) && !reservas.some(reserva => reserva.inicio === fecha))) {
                mostrarMensaje('Esa noche está reservada. Elige otra fecha.');
                return;
            }
            inicio = fecha;
            fin = null;
        } else {
            if (fecha === inicio) {
                mostrarMensaje('Selecciona dos fechas distintas.');
                return;
            }
            const entrada = fecha < inicio ? fecha : inicio;
            const salida = fecha < inicio ? inicio : fecha;
            if (horaEntrada && horaSalida) {
                const desde = instanteLocal(entrada, horaEntrada);
                const hasta = instanteLocal(salida, horaSalida);
                if (desde === null || hasta === null) {
                    mostrarMensaje('El horario configurado no existe o es ambiguo en esa fecha por el cambio de hora.');
                    return;
                }
                if (hasta <= desde || reservas.some(reserva => (reserva.finUTC === null || desde < reserva.finUTC) && hasta > reserva.inicioUTC)) {
                    mostrarMensaje('El rango seleccionado incluye noches reservadas o horarios incompatibles.');
                    return;
                }
            } else if (reservas.some(reserva => (reserva.fin === null || entrada < reserva.fin) && salida > reserva.inicio)) {
                mostrarMensaje('El rango seleccionado incluye noches reservadas.');
                return;
            }
            inicio = entrada;
            fin = salida;
        }
        actualizarSeleccion();
    }

    function actualizarTotal() {
        const total = document.getElementById('totalReserva');
        if (total) {
            const precio = calendario.dataset.precio;
            if (fin !== null && /^\d+(?:\.\d{1,2})?$/.test(precio)) {
                const fechas = [inicio, fin].map(fecha => {
                    const partes = fecha.split('-').map(Number);
                    return Date.UTC(partes[0], partes[1] - 1, partes[2]);
                });
                const noches = (fechas[1] - fechas[0]) / 86400000;
                const partesPrecio = precio.split('.');
                const centavos = BigInt(partesPrecio[0]) * 100n + BigInt((partesPrecio[1] || '').padEnd(2, '0'));
                const importe = centavos * BigInt(noches);
                total.textContent = importe > 999999999999999n
                    ? 'El total de la reserva supera el máximo permitido.'
                    : noches + ' noches · Total: ' + calendario.dataset.moneda + ' '
                        + (importe / 100n) + '.' + String(importe % 100n).padStart(2, '0');
            } else {
                total.textContent = 'Selecciona las fechas para calcular el total.';
            }
        }
        calendario.dispatchEvent(new Event('seleccion-actualizada'));
    }

    function dibujarMes() {
        botones.clear();
        dias.replaceChildren();
        const primerDia = new Date(Date.UTC(anio, mes, 1));
        const huecos = (primerDia.getUTCDay() + 6) % 7;
        const cantidad = new Date(Date.UTC(anio, mes + 1, 0)).getUTCDate();
        mesActual.textContent = formatoMes.format(primerDia);
        anterior.disabled = anio === partesHoy[0] && mes === partesHoy[1] - 1;
        for (let i = 0; i < huecos; i++) {
            const vacio = document.createElement('span');
            vacio.setAttribute('aria-hidden', 'true');
            dias.append(vacio);
        }
        for (let numero = 1; numero <= cantidad; numero++) {
            const fecha = fechaISO(anio, mes, numero);
            const ocupada = reservada(fecha);
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.textContent = numero;
            boton.disabled = fecha < hoy || ocupada;
            boton.classList.toggle('reservado', ocupada);
            boton.setAttribute('aria-label', fechaLegible(fecha) + (ocupada ? ', noche reservada' : ', sin noche reservada')
                + (fecha < hoy ? ', fecha pasada' : ''));
            boton.addEventListener('click', () => elegir(fecha));
            botones.set(fecha, boton);
            dias.append(boton);
        }
        actualizarSeleccion();
    }

    function marcarDias() {
        for (const [fecha, boton] of botones) {
            const extremo = fecha === inicio || fecha === fin;
            boton.classList.toggle('rango', inicio !== null && fin !== null && fecha >= inicio && fecha <= fin);
            boton.classList.toggle('extremo', extremo);
            boton.setAttribute('aria-pressed', String(extremo));
        }
    }

    function actualizarSeleccion() {
        if (campoEntrada) campoEntrada.value = fin === null ? '' : inicio;
        if (campoSalida) campoSalida.value = fin || '';
        marcarDias();
        seleccion.textContent = inicio === null
            ? 'Selecciona una fecha.'
            : fin === null
                ? 'Fecha seleccionada: ' + fechaLegible(inicio) + '. Selecciona la otra fecha.'
                : 'Check-in: ' + fechaLegible(inicio) + ' · Check-out: ' + fechaLegible(fin);
        actualizarTotal();
    }

    anterior.addEventListener('click', function () {
        mes--;
        if (mes < 0) { mes = 11; anio--; }
        mostrarMensaje('');
        dibujarMes();
    });
    siguiente.addEventListener('click', function () {
        mes++;
        if (mes > 11) { mes = 0; anio++; }
        mostrarMensaje('');
        dibujarMes();
    });
    document.getElementById('limpiar').addEventListener('click', function () {
        inicio = null;
        fin = null;
        mostrarMensaje('');
        actualizarSeleccion();
    });
    calendario.addEventListener('precio-cambiado', actualizarTotal);
    dibujarMes();
}());
