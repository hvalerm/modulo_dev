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
$idEstancia = isset($_POST['idEstancia'])
    ? filter_var($_POST['idEstancia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : (isset($_GET['idEstancia'])
        ? filter_var($_GET['idEstancia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : null);

try {
    $pdo = getGestaloPDO();
    $reservas = array_values(array_filter(
        gestaloListarReservas($pdo, $idEmpresa),
        static fn(array $reserva): bool => gestaloReservaConfirmableHoy($reserva)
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
        } elseif (!gestaloReservaConfirmableHoy($seleccionada)) {
            http_response_code(409);
            $error = 'Solo se pueden confirmar reservas con ingreso previsto para hoy en la zona horaria del inmueble.';
            $seleccionada = null;
        }
    }

    if ($metodo === 'POST' && $seleccionada !== null && !$confirmacion['cancelada'] && $error === '') {
        if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'reservas_confirmar', $idEmpresa, $nombreEmpresa)) {
            gestaloConfirmarReserva($pdo, $idEmpresa, $idEstancia, $confirmacion['antes']);
            $_SESSION['gestalo_reserva_confirmada'][$idEmpresa] = 'La reserva se confirmó correctamente.';
            header('Location: confirmar.php?' . http_build_query($parametrosRegreso), true, 303);
            exit;
        }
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
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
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
    <p>Configuración › Mis reservas › Confirmar</p>
    <h1>Confirmar reserva</h1>
    <div class="empresa">Empresa<strong><?= $h($nombreEmpresa) ?></strong></div>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p>Selecciona una reserva con ingreso previsto para hoy, según la zona horaria del inmueble. Al confirmarla, sus fechas previstas se registran como entrada y salida y su estado pasa a «en curso».</p>

    <?php if (count($reservas) === 0): ?>
        <p>No hay reservas pendientes con ingreso previsto para hoy.</p>
    <?php else: ?>
        <form method="get" action="confirmar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">
            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
            <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <div class="filtro">
                <label for="filtro-reserva">Filtrar reservas
                    <input id="filtro-reserva" type="search" maxlength="100" autocomplete="off" placeholder="Hués­ped, alojamiento o fecha">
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
        <form method="post" action="confirmar.php?<?= $h(http_build_query(
            array_merge($parametrosRegreso, ['idEstancia' => (int) $idEstancia])
        )) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
            <input type="hidden" name="idEstancia" value="<?= (int) $idEstancia ?>">
            <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <p>Verifica las fechas antes de continuar. Según las preferencias de la empresa, puede no aparecer una confirmación adicional.</p>
            <button type="submit">Confirmar reserva</button>
        </form>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
    const filtro = document.getElementById('filtro-reserva');
    const combo = document.getElementById('idEstancia');
    const limpiar = document.getElementById('limpiar-reserva');
    if (filtro && combo) {
        const opciones = Array.from(combo.options, opcion => opcion.cloneNode(true));
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        filtro.addEventListener('input', () => {
            const seleccionado = combo.value;
            const texto = normalizar(filtro.value.trim());
            combo.replaceChildren(...opciones.filter(opcion =>
                opcion.value === '' || normalizar(opcion.textContent + ' ' + (opcion.dataset.busqueda || '')).includes(texto)
            ).map(opcion => opcion.cloneNode(true)));
            combo.value = Array.from(combo.options).some(opcion => opcion.value === seleccionado) ? seleccionado : '';
        });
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
