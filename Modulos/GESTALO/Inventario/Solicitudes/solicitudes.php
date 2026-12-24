<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/confirmaciones.php';
require_once __DIR__ . '/../../Configuracion/util/interacciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$idCuenta = (int) ($_SESSION['usuario_id'] ?? 0);
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('inventario_solicitud_resolver', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_solicitud_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_solicitud_mensaje'][$idEmpresa]);
$estados = [
    'pendiente' => 'Pendiente',
    'parcial' => 'Parcial',
    'aceptada' => 'Aceptada',
    'rechazada' => 'Rechazada',
    'cancelada' => 'Cancelada',
];
$estadoEntrada = $_GET['estado'] ?? '';
$estadoFiltro = is_string($estadoEntrada) ? $estadoEntrada : '';
$idSolicitudEntrada = $_GET['solicitud'] ?? null;
$idSolicitudVista = $idSolicitudEntrada === null ? null : filter_var(
    $idSolicitudEntrada,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$idSolicitudInvalido = $idSolicitudVista === false;
if ($idSolicitudInvalido) {
    $idSolicitudVista = null;
}
if (!is_string($estadoEntrada) || ($estadoFiltro !== '' && !isset($estados[$estadoFiltro]))) {
    http_response_code(400);
    $error = 'El filtro de estado de solicitudes no es válido.';
} elseif ($idSolicitudInvalido) {
    http_response_code(400);
    $error = 'El identificador de solicitud no es válido.';
}
$parametrosLista = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosLista['embed'] = '1';
}
if ($estadoFiltro !== '') {
    $parametrosLista['estado'] = $estadoFiltro;
}
$solicitudes = [];
$pdo = null;

try {
    if (!cuentaPuedeAdministrarConfirmacionesGestalo(getPDO(), $idCuenta, $idEmpresa)) {
        http_response_code(403);
        exit('Solo Administrador y Anfitrión pueden resolver solicitudes de inventario.');
    }
    $pdo = getGestaloPDO();
    if ($error === '') {
        $solicitudes = gestaloListarSolicitudesAdministracion(
            $pdo,
            $idEmpresa,
            $idSolicitudVista === null ? $estadoFiltro : '',
            $idSolicitudVista,
            $idSolicitudVista !== null
        );
        if ($idSolicitudVista !== null && !$solicitudes) {
            http_response_code(404);
            $error = 'No se encontró la solicitud para esta empresa.';
        }
    }
    if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($idSolicitudVista === null
            || filter_var($_POST['idSolicitud'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]) !== $idSolicitudVista) {
            http_response_code(400);
            $error = 'La solicitud seleccionada no coincide con la acción.';
        } elseif ($confirmacion['aceptada'] || ($_POST['accion'] ?? null) === 'resolver') {
            if (gestaloConfirmarProcesamiento(
                $confirmacion,
                $pdo,
                'inventario_solicitud_resolver',
                $idEmpresa,
                (string) $empresa['nombre_empresa']
            )) {
                $resultado = gestaloProcesarResolucionSolicitudInventario(
                    $pdo,
                    $idEmpresa,
                    $idCuenta,
                    $confirmacion,
                    (string) $empresa['nombre_empresa']
                );
                $mensaje = 'Solicitud procesada: ' . (int) $resultado['aceptadas'] . ' aceptadas y '
                    . (int) $resultado['rechazadas'] . ' rechazadas.';
                if ((int) $resultado['sinDecidir'] > 0) {
                    $mensaje .= ' Quedan ' . (int) $resultado['sinDecidir'] . ' acciones sin decidir.';
                }
                if ((int) $resultado['movimientos'] > 0) {
                    $mensaje .= ' Se registraron ' . (int) $resultado['movimientos'] . ' movimientos.';
                }
                $_SESSION['gestalo_solicitud_mensaje'][$idEmpresa] = $mensaje;
                header('Location: solicitudes.php?' . http_build_query($parametrosLista + ['solicitud' => $idSolicitudVista]), true, 303);
                exit;
            }
        } elseif (($_POST['accion'] ?? null) === 'cancelar') {
            gestaloCancelarSolicitudAdministracion($pdo, $idEmpresa, $idCuenta, $idSolicitudVista);
            $_SESSION['gestalo_solicitud_mensaje'][$idEmpresa] = 'La solicitud #' . $idSolicitudVista . ' se canceló.';
            header('Location: solicitudes.php?' . http_build_query($parametrosLista + ['solicitud' => $idSolicitudVista]), true, 303);
            exit;
        } else {
            http_response_code(400);
            $error = 'La acción solicitada no es válida.';
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron gestionar las solicitudes: ' . $e->getMessage());
    http_response_code(503);
    $error = $e instanceof PDOException
        ? gestaloMensajeErrorInterfazSolicitudes($e)
        : 'No se pudieron cargar o procesar las solicitudes. Inténtalo más tarde.';
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}

$etiquetasAccion = [
    'alta' => 'Solicitud de artículo/cantidad',
    'edicion' => 'Propuesta de actualización',
    'movimiento' => 'Movimiento solicitado',
    'ajuste' => 'Propuesta de ajuste',
    'baja' => 'Baja solicitada',
    'perdida' => 'Pérdida reportada',
    'otra' => 'Otra propuesta',
];
$etiquetasMovimiento = [
    'traslado' => 'Traslado',
    'asignacion_inmueble' => 'Asignación a inmueble',
    'inicio_mantenimiento' => 'Inicio de mantenimiento',
    'fin_mantenimiento' => 'Fin de mantenimiento',
    'consumo' => 'Consumo',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Solicitudes de inventario | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 22px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1160px; margin: 0 auto; }
        header, article { margin-bottom: 16px; padding: 22px; background: #fff; border: 1px solid #dfe7ec; border-radius: 12px; }
        h1, h2, h3 { margin-top: 0; }
        p { line-height: 1.5; }
        .toolbar, .fila-titulo, .acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
        .toolbar, .fila-titulo { justify-content: space-between; }
        label { display: block; margin: 12px 0 6px; font-weight: 650; }
        input, select, textarea { width: 100%; padding: 10px 11px; border: 1px solid #aebdc6; border-radius: 7px; color: inherit; font: inherit; }
        input:focus, select:focus, textarea:focus, button:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        textarea { min-height: 75px; resize: vertical; }
        button { min-height: 40px; padding: 9px 15px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .secundario { background: #e8f1f5; color: #1b4d63; }
        .advertencia { background: #a34422; color: #fff; }
        .estado { display: inline-block; padding: 4px 9px; border-radius: 999px; background: #e8f1f5; font-size: .9rem; font-weight: 650; }
        .ayuda { color: #587080; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .exito { padding: 12px; border-radius: 7px; background: #e8f5ed; color: #205b36; }
        .filtros { display: flex; align-items: end; gap: 12px; max-width: 620px; }
        .filtros > div { flex: 1; }
        .detalle-lista { padding-left: 20px; }
        .detalle-lista li { margin: 8px 0; }
        .decision { max-width: 220px; margin-top: 5px; }
        .nota { max-width: 720px; }
        .decision-pendiente { color: #805100; font-weight: 650; }
        .solicitud-acceso { display: block; color: #1b4d63; overflow-wrap: anywhere; }
        .solicitud-acceso:focus-visible { outline: 3px solid #77b8d5; outline-offset: 3px; }
        @media (max-width: 700px) { body { padding: 12px; } header, article { padding: 16px; } .filtros { display: block; } }
    </style>
    <link rel="stylesheet" href="../../Nucleo/accesos.css">
</head>
<body>
<main>
    <header>
        <h1>Solicitudes</h1>
        <?php if ($idSolicitudVista !== null): ?>
            <p><a class="gestalo-volver" href="solicitudes.php?<?= $h(http_build_query($parametrosLista)) ?>">Volver a solicitudes</a></p>
            <p>Revisa el contenido y decide por acción o unidad. Aprobar una propuesta no cambia el inventario; los movimientos pueden registrarse ahora o después. Las existencias se vuelven a validar al confirmar.</p>
        <?php else: ?>
        <p>Selecciona el título de una solicitud para revisar su contenido y decidir cómo procesarla.</p>
        <form method="get" class="filtros">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametrosLista['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <div>
                <label for="estado">Filtrar por estado</label>
                <select id="estado" name="estado">
                    <option value="">Todos los estados</option>
                    <?php foreach ($estados as $valor => $etiqueta): ?>
                        <option value="<?= $h($valor) ?>" <?= $estadoFiltro === $valor ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Aplicar filtro</button>
        </form>
        <?php endif; ?>
    </header>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($mensaje !== ''): ?><p class="exito" role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>

    <?php if (!$solicitudes && $error === ''): ?>
        <article><p>No hay solicitudes para este filtro. Puedes revisar otros estados desde el filtro superior.</p></article>
    <?php elseif ($idSolicitudVista === null): ?>
        <?php foreach ($solicitudes as $solicitud):
            $titulo = trim((string) ($solicitud['motivo'] ?? ''));
            if ($titulo === '') {
                $titulo = 'Solicitud #' . (int) $solicitud['idSolicitud'];
            }
        ?>
            <article>
                <div class="fila-titulo">
                    <h2><a class="solicitud-acceso" href="solicitudes.php?<?= $h(http_build_query($parametrosLista + ['solicitud' => (int) $solicitud['idSolicitud']])) ?>"><?= $h($titulo) ?></a></h2>
                    <span class="estado"><?= $h($estados[$solicitud['estado']] ?? $solicitud['estado']) ?></span>
                </div>
                <p><strong>Solicitante:</strong> <?= $h($solicitud['solicitante']) ?>
                    <span class="ayuda">· <?= $h($solicitud['fechaSolicitud']) ?></span></p>
            </article>
        <?php endforeach; ?>
    <?php elseif ($solicitudes): ?>
        <?php foreach ($solicitudes as $solicitud):
            $detalles = $solicitud['detalles'];
            $soloMovimientos = count(array_filter(
                $detalles,
                static fn(array $detalle): bool => $detalle['tipoAccion'] !== 'movimiento'
            )) === 0;
            $tienePendientes = (bool) array_filter($detalles, static fn(array $detalle): bool => $detalle['decision'] === null);
            $tieneMovimientosPorRegistrar = (bool) array_filter(
                $detalles,
                static fn(array $detalle): bool => $detalle['tipoAccion'] === 'movimiento'
                    && $detalle['decision'] === 'aceptada' && !$detalle['movimientoRegistrado']
            );
            $puedeResolver = in_array($solicitud['estado'], ['pendiente', 'parcial'], true)
                && ($tienePendientes || $tieneMovimientosPorRegistrar);
            if ($solicitud['estado'] === 'aceptada' && $tieneMovimientosPorRegistrar) {
                $puedeResolver = true;
            }
        ?>
            <article>
                <div class="fila-titulo">
                    <h2>Solicitud #<?= (int) $solicitud['idSolicitud'] ?></h2>
                    <span class="estado"><?= $h($estados[$solicitud['estado']] ?? $solicitud['estado']) ?></span>
                </div>
                <p><strong>Solicitante:</strong> <?= $h($solicitud['solicitante']) ?>
                    <span class="ayuda">· <?= $h($solicitud['fechaSolicitud']) ?></span></p>
                <p><strong>Título o motivo:</strong> <?= $h($solicitud['motivo']) ?></p>
                <?php if (is_string($solicitud['respuestaAnfitrion'] ?? null) && trim($solicitud['respuestaAnfitrion']) !== ''): ?>
                    <p><strong>Respuesta anterior:</strong> <?= $h($solicitud['respuestaAnfitrion']) ?></p>
                <?php endif; ?>
                <?php if ($puedeResolver): ?>
                    <form method="post" class="resolver-form">
                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="accion" value="resolver">
                        <input type="hidden" name="idSolicitud" value="<?= (int) $solicitud['idSolicitud'] ?>">
                <?php endif; ?>
                <ol class="detalle-lista">
                    <?php foreach ($detalles as $detalle):
                        $propuesta = $detalle['datosPropuestos'];
                        $tipo = (string) $detalle['tipoAccion'];
                        $descripcion = $propuesta['descripcion'] ?? '';
                        $decisionActual = $detalle['decision'];
                    ?>
                        <li>
                            <strong><?= $h($etiquetasAccion[$tipo] ?? $tipo) ?><?= $detalle['nombreArticulo'] ? ' · ' . $h($detalle['nombreArticulo']) : '' ?></strong>
                            <?php if ($tipo === 'movimiento'): ?>
                                · <?= $h($etiquetasMovimiento[$propuesta['tipoMovimiento'] ?? ''] ?? ($propuesta['tipoMovimiento'] ?? 'Movimiento')) ?>
                            <?php endif; ?>
                            <?php if (isset($propuesta['cantidadSolicitada'])): ?> · Cantidad solicitada: <?= (int) $propuesta['cantidadSolicitada'] ?><?php endif; ?>
                            <?php if ($detalle['idUnidad'] !== null): ?> · Unidad #<?= (int) $detalle['idUnidad'] ?> · <?= $h($detalle['estadoUnidad'] ?? 'sin estado actual') ?><?php endif; ?>
                            <?php if ($descripcion !== ''): ?><br><strong>Descripción:</strong> <?= nl2br($h($descripcion)) ?><?php endif; ?>
                            <?php if (isset($propuesta['destino']) && is_string($propuesta['destino'])): ?> · Destino propuesto: <?= $h($propuesta['destino']) ?><?php endif; ?>
                            <?php if ($decisionActual !== null): ?>
                                <span class="estado">Decisión: <?= $h($decisionActual) ?></span>
                                <?php if ($detalle['movimientoRegistrado']): ?><span class="estado">Movimiento registrado</span>
                                <?php elseif ($tipo === 'movimiento' && $decisionActual === 'aceptada'): ?><span class="decision-pendiente">Aprobado; falta registrar el movimiento</span><?php endif; ?>
                            <?php elseif ($puedeResolver && $solicitud['estado'] !== 'aceptada'): ?>
                                <label for="decision-<?= (int) $detalle['idDetalleSolicitud'] ?>">Decisión</label>
                                <select class="decision" id="decision-<?= (int) $detalle['idDetalleSolicitud'] ?>"
                                        name="decisiones[<?= (int) $detalle['idDetalleSolicitud'] ?>]">
                                    <option value="">Dejar sin decidir</option>
                                    <option value="aceptada">Aceptar esta acción</option>
                                    <option value="rechazada">Rechazar esta acción</option>
                                </select>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if ($puedeResolver): ?>
                        <?php if ($soloMovimientos && $tienePendientes && $solicitud['estado'] !== 'aceptada'): ?>
                            <label><input type="checkbox" name="aceptarTodo" value="1" style="width:auto">
                                Aceptar todas las unidades de este movimiento que aún no tienen decisión</label>
                        <?php endif; ?>
                        <?php if ($tieneMovimientosPorRegistrar): ?>
                            <label><input type="checkbox" name="ejecutarMovimientos" value="1" style="width:auto">
                                Registrar ahora los movimientos aprobados que siguen pendientes</label>
                        <?php endif; ?>
                        <label class="nota" for="respuesta-<?= (int) $solicitud['idSolicitud'] ?>">Respuesta para el solicitante (opcional)</label>
                        <textarea class="nota" id="respuesta-<?= (int) $solicitud['idSolicitud'] ?>"
                                  name="respuestaAnfitrion" maxlength="500"></textarea>
                        <p class="ayuda">Al confirmar, la decisión queda registrada y el solicitante podrá verla en su portal.</p>
                        <button type="submit">Revisar y confirmar decisión</button>
                    </form>
                <?php endif; ?>
                <?php if (in_array($solicitud['estado'], ['pendiente', 'parcial'], true)): ?>
                    <form method="post" class="cancelar-form" style="margin-top:12px">
                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="accion" value="cancelar">
                        <input type="hidden" name="idSolicitud" value="<?= (int) $solicitud['idSolicitud'] ?>">
                        <button class="advertencia" type="submit">Cancelar solicitud</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
    document.querySelectorAll('.resolver-form').forEach(form => {
        const aceptarTodo = form.querySelector('[name="aceptarTodo"]');
        if (!aceptarTodo) return;
        const decisiones = form.querySelectorAll('select[name^="decisiones["]');
        aceptarTodo.addEventListener('change', () => decisiones.forEach(decision => {
            if (aceptarTodo.checked) decision.value = '';
            decision.disabled = aceptarTodo.checked;
        }));
    });
    document.querySelectorAll('.cancelar-form').forEach(form => form.addEventListener('submit', event => {
        if (!window.confirm('¿Cancelar esta solicitud? Ya no podrá revisarse ni ejecutarse.')) event.preventDefault();
    }));
</script>
</body>
</html>
