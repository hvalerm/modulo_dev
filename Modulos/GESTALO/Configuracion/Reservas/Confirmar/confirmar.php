<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../util/interacciones.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$nombreEmpresa = (string) $empresa['nombre_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$retorno = gestaloParametrosRetornoListadoReservas($_GET, $idEmpresa);
$decision = gestaloLeerDecision('reservas_confirmar', $idEmpresa, $csrf);
$error = $decision['error'];
$mensaje = $_SESSION['gestalo_reserva_confirmada'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_reserva_confirmada'][$idEmpresa]);
$id = filter_var($_POST['idEstancia'] ?? $_GET['idEstancia'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$seleccionada = null;
$detalleReservado = null;
$reservas = [];
try {
    $pdo = getGestaloPDO();
    $reservas = array_values(array_filter(gestaloListarReservas($pdo, $idEmpresa), 'gestaloReservaConfirmable'));
    if ($metodo === 'POST' && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
        http_response_code(403);
        throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
    }
    if ($id !== false) {
        $seleccionada = gestaloBuscarReserva($pdo, $idEmpresa, (int) $id);
        if ($seleccionada === null || !gestaloReservaConfirmable($seleccionada)) {
            http_response_code(409);
            throw new DomainException('La reserva no existe o ya no admite check-in.');
        }
        $detalleReservado = gestaloCobrosLeerDetalleLegado($pdo, $idEmpresa, $seleccionada);
    }
    if ($metodo === 'POST' && !$decision['cancelada'] && $error === '') {
        if ($id === false) throw new InvalidArgumentException('Selecciona una reserva válida.');
        if (gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_confirmar', $idEmpresa, $nombreEmpresa, null, true)) {
            gestaloConfirmarReserva($pdo, $idEmpresa, (int) $id, $decision['antes']);
            $_SESSION['gestalo_reserva_confirmada'][$idEmpresa] = 'El check-in se registró correctamente.';
            header('Location: ../Listar/listar.php?' . http_build_query($retorno), true, 303);
            exit;
        }
    }
} catch (InvalidArgumentException | DomainException $e) {
    if (http_response_code() !== 403) http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo registrar el check-in: ' . $e->getMessage());
    http_response_code(503);
    $error = $e instanceof PDOException ? gestaloMensajeErrorInterfazReservas($e) : gestaloMensajeErrorConexionReservas($e);
    $seleccionada = null;
}
if ($error !== '') $decision['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Check-in | GESTALO</title>
<style>
* { box-sizing: border-box; } body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', sans-serif; }
main { max-width: 800px; margin: auto; padding: 28px; background: white; border-radius: 12px; }
label { display: block; margin: 16px 0; font-weight: 600; } input, select { display: block; width: 100%; padding: 10px; margin-top: 6px; font: inherit; }
button { padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: white; font: inherit; cursor: pointer; }
.aviso { padding: 14px; background: #e8f3fa; } .error { color: #8c241d; } a { color: #155878; }
</style><link rel="stylesheet" href="../../../Nucleo/accesos.css"></head><body>
<main<?= $decision['pendiente'] !== null ? ' inert' : '' ?>>
<a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($retorno)) ?>">← Volver a reservas</a>
<h1>Check-in</h1><p>Empresa: <strong><?= $h($nombreEmpresa) ?></strong></p>
<p>Registra la entrada real sin modificar la salida prevista ni el total reservado. Después se mostrará un resumen para confirmar antes de guardar.</p>
<?php if ($error !== '' && ($seleccionada === null || $detalleReservado === null)): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
<?php if ($reservas === []): ?><p>No hay reservas pendientes con fechas previstas válidas.</p><?php else: ?>
<form method="get">
    <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
    <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
    <label>Reserva
        <select name="idEstancia" required><option value="">Selecciona una reserva</option>
        <?php foreach ($reservas as $reserva): ?>
            <option value="<?= (int) $reserva['idEstancia'] ?>" <?= $id === (int) $reserva['idEstancia'] ? 'selected' : '' ?>>
                <?= $h(trim($reserva['nombres'] . ' ' . $reserva['apellidos']) . ' · ' . $reserva['nombreAlojamiento'] . ' · ' . gestaloMostrarFechaReserva($reserva['previstoCheckIn'], $reserva['zonaHoraria'])) ?>
            </option>
        <?php endforeach; ?></select>
    </label><button type="submit">Cargar reserva</button>
</form>
<?php endif; ?>
<?php if ($seleccionada !== null && $detalleReservado !== null): ?>
<section class="aviso">
    <p>Alojamiento: <?= $h($seleccionada['nombreAlojamiento']) ?></p>
    <p>Ingreso previsto: <?= $h(gestaloMostrarFechaReserva($seleccionada['previstoCheckIn'], $seleccionada['zonaHoraria'])) ?></p>
    <p>Salida prevista: <?= $h(gestaloMostrarFechaReserva($seleccionada['previstoCheckOut'], $seleccionada['zonaHoraria'])) ?></p>
    <p>Total reservado: <?= $h($seleccionada['monedaReserva'] . ' ' . $seleccionada['totalReserva']) ?>. Este importe no indica cuánto se ha pagado.</p>
    <details>
        <summary>Ver detalle reservado</summary>
        <h2>Noches previstas</h2>
        <ul><?php foreach ($detalleReservado['noches'] as $fecha => $importe): ?>
            <li><?= $h($fecha . ' · ' . $seleccionada['monedaReserva'] . ' ' . $importe) ?></li>
        <?php endforeach; ?></ul>
        <?php if ($detalleReservado['cargos'] !== []): ?>
        <h2>Cargos previstos</h2>
        <ul><?php foreach ($detalleReservado['cargos'] as $cargo): ?>
            <li><?= $h($cargo['descripcion'] . ' · ' . $seleccionada['monedaReserva'] . ' ' . $cargo['importe']
                . ' por noche · ' . implode(', ', $cargo['noches'])) ?></li>
        <?php endforeach; ?></ul>
        <?php endif; ?>
    </details>
</section>
<form method="post">
    <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
    <input type="hidden" name="idEstancia" value="<?= (int) $id ?>">
    <label>Fecha y hora real de entrada (<?= $h($seleccionada['zonaHoraria']) ?>)
        <input type="datetime-local" name="checkInConfirmado" required<?= $error !== '' ? ' aria-describedby="error-check-in"' : '' ?> value="<?= $h($metodo === 'POST' ? (is_string($_POST['checkInConfirmado'] ?? null) ? $_POST['checkInConfirmado'] : '') : gestaloFechaReservaLocal($seleccionada['previstoCheckIn'], $seleccionada['zonaHoraria'], 'Y-m-d\TH:i')) ?>">
    </label>
    <?php if ($error !== ''): ?><p id="error-check-in" class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <button type="submit">Check-In</button>
</form>
<?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($decision, $mensaje); gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
</body></html>
