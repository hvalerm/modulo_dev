<?php
require_once __DIR__ . '/util/Compartidos/db.php';
require_once __DIR__ . '/util/Compartidos/consultas.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../Configuracion/util/interacciones.php';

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
$decision = gestaloLeerDecision('reservas_checkout', $idEmpresa, $csrf);
$error = $decision['error'];
$mensaje = $_SESSION['gestalo_checkout'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_checkout'][$idEmpresa]);
$id = filter_var($_POST['idEstancia'] ?? $_GET['idEstancia'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reserva = null;
$retorno = ['estado' => 'checkout', 'empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
try {
    $pdo = getGestaloPDO();
    if ($metodo === 'POST' && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
        http_response_code(403);
        throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
    }
    if ($id === false) throw new InvalidArgumentException('Selecciona una reserva válida.');
    $reserva = gestaloBuscarReserva($pdo, $idEmpresa, (int) $id);
    if ($reserva === null || $reserva['estado'] !== 'en curso') {
        http_response_code(409);
        throw new DomainException('La reserva no existe o ya no está en curso.');
    }
    if ($metodo === 'POST' && !$decision['cancelada'] && $error === '') {
        if (gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_checkout', $idEmpresa, $nombreEmpresa, null, true)) {
            gestaloRegistrarCheckout($pdo, $idEmpresa, (int) $id, $decision['antes']);
            $_SESSION['gestalo_panel_reservas'][$idEmpresa] = 'El check-out se registró correctamente.';
            header('Location: reservas.php?' . http_build_query($retorno), true, 303);
            exit;
        }
    }
} catch (InvalidArgumentException | DomainException $e) {
    if (http_response_code() !== 403) http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo registrar el check-out: ' . $e->getMessage());
    http_response_code(503);
    $error = $e instanceof PDOException ? gestaloMensajeErrorInterfazReservas($e) : gestaloMensajeErrorConexionReservas($e);
    $reserva = null;
}
if ($error !== '') $decision['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Registrar check-out | GESTALO</title>
<style>
* { box-sizing: border-box; } body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', sans-serif; }
main { max-width: 800px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
label { display: block; margin: 16px 0; font-weight: 600; } input, select { display: block; width: 100%; padding: 10px; margin-top: 6px; font: inherit; }
button { padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; cursor: pointer; }
.aviso { padding: 14px; background: #e8f3fa; } .error { color: #8c241d; } a { color: #155878; }
</style><link rel="stylesheet" href="accesos.css"></head><body>
<main<?= $decision['pendiente'] !== null ? ' inert' : '' ?>>
<a class="gestalo-volver" href="<?= $h('reservas.php?' . http_build_query($retorno)) ?>">← Volver a Check-out</a>
<h1>Registrar check-out</h1><p>Empresa: <strong><?= $h($nombreEmpresa) ?></strong></p>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
<?php if ($reserva !== null): ?>
<section class="aviso">
    <p>Alojamiento: <?= $h($reserva['nombreAlojamiento']) ?> · <?= $h(trim($reserva['nombres'] . ' ' . $reserva['apellidos'])) ?></p>
    <p>Check-in: <?= $h(gestaloMostrarFechaReserva($reserva['checkIn'], $reserva['zonaHoraria'])) ?></p>
    <p>Salida prevista: <?= $h(gestaloMostrarFechaReserva($reserva['previstoCheckOut'], $reserva['zonaHoraria'])) ?></p>
    <?php if ($reserva['checkOut'] !== null): ?>
        <p>Salida guardada anteriormente: <?= $h(gestaloMostrarFechaReserva($reserva['checkOut'], $reserva['zonaHoraria'])) ?>. Podría ser la salida prevista; introduce la salida real comprobada.</p>
    <?php endif; ?>
    <p>El total elegido es el cobro acordado, no necesariamente el dinero recibido. Las noches nuevas usan la tarifa reservada.</p>
</section>
<form method="post">
    <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
    <input type="hidden" name="idEstancia" value="<?= (int) $id ?>">
    <label>Fecha y hora reales de salida (<?= $h($reserva['zonaHoraria']) ?>)
        <input type="datetime-local" name="checkOutReal" required value="<?= $h(is_string($_POST['checkOutReal'] ?? null) ? $_POST['checkOutReal'] : '') ?>">
    </label>
    <label>¿Hasta cuándo corresponde cobrar?
        <select name="baseCobro" required>
            <option value="">Selecciona una opción</option>
            <option value="previstas" <?= ($_POST['baseCobro'] ?? '') === 'previstas' ? 'selected' : '' ?>>Hasta la salida prevista</option>
            <option value="confirmadas" <?= ($_POST['baseCobro'] ?? '') === 'confirmadas' ? 'selected' : '' ?>>Hasta la salida real</option>
        </select>
    </label>
    <label>Si la salida supera la hora prevista, ¿aplicar un cargo por salida tardía?
        <select name="cargoTardio">
            <option value="">Selecciona si corresponde</option>
            <option value="no" <?= ($_POST['cargoTardio'] ?? '') === 'no' ? 'selected' : '' ?>>No aplicar cargo</option>
            <option value="si" <?= ($_POST['cargoTardio'] ?? '') === 'si' ? 'selected' : '' ?>>Aplicar cargo</option>
        </select>
    </label>
    <label>Importe único del cargo tardío (<?= $h($reserva['monedaReserva']) ?>)
        <input name="importeTardio" inputmode="decimal" maxlength="24" value="<?= $h(is_string($_POST['importeTardio'] ?? null) ? $_POST['importeTardio'] : '') ?>">
    </label>
    <button type="submit">Revisar check-out</button>
</form>
<?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($decision, $mensaje); ?>
</body></html>
