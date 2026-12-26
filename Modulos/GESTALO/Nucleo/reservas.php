<?php
require_once __DIR__ . '/util/Compartidos/db.php';
require_once __DIR__ . '/util/Compartidos/Menu/consultas-menu-opciones.php';
require_once __DIR__ . '/util/Reservas/Consultas/reservas-consulta-listado.php';
require_once __DIR__ . '/util/Reservas/Consultas/reservas-consulta-fechas.php';
require_once __DIR__ . '/util/Confirmaciones/confirmaciones-decision.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../Configuracion/util/interacciones-vista.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$nombreEmpresa = (string) $empresa['nombre_empresa'];
$estado = $_GET['estado'] ?? '';
if (!in_array($estado, ['pendiente', 'confirmada', 'checkout'], true)) {
    http_response_code(400);
    exit('Selecciona un estado de reserva válido.');
}
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
if ($estado === 'checkout' && $metodo === 'POST') {
    http_response_code(405);
    header('Allow: GET');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$accion = $estado === 'pendiente' ? 'reservas_confirmar' : 'reservas_anular';
$confirmacion = gestaloLeerDecision($accion, $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_panel_reservas'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_panel_reservas'][$idEmpresa]);
if ($metodo === 'GET') session_write_close();
$parametros = ['estado' => $estado, 'empresa' => $idEmpresa]
    + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$grupos = [];
