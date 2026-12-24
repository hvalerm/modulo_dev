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
$cargosExtraNuevosEntrada = '[]';
if ($metodo === 'POST') {
    if (is_string($_POST['cargosExtraNuevos'] ?? null)) {
        $cargosExtraNuevosEntrada = $_POST['cargosExtraNuevos'];
    } elseif (is_array($_POST['cargosExtraNuevos'] ?? null)) {
        $cargosExtraNuevosEntrada = json_encode($_POST['cargosExtraNuevos'], JSON_THROW_ON_ERROR);
    }
}
$huespedesDisponibles = [];
$seleccionHuespedes = '';
$flujoHuesped = bin2hex(random_bytes(16));

try {
    $pdo = getGestaloPDO();
    $opciones = gestaloListarReservas($pdo, $idEmpresa);
    if ($error === '' && $idEstancia !== null && $idEstancia !== false) {
        $seleccionada = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
        if ($seleccionada === null) {
            http_response_code(404);
            $error = 'La reserva no existe o no pertenece a esta empresa.';
            $seleccionada = null;
        }
    }

    if ($seleccionada !== null) {
        $acompanantes = gestaloAcompanantesReserva($pdo, $idEmpresa, $idEstancia);
        $huespedesDisponibles = gestaloListarHuespedes($pdo, $idEmpresa);
        $porId = [];
        foreach ($huespedesDisponibles as $huesped) {
            $porId[(int) $huesped['idHuesped']] = $huesped;
        }
        $idTitular = (int) $seleccionada['idHuespedTitular'];
        if (!isset($porId[$idTitular])) {
            throw new DomainException('El huésped titular no está disponible. Contacta al administrador.');
        }
        $entradaHuesped = static fn(array $huesped): array => [
            'id' => (int) $huesped['idHuesped'], 'vetado' => (string) $huesped['vetado'],
        ];
        $inicialHuespedes = [
            'titular' => $entradaHuesped($porId[$idTitular]),
            'acompanantes' => array_map($entradaHuesped, $acompanantes),
        ];
        $seleccionHuespedes = $metodo === 'POST' && is_string($_POST['huespedes'] ?? null)
            ? $_POST['huespedes'] : json_encode($inicialHuespedes, JSON_THROW_ON_ERROR);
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
                        ...(isset($confirmacion['datos']['huespedes']) ? ['huespedes' => $confirmacion['datos']['huespedes']] : []),
                        'cargosExtraNuevos' => $confirmacion['datos']['cargosExtraNuevos'] ?? [],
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
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 980px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .descripcion { max-width: 680px; margin: 10px 0 22px; color: #587080; line-height: 1.45; }
        .empresa { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 18px 0; padding: 14px 16px; border: 1px solid #d7e8ef; border-radius: 9px; background: #edf7fb; color: #587080; }
        .empresa strong { color: #123f57; font-size: 1.08em; }
        .seccion, .datos, fieldset { margin-top: 18px; padding: 18px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        .seccion h2 { margin: 0 0 4px; font-size: 1.12rem; }
        .seccion > p:first-of-type { margin-top: 6px; }
        .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input:focus, select:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        input[type="radio"] { width: auto; margin: 0 6px 0 0; }
        fieldset { border: 1px solid #dfe7ec; background: #f8fafb; }
        legend { padding: 0 7px; color: #405663; font-weight: 750; }
        #campoPrecioManual[hidden] { display: none; }
        .acciones-formulario { display: flex; justify-content: flex-end; gap: 10px; margin-top: 22px; }
        button { min-height: 44px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        button:hover { background: #175c78; }
        .boton-secundario { display: inline-flex; align-items: center; min-height: 44px; padding: 10px 16px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; color: #23566e; font-weight: 650; text-decoration: none; }
        .filtro { display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: end; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        .limpiar { margin: 0 0 1px; width: 44px; height: 44px; padding: 0; background: #526977; }
        .limpiar svg { width: 22px; height: 22px; }
        .datos dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 18px; margin: 0; }
        .datos dl div { min-width: 0; }
        .datos dt { color: #587080; font-size: .9rem; } .datos dd { margin: 3px 0 0; font-weight: 650; }
        .datos dd p { margin: 3px 0; font-weight: 400; }
        .huesped-fila { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .boton-icono { min-height: 36px; padding: 6px; background: #e8f3fa; color: #175c78; }
        .boton-icono:hover { background: #d7eaf3; }
        .boton-icono:disabled { opacity: .55; cursor: not-allowed; }
        .boton-icono svg { display: block; width: 22px; height: 22px; }
        .boton-quitar { color: #a52323; }
        .cargo-extra-fila { display: flex; align-items: center; gap: 8px; margin: 8px 0; }
        .cargo-extra-fila span { min-width: 0; font-weight: 400; overflow-wrap: anywhere; }
        .dialogo-huesped { width: min(620px, calc(100% - 24px)); max-height: calc(100dvh - 24px); overflow: auto; border: 0; border-radius: 12px; padding: 24px; }
        .dialogo-huesped::backdrop { background: rgba(0,0,0,.6); }
        .dialogo-huesped h2 { margin-top: 0; }
        .dialogo-cargo-extra fieldset { margin-top: 18px; }
        .dialogo-cargo-extra fieldset label { margin: 9px 0; font-weight: 500; }
        .dialogo-cargo-extra fieldset input { width: auto; margin: 0 7px 0 0; }
        .dialogo-huesped .combo-huesped { display: flex; align-items: end; gap: 8px; }
        .dialogo-huesped .combo-huesped label { flex: 1; min-width: 0; }
        .dialogo-huesped .acciones { display: flex; gap: 10px; margin-top: 20px; }
        .dialogo-huesped .guardar { background: #24743b; }
        .dialogo-huesped .cancelar { background: #b52b2b; }
        .dialogo-crear-huesped { width: min(900px, calc(100% - 24px)); height: min(800px, calc(100dvh - 24px)); padding: 0; }
        .dialogo-crear-huesped iframe { width: 100%; height: 100%; border: 0; }
        .advertencia-huesped { color: #a52323; font-weight: 700; }
        .aviso { margin-top: 18px; padding: 13px 14px; border: 1px solid #b9d7e5; border-radius: 8px; background: #edf7fb; color: #405663; }
        .error { border: 1px solid #efc8c4; background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) {
            body { padding: 12px; } main { padding: 20px; } .cuadricula, .datos dl { grid-template-columns: 1fr; }
            .empresa { align-items: stretch; flex-direction: column; }
            .acciones-formulario { flex-direction: column-reverse; }
            .acciones-formulario button, .acciones-formulario .boton-secundario { width: 100%; justify-content: center; }
        }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosRegreso)) ?>">← <?= ($parametrosRegreso['historial'] ?? '') === '1' ? 'Volver al historial' : 'Volver a reservas' ?></a>
    <p class="migas">Configuración › Mis reservas › Modificar</p>
    <h1>Modificar reserva</h1>
    <p class="descripcion">Actualiza los huéspedes y las fechas previstas o reales de la reserva.</p>
    <div class="empresa">Empresa<strong><?= $h($nombreEmpresa) ?></strong></div>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p>Selecciona una reserva o reserva para actualizar sus fechas. Las fechas previstas son las acordadas; las reales registran la entrada y salida confirmadas.</p>

    <form method="get" action="modificar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">
        <?php foreach ($parametrosRegreso as $nombreParametro => $valorParametro): ?>
            <?php if (is_scalar($valorParametro)): ?><input type="hidden" name="<?= $h($nombreParametro) ?>" value="<?= $h($valorParametro) ?>"><?php endif; ?>
        <?php endforeach; ?>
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
                <div><dt>Huésped titular</dt><dd><div class="huesped-fila">
                    <span id="nombre-titular"><?= $h(trim($seleccionada['nombres'] . ' ' . $seleccionada['apellidos']) ?: 'No disponible') ?></span>
                    <button class="boton-icono editar-huesped" type="button" id="editar-titular" hidden aria-label="Cambiar huésped titular" title="Cambiar huésped titular"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 7v5h-5M4 17v-5h5M5 10a7 7 0 0 1 12-3l3 5M19 14a7 7 0 0 1-12 3l-3-5"/></svg></button>
                </div></dd></div>
                <div><dt>Acompañantes</dt><dd id="acompanantes-reserva">
                    <?php if ($acompanantes === []): ?>Ninguno<?php else: ?>
                        <?php foreach ($acompanantes as $acompanante): ?>
                            <p><?= $h(trim($acompanante['nombres'] . ' ' . $acompanante['apellidos']) . ' — ' . $acompanante['tipoDocumento'] . ' ' . $acompanante['numeroDocumento'] . ((int) $acompanante['vetado'] === 1 ? ' — VETADO' : '')) ?></p>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </dd></div>
                <div><dt>Cargos extra por noche</dt><dd>
                    <div id="cargos-extra-existentes">
                    <?php if ($cargosExtra === []): ?><p id="sin-cargos-extra">Ninguno</p><?php else: ?>
                        <?php foreach ($cargosExtra as $cargo): ?>
                            <p><?= $h($seleccionada['monedaReserva'] . ' ' . $cargo['importe'] . ($cargo['descripcion'] ? ' — ' . $cargo['descripcion'] : '') . ' · Noches: ' . implode(', ', $cargo['noches'])) ?></p>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </div>
                    <div id="cargos-extra-nuevos"></div>
                    <?php if ($seleccionada['precioNoche'] === null || $seleccionada['totalReserva'] === null): ?>
                        <p>No se pueden agregar cargos porque el detalle del precio de esta reserva no está disponible.</p>
                    <?php else: ?>
                        <button class="boton-icono" type="button" id="agregar-cargo-extra" aria-label="Agregar cargo extra por noche" title="Agregar cargo extra por noche">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        </button>
                    <?php endif; ?>
                    <p id="aviso-cargos-extra" class="advertencia-huesped" role="status" aria-live="polite"></p>
                </dd></div>
                <div><dt>Estado</dt><dd><?= $h($seleccionada['estado']) ?></dd></div>
            </dl>
        </section>
        <form method="post" id="modificarReserva" action="modificar.php?<?= $h(http_build_query(
            array_merge($parametrosRegreso, ['idEstancia' => $idEstancia])
        )) ?>">
            <section class="seccion" aria-labelledby="titulo-fechas-modificar">
            <h2 id="titulo-fechas-modificar">Fechas de la reserva</h2>
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
            <input type="hidden" name="idEstancia" value="<?= (int) $idEstancia ?>">
            <input type="hidden" name="huespedes" id="huespedes-seleccionados" value="<?= $h($seleccionHuespedes) ?>">
            <input type="hidden" name="cargosExtraNuevos" id="cargos-extra-nuevos-datos" value="<?= $h($cargosExtraNuevosEntrada) ?>">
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
            </section>
            <div class="acciones-formulario">
                <a class="boton-secundario" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosRegreso)) ?>">Cancelar</a>
                <button type="submit">Guardar cambios</button>
            </div>
        </form>
        <noscript><p>Activa JavaScript para cambiar el titular, los acompañantes o agregar cargos extra.</p></noscript>
        <dialog class="dialogo-huesped" id="dialogo-huesped" aria-labelledby="titulo-dialogo-huesped">
            <h2 id="titulo-dialogo-huesped">Seleccionar huésped</h2>
            <p>La selección se aplicará cuando guardes los cambios de la reserva.</p>
            <label for="filtro-huesped">Filtrar huéspedes</label>
            <input id="filtro-huesped" type="search" autocomplete="off" placeholder="Nombre o documento">
            <div class="combo-huesped">
                <label for="combo-huesped">Huésped<select id="combo-huesped"><option value="">Selecciona un huésped</option></select></label>
                <button type="button" id="crear-huesped" aria-label="Registrar huésped" title="Registrar huésped">+</button>
            </div>
            <p id="aviso-huesped" class="advertencia-huesped" role="status"></p>
            <div class="acciones"><button type="button" class="guardar" id="guardar-huesped">Guardar</button><button type="button" class="cancelar" id="cancelar-huesped">Cancelar</button></div>
        </dialog>
        <dialog class="dialogo-huesped dialogo-crear-huesped" id="dialogo-crear-huesped" aria-label="Registrar huésped">
            <iframe id="formulario-huesped" title="Formulario para registrar huésped"></iframe>
        </dialog>
        <?php if ($seleccionada['precioNoche'] !== null && $seleccionada['totalReserva'] !== null): ?>
            <dialog class="dialogo-huesped dialogo-cargo-extra" id="dialogo-cargo-extra" aria-labelledby="titulo-cargo-extra">
                <h2 id="titulo-cargo-extra">Agregar cargo extra por noche</h2>
                <p>Indica el importe por noche, una descripción opcional y las noches a las que se aplicará. El total se actualizará y se revisará antes de guardar.</p>
                <label for="importe-cargo-extra">Importe por noche
                    <input id="importe-cargo-extra" type="text" inputmode="decimal" maxlength="14" autocomplete="off">
                </label>
                <label for="descripcion-cargo-extra">Descripción (opcional)
                    <input id="descripcion-cargo-extra" type="text" maxlength="255" autocomplete="off">
                </label>
                <fieldset>
                    <legend>Noches de la reserva</legend>
                    <div id="noches-cargo-extra"></div>
                </fieldset>
                <p id="error-cargo-extra" class="advertencia-huesped" role="alert"></p>
                <div class="acciones">
                    <button type="button" class="guardar" id="guardar-cargo-extra">Agregar cargo</button>
                    <button type="button" class="cancelar" id="cancelar-cargo-extra">Cancelar</button>
                </div>
            </dialog>
        <?php endif; ?>
        <script type="application/json" id="datos-huespedes"><?= json_encode(array_map(static fn(array $huesped): array => [
            'id' => (int) $huesped['idHuesped'], 'nombres' => $huesped['nombres'], 'apellidos' => $huesped['apellidos'],
            'tipoDocumento' => $huesped['tipoDocumento'], 'numeroDocumento' => $huesped['numeroDocumento'],
            'vetado' => (string) $huesped['vetado'],
        ], $huespedesDisponibles), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
        <script type="application/json" id="flujo-huesped"><?= json_encode($flujoHuesped, JSON_THROW_ON_ERROR) ?></script>
    <?php elseif ($idEstancia === null): ?>
        <p>Selecciona una reserva para editar sus fechas.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
    const campoHuespedes = document.getElementById('huespedes-seleccionados');
    if (campoHuespedes) {
        const catalogo = JSON.parse(document.getElementById('datos-huespedes').textContent);
        const flujo = JSON.parse(document.getElementById('flujo-huesped').textContent);
        const dialogo = document.getElementById('dialogo-huesped');
        const dialogoCrear = document.getElementById('dialogo-crear-huesped');
        const marco = document.getElementById('formulario-huesped');
        const filtroHuesped = document.getElementById('filtro-huesped');
        const comboHuesped = document.getElementById('combo-huesped');
        const avisoHuesped = document.getElementById('aviso-huesped');
        const listaAcompanantes = document.getElementById('acompanantes-reserva');
        const editarTitular = document.getElementById('editar-titular');
        let seleccion;
        try {
            seleccion = JSON.parse(campoHuespedes.value);
            const valida = persona => persona && Number.isSafeInteger(Number(persona.id))
                && Number(persona.id) > 0 && ['0', '1'].includes(persona.vetado);
            if (!seleccion || !valida(seleccion.titular) || !Array.isArray(seleccion.acompanantes)
                || !seleccion.acompanantes.every(valida)) throw new Error();
        } catch (error) {
            seleccion = null;
            document.getElementById('nombre-titular').textContent = 'Selección no válida. Recarga la reserva.';
            campoHuespedes.form.addEventListener('submit', evento => {
                evento.preventDefault();
                alert('La selección de huéspedes no es válida. Recarga la reserva para continuar.');
            });
        }
        if (seleccion) {
            let indice = null;
            const buscar = id => catalogo.find(huesped => Number(huesped.id) === Number(id));
            const nombre = huesped => huesped
                ? `${huesped.nombres} ${huesped.apellidos} — ${huesped.tipoDocumento} ${huesped.numeroDocumento}${huesped.vetado === '1' ? ' — VETADO' : ''}`
                : 'Huésped no disponible';
            const entrada = huesped => ({ id: Number(huesped.id), vetado: String(huesped.vetado) });
            const icono = (etiqueta, trazo, clase, accion) => {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'boton-icono ' + clase;
                boton.setAttribute('aria-label', etiqueta);
                boton.title = etiqueta;
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.setAttribute('viewBox', '0 0 24 24');
                svg.setAttribute('fill', 'none');
                svg.setAttribute('stroke', 'currentColor');
                svg.setAttribute('stroke-width', '2');
                svg.setAttribute('aria-hidden', 'true');
                const camino = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                camino.setAttribute('d', trazo);
                svg.append(camino);
                boton.append(svg);
                boton.addEventListener('click', accion);
                return boton;
            };
            const renderizar = () => {
                campoHuespedes.value = JSON.stringify(seleccion);
                document.getElementById('nombre-titular').textContent = nombre(buscar(seleccion.titular.id));
                listaAcompanantes.replaceChildren();
                if (!seleccion.acompanantes.length) {
                    const vacio = document.createElement('p');
                    vacio.textContent = 'Ninguno';
                    listaAcompanantes.append(vacio);
                }
                seleccion.acompanantes.forEach((acompanante, posicion) => {
                    const fila = document.createElement('div');
                    fila.className = 'huesped-fila';
                    const texto = document.createElement('span');
                    texto.textContent = nombre(buscar(acompanante.id));
                    fila.append(texto,
                        icono('Cambiar acompañante ' + (posicion + 1), 'M20 7v5h-5M4 17v-5h5M5 10a7 7 0 0 1 12-3l3 5M19 14a7 7 0 0 1-12 3l-3-5', '', () => abrir(posicion)),
                        icono('Quitar acompañante ' + (posicion + 1), 'M6 6l12 12M18 6L6 18', 'boton-quitar', () => {
                            seleccion.acompanantes.splice(posicion, 1);
                            renderizar();
                        }));
                    listaAcompanantes.append(fila);
                });
                listaAcompanantes.append(icono('Agregar acompañante', 'M12 5v14M5 12h14', '', () => abrir(-1)));
            };
            const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
            const actualizarCombo = (valor = comboHuesped.value) => {
                const busqueda = normalizar(filtroHuesped.value.trim());
                const opciones = [new Option('Selecciona un huésped', '')];
                catalogo.forEach(huesped => {
                    if (normalizar(nombre(huesped)).includes(busqueda) || String(huesped.id) === valor) {
                        opciones.push(new Option(nombre(huesped), String(huesped.id)));
                    }
                });
                comboHuesped.replaceChildren(...opciones);
                comboHuesped.value = valor;
                if (comboHuesped.selectedIndex < 0) comboHuesped.value = '';
            };
            const advertir = () => {
                const huesped = buscar(comboHuesped.value);
                avisoHuesped.textContent = huesped && huesped.vetado === '1'
                    ? 'Este huésped está vetado. Revisa esta advertencia antes de continuar.' : '';
            };
            const abrir = posicion => {
                indice = posicion;
                document.getElementById('titulo-dialogo-huesped').textContent = posicion === null
                    ? 'Cambiar huésped titular' : posicion < 0 ? 'Agregar acompañante' : 'Cambiar acompañante';
                filtroHuesped.value = '';
                const actual = posicion === null ? seleccion.titular : seleccion.acompanantes[posicion];
                actualizarCombo(actual ? String(actual.id) : '');
                advertir();
                dialogo.showModal();
                filtroHuesped.focus();
            };
            filtroHuesped.addEventListener('input', () => actualizarCombo());
            comboHuesped.addEventListener('change', advertir);
            editarTitular.addEventListener('click', () => abrir(null));
            editarTitular.hidden = false;
            document.getElementById('cancelar-huesped').addEventListener('click', () => dialogo.close());
            document.getElementById('guardar-huesped').addEventListener('click', () => {
                const huesped = buscar(comboHuesped.value);
                if (!huesped) {
                    avisoHuesped.textContent = 'Selecciona un huésped.';
                    return;
                }
                const otros = indice === null ? seleccion.acompanantes
                    : [seleccion.titular, ...seleccion.acompanantes.filter((_, posicion) => posicion !== indice)];
                if (otros.some(otro => Number(otro.id) === Number(huesped.id))) {
                    avisoHuesped.textContent = 'El titular y los acompañantes deben ser personas distintas.';
                    return;
                }
                if (indice === null) seleccion.titular = entrada(huesped);
                else if (indice < 0) seleccion.acompanantes.push(entrada(huesped));
                else seleccion.acompanantes[indice] = entrada(huesped);
                renderizar();
                dialogo.close();
            });
            document.getElementById('crear-huesped').addEventListener('click', () => {
                const parametros = new URLSearchParams({empresa: <?= json_encode((string) $idEmpresa, JSON_THROW_ON_ERROR) ?>, popup: 'reserva', flujo});
                marco.src = '../../MisHuespedes/Crear/crear.php?' + parametros.toString();
                dialogoCrear.showModal();
            });
            window.addEventListener('message', evento => {
                if (evento.origin !== window.location.origin || evento.source !== marco.contentWindow
                    || !dialogoCrear.open || !evento.data || evento.data.empresa !== <?= $idEmpresa ?>
                    || evento.data.flujo !== flujo) return;
                if (evento.data.tipo === 'gestalo-huesped-retroceder') {
                    dialogoCrear.close();
                } else if (evento.data.tipo === 'gestalo-huesped-creado') {
                    const huesped = evento.data.huesped;
                    if (!huesped || !Number.isSafeInteger(huesped.id) || huesped.id < 1
                        || !['nombres', 'apellidos', 'tipoDocumento', 'numeroDocumento'].every(campo => typeof huesped[campo] === 'string')) return;
                    huesped.vetado = '0';
                    const anterior = catalogo.findIndex(item => Number(item.id) === huesped.id);
                    if (anterior < 0) catalogo.push(huesped); else catalogo[anterior] = huesped;
                    filtroHuesped.value = '';
                    actualizarCombo(String(huesped.id));
                    advertir();
                    dialogoCrear.close();
                }
            });
            renderizar();
        }
    }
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
    const dialogoCargo = document.getElementById('dialogo-cargo-extra');
    if (dialogoCargo) {
        const formulario = document.getElementById('modificarReserva');
        const entrada = formulario.elements.previstoCheckIn;
        const salida = formulario.elements.previstoCheckOut;
        const entradaDatos = document.getElementById('cargos-extra-nuevos-datos');
        const lista = document.getElementById('cargos-extra-nuevos');
        const monto = document.getElementById('importe-cargo-extra');
        const descripcion = document.getElementById('descripcion-cargo-extra');
        const noches = document.getElementById('noches-cargo-extra');
        const aviso = document.getElementById('aviso-cargos-extra');
        const error = document.getElementById('error-cargo-extra');
        const tieneCargosExistentes = <?= $cargosExtra !== [] ? 'true' : 'false' ?>;
        const formatoFecha = new Intl.DateTimeFormat('es', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
        let cargos = [];
        try {
            cargos = JSON.parse(entradaDatos.value);
            if (!Array.isArray(cargos) || !cargos.every(cargo => cargo
                && typeof cargo.importe === 'string'
                && typeof cargo.descripcion === 'string'
                && Array.isArray(cargo.noches)
                && cargo.noches.every(fecha => typeof fecha === 'string'))) throw new Error();
        } catch {
            aviso.textContent = 'No se pudieron recuperar los cargos pendientes. Recarga la reserva antes de modificarla.';
            document.getElementById('agregar-cargo-extra').disabled = true;
        }
        const fechasReserva = () => {
            const inicio = entrada.value.slice(0, 10);
            const fin = salida.value.slice(0, 10);
            if (!/^\d{4}-\d{2}-\d{2}$/.test(inicio) || !/^\d{4}-\d{2}-\d{2}$/.test(fin)) return [];
            let instante = Date.parse(inicio + 'T00:00:00Z');
            const limite = Date.parse(fin + 'T00:00:00Z');
            if (!Number.isFinite(instante) || !Number.isFinite(limite) || instante >= limite) return [];
            const resultado = [];
            while (instante < limite) {
                resultado.push(new Date(instante).toISOString().slice(0, 10));
                instante += 86400000;
            }
            return resultado;
        };
        const guardarDatos = () => {
            entradaDatos.value = JSON.stringify(cargos);
            document.dispatchEvent(new Event('gestalo-cargos-extra-cambiados'));
        };
        const mostrarCargos = () => {
            lista.replaceChildren();
            if (cargos.length) document.getElementById('sin-cargos-extra')?.remove();
            if (!cargos.length && !tieneCargosExistentes && !document.getElementById('sin-cargos-extra')) {
                const vacio = document.createElement('p');
                vacio.id = 'sin-cargos-extra';
                vacio.textContent = 'Ninguno';
                lista.before(vacio);
            }
            cargos.forEach((cargo, indice) => {
                const fila = document.createElement('div');
                fila.className = 'cargo-extra-fila';
                const texto = document.createElement('span');
                texto.textContent = <?= json_encode((string) ($seleccionada['monedaReserva'] ?? ''), JSON_THROW_ON_ERROR) ?>
                    + ' ' + cargo.importe
                    + (cargo.descripcion ? ' — ' + cargo.descripcion : '')
                    + ' · Noches: ' + cargo.noches.join(', ');
                const quitar = document.createElement('button');
                quitar.type = 'button';
                quitar.className = 'boton-icono boton-quitar';
                quitar.setAttribute('aria-label', 'Quitar cargo extra ' + (indice + 1));
                quitar.title = 'Quitar cargo extra';
                quitar.textContent = '×';
                quitar.addEventListener('click', () => {
                    cargos.splice(indice, 1);
                    guardarDatos();
                    mostrarCargos();
                });
                fila.append(texto, quitar);
                lista.append(fila);
            });
        };
        const mostrarNoches = (seleccionadas = []) => {
            noches.replaceChildren();
            const fechas = fechasReserva();
            if (!fechas.length) {
                noches.textContent = 'Completa primero las fechas previstas de la reserva.';
                return;
            }
            fechas.forEach(fecha => {
                const etiqueta = document.createElement('label');
                const casilla = document.createElement('input');
                casilla.type = 'checkbox';
                casilla.value = fecha;
                casilla.checked = seleccionadas.includes(fecha);
                etiqueta.append(casilla, document.createTextNode(' ' + formatoFecha.format(new Date(fecha + 'T00:00:00Z'))));
                noches.append(etiqueta);
            });
        };
        const botonAgregar = document.getElementById('agregar-cargo-extra');
        if (botonAgregar) {
            botonAgregar.addEventListener('click', () => {
                monto.value = '';
                descripcion.value = '';
                error.textContent = '';
                mostrarNoches();
                dialogoCargo.showModal();
                monto.focus();
            });
        }
        document.getElementById('cancelar-cargo-extra').addEventListener('click', () => dialogoCargo.close());
        document.getElementById('guardar-cargo-extra').addEventListener('click', () => {
            const valor = monto.value.trim().replace(',', '.');
            const partes = /^(\d{1,11})(?:\.(\d{1,2}))?$/.exec(valor);
            if (!partes) {
                error.textContent = 'Escribe un importe válido, con hasta dos decimales.';
                monto.focus();
                return;
            }
            const centavos = BigInt(partes[1]) * 100n + BigInt((partes[2] || '').padEnd(2, '0'));
            if (centavos < 1n || centavos > 9999999999999n) {
                error.textContent = 'El importe debe ser mayor que cero y no superar el máximo permitido.';
                monto.focus();
                return;
            }
            if (descripcion.value.length > 255) {
                error.textContent = 'La descripción no puede superar los 255 caracteres.';
                descripcion.focus();
                return;
            }
            const seleccionadas = Array.from(noches.querySelectorAll('input:checked'), casilla => casilla.value);
            if (!fechasReserva().length) {
                error.textContent = 'Completa primero las fechas previstas de la reserva.';
                return;
            }
            if (!seleccionadas.length) {
                error.textContent = 'Selecciona al menos una noche para el cargo.';
                return;
            }
            cargos.push({
                importe: (centavos / 100n) + '.' + String(centavos % 100n).padStart(2, '0'),
                descripcion: descripcion.value.trim(),
                noches: seleccionadas,
            });
            guardarDatos();
            mostrarCargos();
            aviso.textContent = 'Cargo agregado al borrador. Se guardará junto con la reserva al confirmar los cambios.';
            dialogoCargo.close();
        });
        [entrada, salida].forEach(campo => campo.addEventListener('change', () => {
            const fechas = fechasReserva();
            let retiradas = 0;
            cargos.forEach(cargo => {
                const cantidadAnterior = cargo.noches.length;
                cargo.noches = cargo.noches.filter(fecha => fechas.includes(fecha));
                retiradas += cantidadAnterior - cargo.noches.length;
            });
            if (retiradas) {
                guardarDatos();
                mostrarCargos();
                aviso.textContent = 'Se quitaron cargos de noches que ya no pertenecen al intervalo. Revisa el borrador.';
            }
        }));
        mostrarCargos();
    }
</script>
</body>
</html>
