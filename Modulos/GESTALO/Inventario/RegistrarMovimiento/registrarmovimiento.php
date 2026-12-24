<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/inventario.php';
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
$confirmacion = gestaloLeerDecision('inventario_movimiento', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_movimiento_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_movimiento_mensaje'][$idEmpresa]);

try {
    if (!cuentaPuedeAdministrarConfirmacionesGestalo(getPDO(), $idCuenta, $idEmpresa)) {
        http_response_code(403);
        exit('Solo Administrador y Anfitrión pueden confirmar operaciones de inventario.');
    }
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo validar el cargo para operaciones de inventario: ' . $e->getMessage());
    http_response_code(503);
    exit('No se pudo validar el permiso para las operaciones de inventario. Inténtalo más tarde.');
}

$tiposMovimiento = [
    'traslado' => 'Traslado entre ubicaciones',
    'asignacion_inmueble' => 'Asignación de almacén a inmueble',
    'inicio_mantenimiento' => 'Iniciar mantenimiento',
    'fin_mantenimiento' => 'Finalizar mantenimiento',
    'consumo' => 'Registrar consumo',
    'baja' => 'Retirar o dar de baja',
    'perdida' => 'Registrar pérdida',
];
$ayudaTiposMovimiento = [
    'traslado' => 'El traslado cambia la ubicación actual de una unidad entre almacenes e inmuebles habilitados.',
    'asignacion_inmueble' => 'La asignación destina una unidad que está en un almacén a un inmueble habilitado.',
    'inicio_mantenimiento' => 'Inicia el mantenimiento de unidades duraderas sin cambiar su ubicación.',
    'fin_mantenimiento' => 'Finaliza el mantenimiento y devuelve la unidad al estado correspondiente a su ubicación.',
    'consumo' => 'Registra el uso de unidades consumibles.',
    'baja' => 'Retira definitivamente del inventario las unidades seleccionadas.',
    'perdida' => 'Registra unidades que ya no se encuentran disponibles.',
];
$tipoMovimientoEntrada = $metodo === 'POST'
    ? ($_POST['tipoMovimiento'] ?? '')
    : ($_GET['tipoMovimiento'] ?? '');
$tipoMovimiento = is_string($tipoMovimientoEntrada) ? $tipoMovimientoEntrada : '';
if (!is_string($tipoMovimientoEntrada)) {
    http_response_code(400);
    $error = 'Selecciona un tipo de operación válido.';
}
$idCategoriaEntrada = $metodo === 'POST'
    ? ($_POST['idCategoria'] ?? $_GET['idCategoria'] ?? '')
    : ($_GET['idCategoria'] ?? '');
$idCategoriaSeleccionada = is_string($idCategoriaEntrada)
    ? filter_var($idCategoriaEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$idCategoriaSeleccionada = $idCategoriaSeleccionada === false ? null : (int) $idCategoriaSeleccionada;
if ($idCategoriaEntrada !== '' && $idCategoriaSeleccionada === null) {
    http_response_code(400);
    $error = 'Selecciona una categoría válida.';
}
$idArticuloEntrada = $metodo === 'POST'
    ? ($_POST['idArticulo'] ?? '')
    : ($_GET['idArticulo'] ?? '');
$idArticuloSeleccionado = is_string($idArticuloEntrada)
    ? filter_var($idArticuloEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$idArticuloSeleccionado = $idArticuloSeleccionado === false ? null : (int) $idArticuloSeleccionado;
if ($metodo === 'GET' && $idArticuloEntrada !== '' && $idArticuloSeleccionado === null) {
    http_response_code(400);
    $error = 'Selecciona un artículo válido.';
}
$unidades = [];
$categorias = [];
$articulos = [];
$catalogoArticulos = [];
$catalogoSeleccionJson = null;
$articuloSeleccionado = null;
$tiposMovimientoDisponibles = [];
$tiposMovimientoAplicables = [];
$avisoOperacion = '';
$destinos = ['almacenes' => [], 'inmuebles' => []];

try {
    $pdo = getGestaloPDO();
    $categorias = gestaloListarCategorias($pdo, $idEmpresa);
    $catalogoArticulos = gestaloListarArticulos($pdo, $idEmpresa);
    if ($idCategoriaSeleccionada !== null) {
        $categoriaValida = false;
        foreach ($categorias as $categoria) {
            if ((int) $categoria['idCategoria'] === $idCategoriaSeleccionada) {
                $categoriaValida = true;
                break;
            }
        }
        if (!$categoriaValida) {
            http_response_code(400);
            $error = 'La categoría seleccionada no pertenece a esta empresa.';
            $idCategoriaSeleccionada = null;
        } else {
            $articulos = array_values(array_filter(
                $catalogoArticulos,
                static fn(array $articulo): bool => (int) $articulo['idCategoria'] === $idCategoriaSeleccionada
            ));
        }
    }
    if ($metodo === 'POST' && !$confirmacion['cancelada'] && $idCategoriaSeleccionada === null && $error === '') {
        http_response_code(400);
        $error = 'Selecciona una categoría antes de registrar una acción.';
    }
    if ($idArticuloSeleccionado !== null) {
        foreach ($articulos as $articulo) {
            if ((int) $articulo['idArticulo'] === $idArticuloSeleccionado) {
                $articuloSeleccionado = $articulo;
                break;
            }
        }
        if ($articuloSeleccionado === null) {
            if ($metodo === 'GET') {
                $avisoOperacion = 'Selecciona un artículo de la categoría elegida.';
                $tipoMovimiento = '';
            } else {
                http_response_code(400);
                $error = 'El artículo no pertenece a la categoría seleccionada.';
            }
            $idArticuloSeleccionado = null;
        } else {
            $tiposMovimientoDisponibles = gestaloTiposOperacionDisponiblesPorTipoArticulo(
                (string) $articuloSeleccionado['tipoArticulo']
            );
            $tiposMovimientoAplicables = array_intersect_key(
                $tiposMovimiento,
                array_fill_keys($tiposMovimientoDisponibles, true)
            );
        }
    }
    if ($error === '' && $tipoMovimiento !== '' && !array_key_exists($tipoMovimiento, $tiposMovimientoAplicables)) {
        if ($metodo === 'GET' && $articuloSeleccionado !== null) {
            $avisoOperacion = 'La operación anterior no corresponde a este tipo de artículo. Selecciona una de las opciones disponibles.';
        } else {
            http_response_code(400);
            $error = $articuloSeleccionado === null
                ? 'Selecciona un artículo antes de elegir una operación.'
                : 'Esta operación no está disponible para el tipo de artículo seleccionado.';
        }
        $tipoMovimiento = '';
    }
    $destinos = gestaloListarDestinosMovimiento($pdo, $idEmpresa);
    if ($idArticuloSeleccionado !== null && $tipoMovimiento !== '' && $error === '') {
        $unidades = gestaloListarUnidadesParaMovimiento(
            $pdo,
            $idEmpresa,
            $idArticuloSeleccionado,
            $tipoMovimiento
        );
    }
    $opcionesArticulos = array_map(static fn(array $articulo): array => [
        'id' => (string) $articulo['idArticulo'],
        'categoria' => (string) $articulo['idCategoria'],
        'tipo' => (string) $articulo['tipoArticulo'],
        'etiqueta' => $articulo['nombreArticulo'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $articulo['tipoArticulo'])
            . ((int) $articulo['habilitado'] === 1 ? '' : ' — Inhabilitado'),
    ], $catalogoArticulos);
    $opcionesTipos = [];
    foreach (['consumible', 'duradero'] as $tipoArticulo) {
        $opcionesTipos[$tipoArticulo] = array_intersect_key(
            $tiposMovimiento,
            array_fill_keys(gestaloTiposOperacionDisponiblesPorTipoArticulo($tipoArticulo), true)
        );
    }
    $catalogoSeleccionJson = json_encode(
        ['articulos' => $opcionesArticulos, 'tipos' => $opcionesTipos],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
    );
    if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (gestaloConfirmarProcesamiento(
            $confirmacion,
            $pdo,
            'inventario_movimiento',
            $idEmpresa,
            $empresa['nombre_empresa']
        )) {
            $resultado = gestaloRegistrarMovimientoInventario(
                $pdo,
                $idEmpresa,
                $idCuenta,
                $confirmacion,
                (string) $empresa['nombre_empresa']
            );
            $cantidad = (int) $resultado['cantidad'];
            $mensaje = 'Se registró ' . $cantidad . ' movimiento'
                . ($cantidad === 1 ? '' : 's') . ' de inventario.';
            $_SESSION['gestalo_movimiento_mensaje'][$idEmpresa] = $mensaje;
            $parametros = ['empresa' => $idEmpresa];
            if (($_GET['embed'] ?? null) === '1') {
                $parametros['embed'] = '1';
            }
            header('Location: registrarmovimiento.php?' . http_build_query($parametros), true, 303);
            exit;
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException | JsonException $e) {
    error_log('GESTALO: no se pudo cargar o registrar el movimiento: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o registrar el movimiento. Inténtalo más tarde.';
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
$seleccionUnidades = is_array($_POST['idUnidades'] ?? null)
    ? array_map('strval', $_POST['idUnidades'])
    : [];
$motivo = is_string($_POST['motivo'] ?? null) ? $_POST['motivo'] : '';
$parametrosLista = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosLista['embed'] = '1';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acciones | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1050px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .selector, .formulario { display: grid; gap: 14px; margin: 22px 0; }
        .selector { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); align-items: end; }
        label { display: block; font-weight: 600; }
        .selector-campo { min-width: 0; }
        .selector-fila { display: flex; gap: 8px; align-items: end; }
        .selector-fila select { min-width: 0; flex: 1; }
        .crear-catalogo { display: inline-flex; flex: 0 0 43px; width: 43px; height: 43px; align-items: center; justify-content: center; border: 1px solid #176283; border-radius: 8px; background: #e8f4f9; color: #17536c; font-size: 1.65rem; line-height: 1; font-weight: 600; text-decoration: none; }
        .crear-catalogo:hover { background: #d3ebf5; }
        .crear-catalogo:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .dialogo-crear { width: min(760px, calc(100% - 24px)); max-width: none; height: min(800px, calc(100dvh - 24px)); max-height: none; padding: 0; border: 0; border-radius: 12px; box-shadow: 0 16px 48px #102d3b66; }
        .dialogo-crear::backdrop { background: #102d3bb3; }
        .dialogo-encabezado { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border-bottom: 1px solid #d8e0e5; }
        .dialogo-encabezado h2 { margin: 0; font-size: 1.1rem; }
        .dialogo-encabezado button { padding: 5px 10px; background: #e8f0f3; color: #244b5d; font-size: 1.25rem; }
        .dialogo-crear iframe { display: block; width: 100%; height: calc(100% - 58px); border: 0; }
        input, select, textarea { width: 100%; margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { min-height: 85px; resize: vertical; }
        input[type="search"] { border-style: dotted; }
        button, .boton { display: inline-block; padding: 10px 14px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .boton-enlace { padding: 9px 13px; border: 1px solid #97b7c6; background: #f0f7fa; color: #17536c; }
        .boton-enlace:hover { background: #dceef5; border-color: #236d8e; }
        .boton-enlace:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        button:disabled { opacity: .6; cursor: not-allowed; }
        .bloque { margin-top: 24px; padding: 18px; border: 1px solid #d8e0e5; border-radius: 9px; }
        .lista-unidades { max-height: 390px; overflow: auto; border: 1px solid #d8e0e5; border-radius: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 11px; border-bottom: 1px solid #d8e0e5; text-align: left; vertical-align: top; }
        th { position: sticky; top: 0; background: #f3f6f8; }
        .fila-unidad input { width: auto; margin: 2px 8px 0 0; }
        .unidad { display: flex; gap: 8px; align-items: flex-start; font-weight: 400; }
        .nota, small { color: #425563; }
        .aviso { padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .vacio { padding: 14px; border-radius: 8px; background: #f3f6f8; }
        .acciones { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 18px; }
        .cancelar { background: #596c77; }
        @media (max-width: 760px) { body { padding: 12px; } main { padding: 20px; } .selector { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Inventario</p>
    <h1>Acciones</h1>
    <p class="empresa">Gestionando unidades de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p class="nota">Solo Administrador y Anfitrión pueden confirmar estas acciones. Cada unidad conserva su propio historial. Puedes agrupar hasta <?= GESTALO_MAX_UNIDADES_MOVIMIENTO ?> unidades del mismo artículo en una operación; el motivo es opcional. Para crear compras o registrar recepciones, usa <a href="../ComprasRecepcion/comprasrecepcion.php?<?= $h(http_build_query($parametrosLista)) ?>">Compras</a>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p><a class="boton boton-enlace" href="../Situacion/situacion.php?<?= $h(http_build_query($parametrosLista)) ?>">Situación del inventario</a></p>

    <form method="get" class="selector" id="selector-acciones">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametrosLista['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <div class="selector-campo">
            <label for="idCategoria">Categoría</label>
            <div class="selector-fila">
            <select id="idCategoria" name="idCategoria">
                <option value="">Selecciona una categoría</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?= $h($categoria['idCategoria']) ?>"<?= $idCategoriaSeleccionada === (int) $categoria['idCategoria'] ? ' selected' : '' ?>>
                        <?= $h($categoria['nombreCategoria'] . ((int) $categoria['habilitado'] === 1 ? '' : ' — Inhabilitada')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <a class="crear-catalogo" data-crear="categoria" aria-label="Crear categoría" title="Crear categoría" href="../../Configuracion/Inventario/Categorias/Crear/crear.php?<?= $h(http_build_query($parametrosLista)) ?>">+</a>
            </div>
        </div>
        <div class="selector-campo">
            <label for="idArticulo">Artículo</label>
            <div class="selector-fila">
            <select id="idArticulo" name="idArticulo"<?= $idCategoriaSeleccionada === null ? ' disabled' : '' ?>>
                <option value=""><?= $idCategoriaSeleccionada === null ? 'Primero selecciona una categoría' : 'Selecciona un artículo' ?></option>
                <?php foreach ($articulos as $articulo): ?>
                    <option value="<?= $h($articulo['idArticulo']) ?>"<?= $idArticuloSeleccionado === (int) $articulo['idArticulo'] ? ' selected' : '' ?>>
                        <?= $h($articulo['nombreArticulo'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $articulo['tipoArticulo'])
                            . ((int) $articulo['habilitado'] === 1 ? '' : ' — Inhabilitado')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <a class="crear-catalogo" data-crear="articulo" aria-label="Crear artículo" title="Crear artículo" href="../../Configuracion/Inventario/Articulos/Crear/crear.php?<?= $h(http_build_query($parametrosLista + ['return' => 'operaciones'])) ?>">+</a>
            </div>
        </div>
        <label for="tipoMovimiento">Tipo de operación
            <select id="tipoMovimiento" name="tipoMovimiento"
                <?= $idArticuloSeleccionado === null ? ' disabled' : '' ?>>
                <option value=""><?= $idArticuloSeleccionado === null
                    ? 'Primero selecciona un artículo'
                    : 'Selecciona una operación' ?></option>
                <?php foreach ($tiposMovimientoAplicables as $valor => $etiqueta): ?>
                    <option value="<?= $h($valor) ?>"<?= $tipoMovimiento === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" id="cargar-acciones"><?= $idCategoriaSeleccionada === null ? 'Cargar artículos'
            : ($idArticuloSeleccionado === null ? 'Cargar operaciones disponibles' : 'Cargar unidades disponibles') ?></button>
    </form>
    <p class="nota" id="ayuda-seleccion" role="status" hidden></p>
    <div id="resultado-acciones">
    <?php if ($tipoMovimiento !== ''): ?>
        <p class="nota"><?= $h($ayudaTiposMovimiento[$tipoMovimiento]) ?></p>
    <?php elseif ($avisoOperacion !== ''): ?>
        <p class="nota" role="status"><?= $h($avisoOperacion) ?></p>
    <?php elseif ($articuloSeleccionado !== null): ?>
        <p class="nota">Operaciones disponibles para artículos <?= $h(strtolower(gestaloEtiquetaTipoArticulo((string) $articuloSeleccionado['tipoArticulo']))) ?>. Elige una para consultar las unidades compatibles.</p>
    <?php else: ?>
        <p class="nota">Selecciona una categoría y luego un artículo para consultar sus operaciones disponibles.</p>
    <?php endif; ?>

    <?php if ($idCategoriaSeleccionada === null): ?>
        <p class="vacio">Elige una categoría para cargar sus artículos.</p>
    <?php elseif (!$articulos): ?>
        <p class="vacio">No hay artículos registrados en esta categoría. <a href="../../Configuracion/Inventario/Articulos/Listar/listar.php?<?= $h(http_build_query($parametrosLista)) ?>">Administrar artículos</a>.</p>
    <?php elseif ($idArticuloSeleccionado === null): ?>
        <p class="vacio">Elige un artículo para cargar las operaciones que corresponden a su tipo.</p>
    <?php elseif ($tipoMovimiento === ''): ?>
        <p class="vacio">Elige una operación para consultar las unidades compatibles con su estado y ubicación.</p>
    <?php elseif (!$unidades): ?>
        <p class="vacio">No hay unidades de este artículo disponibles para esta operación. Puede deberse a su ubicación, estado o tipo. <a href="../Situacion/situacion.php?<?= $h(http_build_query($parametrosLista)) ?>">Revisar la situación del inventario</a>.</p>
    <?php else: ?>
        <section class="bloque">
            <h2><?= $h($tiposMovimiento[$tipoMovimiento]) ?>: <?= $h(count($unidades)) ?> unidades disponibles</h2>
            <p class="nota">Selecciona unidades según su ubicación, estado, vencimiento y fecha de registro. La lista muestra un número temporal para distinguir las casillas; el identificador interno no se expone.</p>
            <form method="post" class="formulario">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <?php if (isset($parametrosLista['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="tipoMovimiento" value="<?= $h($tipoMovimiento) ?>">
                <input type="hidden" name="idCategoria" value="<?= $h($idCategoriaSeleccionada) ?>">
                <input type="hidden" name="idArticulo" value="<?= $h($idArticuloSeleccionado) ?>">
                <div class="lista-unidades">
                    <table>
                        <thead><tr><th>Seleccionar</th><th>Ubicación actual</th><th>Estado</th><th>Vencimiento</th><th>Registro</th></tr></thead>
                        <tbody>
                        <?php foreach ($unidades as $indice => $unidad):
                            $ubicacionActual = $unidad['idAlmacen'] !== null
                                ? 'Almacén: ' . $unidad['nombreAlmacen']
                                : ($unidad['idInmueble'] !== null
                                    ? 'Inmueble: ' . $unidad['nombreInmueble']
                                    : 'Sin ubicación');
                            $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($unidad['fechaVencimiento'] ?? ''));
                            $vencimiento = $unidad['fechaVencimiento'] === null
                                ? ((int) $unidad['requiereVencimiento'] === 1 ? 'Sin fecha registrada' : 'No aplica')
                                : ($fecha === false ? (string) $unidad['fechaVencimiento'] : $fecha->format('d/m/Y'));
                            $registro = DateTimeImmutable::createFromFormat('Y-m-d H:i:s.u', (string) $unidad['fechaRegistro'])
                                ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $unidad['fechaRegistro']);
                        ?>
                            <tr class="fila-unidad">
                                <td><label class="unidad">
                                    <input type="checkbox" name="idUnidades[]" value="<?= $h($unidad['idUnidad']) ?>"
                                        <?= in_array((string) $unidad['idUnidad'], $seleccionUnidades, true) ? ' checked' : '' ?>>
                                    <span>Unidad <?= $h($indice + 1) ?></span>
                                </label></td>
                                <td><?= $h($ubicacionActual) ?></td>
                                <td><?= $h(gestaloEtiquetaEstadoUnidadInventario((string) $unidad['estado'])) ?></td>
                                <td><?= $h($vencimiento) ?></td>
                                <td><?= $h($registro === false ? $unidad['fechaRegistro'] : $registro->format('d/m/Y H:i')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (in_array($tipoMovimiento, ['traslado', 'asignacion_inmueble'], true)): ?>
                    <label for="destino">Ubicación de destino</label>
                    <select id="destino" name="destino" required>
                        <option value="">Selecciona un destino habilitado</option>
                        <?php if ($tipoMovimiento === 'traslado'): ?>
                            <?php foreach ($destinos['almacenes'] as $almacen): ?>
                                <option value="<?= $h('almacen:' . $almacen['idAlmacen']) ?>"
                                    <?= ($_POST['destino'] ?? '') === 'almacen:' . $almacen['idAlmacen'] ? ' selected' : '' ?>>
                                    <?= $h('Almacén: ' . $almacen['nombreAlmacen']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <?php foreach ($destinos['inmuebles'] as $inmueble): ?>
                            <option value="<?= $h('inmueble:' . $inmueble['idInmueble']) ?>"
                                <?= ($_POST['destino'] ?? '') === 'inmueble:' . $inmueble['idInmueble'] ? ' selected' : '' ?>>
                                <?= $h('Inmueble: ' . $inmueble['nombreInmueble']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <label for="motivoMovimiento">Motivo (opcional)</label>
                <textarea id="motivoMovimiento" name="motivo" maxlength="500"><?= $h($motivo) ?></textarea>
                <div class="acciones"><button type="submit">Continuar y revisar movimiento</button></div>
            </form>
        </section>
    <?php endif; ?>
    </div>
    <dialog class="dialogo-crear" id="dialogo-crear" aria-labelledby="titulo-dialogo-crear">
        <div class="dialogo-encabezado"><h2 id="titulo-dialogo-crear">Crear</h2><button type="button" id="cerrar-dialogo-crear" aria-label="Cerrar ventana">×</button></div>
        <iframe id="formulario-crear" title="Formulario de creación"></iframe>
    </dialog>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php if ($catalogoSeleccionJson !== null): ?>
<script type="application/json" id="catalogo-acciones"><?= $catalogoSeleccionJson ?></script>
<script>
(() => {
    const catalogo = JSON.parse(document.getElementById('catalogo-acciones').textContent);
    const categoria = document.getElementById('idCategoria');
    const articulo = document.getElementById('idArticulo');
    const tipo = document.getElementById('tipoMovimiento');
    const boton = document.getElementById('cargar-acciones');
    const resultado = document.getElementById('resultado-acciones');
    const ayuda = document.getElementById('ayuda-seleccion');
    const agregarOpcion = (select, valor, etiqueta) => {
        const opcion = document.createElement('option');
        opcion.value = valor;
        opcion.textContent = etiqueta;
        select.appendChild(opcion);
    };
    const actualizarAyuda = texto => {
        resultado.hidden = true;
        ayuda.hidden = false;
        ayuda.textContent = texto;
        boton.textContent = 'Cargar unidades disponibles';
        boton.disabled = !categoria.value || !articulo.value || !tipo.value;
    };
    boton.disabled = !categoria.value || !articulo.value || !tipo.value;
    boton.textContent = 'Cargar unidades disponibles';
    categoria.addEventListener('change', () => {
        articulo.replaceChildren();
        const articulos = catalogo.articulos.filter(item => item.categoria === categoria.value);
        agregarOpcion(articulo, '', categoria.value ? 'Selecciona un artículo' : 'Primero selecciona una categoría');
        articulos.forEach(item => agregarOpcion(articulo, item.id, item.etiqueta));
        articulo.disabled = !categoria.value;
        tipo.replaceChildren();
        agregarOpcion(tipo, '', 'Primero selecciona un artículo');
        tipo.disabled = true;
        actualizarAyuda(!categoria.value ? 'Selecciona una categoría.'
            : articulos.length ? 'Selecciona un artículo para ver sus operaciones.'
                : 'No hay artículos registrados en esta categoría. Puedes crear un artículo nuevo.');
    });
    articulo.addEventListener('change', () => {
        tipo.replaceChildren();
        const elegido = catalogo.articulos.find(item => item.id === articulo.value && item.categoria === categoria.value);
        agregarOpcion(tipo, '', elegido ? 'Selecciona una operación' : 'Primero selecciona un artículo');
        if (elegido) {
            Object.entries(catalogo.tipos[elegido.tipo]).forEach(([valor, etiqueta]) => agregarOpcion(tipo, valor, etiqueta));
        }
        tipo.disabled = !elegido;
        actualizarAyuda(elegido ? 'Selecciona una operación y carga las unidades disponibles.'
            : 'Selecciona un artículo para ver sus operaciones.');
    });
    tipo.addEventListener('change', () => {
        actualizarAyuda(tipo.value ? 'Carga las unidades disponibles para continuar.' : 'Selecciona una operación.');
    });
})();
</script>
<?php endif; ?>
<script>
(() => {
    const dialogo = document.getElementById('dialogo-crear');
    const marco = document.getElementById('formulario-crear');
    const titulo = document.getElementById('titulo-dialogo-crear');
    let tipoAbierto = '';
    document.querySelectorAll('[data-crear]').forEach(enlace => {
        enlace.addEventListener('click', evento => {
            if (typeof dialogo.showModal !== 'function') return;
            evento.preventDefault();
            tipoAbierto = enlace.dataset.crear;
            titulo.textContent = tipoAbierto === 'categoria' ? 'Crear categoría' : 'Crear artículo';
            marco.title = titulo.textContent;
            const destino = new URL(enlace.href, window.location.href);
            destino.searchParams.set('popup', 'acciones');
            const categoria = document.getElementById('idCategoria').value;
            if (tipoAbierto === 'articulo' && categoria) destino.searchParams.set('idCategoria', categoria);
            marco.src = destino.href;
            dialogo.showModal();
        });
    });
    document.getElementById('cerrar-dialogo-crear').addEventListener('click', () => dialogo.close());
    dialogo.addEventListener('close', () => {
        marco.removeAttribute('src');
        tipoAbierto = '';
    });
    window.addEventListener('message', evento => {
        if (evento.origin !== window.location.origin || evento.source !== marco.contentWindow
            || !evento.data || evento.data.empresa !== <?= $idEmpresa ?>) return;
        if (evento.data.tipo === 'gestalo-popup-cancelar') {
            dialogo.close();
            return;
        }
        if (evento.data.tipo !== 'gestalo-popup-creado'
            || !Number.isSafeInteger(evento.data.categoria) || evento.data.categoria < 1
            || (tipoAbierto === 'articulo' && (!Number.isSafeInteger(evento.data.articulo) || evento.data.articulo < 1))
            || (tipoAbierto !== 'articulo' && tipoAbierto !== 'categoria')) return;
        const destino = new URL(window.location.href);
        destino.searchParams.set('idCategoria', String(evento.data.categoria));
        destino.searchParams.delete('idArticulo');
        destino.searchParams.delete('tipoMovimiento');
        if (tipoAbierto === 'articulo') destino.searchParams.set('idArticulo', String(evento.data.articulo));
        window.location.assign(destino.href);
    });
})();
</script>
</body>
</html>