$periodos = gestaloPeriodosReserva($estado === 'pendiente');
try {
    $pdo = getGestaloPDO();
    if ($metodo === 'POST' && $estado === 'pendiente' && $error === '') {
        $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        $idEstancia = filter_var($_POST['idEstancia'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!hash_equals($csrf, $token) || $idEstancia === false) {
            http_response_code(403);
            throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
        }
        $destino = '../Configuracion/Reservas/Confirmar/confirmar.php?' . http_build_query(
            ['empresa' => $idEmpresa, 'idEstancia' => $idEstancia]
                + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : [])
        );
        header('Location: ' . $destino, true, 303);
        exit;
    }
    if ($metodo === 'POST' && $estado === 'confirmada' && !$confirmacion['cancelada'] && $error === '') {
        $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!hash_equals($csrf, $token)) {
            http_response_code(403);
            throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
        }
        require_once __DIR__ . '/util/Confirmaciones/confirmaciones.php';
        if (gestaloConfirmarProcesamiento($confirmacion, $pdo, $accion, $idEmpresa, $nombreEmpresa, null, $estado === 'pendiente')) {
            $id = (int) $confirmacion['datos']['idEstancia'];
            gestaloCambiarEstadoReserva($pdo, $idEmpresa, $id, 'anulada');
            $_SESSION['gestalo_panel_reservas'][$idEmpresa] = 'La reserva se anuló correctamente.';
            header('Location: reservas.php?' . http_build_query($parametros), true, 303);
            exit;
        }
    }
    $estadoReserva = $estado === 'pendiente' ? 'reservada' : 'en curso';
    $ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    foreach (gestaloListarReservasPanel($pdo, $idEmpresa, $estadoReserva) as $reserva) {
        if ($reserva['estado'] !== $estadoReserva
            || (int) ($reserva['inmuebleEliminado'] ?? 0) === 1
            || (int) ($reserva['alojamientoEliminado'] ?? 0) === 1) continue;
        [$periodo, $fechaLocal] = gestaloPeriodoReserva($reserva, $ahora);
        $idInmueble = (int) $reserva['idInmueble'];
        if ((string) $reserva['inmuebleEliminado'] !== '0') {
            throw new DomainException('Una reserva activa no tiene inmueble válido.');
        }
        $reserva['fechaLocal'] = $fechaLocal;
        $grupos[$idInmueble]['inmueble'] ??= [
            'esAlojamiento' => $reserva['esAlojamiento'], 'nombreInmueble' => $reserva['nombreInmueble'],
        ];
        $grupos[$idInmueble]['periodos'][$periodo][] = $reserva;
    }
} catch (InvalidArgumentException | DomainException $e) {
    if (http_response_code() !== 403) http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo consultar o actualizar las reservas: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron consultar o actualizar las reservas. Inténtalo más tarde.';
}
if ($error !== '') $confirmacion['pendiente'] = null;
$titulo = $estado === 'pendiente' ? 'Check-in' : ($estado === 'checkout' ? 'Check-out' : 'En curso');
$renderReserva = static function (array $reserva) use ($estado, $idEmpresa, $csrf, $h): void {
    $huesped = trim($reserva['nombres'] . ' ' . $reserva['apellidos']) ?: 'Huésped no disponible';
    $etiqueta = $reserva['nombreAlojamiento'] . ' - ' . $huesped;
    $modificar = '../Configuracion/Reservas/Modificar/modificar.php?' . http_build_query([
        'empresa' => $idEmpresa, 'idEstancia' => (int) $reserva['idEstancia'],
    ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []));
    $confirmar = '../Configuracion/Reservas/Confirmar/confirmar.php?' . http_build_query([
        'empresa' => $idEmpresa, 'idEstancia' => (int) $reserva['idEstancia'],
    ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []));
    $checkout = 'checkout.php?' . http_build_query([
        'empresa' => $idEmpresa, 'idEstancia' => (int) $reserva['idEstancia'],
    ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []));
    ?>
    <div class="reserva">
        <?php if ($estado !== 'pendiente'): ?><strong><?= $h($etiqueta) ?></strong><?php endif; ?>
        <span>Ingreso: <?= $h($reserva['fechaLocal']) ?> (<?= $h($reserva['zonaHoraria']) ?>)</span>
        <?php if ($estado === 'confirmada'): ?>
            <a class="accion-reserva accion-reserva-secundaria" href="<?= $h($modificar) ?>">Ver datos y modificar</a>
        <?php endif; ?>
        <?php if ($estado === 'pendiente' && gestaloReservaConfirmable($reserva)): ?>
            <p><a class="accion-reserva" href="<?= $h($confirmar) ?>">Registrar check-in</a></p>
        <?php elseif ($estado === 'checkout'): ?>
            <p><a class="accion-reserva" href="<?= $h($checkout) ?>">Registrar check-out</a></p>
        <?php elseif ($estado === 'confirmada'): ?>
            <form method="post">
                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="idEstancia" value="<?= (int) $reserva['idEstancia'] ?>">
                <button type="submit">Anular reserva</button>
            </form>
        <?php elseif ($estado === 'pendiente'): ?>
            <strong><?= $h($etiqueta) ?></strong>
            <span>Verifica que la reserva tenga fechas previstas válidas para poder confirmarla.</span>
        <?php endif; ?>
    </div>
    <?php
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($titulo) ?> | GESTALO</title>
    <link rel="icon" type="image/png" href="../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', sans-serif; }
        main { max-width: 1000px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { padding: 14px; background: #e8f3fa; border-left: 4px solid #236d8e; }
        .grupo-tabla { margin: 20px 0; padding: 18px; border: 1px solid #aebdc6; border-radius: 12px; }
        .grupo-tabla h2 { margin-top: 0; }
        .tabla { overflow-x: auto; } table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; }
        th { background: #f3f6f8; } summary { cursor: pointer; font-weight: 600; }
        .reserva { display: grid; gap: 7px; padding: 14px; margin: 10px 0; background: #f2f7fa; border-radius: 8px; }
        .reserva form, .reserva p { margin: 0; }
        .reserva .accion-reserva { display: inline-flex; align-items: center; justify-content: center; justify-self: start; min-height: 42px; max-width: 100%; padding: 10px 14px; border: 1px solid #236d8e; border-radius: 7px; background: #236d8e; color: #fff; font-weight: 600; line-height: 1.35; text-align: center; text-decoration: none; overflow-wrap: anywhere; }
        .reserva .accion-reserva:hover { background: #175c78; }
        .reserva .accion-reserva:focus-visible { outline: 3px solid #77b8d5; outline-offset: 3px; }
        .reserva .accion-reserva-secundaria { border-color: #a8c8d6; background: #edf7fb; color: #175c78; }
        .reserva .accion-reserva-secundaria:hover { border-color: #77aabd; background: #dcecf3; }
        button { padding: 10px 15px; border: 0; border-radius: 7px; background: #236d8e; color: white; font: inherit; cursor: pointer; }
        .tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 250px)); gap: 12px; }
        .tarjeta { min-height: 200px; padding: 16px; border: 1px solid #aebdc6; border-radius: 9px; }
        .filtro-inmuebles label { display: block; font-weight: 600; }
        .filtro-inmuebles input { width: min(100%, 400px); margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        .filtro-inmuebles p { color: #526977; }
        .error { color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 18px; } .grupo-tabla { padding: 12px; } .tarjetas { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="./tablas.css">
    <script src="./tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="empresa">Empresa <strong><?= $h($nombreEmpresa) ?></strong></p>
    <h1><?= $h($titulo) ?></h1>
    <p><?= $estado === 'pendiente'
        ? 'Registra la entrada real de una reserva pendiente. La salida real se registra después en Check-out.'
        : ($estado === 'checkout' ? 'Revisa las reservas en curso y registra su salida real para finalizarlas.' : 'Consulta o modifica las reservas en curso, o anúlalas conservando su historial.') ?></p>
    <p>El estado de la reserva no indica si hay cobros: puede haber un pago total, parcial o ninguno, tanto antes como después de confirmarla.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($grupos === [] && $error === ''): ?><p>No hay reservas en esta vista.</p><?php endif; ?>
    <?php if ($estado === 'pendiente' && $grupos !== []): ?>
        <div id="filtroInmuebles" class="filtro-inmuebles" hidden>
            <label for="buscarInmueble">Filtrar inmuebles por nombre</label>
            <input id="buscarInmueble" type="search" autocomplete="off" aria-describedby="resultadoFiltroInmuebles">
            <p id="resultadoFiltroInmuebles" role="status" aria-live="polite"></p>
        </div>
    <?php endif; ?>
    <?php foreach ($grupos as $grupo): ?>
        <section<?= (int) $grupo['inmueble']['esAlojamiento'] !== 1 ? ' class="grupo-tabla"' : '' ?><?= $estado === 'pendiente' ? ' data-nombre-inmueble="' . $h($grupo['inmueble']['nombreInmueble']) . '"' : '' ?>>
            <h2><?= $h($grupo['inmueble']['nombreInmueble']) ?></h2>
            <?php if ((int) $grupo['inmueble']['esAlojamiento'] === 1): ?>
                <div class="tarjetas">
                    <?php foreach ($periodos as $periodo => $etiqueta): ?>
                        <?php foreach ($grupo['periodos'][$periodo] ?? [] as $reserva): ?>
                            <div class="tarjeta">
                                <p><?= $h($etiqueta) ?></p>
                                <?php $renderReserva($reserva); ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="tabla"><table>
                    <thead><tr><th>Período y reservas</th></tr></thead>
                    <tbody>
                    <?php foreach ($periodos as $periodo => $etiqueta): ?>
                        <?php if (empty($grupo['periodos'][$periodo])) continue; ?>
                        <tr><td><details><summary><?= $h($etiqueta) ?> (<?= count($grupo['periodos'][$periodo]) ?>)</summary>
                            <?php foreach ($grupo['periodos'][$periodo] as $reserva) $renderReserva($reserva); ?>
                        </details></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<?php if ($estado === 'pendiente' && $grupos !== []): ?><script src="reservas-filtro.js" defer></script><?php endif; ?>
</body>
</html>
