<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/solicitudes.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';

gestaloIniciarSesionPersonal();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tiposAccion = [
    'alta' => 'Solicitar artículos o unidades',
    'edicion' => 'Proponer actualizar un artículo',
    'movimiento' => 'Solicitar un movimiento de unidades',
    'ajuste' => 'Proponer un ajuste de unidad',
    'baja' => 'Solicitar retirar una unidad',
    'perdida' => 'Reportar una pérdida',
    'otra' => 'Otra solicitud',
];
$tiposFormulario = ['sin_inventario' => 'Sin datos de inventario'] + $tiposAccion;
$tiposMovimiento = [
    'traslado' => 'Traslado entre ubicaciones',
    'asignacion_inmueble' => 'Asignación a un inmueble',
    'inicio_mantenimiento' => 'Enviar a mantenimiento',
    'fin_mantenimiento' => 'Finalizar mantenimiento',
    'consumo' => 'Registrar consumo',
];
$entradaFormulario = $metodo === 'POST' ? $_POST : $_GET;
$estados = [
    'pendiente' => 'Pendiente',
    'parcial' => 'Parcial: algunas acciones ya tienen decisión',
    'aceptada' => 'Aceptada',
    'rechazada' => 'Rechazada',
    'cancelada' => 'Cancelada',
];
$error = '';
$solicitudes = [];
$tareas = [];
$confirmacionTarea = null;
$mensajeTarea = '';
$seccionEntrada = $_GET['seccion'] ?? 'tareas';
$seccion = is_string($seccionEntrada) && in_array($seccionEntrada, ['solicitudes', 'tareas'], true)
    ? $seccionEntrada : '';
$articulos = [];
$unidades = [];
$destinos = ['almacenes' => [], 'inmuebles' => []];
$persona = null;
$idEmpresa = 0;
$tokenEmpresa = '';
$tipoAccionEntrada = $entradaFormulario['tipoAccion'] ?? null;
$tipoAccion = is_string($tipoAccionEntrada) && isset($tiposFormulario[$tipoAccionEntrada])
    ? $tipoAccionEntrada : 'sin_inventario';
$tipoMovimientoEntrada = $entradaFormulario['tipoMovimiento'] ?? null;
$tipoMovimiento = is_string($tipoMovimientoEntrada) && isset($tiposMovimiento[$tipoMovimientoEntrada])
    ? $tipoMovimientoEntrada : 'traslado';
$articuloEntrada = $entradaFormulario['idArticulo'] ?? null;
$articuloSeleccionado = is_string($articuloEntrada) ? $articuloEntrada : '';
$motivoFormulario = is_string($_POST['motivo'] ?? null) ? $_POST['motivo'] : '';
$descripcionFormulario = is_string($_POST['descripcionPropuesta'] ?? null)
    ? $_POST['descripcionPropuesta'] : '';
$cantidadFormulario = is_string($_POST['cantidadSolicitada'] ?? null)
    ? $_POST['cantidadSolicitada'] : '1';
$destinoFormulario = is_string($_POST['destino'] ?? null) ? $_POST['destino'] : '';
$unidadFormulario = is_string($_POST['idUnidad'] ?? null) ? $_POST['idUnidad'] : '';
$unidadesFormulario = is_array($_POST['idUnidades'] ?? null)
    ? array_map('strval', array_filter($_POST['idUnidades'], static fn($valor): bool => is_string($valor) || is_int($valor)))
    : [];

