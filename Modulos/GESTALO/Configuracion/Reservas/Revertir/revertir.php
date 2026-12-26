<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/Confirmaciones/confirmaciones.php';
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
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$parametrosRegreso = gestaloParametrosRetornoListadoReservas($_GET, $idEmpresa);
$confirmacion = gestaloLeerDecision('reservas_revertir_anulacion', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id = filter_var($_POST['idEstancia'] ?? $_GET['idEstancia'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reserva = null;
$historial = null;
$destino = is_string($_POST['estadoDestino'] ?? null) ? $_POST['estadoDestino'] : '';
try {
    if ($id === false) throw new InvalidArgumentException('Selecciona una reserva válida.');
    $pdo = getGestaloPDO();
    $reserva = gestaloBuscarReserva($pdo, $idEmpresa, $id);
    if ($reserva === null) throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
    if ($reserva['estado'] !== 'anulada') throw new DomainException('Esta reserva ya no está anulada.');
    $historial = gestaloHistorialAnulacion($pdo, $idEmpresa, $id);
    if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
        $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!hash_equals($csrf, $token)) {
            http_response_code(403);
            throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
        }
        if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'reservas_revertir_anulacion',
            $idEmpresa, $nombreEmpresa, null, true)) {
            gestaloRevertirAnulacionReserva($pdo, $idEmpresa, $id,
                $confirmacion['datos']['estadoDestino'], $confirmacion['antes']);
            $_SESSION['gestalo_reserva_revertida'][$idEmpresa] = 'La anulación se revirtió correctamente.';
            header('Location: ../Listar/listar.php?' . http_build_query($parametrosRegreso), true, 303);
            exit;
        }
    }
} catch (InvalidArgumentException | DomainException $e) {
    if (http_response_code() !== 403) http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo consultar o revertir la anulación: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo consultar o revertir la anulación. Inténtalo más tarde.';
    $reserva = null;
}
if ($error !== '') $confirmacion['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Revertir anulación | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa, .datos { padding: 16px; background: #e8f3fa; border-radius: 8px; }
        .datos { margin: 18px 0; background: #f7f9fa; }
        dt { font-weight: 700; margin-top: 10px; } dd { margin: 4px 0; }
        label { display: block; font-weight: 600; margin-top: 16px; }
        select { display: block; width: 100%; margin-top: 7px; padding: 11px; font: inherit; }
        button { margin-top: 20px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; cursor: pointer; }
        .error { color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosRegreso)) ?>">Volver a reservas</a></p>
    <p>Configuración › Mis reservas › Revertir anulación</p>
    <h1>Revertir anulación</h1>
    <p class="empresa">Empresa <strong><?= $h($nombreEmpresa) ?></strong></p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($reserva !== null && $reserva['estado'] === 'anulada'): ?>
        <p>La reserva conservará sus fechas. Si vuelve a «en curso», se comprobará que el alojamiento no tenga otra reserva solapada.</p>
        <section class="datos" aria-label="Datos de la reserva"><dl>
            <dt>Alojamiento</dt><dd><?= $h($reserva['nombreAlojamiento']) ?></dd>
            <dt>Huésped</dt><dd><?= $h(trim($reserva['nombres'] . ' ' . $reserva['apellidos']) ?: 'No disponible') ?></dd>
            <dt>Check-in</dt><dd><?= $h(gestaloMostrarFechaReserva($reserva['checkIn'], $reserva['zonaHoraria'])) ?></dd>
            <dt>Check-out</dt><dd><?= $h(gestaloMostrarFechaReserva($reserva['checkOut'], $reserva['zonaHoraria'])) ?></dd>
        </dl></section>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <input type="hidden" name="idEstancia" value="<?= (int) $id ?>">
            <?php if ($historial !== null): ?>
                <p>Estado anterior registrado: <strong><?= $h($historial['estado']) ?></strong>.</p>
                <input type="hidden" name="estadoDestino" value="<?= $h($historial['estado']) ?>">
            <?php else: ?>
                <p>No se encontró el estado anterior en el historial disponible. Selecciona el estado que corresponde.</p>
                <label for="estadoDestino">Estado al revertir</label>
                <select id="estadoDestino" name="estadoDestino" required>
                    <option value="">Selecciona un estado</option>
                    <?php foreach (['en curso', 'finalizada'] as $opcion): ?>
                        <option value="<?= $h($opcion) ?>"<?= $destino === $opcion ? ' selected' : '' ?>><?= $h($opcion) ?></option>
                    <?php endforeach; ?>
                </select>
                <p>«En curso» vuelve a contar como reserva activa; «finalizada» conserva la reserva como historial.</p>
            <?php endif; ?>
            <button type="submit">Revisar reversión</button>
        </form>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion); ?>
</body>
</html>
