<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../../Nucleo/util/confirmaciones.php';
require_once __DIR__ . '/../../util/interacciones.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$nombreEmpresa = (string) ($empresa['nombre_empresa'] ?? 'Empresa');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$parametrosRegreso = gestaloParametrosRetornoListadoReservas($_GET, $idEmpresa);
$confirmacion = gestaloLeerDecision('reservas_modificar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_reserva_modificada'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_reserva_modificada'][$idEmpresa]);

$idGet = isset($_GET['idEstancia'])
    ? filter_var($_GET['idEstancia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;
if ($metodo === 'GET' && isset($_GET['id']) && $idGet === null) {
    $idGet = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}
$idEstancia = $idGet;
if ($metodo === 'POST') {
    $idEstancia = filter_var($_POST['idEstancia'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif ($idEstancia === false) {
        http_response_code(400);
        $error = 'La reserva indicada no es válida.';
    } elseif ($idGet !== null && $idGet !== $idEstancia) {
        http_response_code(400);
        $error = 'La reserva enviada no coincide con la seleccionada.';
    }
} elseif ($idGet === false) {
    http_response_code(400);
    $error = 'La reserva indicada no es válida.';
}

$opciones = [];
$seleccionada = null;
$previstoCheckIn = '';
$previstoCheckOut = '';
$checkIn = '';
$checkOut = '';
$tarifaAlojamiento = null;
$tarifaDistinta = false;
$nochesGuardadas = null;
$acompanantes = [];
$cargosExtra = [];

try {
    $pdo = getGestaloPDO();
    $opciones = gestaloListarReservas($pdo, $idEmpresa);
    $opciones = array_values(array_filter(
        $opciones,
        static fn(array $reserva): bool => !in_array($reserva['estado'], ['cancelada', 'anulada'], true)
    ));

    if ($error === '' && $idEstancia !== null && $idEstancia !== false) {
        $seleccionada = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
        if ($seleccionada === null) {
            http_response_code(404);
            $error = 'La reserva no existe o no pertenece a esta empresa.';
            $seleccionada = null;
        } elseif (in_array($seleccionada['estado'], ['cancelada', 'anulada'], true)) {
            http_response_code(409);
            $error = 'Una reserva cancelada o anulada no puede modificarse.';
            $seleccionada = null;
        }
    }

    if ($seleccionada !== null) {
        $acompanantes = gestaloAcompanantesReserva($pdo, $idEmpresa, $idEstancia);
        $cargosExtra = gestaloCargosExtraReserva($pdo, $idEmpresa, $idEstancia);
        try {
            if (!in_array($seleccionada['zonaHoraria'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
                throw new DomainException('La reserva no tiene una zona horaria válida. Contacta al administrador.');
            }
            $originales = [];
            foreach (['previstoCheckIn', 'previstoCheckOut', 'checkIn', 'checkOut'] as $campo) {
                $originales[$campo] = gestaloFechaReservaLocal($seleccionada[$campo], $seleccionada['zonaHoraria'], 'Y-m-d\TH:i') ?? '';
            }
        } catch (DomainException $e) {
            $seleccionada = null;
            throw $e;
        }
        if ($seleccionada['precioNoche'] !== null && $seleccionada['monedaReserva'] !== null) {
            $tarifaAlojamiento = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, (int) $seleccionada['idAlojamiento']);
            if ($tarifaAlojamiento !== null) {
                $difiere = (string) $tarifaAlojamiento['tipoMoneda'] !== (string) $seleccionada['monedaReserva']
                    || gestaloCentavos((string) $tarifaAlojamiento['precio']) !== gestaloCentavos((string) $seleccionada['precioNoche']);
                if ($difiere) {
                    $nochesGuardadas = gestaloNochesGuardadasReserva($pdo, $idEmpresa, $seleccionada)['noches'];
                    $tarifaDistinta = true;
                }
            }
        }
        $previstoCheckIn = $metodo === 'POST'
            ? (is_string($_POST['previstoCheckIn'] ?? null) ? $_POST['previstoCheckIn'] : '')
            : $originales['previstoCheckIn'];
        $previstoCheckOut = $metodo === 'POST'
            ? (is_string($_POST['previstoCheckOut'] ?? null) ? $_POST['previstoCheckOut'] : '')
            : $originales['previstoCheckOut'];
        $checkIn = $metodo === 'POST'
            ? (is_string($_POST['checkIn'] ?? null) ? $_POST['checkIn'] : '')
            : $originales['checkIn'];
        $checkOut = $metodo === 'POST'
            ? (is_string($_POST['checkOut'] ?? null) ? $_POST['checkOut'] : '')
            : $originales['checkOut'];

        if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'reservas_modificar', $idEmpresa, $nombreEmpresa)) {
                if (!$confirmacion['sinCambios']) {
                    gestaloModificarReserva($pdo, $idEmpresa, $idEstancia, gestaloFechasUtcModificacion($confirmacion['datos'], $seleccionada) + [
                        'opcionTarifa' => $confirmacion['datos']['opcionTarifa'],
                        'precioManual' => $confirmacion['datos']['precioManual'],
                    ], $confirmacion['antes']);
                }
                $_SESSION['gestalo_reserva_modificada'][$idEmpresa] = $confirmacion['sinCambios']
                    ? 'No hay cambios que guardar.'
                    : 'Los datos de la reserva se guardaron correctamente.';
                $parametros = array_merge($parametrosRegreso, ['idEstancia' => $idEstancia]);
                header('Location: modificar.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        }
    }
} catch (InvalidArgumentException | DomainException $e) {
    http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException $e) {
    error_log('GESTALO: no se pudo cargar o modificar la reserva: ' . $e->getMessage());
    http_response_code(503);
    $error = gestaloMensajeErrorInterfazReservas($e);
    $seleccionada = null;
} catch (RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o modificar la reserva: ' . $e->getMessage());
    http_response_code(503);
    $error = gestaloMensajeErrorConexionReservas($e);
    $seleccionada = null;
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Modificar reserva | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="radio"] { width: auto; margin: 0 6px 0 0; }
        fieldset { margin-top: 18px; border: 1px solid #aebdc6; border-radius: 7px; }
        #campoPrecioManual[hidden] { display: none; }
        button { margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .filtro { display: grid; grid-template-columns: 1fr auto; gap: 8px; align-items: end; }
        .limpiar { margin: 0 0 1px; width: 44px; height: 44px; padding: 0; background: #526977; }
        .limpiar svg { width: 22px; height: 22px; }
        .datos { margin: 18px 0; padding: 16px; border-radius: 8px; background: #f7f9fa; }
        .datos dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 18px; margin: 0; }
        .datos dt { font-weight: 700; } .datos dd { margin: 0; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) {
            body { padding: 12px; } main { padding: 20px; } .cuadricula, .datos dl { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p><a href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosRegreso)) ?>">Volver a reservas</a></p>
    <p>Configuración › Mis reservas › Modificar</p>
    <h1>Modificar reserva</h1>
    <div class="empresa">Empresa<strong><?= $h($nombreEmpresa) ?></strong></div>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p>Selecciona una reserva o reserva para actualizar sus fechas. Las fechas previstas son las acordadas; las reales registran la entrada y salida confirmadas.</p>

    <form method="get" action="modificar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">
        <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <div class="filtro">
            <label for="filtro-reserva">Filtrar reservas
                <input id="filtro-reserva" type="search" maxlength="100" autocomplete="off" placeholder="Hués­ped, alojamiento o estado" aria-controls="idEstancia">
            </label>
            <button type="button" class="limpiar" id="limpiar-reserva" title="Borrar filtro" aria-label="Borrar filtro">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
            </button>
        </div>
        <label for="idEstancia">Reserva
            <select id="idEstancia" name="idEstancia">
                <option value="">Selecciona una reserva</option>
                <?php foreach ($opciones as $opcion):
                    $texto = trim($opcion['nombres'] . ' ' . $opcion['apellidos']);
                    $texto = $texto !== '' ? $texto : 'Huésped no disponible';
                    $descripcion = $texto . ' · ' . $opcion['nombreAlojamiento'] . ' · ' . $opcion['estado'];
                ?>
                    <option value="<?= (int) $opcion['idEstancia'] ?>" data-busqueda="<?= $h(mb_strtolower($descripcion, 'UTF-8')) ?>" <?= $seleccionada && (int) $seleccionada['idEstancia'] === (int) $opcion['idEstancia'] ? 'selected' : '' ?>><?= $h($descripcion) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <noscript><button type="submit">Cargar reserva</button></noscript>
    </form>

    <?php if ($seleccionada !== null): ?>
        <section class="datos" aria-label="Datos de la reserva">
            <dl>
                <div><dt>Alojamiento</dt><dd><?= $h($seleccionada['nombreAlojamiento']) ?></dd></div>
                <div><dt>Huésped titular</dt><dd><?= $h(trim($seleccionada['nombres'] . ' ' . $seleccionada['apellidos']) ?: 'No disponible') ?></dd></div>
                <div><dt>Acompañantes</dt><dd>
                    <?php if ($acompanantes === []): ?>Ninguno<?php else: ?>
                        <?php foreach ($acompanantes as $acompanante): ?>
                            <p><?= $h(trim($acompanante['nombres'] . ' ' . $acompanante['apellidos']) . ' — ' . $acompanante['tipoDocumento'] . ' ' . $acompanante['numeroDocumento'] . ((int) $acompanante['vetado'] === 1 ? ' — VETADO' : '')) ?></p>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </dd></div>
                <div><dt>Cargos extra por noche</dt><dd>
                    <?php if ($cargosExtra === []): ?>Ninguno<?php else: ?>
                        <?php foreach ($cargosExtra as $cargo): ?>
                            <p><?= $h($seleccionada['monedaReserva'] . ' ' . $cargo['importe'] . ($cargo['descripcion'] ? ' — ' . $cargo['descripcion'] : '') . ' · Noches: ' . implode(', ', $cargo['noches'])) ?></p>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </dd></div>
                <div><dt>Estado</dt><dd><?= $h($seleccionada['estado']) ?></dd></div>
            </dl>
        </section>
        <form method="post" id="modificarReserva" action="modificar.php?<?= $h(http_build_query(
            array_merge($parametrosRegreso, ['idEstancia' => $idEstancia])
        )) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
            <input type="hidden" name="idEstancia" value="<?= (int) $idEstancia ?>">
            <p>Las fechas y horas corresponden a <?= $h($seleccionada['zonaHoraria']) ?>.</p>
            <div class="cuadricula">
                <label>Previsto check-in
                    <input type="datetime-local" name="previstoCheckIn" value="<?= $h($previstoCheckIn) ?>">
                </label>
                <label>Previsto check-out
                    <input type="datetime-local" name="previstoCheckOut" value="<?= $h($previstoCheckOut) ?>">
                </label>
                <label>Check-in real
                    <input type="datetime-local" name="checkIn" value="<?= $h($checkIn) ?>">
                </label>
                <label>Check-out real
                    <input type="datetime-local" name="checkOut" value="<?= $h($checkOut) ?>">
                </label>
            </div>
            <?php if ($tarifaDistinta): ?>
                <fieldset id="tarifaNoches"
                    data-entrada="<?= $h($originales['previstoCheckIn']) ?>"
                    data-salida="<?= $h($originales['previstoCheckOut']) ?>"
                    data-noches="<?= $h(json_encode($nochesGuardadas, JSON_THROW_ON_ERROR)) ?>"
                    data-cargos="<?= $h(json_encode($cargosExtra, JSON_THROW_ON_ERROR)) ?>"
                    data-moneda="<?= $h($seleccionada['monedaReserva']) ?>"
                    data-precio-reservado="<?= $h($seleccionada['precioNoche']) ?>"
                    data-precio-actual="<?= $h($tarifaAlojamiento['precio']) ?>">
                    <legend>Tarifa para noches nuevas</legend>
                    <p>Las noches que se conservan mantienen su precio. La reserva sigue en <?= $h($seleccionada['monedaReserva']) ?>.</p>
                    <label><input type="radio" name="opcionTarifa" value="reservada" <?= ($_POST['opcionTarifa'] ?? '') === 'reservada' ? 'checked' : '' ?>>
                        Tarifa guardada: <?= $h($seleccionada['monedaReserva'] . ' ' . $seleccionada['precioNoche']) ?> por noche</label>
                    <?php if ($tarifaAlojamiento['tipoMoneda'] === $seleccionada['monedaReserva']): ?>
                        <label><input type="radio" name="opcionTarifa" value="actual" <?= ($_POST['opcionTarifa'] ?? '') === 'actual' ? 'checked' : '' ?>>
                            Tarifa actual: <?= $h($tarifaAlojamiento['tipoMoneda'] . ' ' . $tarifaAlojamiento['precio']) ?> por noche</label>
                    <?php else: ?>
                        <p>Tarifa actual: <?= $h($tarifaAlojamiento['tipoMoneda'] . ' ' . $tarifaAlojamiento['precio']) ?> por noche; no se convierte automáticamente.</p>
                        <label><input type="radio" name="opcionTarifa" value="manual" <?= ($_POST['opcionTarifa'] ?? '') === 'manual' ? 'checked' : '' ?>>
                            Introducir otra tarifa en <?= $h($seleccionada['monedaReserva']) ?></label>
                        <label id="campoPrecioManual">Tarifa por noche en <?= $h($seleccionada['monedaReserva']) ?>
                            <input name="precioManual" inputmode="decimal" value="<?= $h(is_string($_POST['precioManual'] ?? null) ? $_POST['precioManual'] : '') ?>">
                        </label>
                    <?php endif; ?>
                    <p id="totalProyectado" aria-live="polite"></p>
                    <noscript><p>Elige una tarifa solo si añades noches a la reserva.</p></noscript>
                </fieldset>
            <?php endif; ?>
            <button type="submit">Guardar datos</button>
        </form>
    <?php elseif ($idEstancia === null): ?>
        <p>Selecciona una reserva para editar sus fechas.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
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
            const cantidad = (Date.parse(fin + 'T00:00:00Z') - Date.parse(inicio + 'T00:00:00Z')) / 86400000;
            let total = BigInt(cantidad) * precio;
            for (const [fecha, tarifa] of Object.entries(noches)) {
                if (fecha >= inicio && fecha < fin) total += centavos(tarifa) - precio;
            }
            for (const cargo of cargos) {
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
        actualizarTarifas();
    }
    const filtro = document.getElementById('filtro-reserva');
    const combo = document.getElementById('idEstancia');
    const limpiar = document.getElementById('limpiar-reserva');
    if (filtro && combo) {
        window.gestaloFiltrarCombo(filtro, combo, opcion => opcion.textContent + ' ' + (opcion.dataset.busqueda || ''));
        combo.addEventListener('change', () => {
            if (combo.value !== '') combo.form.requestSubmit();
        });
        limpiar.addEventListener('click', () => {
            filtro.value = '';
            filtro.dispatchEvent(new Event('input', { bubbles: true }));
            filtro.focus();
        });
    }
</script>
</body>
</html>
