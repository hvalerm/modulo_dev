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
$confirmacion = gestaloLeerDecision('reservas_confirmar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_reserva_confirmada'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_reserva_confirmada'][$idEmpresa]);

$reservas = [];
$seleccionada = null;
$entradaVista = null;
$planVista = null;
$idEstancia = isset($_POST['idEstancia'])
    ? filter_var($_POST['idEstancia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : (isset($_GET['idEstancia'])
        ? filter_var($_GET['idEstancia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : null);

try {
    $pdo = getGestaloPDO();
    $reservas = array_values(array_filter(
        gestaloListarReservas($pdo, $idEmpresa),
        static fn(array $reserva): bool => gestaloReservaConfirmable($reserva)
    ));

    if ($metodo === 'POST') {
        $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!hash_equals($csrf, $token)) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($idEstancia === false || $idEstancia === null) {
            http_response_code(400);
            $error = 'Selecciona una reserva válida.';
        }
    }

    if ($idEstancia !== null && $idEstancia !== false) {
        $seleccionada = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
        if ($seleccionada === null) {
            http_response_code(404);
            $error = 'La reserva no existe o no pertenece a esta empresa.';
            $seleccionada = null;
        } elseif ($seleccionada['estado'] !== 'reservada') {
            http_response_code(409);
            $error = 'Solo se puede confirmar una reserva pendiente.';
            $seleccionada = null;
        } elseif ($seleccionada['previstoCheckIn'] === null || $seleccionada['previstoCheckOut'] === null) {
            http_response_code(422);
            $error = 'La reserva debe tener previsto check-in y previsto check-out.';
            $seleccionada = null;
        } elseif (!gestaloReservaConfirmable($seleccionada)) {
            http_response_code(409);
            $error = 'La reserva debe tener fechas previstas válidas.';
            $seleccionada = null;
        }
    }

    if ($metodo === 'POST' && $seleccionada !== null
        && ($_POST['accionFormulario'] ?? null) === 'actualizarNoches' && $error === '') {
        $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!hash_equals($csrf, $token)) {
            http_response_code(403);
            throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
        }
        $entradaVista = gestaloEntradaCobrosConfirmacion($pdo, $idEmpresa, $seleccionada);
        $planVista = gestaloCobrosPrepararSeleccionConfirmacion($pdo, $idEmpresa, $seleccionada, $entradaVista);
    }

    if ($metodo === 'POST' && $seleccionada !== null
        && ($_POST['accionFormulario'] ?? null) !== 'actualizarNoches'
        && !$confirmacion['cancelada'] && $error === '') {
        if (gestaloConfirmarProcesamiento(
            $confirmacion, $pdo, 'reservas_confirmar', $idEmpresa, $nombreEmpresa, null, true
        )) {
            gestaloConfirmarReserva(
                $pdo, $idEmpresa, $idEstancia, $confirmacion['antes'],
                $confirmacion['datos']['entradaCobros'], $confirmacion['datos']['planCobros']
            );
            $_SESSION['gestalo_reserva_confirmada'][$idEmpresa] = 'La reserva se confirmó correctamente.';
            header('Location: confirmar.php?' . http_build_query($parametrosRegreso), true, 303);
            exit;
        }
    }

    if ($seleccionada !== null && $planVista === null) {
        if (isset($_POST['entradaCobros']) || isset($_POST['checkInConfirmado'])) {
            $entradaVista = gestaloEntradaCobrosConfirmacion($pdo, $idEmpresa, $seleccionada);
        } else {
            $entradaVista = [
                'baseCobro' => 'previstas',
                'checkIn' => $seleccionada['previstoCheckIn'],
                'checkOut' => $seleccionada['previstoCheckOut'],
                'tarifaNochesNuevas' => 'reservada',
                'precioManual' => null, 'nochesBase' => null,
                'cargosNoches' => [], 'cargosNuevos' => [],
            ];
        }
        $planVista = gestaloCobrosPrepararSeleccionConfirmacion($pdo, $idEmpresa, $seleccionada, $entradaVista);
    }
} catch (InvalidArgumentException | DomainException $e) {
    http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException $e) {
    error_log('GESTALO: no se pudo cargar o confirmar la reserva: ' . $e->getMessage());
    http_response_code(503);
    $error = gestaloMensajeErrorInterfazReservas($e);
    $seleccionada = null;
} catch (RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o confirmar la reserva: ' . $e->getMessage());
    http_response_code(503);
    $error = gestaloMensajeErrorConexionReservas($e);
    $seleccionada = null;
}
if ($confirmacion['aceptada'] === false && $error !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confirmar reserva | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 980px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .descripcion { max-width: 680px; margin: 10px 0 22px; color: #587080; line-height: 1.45; }
        .volver { display: inline-flex; align-items: center; min-height: 42px; margin: 0 0 12px; color: #23566e; font-weight: 650; text-decoration: none; }
        .volver:hover { text-decoration: underline; }
        .empresa { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 18px 0; padding: 14px 16px; border: 1px solid #d7e8ef; border-radius: 9px; background: #edf7fb; color: #587080; }
        .empresa strong { color: #123f57; font-size: 1.08em; }
        .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input:focus, select:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { min-height: 44px; margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        button:hover { background: #175c78; }
        fieldset { margin: 18px 0 0; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #f8fafb; }
        legend { padding: 0 7px; color: #405663; font-weight: 750; }
        .opcion-noche { display: flex; align-items: center; gap: 10px; margin: 8px 0; font-weight: 400; }
        .opcion-noche input { width: auto; margin: 0; }
        .cargo-existente, .cargo-nuevo { margin: 12px 0; padding: 12px; border: 1px solid #dfe7ec; border-radius: 8px; background: #fff; }
        .seccion-confirmacion { margin-top: 18px; padding: 18px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        .seccion-confirmacion h2 { margin: 0 0 4px; font-size: 1.12rem; }
        .acciones-formulario { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        .acciones-formulario button { margin-top: 0; }
        .boton-secundario { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 16px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; color: #23566e; font-weight: 650; text-decoration: none; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; background: #e8f3fa; }
        .filtro { display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: end; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        .limpiar { margin: 0 0 1px; width: 44px; height: 44px; padding: 0; background: #526977; }
        .limpiar svg { width: 22px; height: 22px; }
        .datos { margin: 18px 0; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #f8fafb; }
        .datos dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 18px; margin: 0; }
        .datos dt { color: #587080; font-size: .9rem; } .datos dd { margin: 3px 0 0; font-weight: 650; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) {
            body { padding: 12px; } main { padding: 20px; } .cuadricula, .datos dl { grid-template-columns: 1fr; }
            .empresa { align-items: stretch; flex-direction: column; }
            .acciones-formulario { flex-direction: column-reverse; }
            .acciones-formulario button, .acciones-formulario .boton-secundario { width: 100%; }
        }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <a class="volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosRegreso)) ?>">← Volver a reservas</a>
    <p class="migas">Configuración › Mis reservas › Confirmar</p>
    <h1>Confirmar reserva</h1>
    <p class="descripcion">Revisa las fechas reales y el detalle de cobro antes de pasar la reserva a «en curso».</p>
    <div class="empresa">Empresa<strong><?= $h($nombreEmpresa) ?></strong></div>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p>Puedes confirmar una reserva pendiente en cualquier momento. Revisa las fechas reales y el detalle de cobro antes de cambiar su estado a «en curso».</p>

    <?php if (count($reservas) === 0): ?>
        <p>No hay reservas pendientes con fechas previstas válidas.</p>
    <?php else: ?>
        <form method="get" action="confirmar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">
            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
            <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <div class="filtro">
                <label for="filtro-reserva">Filtrar reservas
                    <input id="filtro-reserva" type="search" maxlength="100" autocomplete="off" placeholder="Hués­ped, alojamiento o fecha" aria-controls="idEstancia">
                </label>
                <button type="button" class="limpiar" id="limpiar-reserva" title="Borrar filtro" aria-label="Borrar filtro">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                </button>
            </div>
            <label for="idEstancia">Reserva
                <select id="idEstancia" name="idEstancia">
                    <option value="">Selecciona una reserva</option>
                    <?php foreach ($reservas as $reserva):
                        $texto = trim($reserva['nombres'] . ' ' . $reserva['apellidos']);
                        $texto = $texto !== '' ? $texto : 'Huésped no disponible';
                        $descripcion = $texto . ' · ' . $reserva['nombreAlojamiento'] . ' · '
                            . gestaloMostrarFechaReserva($reserva['previstoCheckIn'], $reserva['zonaHoraria'])
                            . ' → ' . gestaloMostrarFechaReserva($reserva['previstoCheckOut'], $reserva['zonaHoraria']);
                    ?>
                        <option value="<?= (int) $reserva['idEstancia'] ?>" data-busqueda="<?= $h(mb_strtolower($descripcion, 'UTF-8')) ?>" <?= $seleccionada && (int) $seleccionada['idEstancia'] === (int) $reserva['idEstancia'] ? 'selected' : '' ?>><?= $h($descripcion) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <noscript><button type="submit">Cargar reserva</button></noscript>
        </form>
    <?php endif; ?>

    <?php if ($seleccionada !== null): ?>
        <section class="datos" aria-label="Datos de la reserva">
            <dl>
                <div><dt>Alojamiento</dt><dd><?= $h($seleccionada['nombreAlojamiento']) ?></dd></div>
                <div><dt>Huésped titular</dt><dd><?= $h(trim($seleccionada['nombres'] . ' ' . $seleccionada['apellidos']) ?: 'No disponible') ?></dd></div>
                <div><dt>Previsto check-in</dt><dd><?= $h(gestaloMostrarFechaReserva($seleccionada['previstoCheckIn'], $seleccionada['zonaHoraria'])) ?></dd></div>
                <div><dt>Previsto check-out</dt><dd><?= $h(gestaloMostrarFechaReserva($seleccionada['previstoCheckOut'], $seleccionada['zonaHoraria'])) ?></dd></div>
            </dl>
        </section>
        <?php if ($planVista !== null && $entradaVista !== null):
            $fechasBaseVista = gestaloFechasNochesReserva(
                $entradaVista['baseCobro'] === 'previstas' ? $seleccionada['previstoCheckIn'] : $planVista['checkIn'],
                $entradaVista['baseCobro'] === 'previstas' ? $seleccionada['previstoCheckOut'] : $planVista['checkOut'],
                $seleccionada['zonaHoraria']
            );
            $fechaForm = static fn(string $utc): string => gestaloFechaReservaLocal($utc, $seleccionada['zonaHoraria'], 'Y-m-d\TH:i');
            $nochesDisponibles = $planVista['noches'];
            $cargosExistentes = array_values(array_filter(
                $planVista['cargos'], static fn(array $cargo): bool => $cargo['idCargoExtraOriginal'] !== null
            ));
        ?>
            <form id="form-confirmar" method="post" action="confirmar.php?<?= $h(http_build_query(
                array_merge($parametrosRegreso, ['idEstancia' => (int) $idEstancia])
            )) ?>">
                <section class="seccion-confirmacion">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                <input type="hidden" name="idEstancia" value="<?= (int) $idEstancia ?>">
                <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <h2>Fechas confirmadas</h2>
                <p>Confirma las fechas reales de entrada y salida. Si cambian las noches, actualiza la selección antes de confirmar.</p>
                <div class="cuadricula">
                    <label for="checkInConfirmado">Check-in
                        <input id="checkInConfirmado" type="datetime-local" name="checkInConfirmado" required
                            value="<?= $h($fechaForm($entradaVista['checkIn'])) ?>">
                    </label>
                    <label for="checkOutConfirmado">Check-out
                        <input id="checkOutConfirmado" type="datetime-local" name="checkOutConfirmado" required
                            value="<?= $h($fechaForm($entradaVista['checkOut'])) ?>">
                    </label>
                </div>
                <label for="baseCobro">Noches de tarifa base
                    <select id="baseCobro" name="baseCobro" required>
                        <option value="previstas" <?= $entradaVista['baseCobro'] === 'previstas' ? 'selected' : '' ?>>Fechas previstas</option>
                        <option value="confirmadas" <?= $entradaVista['baseCobro'] === 'confirmadas' ? 'selected' : '' ?>>Fechas confirmadas</option>
                    </select>
                </label>
                <p>Esta elección define qué noches pueden llevar tarifa base; puedes marcar o desmarcar cada una. Los cargos extra se seleccionan por separado.</p>
                <label for="tarifaNochesNuevas">Tarifa para noches confirmadas nuevas
                    <select id="tarifaNochesNuevas" name="tarifaNochesNuevas" required>
                        <option value="reservada" <?= $entradaVista['tarifaNochesNuevas'] === 'reservada' ? 'selected' : '' ?>>Conservar la tarifa reservada</option>
                        <option value="actual" <?= $entradaVista['tarifaNochesNuevas'] === 'actual' ? 'selected' : '' ?>>Usar tarifa actual del alojamiento</option>
                        <option value="manual" <?= $entradaVista['tarifaNochesNuevas'] === 'manual' ? 'selected' : '' ?>>Ingresar tarifa manual</option>
                    </select>
                </label>
                <label for="precioManual">Tarifa manual por noche (<?= $h($seleccionada['monedaReserva']) ?>)
                    <input id="precioManual" name="precioManual" inputmode="decimal" maxlength="24"
                        value="<?= $h($entradaVista['precioManual'] ?? '') ?>" placeholder="Ej.: 125.00">
                </label>

                <fieldset class="seleccion-noches">
                    <legend>Tarifa base por noche</legend>
                    <?php foreach ($nochesDisponibles as $indice => $noche):
                        $elegible = in_array($noche['fecha'], $fechasBaseVista, true);
                    ?>
                        <label class="opcion-noche">
                            <input type="checkbox" name="nochesBase[]" value="<?= $h($noche['fecha']) ?>"
                                <?= (int) $noche['cobrarBase'] === 1 ? 'checked' : '' ?> <?= $elegible ? '' : 'disabled' ?>>
                            <span><?= $h($noche['fecha']) ?> · <?= $h($seleccionada['monedaReserva']) ?>
                                <?= $noche['precioBase'] === null ? 'Tarifa por definir' : $h($noche['precioBase']) ?>
                                <?= $elegible ? '' : ' · Fuera del período elegido' ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset class="seleccion-noches">
                    <legend>Cargos extra por noche</legend>
                    <?php foreach ($cargosExistentes as $cargo):
                        $idCargoOriginal = (string) $cargo['idCargoExtraOriginal'];
                    ?>
                        <section class="cargo-existente">
                            <strong><?= $h($cargo['descripcion']) ?> · <?= $h($seleccionada['monedaReserva']) ?> <?= $h($cargo['importeNoche']) ?></strong>
                            <?php foreach ($nochesDisponibles as $indice => $noche): ?>
                                <label class="opcion-noche">
                                    <input type="checkbox" name="cargosNoches[<?= $h($idCargoOriginal) ?>][]"
                                        value="<?= $h($noche['fecha']) ?>"
                                        <?= (string) ($cargo['noches'][$indice + 1] ?? '0') === '1' ? 'checked' : '' ?>>
                                    <span><?= $h($noche['fecha']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </section>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset class="seleccion-noches">
                    <legend>Cargos extra nuevos</legend>
                    <p>Opcional. Ingresa una descripción y una tarifa, y elige las noches a las que se aplica cada cargo.</p>
                    <div id="cargos-nuevos">
                        <?php foreach ($entradaVista['cargosNuevos'] as $indice => $cargoNuevo): ?>
                            <section class="cargo-nuevo">
                                <label>Descripción
                                    <input name="cargosNuevos[<?= (int) $indice ?>][descripcion]" maxlength="255"
                                        value="<?= $h($cargoNuevo['descripcion'] ?? '') ?>">
                                </label>
                                <label>Importe por noche (<?= $h($seleccionada['monedaReserva']) ?>)
                                    <input name="cargosNuevos[<?= (int) $indice ?>][importe]" inputmode="decimal" maxlength="24"
                                        value="<?= $h($cargoNuevo['importe'] ?? '') ?>">
                                </label>
                                <?php foreach ($nochesDisponibles as $noche): ?>
                                    <label class="opcion-noche">
                                        <input type="checkbox" name="cargosNuevos[<?= (int) $indice ?>][noches][]"
                                            value="<?= $h($noche['fecha']) ?>"
                                            <?= in_array($noche['fecha'], $cargoNuevo['noches'] ?? [], true) ? 'checked' : '' ?>>
                                        <span><?= $h($noche['fecha']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" id="agregar-cargo">Agregar cargo</button>
                </fieldset>

                <template id="plantilla-cargo">
                    <section class="cargo-nuevo">
                        <label>Descripción
                            <input name="cargosNuevos[__INDICE__][descripcion]" maxlength="255">
                        </label>
                        <label>Importe por noche (<?= $h($seleccionada['monedaReserva']) ?>)
                            <input name="cargosNuevos[__INDICE__][importe]" inputmode="decimal" maxlength="24">
                        </label>
                        <?php foreach ($nochesDisponibles as $noche): ?>
                            <label class="opcion-noche">
                                <input type="checkbox" name="cargosNuevos[__INDICE__][noches][]"
                                    value="<?= $h($noche['fecha']) ?>">
                                <span><?= $h($noche['fecha']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </section>
                </template>
                <p class="aviso">El total seleccionado describe el cargo acordado, no el dinero recibido. Los cobros acumulados se registran por separado.</p>
                <p class="aviso"><strong>Total seleccionado (<?= $h($seleccionada['monedaReserva']) ?>): <?= $h($planVista['totalSeleccionado']) ?></strong></p>
                </section>
                <div class="acciones-formulario">
                    <button type="submit" name="accionFormulario" value="actualizarNoches" class="boton-secundario">Actualizar selección</button>
                    <button type="submit" name="accionFormulario" value="confirmar">Revisar y confirmar reserva</button>
                </div>
            </form>
        <?php else: ?>
            <p class="aviso" role="status">No se pudo preparar una selección válida para esta reserva. Recarga sus datos antes de volver a intentarlo.</p>
            <p><a href="confirmar.php?<?= $h(http_build_query(
                array_merge($parametrosRegreso, ['idEstancia' => (int) $idEstancia])
            )) ?>">Volver a cargar la reserva</a></p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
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
    const cargosNuevos = document.getElementById('cargos-nuevos');
    const plantillaCargo = document.getElementById('plantilla-cargo');
    const agregarCargo = document.getElementById('agregar-cargo');
    if (cargosNuevos && plantillaCargo && agregarCargo) {
        agregarCargo.addEventListener('click', () => {
            const indice = cargosNuevos.querySelectorAll('.cargo-nuevo').length;
            const fragmento = plantillaCargo.content.cloneNode(true);
            fragmento.querySelectorAll('[name]').forEach(control => {
                control.name = control.name.replace(/__INDICE__/g, String(indice));
            });
            cargosNuevos.append(fragmento);
        });
    }
    const tarifaNuevasNoches = document.getElementById('tarifaNochesNuevas');
    const precioManual = document.getElementById('precioManual');
    if (tarifaNuevasNoches && precioManual) {
        const actualizarTarifaManual = () => {
            precioManual.disabled = tarifaNuevasNoches.value !== 'manual';
        };
        tarifaNuevasNoches.addEventListener('change', actualizarTarifaManual);
        actualizarTarifaManual();
    }
</script>
</body>
</html>