try {
    $pdo = getGestaloPDO();
    $persona = gestaloSesionPersonalActual($pdo);
    if ($persona === null) {
        $idEmpresaEntrada = gestaloLeerEmpresaPortal($_GET['empresa'] ?? $_POST['empresa'] ?? null);
        header('Location: acceso.php' . ($idEmpresaEntrada === null ? '' : '?' . http_build_query(['empresa' => gestaloCrearTokenEmpresaPortal($idEmpresaEntrada)])), true, 303);
        exit;
    }
    $idEmpresa = (int) $persona['idEmpresa'];
    $tokenEmpresa = gestaloCrearTokenEmpresaPortal($idEmpresa);
    if ($metodo === 'GET' && is_string($_GET['empresa'] ?? null) && ctype_digit($_GET['empresa'])) {
        $parametrosPortal = $_GET;
        $parametrosPortal['empresa'] = $tokenEmpresa;
        header('Location: solicitudes.php?' . http_build_query($parametrosPortal), true, 303);
        exit;
    }
    if ((int) $persona['debeCambiarPwd'] === 1) {
        header('Location: clave.php?' . http_build_query(['empresa' => $tokenEmpresa]), true, 303);
        exit;
    }
    if (!is_string($_SESSION['csrf'] ?? null)) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    if ($seccion === '') {
        http_response_code(400);
        $error = 'La sección seleccionada no está disponible.';
    } elseif ($seccion === 'tareas') {
        $tareas = gestaloListarTareasAsignadasPersonal($pdo, $idEmpresa, (int) $persona['idPersonal']);
        $mensajeTarea = $_SESSION['gestalo_portal_tarea_mensaje'][$idEmpresa] ?? '';
        unset($_SESSION['gestalo_portal_tarea_mensaje'][$idEmpresa]);
        if ($metodo === 'POST') {
            if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
                http_response_code(403);
                $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
            } elseif (($_POST['accion'] ?? null) === 'guardar_progreso') {
                $entradaCambios = $_POST['cambios'] ?? null;
                if (!is_string($entradaCambios)) {
                    throw new InvalidArgumentException('Los cambios de tareas no son válidos.');
                }
                try {
                    $cambios = json_decode($entradaCambios, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    throw new InvalidArgumentException('Los cambios de tareas no son válidos.', 0, $e);
                }
                if (!is_array($cambios)) {
                    throw new InvalidArgumentException('Los cambios de tareas no son válidos.');
                }
                gestaloGuardarProgresoTareasPortal($pdo, $idEmpresa, (int) $persona['idPersonal'], $cambios);
                $_SESSION['gestalo_portal_tarea_mensaje'][$idEmpresa] = 'Se guardaron los cambios de las tareas.';
                header('Location: solicitudes.php?' . http_build_query(['empresa' => $tokenEmpresa, 'seccion' => 'tareas']), true, 303);
                exit;
            } elseif (($_POST['accion'] ?? null) === 'revisar_tarea') {
                $idTarea = filter_var($_POST['idTarea'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $seleccionadas = array_values(array_filter(
                    $tareas,
                    static fn(array $tarea): bool => (int) $tarea['idTarea'] === $idTarea
                ));
                if ($idTarea === false || count($seleccionadas) !== 1) {
                    throw new DomainException('La tarea no está asignada o no corresponde a hoy.');
                }
                $tarea = $seleccionadas[0];
                if ($tarea['instrucciones']) {
                    throw new DomainException('Actualiza las instrucciones desde el acceso del alojamiento o inmueble.');
                }
                unset($tarea['huespedes'], $tarea['instrucciones']);
                $nuevo = $tarea['estado'] === 'completada' ? 'pendiente' : 'completada';
                $token = bin2hex(random_bytes(32));
                $confirmacionTarea = [
                    'token' => $token, 'empresa' => $idEmpresa, 'personal' => (int) $persona['idPersonal'],
                    'tarea' => $tarea, 'nuevo' => $nuevo, 'expira' => time() + 600,
                ];
                $_SESSION['gestalo_portal_tarea_confirmacion'] = $confirmacionTarea;
            } elseif (($_POST['accion'] ?? null) === 'decidir_tarea') {
                $guardada = $_SESSION['gestalo_portal_tarea_confirmacion'] ?? null;
                $token = $_POST['token'] ?? null;
                $decision = $_POST['decision'] ?? null;
                if (!is_array($guardada) || !is_string($token) || !is_string($guardada['token'] ?? null)
                    || !hash_equals($guardada['token'], $token)
                    || ($guardada['empresa'] ?? null) !== $idEmpresa
                    || ($guardada['personal'] ?? null) !== (int) $persona['idPersonal']
                    || !in_array($decision, ['aceptar', 'cancelar'], true)
                    || !is_int($guardada['expira'] ?? null) || $guardada['expira'] < time()) {
                    throw new DomainException('La confirmación no es válida o ha caducado. Revisa nuevamente la tarea.');
                }
                unset($_SESSION['gestalo_portal_tarea_confirmacion']);
                if ($decision === 'cancelar') {
                    $mensajeTarea = 'Acción cancelada. El estado de la tarea no cambió.';
                } else {
                    gestaloCambiarEstadoTareaPortal(
                        $pdo, $idEmpresa, (int) $persona['idPersonal'], $guardada['tarea'], $guardada['nuevo']
                    );
                    $_SESSION['gestalo_portal_tarea_mensaje'][$idEmpresa] = $guardada['nuevo'] === 'completada'
                        ? 'La tarea se marcó como completada.' : 'La tarea volvió a estar pendiente.';
                    header('Location: solicitudes.php?' . http_build_query(['empresa' => $tokenEmpresa, 'seccion' => 'tareas']), true, 303);
                    exit;
                }
            } else {
                http_response_code(400);
                $error = 'La acción solicitada no está disponible en tareas.';
            }
        }
    } else {
        if ($metodo === 'POST') {
            if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
                http_response_code(403);
                $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
            } elseif (!is_string($_POST['accion'] ?? null)) {
                http_response_code(400);
                $error = 'Selecciona una acción válida.';
            } elseif ($_POST['accion'] === 'crear') {
                $campos = [
                    'tipoAccion', 'motivo', 'idArticulo', 'descripcionPropuesta',
                    'cantidadSolicitada', 'idUnidades', 'tipoMovimiento', 'destino', 'idUnidad',
                ];
                $entrada = array_intersect_key($_POST, array_flip($campos));
                $idSolicitud = gestaloCrearSolicitudInventario(
                    $pdo,
                    $idEmpresa,
                    (string) $persona['correo'],
                    $entrada
                );
                header('Location: solicitudes.php?' . http_build_query([
                    'empresa' => $tokenEmpresa,
                    'seccion' => 'solicitudes',
                    'creada' => $idSolicitud,
                ]), true, 303);
                exit;
            } elseif ($_POST['accion'] === 'cancelar') {
                $idSolicitud = filter_var($_POST['idSolicitud'] ?? null, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($idSolicitud === false) {
                    throw new InvalidArgumentException('La solicitud seleccionada no es válida.');
                }
                gestaloCancelarSolicitudPersonal($pdo, $idEmpresa, (string) $persona['correo'], $idSolicitud);
                header('Location: solicitudes.php?' . http_build_query([
                    'empresa' => $tokenEmpresa,
                    'seccion' => 'solicitudes',
                    'cancelada' => $idSolicitud,
                ]), true, 303);
                exit;
            } elseif ($_POST['accion'] !== 'cargar') {
                http_response_code(400);
                $error = 'La acción solicitada no está disponible.';
            }
        }
        $articulos = gestaloListarArticulosSolicitud($pdo, $idEmpresa);
        $solicitudes = gestaloListarSolicitudesPersonal($pdo, $idEmpresa, (string) $persona['correo']);
        $articuloId = filter_var($articuloSeleccionado, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($articuloId !== false && $articuloId !== null) {
            if ($tipoAccion === 'ajuste') {
                $unidades = gestaloObtenerUnidadesArticulo($pdo, $idEmpresa, $articuloId);
            } elseif ($tipoAccion === 'movimiento') {
                $unidades = gestaloListarUnidadesSolicitud($pdo, $idEmpresa, $articuloId, $tipoAccion, $tipoMovimiento);
            } elseif (in_array($tipoAccion, ['baja', 'perdida'], true)) {
                $unidades = gestaloListarUnidadesSolicitud($pdo, $idEmpresa, $articuloId, $tipoAccion);
            }
        }
        if ($tipoAccion === 'movimiento') {
            $destinos = gestaloListarDestinosMovimiento($pdo, $idEmpresa);
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar el portal de personal: ' . $e->getMessage());
    http_response_code(503);
    $error = $seccion === 'tareas'
        ? 'No se pudieron cargar las tareas. Inténtalo más tarde.'
        : 'No se pudieron cargar las solicitudes. Inténtalo más tarde.';
}

$csrf = is_string($_SESSION['csrf'] ?? null) ? $_SESSION['csrf'] : '';
$creada = filter_var($_GET['creada'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$cancelada = filter_var($_GET['cancelada'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$etiquetaAccion = static fn(string $tipo): string => $tiposAccion[$tipo] ?? ucfirst($tipo);
$etiquetaMovimiento = static fn(string $tipo): string => $tiposMovimiento[$tipo] ?? ucfirst($tipo);
$inventarioAbierto = $tipoAccion !== 'sin_inventario'
    || ($metodo === 'POST' && ($_POST['accion'] ?? null) === 'cargar');
$nombrePersonal = trim(($persona['nombres'] ?? '') . ' ' . ($persona['apellidos'] ?? ''));
$tituloVistaPersonal = $nombrePersonal !== '' ? 'Mi vista de ' . $nombrePersonal : 'Mi vista de personal';
$gruposTareas = [];
foreach ($tareas as $tarea) {
    $idInmueble = (int) $tarea['idInmueble'];
    $esInmuebleAlojamiento = (int) $tarea['esAlojamiento'] === 1;
    $clave = $esInmuebleAlojamiento ? 'unidad' : ($tarea['idAlojamiento'] !== null ? 'alojamiento-' . (int) $tarea['idAlojamiento'] : 'general');
    if (!isset($gruposTareas[$idInmueble])) {
        $gruposTareas[$idInmueble] = ['nombre' => $tarea['nombreInmueble'], 'unidad' => $esInmuebleAlojamiento, 'accesos' => []];
    }
    if (!isset($gruposTareas[$idInmueble]['accesos'][$clave])) {
        $nombreAcceso = $esInmuebleAlojamiento ? $tarea['nombreInmueble']
            : ($clave === 'general' ? 'GENERAL - ' . $tarea['nombreInmueble'] : $tarea['nombreAlojamiento']);
        $gruposTareas[$idInmueble]['accesos'][$clave] = ['nombre' => $nombreAcceso, 'tareas' => [], 'completado' => true];
    }
    $completada = $tarea['instrucciones']
        ? !array_filter($tarea['instrucciones'], static fn(array $i): bool => (int) $i['estado'] !== 1)
        : $tarea['estado'] === 'completada';
    $gruposTareas[$idInmueble]['accesos'][$clave]['tareas'][] = $tarea;
    $gruposTareas[$idInmueble]['accesos'][$clave]['completado'] = $gruposTareas[$idInmueble]['accesos'][$clave]['completado'] && $completada;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($tituloVistaPersonal) ?> | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 22px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1080px; margin: 0 auto; }
        header, section, article { background: #fff; border: 1px solid #dfe7ec; border-radius: 12px; }
        header, section { margin-bottom: 18px; padding: 22px; }
        h1, h2, h3 { margin-top: 0; }
        p { line-height: 1.5; }
        .barra, .acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
        .barra { justify-content: space-between; }
        .pestanas { margin-top: 20px; }
        .ayuda { color: #587080; font-size: .94rem; }
        label { display: block; margin: 14px 0 6px; font-weight: 650; }
        input, select, textarea { width: 100%; padding: 10px 11px; border: 1px solid #aebdc6; border-radius: 7px; color: inherit; font: inherit; }
        textarea { min-height: 88px; resize: vertical; }
        input:focus, select:focus, textarea:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button, .boton { display: inline-block; min-height: 42px; padding: 10px 16px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .secundario { background: #e8f1f5; color: #1b4d63; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .exito { padding: 12px; border-radius: 7px; background: #e8f5ed; color: #205b36; }
        .campos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 4px 18px; }
        .ancho { grid-column: 1 / -1; }
        .unidades { max-height: 230px; overflow: auto; margin: 8px 0; padding: 10px; border: 1px solid #dfe7ec; border-radius: 8px; }
        .unidad { display: flex; align-items: flex-start; gap: 9px; margin: 8px 0; font-weight: 400; }
        .unidad input { width: auto; margin-top: 4px; }
        details { margin-top: 18px; padding: 14px; border: 1px solid #dfe7ec; border-radius: 8px; }
        summary { color: #23566e; cursor: pointer; font-weight: 650; }
        details:not([open]) + .acciones-formulario #cargarOpciones { display: none; }
        .lista { display: grid; gap: 14px; }
        article { padding: 18px; }
        .estado { display: inline-block; padding: 4px 9px; border-radius: 999px; background: #e8f1f5; font-size: .9rem; font-weight: 650; }
        .detalle { padding-left: 20px; }
        .detalle li { margin: 6px 0; }
        .huespedes { padding-left: 20px; }
        .huespedes li { margin: 14px 0; line-height: 1.5; }
        .contacto-acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 8px; }
        .contacto-acciones a { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 9px 14px; border: 1px solid #a9cad9; border-radius: 8px; background: #edf6fa; color: #174e67; font-weight: 650; text-align: center; text-decoration: none; }
        .contacto-acciones a:hover { background: #dceef6; }
        .contacto-acciones .contacto-whatsapp { border-color: #9dcdb1; background: #eaf7ef; color: #195e38; }
        .contacto-acciones .contacto-whatsapp:hover { background: #d8efdf; }
        .modal-fondo { position: fixed; inset: 0; z-index: 20; display: grid; place-items: center; padding: 16px; background: rgba(0, 0, 0, .55); }
        .modal-fondo dialog { position: static; width: min(100%, 520px); margin: 0; padding: 22px; border: 0; border-radius: 12px; }
        .tabla-inmueble { width: 100%; border-collapse: collapse; margin: 12px 0 20px; }
        .tabla-inmueble caption { text-align: left; font-size: 1.2rem; font-weight: 700; padding-bottom: 10px; }
        .tabla-inmueble td { padding: 6px 0; }
        .acceso-tareas { width: 100%; text-align: left; }
        .acceso-tareas.completado { text-decoration: line-through; }
        .dialogo-tareas, .dialogo-confirmacion { width: min(720px, calc(100% - 24px)); max-height: calc(100dvh - 24px); padding: 22px; border: 0; border-radius: 12px; color: #1b2a35; }
        .dialogo-tareas::backdrop, .dialogo-confirmacion::backdrop { background: rgba(0, 0, 0, .55); }
        .dialogo-tareas article { margin: 12px 0; }
        .instruccion-portal { display: flex; align-items: flex-start; gap: 10px; font-weight: 400; }
        .instruccion-portal input { width: auto; margin: 3px 0 0; }
        .instruccion-portal input:checked + span { text-decoration: line-through; }
        .guardar-progreso { background: #20743d; }
        .cancelar-progreso { background: #b52b2b; }
        @media (max-width: 680px) { body { padding: 12px; } header, section { padding: 17px; } .campos { grid-template-columns: 1fr; } .ancho { grid-column: auto; } }
    </style>
    <link rel="stylesheet" href="../../Nucleo/pestanas.css">
</head>
<body>
<main<?= $confirmacionTarea !== null ? ' inert' : '' ?>>
    <header>
        <div class="barra">
            <div>
                <h1><?= $h($tituloVistaPersonal) ?></h1>
                <p>Hola <?= $h($nombrePersonal) ?>. Consulta tus tareas asignadas y presenta o revisa tus solicitudes.</p>
            </div>
            <div class="acciones">
                <a class="boton secundario" href="clave.php?<?= $h(http_build_query(['empresa' => $tokenEmpresa])) ?>">Cambiar contraseña</a>
                <form method="post" action="salir.php">
                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                    <button class="secundario" type="submit">Cerrar sesión</button>
                </form>
            </div>
        </div>
        <nav class="pestanas" aria-label="Secciones de la vista de personal">
            <a href="solicitudes.php?<?= $h(http_build_query(['empresa' => $tokenEmpresa, 'seccion' => 'tareas'])) ?>"<?= $seccion === 'tareas' ? ' aria-current="page"' : '' ?>>Tareas asignadas</a>
            <a href="solicitudes.php?<?= $h(http_build_query(['empresa' => $tokenEmpresa, 'seccion' => 'solicitudes'])) ?>"<?= $seccion === 'solicitudes' ? ' aria-current="page"' : '' ?>>Solicitudes</a>
        </nav>
    </header>

    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($mensajeTarea !== ''): ?><p class="exito" role="status"><?= $h($mensajeTarea) ?></p><?php endif; ?>
    <?php if ($creada !== false && $creada !== null): ?><p class="exito" role="status">Solicitud #<?= (int) $creada ?> enviada. Podrás revisar aquí su estado y la respuesta.</p><?php endif; ?>
    <?php if ($cancelada !== false && $cancelada !== null): ?><p class="exito" role="status">Solicitud #<?= (int) $cancelada ?> cancelada.</p><?php endif; ?>

    <?php if ($seccion === 'solicitudes'): ?>
    <section>
        <h2>Presentar una solicitud</h2>
        <p class="ayuda">Describe lo que necesitas. Añadir datos de inventario es opcional; enviarlos no modifica las existencias.</p>
        <form method="post" id="solicitud-form">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <div>
                <label for="motivo">Título</label>
                <input id="motivo" name="motivo" type="text" maxlength="500" required value="<?= $h($motivoFormulario) ?>">
            </div>
            <div>
                <label for="descripcionPropuesta">Descripción</label>
                <textarea id="descripcionPropuesta" name="descripcionPropuesta" maxlength="500" required><?= $h($descripcionFormulario) ?></textarea>
                <span class="ayuda">Explica lo que necesitas. No incluyas contraseñas ni datos sensibles.</span>
            </div>
            <details<?= $inventarioAbierto ? ' open' : '' ?>>
                <summary>Datos de inventario (opcional)<?= $tipoAccion !== 'sin_inventario' ? ' · ' . $h($tiposFormulario[$tipoAccion]) : '' ?></summary>
                <p class="ayuda">Selecciona una acción solo si deseas incluir un artículo o unidades concretas. Cerrar el desplegable no elimina la selección; elige «Sin datos de inventario» para retirarla.</p>
                <div class="campos">
                <div>
                    <label for="tipoAccion">¿Qué necesitas proponer?</label>
                    <select id="tipoAccion" name="tipoAccion">
                        <?php foreach ($tiposFormulario as $valor => $etiqueta): ?>
                            <option value="<?= $h($valor) ?>" <?= $tipoAccion === $valor ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="articuloCampo">
                    <label for="idArticulo">Artículo</label>
                    <select id="idArticulo" name="idArticulo">
                        <option value="">Selecciona un artículo</option>
                        <?php foreach ($articulos as $articulo): ?>
                            <option value="<?= (int) $articulo['idArticulo'] ?>" <?= $articuloSeleccionado === (string) $articulo['idArticulo'] ? 'selected' : '' ?>>
                                <?= $h($articulo['nombreArticulo']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="tipoMovimientoCampo">
                    <label for="tipoMovimiento">Tipo de movimiento</label>
                    <select id="tipoMovimiento" name="tipoMovimiento">
                        <?php foreach ($tiposMovimiento as $valor => $etiqueta): ?>
                            <option value="<?= $h($valor) ?>" <?= $tipoMovimiento === $valor ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="cantidadCampo">
                    <label for="cantidadSolicitada">Cantidad solicitada</label>
                    <input id="cantidadSolicitada" name="cantidadSolicitada" type="number" min="1" step="1" value="<?= $h($cantidadFormulario) ?>">
                </div>
                <div id="destinoCampo">
                    <label for="destino">Destino</label>
                    <select id="destino" name="destino">
                        <option value="">Selecciona el destino</option>
                        <?php foreach ($destinos['almacenes'] as $almacen): ?>
                            <?php $destino = 'almacen:' . (int) $almacen['idAlmacen']; ?>
                            <option data-tipo="almacen" value="<?= $h($destino) ?>" <?= $destinoFormulario === $destino ? 'selected' : '' ?>>Almacén: <?= $h($almacen['nombreAlmacen']) ?></option>
                        <?php endforeach; ?>
                        <?php foreach ($destinos['inmuebles'] as $inmueble): ?>
                            <?php $destino = 'inmueble:' . (int) $inmueble['idInmueble']; ?>
                            <option data-tipo="inmueble" value="<?= $h($destino) ?>" <?= $destinoFormulario === $destino ? 'selected' : '' ?>>Inmueble: <?= $h($inmueble['nombreInmueble']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="unidadesCampo" class="ancho">
                    <label>Unidades disponibles</label>
                    <p class="ayuda">Selecciona hasta 100 unidades del mismo artículo. La persona responsable comprobará su disponibilidad antes de decidir.</p>
                    <div class="unidades">
                        <?php foreach ($unidades as $unidad):
                            $ubicacion = $unidad['nombreAlmacen'] ?? $unidad['nombreInmueble'] ?? 'Sin ubicación';
                        ?>
                            <label class="unidad">
                                <input type="checkbox" name="idUnidades[]" value="<?= (int) $unidad['idUnidad'] ?>" <?= in_array((string) $unidad['idUnidad'], $unidadesFormulario, true) ? 'checked' : '' ?>>
                                <span>Unidad #<?= (int) $unidad['idUnidad'] ?> · <?= $h($unidad['estado']) ?> · <?= $h($ubicacion) ?></span>
                            </label>
                        <?php endforeach; ?>
                        <?php if (!$unidades): ?><p class="ayuda">No hay unidades que cumplan los criterios seleccionados.</p><?php endif; ?>
                    </div>
                </div>
                <div id="unidadAjusteCampo" class="ancho">
                    <label for="idUnidad">Unidad que propones ajustar</label>
                    <select id="idUnidad" name="idUnidad">
                        <option value="">Selecciona una unidad</option>
                        <?php foreach ($unidades as $unidad): ?>
                            <option value="<?= (int) $unidad['idUnidad'] ?>" <?= $unidadFormulario === (string) $unidad['idUnidad'] ? 'selected' : '' ?>>Unidad #<?= (int) $unidad['idUnidad'] ?> · <?= $h($unidad['estado']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                </div>
            </details>
            <p class="acciones-formulario">
                <button type="submit" name="accion" value="crear">Enviar solicitud para revisión</button>
                <button class="secundario" type="submit" id="cargarOpciones" name="accion" value="cargar" formnovalidate>Cargar opciones de inventario</button>
            </p>
        </form>
    </section>

    <section>
        <h2>Historial de mis solicitudes</h2>
        <?php if (!$solicitudes): ?>
            <p>Aún no has presentado solicitudes. Cuando envíes una, podrás seguir su revisión desde aquí.</p>
        <?php else: ?>
            <div class="lista">
                <?php foreach ($solicitudes as $solicitud): ?>
                    <article>
                        <div class="barra">
                            <h3>Solicitud #<?= (int) $solicitud['idSolicitud'] ?> · <?= $h($solicitud['fechaSolicitud']) ?></h3>
                            <span class="estado"><?= $h($estados[$solicitud['estado']] ?? $solicitud['estado']) ?></span>
                        </div>
                        <p><strong>Título o motivo:</strong> <?= $h($solicitud['motivo']) ?></p>
                        <?php if (is_string($solicitud['respuestaAnfitrion'] ?? null) && trim($solicitud['respuestaAnfitrion']) !== ''): ?>
                            <p><strong>Respuesta:</strong> <?= $h($solicitud['respuestaAnfitrion']) ?></p>
                        <?php endif; ?>
                        <ul class="detalle">
                            <?php foreach ($solicitud['detalles'] as $detalle):
                                $propuesta = $detalle['datosPropuestos'];
                                $descripcion = $propuesta['descripcion'] ?? '';
                                $tipo = (string) $detalle['tipoAccion'];
                            ?>
                                <li>
                                    <strong><?= $h($etiquetaAccion($tipo)) ?><?= $detalle['nombreArticulo'] ? ': ' . $h($detalle['nombreArticulo']) : '' ?></strong>
                                    <?php if ($tipo === 'movimiento'): ?> — <?= $h($etiquetaMovimiento((string) ($propuesta['tipoMovimiento'] ?? ''))) ?><?php endif; ?>
                                    <?php if ($descripcion !== ''): ?><br><strong>Descripción:</strong> <?= nl2br($h($descripcion)) ?><?php endif; ?>
                                    <?php if (isset($propuesta['cantidadSolicitada'])): ?> · Cantidad: <?= (int) $propuesta['cantidadSolicitada'] ?><?php endif; ?>
                                    <?php if ($detalle['idUnidad'] !== null): ?> — Unidad #<?= (int) $detalle['idUnidad'] ?><?php endif; ?>
                                    <?php if ($detalle['decision'] !== null): ?> · Decisión: <?= $h($detalle['decision']) ?><?php endif; ?>
                                    <?php if ($detalle['movimientoRegistrado']): ?> · Movimiento registrado<?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($solicitud['estado'] === 'pendiente'): ?>
                            <form method="post" class="cancelar-form">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="accion" value="cancelar">
                                <input type="hidden" name="idSolicitud" value="<?= (int) $solicitud['idSolicitud'] ?>">
                                <button class="secundario" type="submit">Cancelar solicitud pendiente</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php elseif ($seccion === 'tareas'): ?>
    <section>
        <h2>Mis tareas de hoy</h2>
        <p class="ayuda">Abre un alojamiento para revisar sus tareas y guardar el avance de sus instrucciones.</p>
        <?php if ($error === '' && !$tareas): ?>
            <p>No tienes tareas asignadas para hoy.</p>
        <?php elseif ($tareas): ?>
            <noscript><p class="error">Activa JavaScript para abrir las tareas y guardar su avance.</p></noscript>
            <?php $numeroAcceso = 0; ?>
            <?php foreach ($gruposTareas as $grupo): ?>
                <?php if (!$grupo['unidad']): ?>
                    <table class="tabla-inmueble">
                        <caption><?= $h($grupo['nombre']) ?></caption>
                        <tbody>
                        <?php foreach ($grupo['accesos'] as $acceso): $numeroAcceso++; ?>
                            <tr><td><button type="button" class="acceso-tareas<?= $acceso['completado'] ? ' completado' : '' ?>" data-dialogo="tareas-acceso-<?= $numeroAcceso ?>"><?= $h($acceso['nombre']) ?><?= $acceso['completado'] ? ' — Completado' : '' ?></button></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <?php foreach ($grupo['accesos'] as $acceso): $numeroAcceso++; ?>
                        <p><button type="button" class="acceso-tareas<?= $acceso['completado'] ? ' completado' : '' ?>" data-dialogo="tareas-acceso-<?= $numeroAcceso ?>"><?= $h($acceso['nombre']) ?><?= $acceso['completado'] ? ' — Completado' : '' ?></button></p>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php $numeroAcceso = 0; ?>
            <?php foreach ($gruposTareas as $grupo): ?>
                <?php foreach ($grupo['accesos'] as $acceso): $numeroAcceso++; ?>
                <dialog class="dialogo-tareas" id="tareas-acceso-<?= $numeroAcceso ?>" aria-labelledby="titulo-acceso-<?= $numeroAcceso ?>">
                    <h2 id="titulo-acceso-<?= $numeroAcceso ?>"><?= $h($acceso['nombre']) ?></h2>
                    <form method="post" class="formulario-progreso">
                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="accion" value="guardar_progreso">
                        <input type="hidden" name="cambios" value="">
                        <?php foreach ($acceso['tareas'] as $tarea): ?>
                    <article class="tarea-progreso" data-id="<?= (int) $tarea['idTarea'] ?>" data-inmueble="<?= (int) $tarea['idInmueble'] ?>" data-alojamiento="<?= (int) ($tarea['idAlojamiento'] ?? 0) ?>" data-estado="<?= $h($tarea['estado']) ?>">
                        <div class="barra">
                            <h3>
                                <?= $h(trim((string) ($tarea['titulo'] ?? '')) !== '' ? $tarea['titulo'] : 'Tarea #' . (int) $tarea['idTarea']) ?>
                                <?php if (trim((string) ($tarea['titulo'] ?? '')) !== ''): ?><small> · Tarea #<?= (int) $tarea['idTarea'] ?></small><?php endif; ?>
                            </h3>
                            <span class="estado"><?= $h(ucfirst((string) $tarea['estado'])) ?></span>
                        </div>
                        <?php if ($tarea['instrucciones']): ?>
                            <h4>Instrucciones</h4>
                            <div>
                                <?php foreach ($tarea['instrucciones'] as $instruccion): ?>
                                    <label class="instruccion-portal"><input type="checkbox" class="estado-instruccion" data-id="<?= (int) $instruccion['idInstruccion'] ?>" data-inicial="<?= (int) $instruccion['estado'] ?>"<?= (int) $instruccion['estado'] === 1 ? ' checked' : '' ?>><span><?= $h($instruccion['descripcion']) ?></span></label>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="ayuda">Esta tarea no tiene instrucciones individuales.</p>
                            <label class="instruccion-portal"><input type="checkbox" class="estado-manual"<?= $tarea['estado'] === 'completada' ? ' checked' : '' ?>><span>Marcar tarea como completada</span></label>
                        <?php endif; ?>
                        <p><?= nl2br($h($tarea['descripcion'])) ?></p>
                        <p><strong>Prioridad:</strong> <?= (int) $tarea['prioridad'] ?></p>
                        <p><strong><?= (int) $tarea['esAlojamiento'] === 1 ? 'Inmueble-alojamiento:' : 'Inmueble:' ?></strong> <?= $h($tarea['nombreInmueble']) ?>
                            <?php if ($tarea['nombreAlojamiento'] !== null): ?> · <strong>Alojamiento:</strong> <?= $h($tarea['nombreAlojamiento']) ?><?php endif; ?>
                            <?php if ($tarea['idEstancia'] !== null): ?> · <strong>Reserva:</strong> #<?= (int) $tarea['idEstancia'] ?><?php endif; ?></p>
                        <?php if ($tarea['huespedes']): ?>
                            <h4>Huéspedes relacionados</h4>
                            <ul class="huespedes">
                                <?php foreach ($tarea['huespedes'] as $huesped):
                                    $telefono = trim((string) ($huesped['telefono'] ?? ''));
                                    $numeroWhatsapp = gestaloTelefonoInternacionalDigitos($telefono);
                                    $numeroLlamada = preg_match('/\A\+?[0-9][0-9 ().-]*\z/', $telefono)
                                        ? preg_replace('/[^0-9+]/', '', $telefono) : null;
                                ?>
                                    <li><?= $h($huesped['rol']) ?> · <?= $h(trim($huesped['nombres'] . ' ' . $huesped['apellidos'])) ?>
                                        · Reserva #<?= (int) $huesped['idEstancia'] ?>
                                        <div class="contacto-acciones">
                                            <?php if ($telefono === ''): ?>No se agregó número de teléfono.
                                            <?php else: ?>
                                                <?php if ($numeroLlamada !== null): ?><a href="tel:<?= $h($numeroLlamada) ?>">Contactar por llamada</a>
                                                <?php else: ?>No se puede llamar: actualiza el número de teléfono.<?php endif; ?>
                                                <?php if ($numeroWhatsapp === null): ?> (actualiza el teléfono con código de país para usar WhatsApp).
                                                <?php else: ?><a class="contacto-whatsapp" href="https://wa.me/<?= $h($numeroWhatsapp) ?>" target="_blank" rel="noopener noreferrer">Contartar por WhatsApp</a><?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="ayuda">No hay huéspedes vinculados a esta tarea o a una estancia activa del alojamiento.</p>
                        <?php endif; ?>
                    </article>
                        <?php endforeach; ?>
                        <button type="button" class="salir-tareas">Salir</button>
                    </form>
                </dialog>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <dialog class="dialogo-confirmacion" id="confirmar-destachar" aria-labelledby="titulo-destachar">
                <h2 id="titulo-destachar">¿Volver a marcar como no completada?</h2>
                <p>La instrucción volverá a estar pendiente al guardar los cambios.</p>
                <div class="acciones"><button type="button" id="aceptar-destachar">Confirmar</button><button type="button" class="secundario" id="volver-destachar">Volver</button></div>
            </dialog>
            <dialog class="dialogo-confirmacion" id="confirmar-guardar" aria-labelledby="titulo-guardar">
                <h2 id="titulo-guardar">¿Guardar los cambios?</h2>
                <p>Guardar actualiza las tareas; cancelar descarta los cambios.</p>
                <div class="acciones"><button type="button" class="guardar-progreso" id="guardar-progreso">Guardar</button><button type="button" class="cancelar-progreso" id="cancelar-progreso">Cancelar</button></div>
            </dialog>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main>
<?php if ($confirmacionTarea !== null): ?>
    <div class="modal-fondo">
        <dialog open aria-modal="true" aria-labelledby="confirmar-tarea-titulo" aria-describedby="confirmar-tarea-ayuda">
            <h2 id="confirmar-tarea-titulo"><?= $confirmacionTarea['nuevo'] === 'completada' ? 'Confirmar tarea completada' : 'Devolver tarea a pendiente' ?></h2>
            <p id="confirmar-tarea-ayuda">
                <?= $confirmacionTarea['nuevo'] === 'completada'
                    ? 'Confirmar indica que realizaste esta tarea y la marcará como completada. Podrás devolverla a pendiente si te equivocaste.'
                    : 'Confirmar devolverá esta tarea a pendiente para indicar que aún debe realizarse.' ?>
            </p>
            <p><strong><?= $h(trim((string) ($confirmacionTarea['tarea']['titulo'] ?? '')) !== '' ? $confirmacionTarea['tarea']['titulo'] : 'Tarea') ?>:</strong>
                <?= $h($confirmacionTarea['tarea']['descripcion']) ?></p>
            <form method="post" class="acciones">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="accion" value="decidir_tarea">
                <input type="hidden" name="token" value="<?= $h($confirmacionTarea['token']) ?>">
                <button type="submit" name="decision" value="aceptar">Confirmar</button>
                <button class="secundario" type="submit" name="decision" value="cancelar" autofocus>Cancelar</button>
            </form>
        </dialog>
    </div>
<?php endif; ?>
<?php if ($seccion === 'tareas' && $tareas): ?>
<script>
(() => {
    const confirmarDestachar = document.getElementById('confirmar-destachar');
    const confirmarGuardar = document.getElementById('confirmar-guardar');
    let dialogoActivo = null;
    let casillaPendiente = null;
    document.querySelectorAll('.acceso-tareas').forEach(boton => {
        boton.addEventListener('click', () => {
            dialogoActivo = document.getElementById(boton.dataset.dialogo);
            dialogoActivo.showModal();
        });
    });
    document.querySelectorAll('.dialogo-tareas').forEach(dialogo => {
        const formulario = dialogo.querySelector('.formulario-progreso');
        dialogo.addEventListener('change', evento => {
            const casilla = evento.target;
            if (casilla.matches('.estado-instruccion, .estado-manual') && !casilla.checked) {
                casilla.checked = true;
                casillaPendiente = casilla;
                confirmarDestachar.showModal();
            }
        });
        const salir = () => confirmarGuardar.showModal();
        dialogo.querySelector('.salir-tareas').addEventListener('click', salir);
        dialogo.addEventListener('cancel', evento => { evento.preventDefault(); salir(); });
        formulario.addEventListener('submit', evento => {
            if (formulario.dataset.confirmado !== '1') {
                evento.preventDefault();
                salir();
                return;
            }
            const cambios = Array.from(dialogo.querySelectorAll('.tarea-progreso'), tarea => {
                const instrucciones = Array.from(tarea.querySelectorAll('.estado-instruccion'), campo => ({
                    id: Number(campo.dataset.id),
                    antes: Number(campo.dataset.inicial),
                    ahora: campo.checked ? 1 : 0,
                }));
                const manual = tarea.querySelector('.estado-manual');
                return {
                    id: Number(tarea.dataset.id),
                    inmueble: Number(tarea.dataset.inmueble),
                    alojamiento: Number(tarea.dataset.alojamiento),
                    estado: tarea.dataset.estado,
                    instrucciones,
                    manual: manual ? (manual.checked ? 1 : 0) : null,
                };
            });
            formulario.elements.cambios.value = JSON.stringify(cambios);
        });
    });
    document.getElementById('aceptar-destachar').addEventListener('click', () => {
        casillaPendiente.checked = false;
        confirmarDestachar.close();
        casillaPendiente.focus();
        casillaPendiente = null;
    });
    const volverDestachar = () => {
        confirmarDestachar.close();
        if (casillaPendiente) casillaPendiente.focus();
        casillaPendiente = null;
    };
    document.getElementById('volver-destachar').addEventListener('click', volverDestachar);
    confirmarDestachar.addEventListener('cancel', evento => { evento.preventDefault(); volverDestachar(); });
    document.getElementById('guardar-progreso').addEventListener('click', () => {
        const formulario = dialogoActivo.querySelector('.formulario-progreso');
        formulario.dataset.confirmado = '1';
        confirmarGuardar.close();
        formulario.requestSubmit();
    });
    const cancelarProgreso = () => {
        confirmarGuardar.close();
        const formulario = dialogoActivo.querySelector('.formulario-progreso');
        formulario.reset();
        delete formulario.dataset.confirmado;
        dialogoActivo.close();
        dialogoActivo = null;
    };
    document.getElementById('cancelar-progreso').addEventListener('click', cancelarProgreso);
    confirmarGuardar.addEventListener('cancel', evento => { evento.preventDefault(); confirmarGuardar.close(); });
})();
</script>
<?php endif; ?>
<?php if ($seccion === 'solicitudes'): ?>
<script>
    const tipo = document.getElementById('tipoAccion');
    const movimiento = document.getElementById('tipoMovimiento');
    const articulo = document.getElementById('idArticulo');
    const articuloCampo = document.getElementById('articuloCampo');
    const unidades = document.getElementById('unidadesCampo');
    const cantidad = document.getElementById('cantidadCampo');
    const destino = document.getElementById('destinoCampo');
    const unidadAjuste = document.getElementById('unidadAjusteCampo');
    const movimientoCampo = document.getElementById('tipoMovimientoCampo');
    const idUnidad = document.getElementById('idUnidad');
    const cantidadInput = document.getElementById('cantidadSolicitada');
    const destinoInput = document.getElementById('destino');
    function actualizarCampos() {
        const accion = tipo.value;
        articuloCampo.hidden = accion === 'sin_inventario';
        const requiereUnidades = accion === 'movimiento' || accion === 'baja' || accion === 'perdida';
        const requiereDestino = accion === 'movimiento' && ['traslado', 'asignacion_inmueble'].includes(movimiento.value);
        cantidad.hidden = accion !== 'alta';
        cantidadInput.required = accion === 'alta';
        unidades.hidden = !requiereUnidades;
        document.querySelectorAll('input[name="idUnidades[]"]').forEach(input => { input.required = false; });
        unidadAjuste.hidden = accion !== 'ajuste';
        idUnidad.required = accion === 'ajuste';
        destino.hidden = !requiereDestino;
        destinoInput.required = requiereDestino;
        Array.from(destinoInput.options).forEach(opcion => {
            opcion.hidden = accion === 'movimiento' && movimiento.value === 'asignacion_inmueble'
                && opcion.dataset.tipo === 'almacen';
        });
        if (destinoInput.selectedOptions[0]?.hidden) destinoInput.value = '';
        movimientoCampo.hidden = accion !== 'movimiento';
    }
    const formulario = document.getElementById('solicitud-form');
    const cargarOpciones = document.getElementById('cargarOpciones');
    [tipo, movimiento, articulo].forEach(campo => campo.addEventListener('change', () => {
        actualizarCampos();
        formulario.requestSubmit(cargarOpciones);
    }));
    document.querySelectorAll('.cancelar-form').forEach(form => form.addEventListener('submit', event => {
        if (!window.confirm('¿Cancelar esta solicitud pendiente? Esta acción no se puede deshacer.')) event.preventDefault();
    }));
    actualizarCampos();
</script>
<?php endif; ?>
</body>
</html>
