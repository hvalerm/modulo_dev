<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/compras.php';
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
$confirmacion = gestaloLeerDecision('inventario_compra', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_compra_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_compra_mensaje'][$idEmpresa]);
$parametrosBase = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosBase['embed'] = '1';
}
$modo = $_GET['modo'] ?? 'listar';
if (!is_string($modo) || !in_array($modo, ['listar', 'crear', 'editar', 'detalle'], true)) {
    http_response_code(400);
    $modo = 'listar';
    $error = 'La página solicitada no está disponible.';
}
$idCompraEntrada = $_GET['idCompra'] ?? null;
$idCompraVista = filter_var(
    $idCompraEntrada,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$idCompraVista = $idCompraVista === false ? null : $idCompraVista;
if ($idCompraEntrada !== null && $idCompraVista === null) {
    http_response_code(400);
    $error = 'El identificador de compra no es válido.';
}
if (in_array($modo, ['detalle', 'editar'], true) && $idCompraVista === null) {
    http_response_code(400);
    $error = 'Selecciona una compra válida.';
}
$datosFormulario = [
    'idProveedor' => '',
    'idAlmacenDestino' => '',
    'fechaCompra' => date('Y-m-d'),
    'moneda' => 'PEN',
    'observaciones' => '',
    'lineas' => [[
        'idDetalleCompra' => '',
        'idArticulo' => '',
        'cantidadSolicitada' => '1',
        'costoUnitario' => '0.00',
        'fechaVencimiento' => '',
    ]],
];
$compra = null;
$listado = ['compras' => [], 'pagina' => 1, 'paginas' => 1, 'total' => 0];
$proveedores = [];
$almacenes = [];
$articulos = [];
$recepciones = [];
$unidadesCompra = [
    'total' => 0,
    'disponibles' => 0,
    'noDisponibles' => 0,
    'sustitucionesNecesarias' => 0,
    'sustitucionesDisponibles' => 0,
    'faltantesSustitucion' => 0,
];
$filtros = ['buscar' => '', 'estado' => '', 'pagina' => 1];
$pdo = null;

try {
    if (!cuentaPuedeAdministrarConfirmacionesGestalo(getPDO(), $idCuenta, $idEmpresa)) {
        http_response_code(403);
        exit('Solo Administrador y Anfitrión pueden gestionar compras y recepciones.');
    }
    $pdo = getGestaloPDO();
    if ($metodo === 'GET' && $modo === 'crear') {
        $datosFormulario['moneda'] = gestaloMonedaPreferida($pdo, $idEmpresa) ?? $datosFormulario['moneda'];
    }
    $proveedores = gestaloListarProveedores($pdo, $idEmpresa);
    $almacenes = gestaloListarAlmacenesCompra($pdo, $idEmpresa);
    $articulos = gestaloListarArticulos($pdo, $idEmpresa);

    if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (gestaloConfirmarProcesamiento(
            $confirmacion,
            $pdo,
            'inventario_compra',
            $idEmpresa,
            (string) $empresa['nombre_empresa']
        )) {
            $resultado = gestaloProcesarCompra(
                $pdo,
                $idEmpresa,
                $idCuenta,
                $confirmacion,
                (string) $empresa['nombre_empresa']
            );
            $operacion = (string) ($resultado['operacion'] ?? '');
            $idCompraProcesada = (int) ($resultado['idCompra'] ?? 0);
            $mensaje = match ($operacion) {
                'crear' => 'La compra en preparación se guardó correctamente.',
                'editar' => 'Los cambios de la compra en preparación se guardaron correctamente.',
                'ordenar' => 'La compra quedó ordenada y ya puede recibirse.',
                'cancelar' => ($confirmacion['datos']['manejoRecibido'] ?? 'conservar') === 'devolver'
                    ? 'La compra se canceló y se registró la devolución de las unidades recibidas.'
                    : 'La compra se canceló. Las unidades ya recibidas se conservaron en el inventario.',
                'recibir' => 'Se recibieron ' . (int) $resultado['cantidad'] . ' unidades de la compra.'
                    . (!empty($resultado['compraCompleta'])
                        ? ' La compra quedó recibida.'
                        : ' La compra conserva unidades pendientes.'),
                default => 'La compra se procesó correctamente.',
            };
            if (!empty($resultado['sinCambios'])) {
                $mensaje = 'No había cambios nuevos que guardar.';
            }
            $_SESSION['gestalo_compra_mensaje'][$idEmpresa] = $mensaje;
            $destino = 'comprasrecepcion.php?' . http_build_query(
                $parametrosBase + ($idCompraProcesada > 0
                    ? ['modo' => 'detalle', 'idCompra' => $idCompraProcesada]
                    : [])
            );
            header('Location: ' . $destino, true, 303);
            exit;
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo gestionar la compra: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o procesar la compra. Inténtalo más tarde.';
}

if ($error !== '') {
    $confirmacion['pendiente'] = null;
}

if ($metodo === 'POST' && isset($_POST['operacion'])
    && in_array($_POST['operacion'], ['crear', 'editar'], true)) {
    foreach (['idProveedor', 'idAlmacenDestino', 'fechaCompra', 'moneda', 'observaciones'] as $campo) {
        if (is_string($_POST[$campo] ?? null)) {
            $datosFormulario[$campo] = $_POST[$campo];
        }
    }
    if (is_array($_POST['lineas'] ?? null)) {
        $datosFormulario['lineas'] = $_POST['lineas'];
    }
}

if ($pdo instanceof PDO && in_array($modo, ['detalle', 'editar'], true) && $idCompraVista !== null) {
    try {
        $compra = gestaloBuscarCompra($pdo, $idEmpresa, $idCompraVista);
        if ($compra === null) {
            http_response_code(404);
            $error = 'La compra solicitada no existe o no pertenece a esta empresa.';
        } elseif ($modo === 'editar') {
            if ($compra['estado'] !== 'borrador') {
                throw new DomainException('Solo se pueden editar compras que sigan en preparación.');
            }
            if (!($metodo === 'POST' && $error !== '' && ($_POST['operacion'] ?? null) === 'editar')) {
                $datosFormulario = gestaloCompraDatosFormulario($compra);
            }
        } else {
            if ($compra['estado'] === 'ordenada') {
                $recepciones = array_values(array_filter(
                    gestaloListarRecepcionesPendientes($pdo, $idEmpresa),
                    static fn(array $linea): bool => (int) $linea['idCompra'] === (int) $idCompraVista
                ));
            }
            if (in_array($compra['estado'], ['ordenada', 'recibida'], true)) {
                $unidadesCompra = gestaloResumenUnidadesCompra($pdo, $idEmpresa, $idCompraVista, $compra);
            }
        }
    } catch (DomainException $e) {
        http_response_code(409);
        $error = $e->getMessage();
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo cargar el detalle de compra: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cargar el detalle de compra. Inténtalo más tarde.';
    }
}

if ($pdo instanceof PDO && $modo === 'listar' && $error === '') {
    $buscar = $_GET['buscar'] ?? '';
    $estadoFiltro = $_GET['estado'] ?? '';
    $paginaFiltro = filter_var($_GET['pagina'] ?? '1', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if (!is_string($buscar) || !is_string($estadoFiltro) || $paginaFiltro === false) {
        http_response_code(400);
        $error = 'Los filtros de compras no son válidos.';
    } else {
        $filtros = ['buscar' => trim($buscar), 'estado' => $estadoFiltro, 'pagina' => $paginaFiltro];
        try {
            $listado = gestaloListarCompras(
                $pdo,
                $idEmpresa,
                $filtros['buscar'],
                $filtros['estado'],
                $filtros['pagina']
            );
            $filtros['pagina'] = $listado['pagina'];
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudieron listar las compras: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudieron cargar las compras. Inténtalo más tarde.';
        }
    }
}

$monedas = [];
try {
    $monedas = gestaloMonedas();
} catch (RuntimeException $e) {
    if ($error === '') {
        http_response_code(503);
        $error = $e->getMessage();
    }
}
$monedaPredeterminada = isset($monedas['PEN']) ? 'PEN' : (string) array_key_first($monedas);
if ($modo === 'crear' && $datosFormulario['moneda'] === 'PEN' && !isset($monedas['PEN'])) {
    $datosFormulario['moneda'] = $monedaPredeterminada;
}
$parametrosLista = $parametrosBase + [
    'buscar' => $filtros['buscar'],
    'estado' => $filtros['estado'],
    'pagina' => $filtros['pagina'],
];
$parametrosListar = $parametrosBase + ['modo' => 'listar'];
$parametrosCrear = $parametrosBase + ['modo' => 'crear'];
$parametrosDetalle = $parametrosBase + ['modo' => 'detalle', 'idCompra' => $idCompraVista ?? ''];
$parametrosEditar = $parametrosBase + ['modo' => 'editar', 'idCompra' => $idCompraVista ?? ''];
$lineasFormulario = is_array($datosFormulario['lineas'] ?? null) ? $datosFormulario['lineas'] : [];
if ($lineasFormulario === []) {
    $lineasFormulario = [[
        'idDetalleCompra' => '',
        'idArticulo' => '',
        'cantidadSolicitada' => '1',
        'costoUnitario' => '0.00',
        'fechaVencimiento' => '',
    ]];
}
$totalRecibido = $compra === null ? 0
    : array_sum(array_column($compra['lineas'], 'cantidadRecibida'));
$totalSolicitado = $compra === null ? 0
    : array_sum(array_column($compra['lineas'], 'cantidadSolicitada'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Compras | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1200px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .nota, small { color: #425563; }
        .filtros, .formulario { display: grid; gap: 14px; margin: 22px 0; }
        .filtros { grid-template-columns: minmax(200px, 2fr) minmax(160px, 1fr) auto; align-items: end; }
        .campos-compra { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .linea-compra { display: grid; grid-template-columns: minmax(180px, 2fr) minmax(100px, .7fr) minmax(130px, 1fr) minmax(150px, 1fr); gap: 12px; align-items: end; margin: 12px 0; padding: 14px; border: 1px solid #d8e0e5; border-radius: 8px; }
        label { display: block; font-weight: 600; }
        input, select, textarea { width: 100%; margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="search"] { border-style: dotted; }
        textarea { min-height: 90px; resize: vertical; }
        button, .boton { display: inline-block; padding: 10px 14px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .boton-enlace { padding: 9px 13px; border: 1px solid #97b7c6; background: #f0f7fa; color: #17536c; }
        .boton-enlace:hover { background: #dceef5; border-color: #236d8e; }
        .boton-enlace:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .selector-proveedor { min-width: 0; }
        .selector-proveedor-fila { display: flex; gap: 8px; align-items: end; }
        .selector-proveedor-fila select { min-width: 0; flex: 1; }
        .crear-proveedor { display: inline-flex; flex: 0 0 43px; width: 43px; height: 43px; align-items: center; justify-content: center; border: 1px solid #176283; border-radius: 8px; background: #e8f4f9; color: #17536c; font-size: 1.65rem; line-height: 1; font-weight: 600; text-decoration: none; }
        .crear-proveedor:hover { background: #d3ebf5; }
        .crear-proveedor:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .dialogo-proveedor { width: min(760px, calc(100% - 24px)); max-width: none; height: min(800px, calc(100dvh - 24px)); max-height: none; padding: 0; border: 0; border-radius: 12px; box-shadow: 0 16px 48px #102d3b66; }
        .dialogo-proveedor::backdrop { background: #102d3bb3; }
        .dialogo-proveedor-encabezado { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border-bottom: 1px solid #d8e0e5; }
        .dialogo-proveedor-encabezado h2 { margin: 0; font-size: 1.1rem; }
        .dialogo-proveedor-encabezado button { padding: 5px 10px; background: #e8f0f3; color: #244b5d; font-size: 1.25rem; }
        .dialogo-proveedor iframe { display: block; width: 100%; height: calc(100% - 58px); border: 0; }
        button:disabled { opacity: .55; cursor: not-allowed; }
        .secundario { background: #596c77; }
        .peligro { background: #a52b2b; }
        .bloque { margin-top: 24px; padding: 18px; border: 1px solid #d8e0e5; border-radius: 9px; }
        .actividad { margin: 0; padding-left: 22px; }
        .actividad li { margin: 10px 0; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 11px; border-bottom: 1px solid #d8e0e5; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; }
        .acciones { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 18px; }
        .aviso, .vacio { padding: 13px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .vacio { background: #f3f6f8; }
        .estado { font-weight: 700; }
        .paginacion { display: flex; gap: 10px; align-items: center; justify-content: center; margin-top: 18px; }
        .quitar { display: flex; gap: 8px; align-items: center; margin-top: 10px; font-weight: 400; }
        .quitar input { width: auto; margin: 0; }
        @media (max-width: 800px) {
            body { padding: 12px; } main { padding: 20px; }
            .filtros, .campos-compra, .linea-compra { grid-template-columns: 1fr; }
        }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Inventario</p>
    <h1>Compras</h1>
    <p class="empresa">Gestionando compras para <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p class="nota">Prepara y revisa tus compras antes de ordenarlas. Después puedes registrar aquí las recepciones parciales. Ordenar una compra habilita su recepción; las existencias solo se crean al recibir unidades.</p>
    <?php if ($mensaje !== ''): ?><p role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p class="acciones">
        <a class="boton" href="comprasrecepcion.php?<?= $h(http_build_query($parametrosListar)) ?>">Ver compras</a>
        <a class="boton" href="comprasrecepcion.php?<?= $h(http_build_query($parametrosCrear)) ?>">Registrar compra</a>
        <a class="boton boton-enlace" href="../Situacion/situacion.php?<?= $h(http_build_query($parametrosBase)) ?>">Situación del inventario</a>
        <a class="boton boton-enlace" href="../RegistrarMovimiento/registrarmovimiento.php?<?= $h(http_build_query($parametrosBase)) ?>">Acciones</a>
    </p>

    <?php if ($modo === 'crear' || $modo === 'editar'): ?>
        <section class="bloque">
            <h2><?= $modo === 'crear' ? 'Nueva compra en preparación' : 'Editar compra en preparación' ?></h2>
            <p class="nota">La compra en preparación no afecta las existencias. Puedes corregir sus datos y artículos hasta ordenarla. Los artículos que requieren vencimiento deben incluirlo antes de guardar.</p>
            <?php if ($modo === 'editar' && $compra !== null): ?>
                <p>Compra <?= $h($compra['idCompra']) ?> · Estado: <span class="estado">En preparación</span></p>
            <?php endif; ?>
            <form method="post" action="?<?= $h(http_build_query($modo === 'editar' ? $parametrosEditar : $parametrosCrear)) ?>" class="formulario">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="operacion" value="<?= $modo === 'crear' ? 'crear' : 'editar' ?>">
                <?php if ($modo === 'editar'): ?><input type="hidden" name="idCompra" value="<?= $h($idCompraVista) ?>"><?php endif; ?>
                <div class="campos-compra">
                    <div class="selector-proveedor">
                        <label for="idProveedor">Proveedor</label>
                        <div class="selector-proveedor-fila">
                        <select id="idProveedor" name="idProveedor" required>
                            <option value="">Selecciona un proveedor</option>
                            <?php foreach ($proveedores as $proveedor): ?>
                                <option value="<?= $h($proveedor['idProveedor']) ?>"<?= (string) $proveedor['idProveedor'] === (string) $datosFormulario['idProveedor'] ? ' selected' : '' ?>>
                                    <?= $h($proveedor['nombreProveedor'] . ((int) $proveedor['habilitado'] === 1 ? '' : ' — Inhabilitado')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <a class="crear-proveedor" id="crear-proveedor" aria-label="Crear proveedor" title="Crear proveedor" target="_blank" rel="noopener" href="../../Configuracion/Inventario/Proveedores/Crear/crear.php?<?= $h(http_build_query($parametrosBase)) ?>">+</a>
                        </div>
                        <p id="estado-proveedor" class="nota" role="status"></p>
                        <noscript><small>La creación se abrirá en otra pestaña. Para actualizar la lista tendrás que recargar esta página; antes guarda los datos de la compra.</small></noscript>
                    </div>
                    <label for="idAlmacenDestino">Almacén de destino
                        <select id="idAlmacenDestino" name="idAlmacenDestino" required>
                            <option value="">Selecciona un almacén</option>
                            <?php foreach ($almacenes as $almacen): ?>
                                <option value="<?= $h($almacen['idAlmacen']) ?>"<?= (string) $almacen['idAlmacen'] === (string) $datosFormulario['idAlmacenDestino'] ? ' selected' : ((int) $almacen['admiteRecepcionCompra'] === 1 ? '' : ' disabled') ?>>
                                    <?= $h($almacen['nombreAlmacen'] . ((int) $almacen['admiteRecepcionCompra'] === 1 ? '' : ' — No admite recepción')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label for="fechaCompra">Fecha de compra
                        <input id="fechaCompra" name="fechaCompra" type="date" min="1000-01-01" value="<?= $h($datosFormulario['fechaCompra']) ?>" required>
                    </label>
                    <label for="moneda">Moneda
                        <select id="moneda" name="moneda" required>
                            <option value="">Selecciona una moneda</option>
                            <?php foreach ($monedas as $codigo => $moneda): ?>
                                <option value="<?= $h($codigo) ?>"<?= $codigo === $datosFormulario['moneda'] ? ' selected' : '' ?>>
                                    <?= $h($codigo . ' — ' . ($moneda['simbolo'] ?? $codigo)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div>
                    <h3>Artículos de la compra</h3>
                    <p class="nota">Puedes repetir un artículo en varias líneas si cambia su costo o vencimiento.</p>
                    <div id="lineas-compra">
                        <?php foreach ($lineasFormulario as $indice => $linea):
                            if (!is_array($linea)) {
                                continue;
                            }
                            $idDetalle = is_string($linea['idDetalleCompra'] ?? null)
                                ? $linea['idDetalleCompra'] : '';
                            $idArticuloLinea = is_string($linea['idArticulo'] ?? null)
                                ? $linea['idArticulo'] : '';
                            $cantidadLinea = is_string($linea['cantidadSolicitada'] ?? null)
                                ? $linea['cantidadSolicitada'] : '1';
                            $costoLinea = is_string($linea['costoUnitario'] ?? null)
                                ? $linea['costoUnitario'] : '0.00';
                            $vencimientoLinea = is_string($linea['fechaVencimiento'] ?? null)
                                ? $linea['fechaVencimiento'] : '';
                            $quitarLinea = ($linea['eliminar'] ?? '') === '1';
                        ?>
                            <fieldset class="linea-compra">
                                <?php if ($idDetalle !== ''): ?><input type="hidden" name="lineas[<?= $h($indice) ?>][idDetalleCompra]" value="<?= $h($idDetalle) ?>"><?php endif; ?>
                                <label for="articulo-<?= $h($indice) ?>">Artículo
                                    <select id="articulo-<?= $h($indice) ?>" name="lineas[<?= $h($indice) ?>][idArticulo]"<?= $quitarLinea ? ' disabled' : '' ?>>
                                        <option value="">Selecciona un artículo</option>
                                        <?php foreach ($articulos as $articulo): ?>
                                            <option value="<?= $h($articulo['idArticulo']) ?>"<?= (string) $articulo['idArticulo'] === $idArticuloLinea ? ' selected' : '' ?>>
                                                <?= $h($articulo['nombreArticulo'] . ' — ' . $articulo['nombreCategoria']
                                                    . ((int) $articulo['habilitado'] === 1 && (int) $articulo['categoriaHabilitada'] === 1
                                                        ? '' : ' — Inhabilitado')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label for="cantidad-<?= $h($indice) ?>">Cantidad
                                    <input id="cantidad-<?= $h($indice) ?>" name="lineas[<?= $h($indice) ?>][cantidadSolicitada]"
                                        type="number" min="1" max="4294967295" step="1" value="<?= $h($cantidadLinea) ?>"<?= $quitarLinea ? ' disabled' : '' ?>>
                                </label>
                                <label for="costo-<?= $h($indice) ?>">Costo unitario
                                    <input id="costo-<?= $h($indice) ?>" name="lineas[<?= $h($indice) ?>][costoUnitario]"
                                        type="number" min="0" max="99999999999.99" step="0.01" value="<?= $h($costoLinea) ?>"<?= $quitarLinea ? ' disabled' : '' ?>>
                                </label>
                                <label for="vencimiento-<?= $h($indice) ?>">Vencimiento (si aplica)
                                    <input id="vencimiento-<?= $h($indice) ?>" name="lineas[<?= $h($indice) ?>][fechaVencimiento]"
                                        type="date" min="1000-01-01" value="<?= $h($vencimientoLinea) ?>"<?= $quitarLinea ? ' disabled' : '' ?>>
                                </label>
                                <?php if ($idDetalle !== ''): ?>
                                    <label class="quitar"><input type="checkbox" name="lineas[<?= $h($indice) ?>][eliminar]" value="1"<?= $quitarLinea ? ' checked' : '' ?>>
                                        Quitar esta línea de la compra</label>
                                <?php endif; ?>
                            </fieldset>
                        <?php endforeach; ?>
                    </div>
                    <button class="secundario" type="button" id="agregar-linea">Añadir otra línea</button>
                </div>
                <label for="observaciones">Observaciones (opcional)
                    <textarea id="observaciones" name="observaciones" maxlength="1000"><?= $h($datosFormulario['observaciones']) ?></textarea>
                </label>
                <div class="acciones">
                    <button type="submit"><?= $modo === 'crear' ? 'Guardar compra en preparación' : 'Guardar cambios' ?></button>
                    <a class="boton secundario" href="comprasrecepcion.php?<?= $h(http_build_query($modo === 'editar' ? $parametrosDetalle : $parametrosListar)) ?>">Cancelar</a>
                </div>
            </form>
            <dialog class="dialogo-proveedor" id="dialogo-proveedor" aria-labelledby="titulo-dialogo-proveedor" data-empresa="<?= $h($idEmpresa) ?>">
                <div class="dialogo-proveedor-encabezado"><h2 id="titulo-dialogo-proveedor">Crear proveedor</h2><button type="button" id="cerrar-dialogo-proveedor" aria-label="Cerrar ventana">×</button></div>
                <iframe id="formulario-proveedor" title="Formulario para crear proveedor"></iframe>
            </dialog>
            <script>
            (() => {
                const enlace = document.getElementById('crear-proveedor');
                const dialogo = document.getElementById('dialogo-proveedor');
                const marco = document.getElementById('formulario-proveedor');
                const selector = document.getElementById('idProveedor');
                const estado = document.getElementById('estado-proveedor');
                enlace.addEventListener('click', evento => {
                    if (typeof dialogo.showModal !== 'function' || typeof window.crypto?.getRandomValues !== 'function') {
                        estado.textContent = 'Se abrirá otra pestaña. Para actualizar los proveedores tendrás que recargar la compra; guarda antes sus datos.';
                        return;
                    }
                    evento.preventDefault();
                    const destino = new URL(enlace.href, window.location.href);
                    destino.searchParams.set('popup', 'compras');
                    const flujo = Array.from(window.crypto.getRandomValues(new Uint8Array(16)),
                        byte => byte.toString(16).padStart(2, '0')).join('');
                    destino.searchParams.set('flujo', flujo);
                    marco.src = destino.href;
                    dialogo.showModal();
                });
                document.getElementById('cerrar-dialogo-proveedor').addEventListener('click', () => dialogo.close());
                dialogo.addEventListener('close', () => marco.removeAttribute('src'));
                window.addEventListener('message', evento => {
                    if (evento.origin !== window.location.origin || evento.source !== marco.contentWindow
                        || !evento.data || String(evento.data.empresa) !== dialogo.dataset.empresa) return;
                    if (evento.data.tipo === 'gestalo-proveedor-cancelar') {
                        dialogo.close();
                        return;
                    }
                    if (evento.data.tipo !== 'gestalo-proveedor-creado'
                        || !Number.isSafeInteger(evento.data.id) || evento.data.id < 1
                        || typeof evento.data.nombre !== 'string' || !evento.data.nombre.trim()) return;
                    const valor = String(evento.data.id);
                    let opcion = Array.from(selector.options).find(item => item.value === valor);
                    if (!opcion) {
                        opcion = document.createElement('option');
                        opcion.value = valor;
                        selector.appendChild(opcion);
                    }
                    opcion.textContent = evento.data.nombre;
                    selector.value = valor;
                    estado.textContent = 'Proveedor creado y seleccionado. Los datos de la compra se conservan.';
                    dialogo.close();
                });
            })();
            </script>
            <template id="plantilla-linea">
                <fieldset class="linea-compra">
                    <label for="articulo-__indice__">Artículo
                        <select id="articulo-__indice__" name="lineas[__indice__][idArticulo]">
                            <option value="">Selecciona un artículo</option>
                            <?php foreach ($articulos as $articulo): ?>
                                <option value="<?= $h($articulo['idArticulo']) ?>">
                                    <?= $h($articulo['nombreArticulo'] . ' — ' . $articulo['nombreCategoria']
                                        . ((int) $articulo['habilitado'] === 1 && (int) $articulo['categoriaHabilitada'] === 1
                                            ? '' : ' — Inhabilitado')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label for="cantidad-__indice__">Cantidad
                        <input id="cantidad-__indice__" name="lineas[__indice__][cantidadSolicitada]" type="number" min="1" max="4294967295" step="1" value="">
                    </label>
                    <label for="costo-__indice__">Costo unitario
                        <input id="costo-__indice__" name="lineas[__indice__][costoUnitario]" type="number" min="0" max="99999999999.99" step="0.01" value="">
                    </label>
                    <label for="vencimiento-__indice__">Vencimiento (si aplica)
                        <input id="vencimiento-__indice__" name="lineas[__indice__][fechaVencimiento]" type="date" min="1000-01-01">
                    </label>
                </fieldset>
            </template>
            <script>
                const contenedorLineas = document.getElementById('lineas-compra');
                const plantillaLinea = document.getElementById('plantilla-linea');
                document.getElementById('agregar-linea')?.addEventListener('click', () => {
                    const indice = Date.now().toString() + Math.random().toString(16).slice(2);
                    contenedorLineas.insertAdjacentHTML('beforeend', plantillaLinea.innerHTML.replaceAll('__indice__', indice));
                });
            </script>
        </section>

    <?php elseif ($modo === 'detalle' && $compra !== null): ?>
        <section class="bloque">
            <h2>Compra <?= $h($compra['idCompra']) ?></h2>
            <p>Estado: <span class="estado"><?= $h(match ($compra['estado']) {
                'borrador' => 'En preparación',
                'ordenada' => 'Ordenada',
                'recibida' => 'Recibida',
                'cancelada' => 'Cancelada',
            }) ?></span></p>
            <p><strong>Proveedor:</strong> <?= $h($compra['nombreProveedor']) ?></p>
            <p><strong>Almacén de destino:</strong> <?= $h($compra['nombreAlmacen']) ?></p>
            <p><strong>Fecha:</strong> <?= $h($compra['fechaCompra']) ?> · <strong>Moneda:</strong> <?= $h($compra['moneda']) ?></p>
            <?php if ($compra['observaciones'] !== ''): ?><p><strong>Observaciones:</strong> <?= $h($compra['observaciones']) ?></p><?php endif; ?>
            <?php if ($compra['lineas'] === []): ?>
                <p class="vacio">Esta compra aún no tiene artículos. Añade al menos una línea antes de ordenarla.</p>
            <?php else: ?>
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Artículo</th><th>Solicitadas</th><th>Recibidas</th><th>En almacén</th><th>Devueltas</th><th>Costo unitario</th><th>Vencimiento</th></tr></thead>
                        <tbody>
                        <?php foreach ($compra['lineas'] as $linea): ?>
                            <tr>
                                <td><?= $h($linea['nombreArticulo']) ?></td>
                                <td><?= $h($linea['cantidadSolicitada']) ?></td>
                                <td><?= $h($linea['cantidadRecibida']) ?></td>
                                <td><?= $h($linea['cantidadEnAlmacen']) ?></td>
                                <td><?= $h($linea['cantidadDevuelta']) ?></td>
                                <td><?= $h($compra['moneda'] . ' ' . $linea['costoUnitario']) ?></td>
                                <td><?= $linea['fechaVencimiento'] === null ? 'No indicado' : $h($linea['fechaVencimiento']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <p><strong>Progreso:</strong> <?= $h($totalRecibido) ?> de <?= $h($totalSolicitado) ?> unidades recibidas.</p>
            <section class="bloque" aria-labelledby="actividad-compra">
                <h3 id="actividad-compra">Actividad y responsables</h3>
                <?php if ($compra['eventos'] === []): ?>
                    <p class="nota">No hay eventos de actividad. Las compras anteriores a la activación del registro pueden no tener responsables guardados.</p>
                <?php else: ?>
                    <ol class="actividad">
                        <?php foreach ($compra['eventos'] as $evento):
                            $fechaEvento = (string) $evento['fechaEvento'];
                            $nombreActor = trim((string) ($evento['nombreCuenta'] ?? ''));
                            $correoActor = (string) ($evento['correoCuenta'] ?? '');
                        ?>
                            <li>
                                <time datetime="<?= $h(str_replace(' ', 'T', $fechaEvento) . 'Z') ?>">
                                    <?= $h($fechaEvento) ?> UTC
                                </time>
                                · <strong><?= $h(gestaloEtiquetaEventoCompra((string) $evento['tipoEvento'])) ?></strong>
                                · <?= $h($nombreActor !== '' ? $nombreActor : 'Cuenta #' . (int) $evento['idCuentaActor']) ?>
                                <?php if ($correoActor !== ''): ?> (<?= $h($correoActor) ?>)<?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>

            <?php if ($compra['estado'] === 'borrador'): ?>
                <div class="acciones">
                    <a class="boton" href="comprasrecepcion.php?<?= $h(http_build_query($parametrosEditar)) ?>">Editar compra</a>
                    <?php if ($compra['lineas'] !== []): ?>
                        <form method="post" action="?<?= $h(http_build_query($parametrosDetalle)) ?>">
                            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="operacion" value="ordenar">
                            <input type="hidden" name="idCompra" value="<?= $h($compra['idCompra']) ?>">
                            <button type="submit">Ordenar compra</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="?<?= $h(http_build_query($parametrosDetalle)) ?>">
                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="operacion" value="cancelar">
                        <input type="hidden" name="idCompra" value="<?= $h($compra['idCompra']) ?>">
                        <button class="peligro" type="submit">Cancelar compra</button>
                    </form>
                </div>

            <?php elseif (in_array($compra['estado'], ['ordenada', 'recibida'], true)): ?>
                <?php if ($compra['estado'] === 'ordenada'): ?>
                <section class="bloque">
                    <h3>Registrar recepción</h3>
                    <p class="nota">Puedes recibir una parte ahora y completar el resto después. Cada recepción suma unidades al almacén de destino.</p>
                    <?php if ($recepciones === []): ?>
                        <p class="vacio">No quedan unidades pendientes. La compra se marcará como recibida al completar sus líneas.</p>
                    <?php else: ?>
                        <?php foreach ($recepciones as $linea):
                            $pendientes = (int) $linea['cantidadSolicitada'] - (int) $linea['cantidadRecibida'];
                            $maxRecepcion = min(GESTALO_MAX_UNIDADES_MOVIMIENTO, $pendientes);
                            $bloqueada = (int) $linea['admiteRecepcionCompra'] !== 1
                                || ((int) $linea['requiereVencimiento'] === 1 && $linea['fechaVencimiento'] === null);
                        ?>
                            <form method="post" action="?<?= $h(http_build_query($parametrosDetalle)) ?>" class="formulario">
                                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="operacion" value="recibir">
                                <input type="hidden" name="tipoMovimiento" value="recepcion">
                                <input type="hidden" name="idDetalleCompra" value="<?= $h($linea['idDetalleCompra']) ?>">
                                <p><strong><?= $h($linea['nombreArticulo']) ?></strong> · Pendientes: <?= $h($pendientes) ?>
                                    · Almacén: <?= $h($linea['nombreAlmacen']) ?></p>
                                <?php if ($bloqueada): ?>
                                    <p class="aviso error" role="alert">
                                        <?= (int) $linea['almacenHabilitado'] !== 1
                                            ? 'Habilita el almacén de destino para registrar la recepción.'
                                            : ((int) $linea['admiteRecepcionCompra'] !== 1
                                                ? 'No se puede recibir en un inmueble eliminado.'
                                                : 'Esta línea no tiene el vencimiento requerido por el artículo.') ?>
                                    </p>
                                <?php else: ?>
                                    <label for="cantidad-<?= $h($linea['idDetalleCompra']) ?>">Cantidad por recibir
                                        <input id="cantidad-<?= $h($linea['idDetalleCompra']) ?>" name="cantidad" type="number"
                                            min="1" max="<?= $h($maxRecepcion) ?>" step="1" value="<?= $h(min(1, $maxRecepcion)) ?>" required>
                                    </label>
                                    <label for="motivo-<?= $h($linea['idDetalleCompra']) ?>">Nota para esta recepción (opcional)
                                        <input id="motivo-<?= $h($linea['idDetalleCompra']) ?>" name="motivo" maxlength="500">
                                    </label>
                                    <button type="submit">Revisar recepción</button>
                                <?php endif; ?>
                            </form>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
                <section class="bloque">
                    <h3>Cancelar compra</h3>
                    <?php if ($totalRecibido > 0): ?>
                        <p>Hay <?= $h($totalRecibido) ?> unidades recibidas. Elige si se conservan en inventario o se devuelven al proveedor.</p>
                        <?php if ($unidadesCompra['noDisponibles'] > 0): ?>
                            <?php if ($unidadesCompra['faltantesSustitucion'] === 0): ?>
                                <p class="aviso error" role="alert">
                                    <?= $h($unidadesCompra['noDisponibles']) ?>
                                    <?= $unidadesCompra['noDisponibles'] === 1
                                        ? 'unidad de esta compra ya no está disponible'
                                        : 'unidades de esta compra ya no están disponibles' ?>.
                                    Puedes completar la devolución descontando
                                    <?= $h($unidadesCompra['sustitucionesNecesarias']) ?>
                                    <?= $unidadesCompra['sustitucionesNecesarias'] === 1 ? 'unidad' : 'unidades' ?>
                                    del mismo artículo existentes en cualquier almacén de la empresa. Se pedirá confirmación
                                    obligatoria antes de descontarlas.
                                </p>
                            <?php else: ?>
                                <p class="aviso error" role="alert">
                                    No hay existencias suficientes del mismo artículo para completar la devolución:
                                    se necesitan <?= $h($unidadesCompra['sustitucionesNecesarias']) ?>
                                    <?= $unidadesCompra['sustitucionesNecesarias'] === 1 ? 'unidad sustituta' : 'unidades sustitutas' ?>,
                                    hay <?= $h($unidadesCompra['sustitucionesDisponibles']) ?>
                                    <?= $unidadesCompra['sustitucionesDisponibles'] === 1 ? 'disponible' : 'disponibles' ?>
                                    y faltan <?= $h($unidadesCompra['faltantesSustitucion']) ?>
                                    <?= $unidadesCompra['faltantesSustitucion'] === 1 ? 'unidad' : 'unidades' ?>.
                                    Puedes cancelar conservando las unidades.
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <p>Esta compra aún no tiene unidades recibidas; cancelar no cambia las existencias.</p>
                    <?php endif; ?>
                    <?php if ($compra['estado'] === 'recibida'): ?>
                        <p class="nota">La recepción fue completada. Si alguna unidad original ya no está disponible, la devolución puede usar unidades existentes del mismo artículo en cualquier almacén de la empresa; ese descuento siempre requiere confirmación.</p>
                    <?php endif; ?>
                    <form method="post" action="?<?= $h(http_build_query($parametrosDetalle)) ?>" class="formulario">
                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="operacion" value="cancelar">
                        <input type="hidden" name="idCompra" value="<?= $h($compra['idCompra']) ?>">
                        <?php if ($totalRecibido > 0): ?>
                            <label for="manejoRecibido">Unidades ya recibidas
                                <select id="manejoRecibido" name="manejoRecibido" required>
                                    <option value="" selected disabled>Elige una opción</option>
                                    <option value="conservar">Conservar en inventario</option>
                                    <option value="devolver"<?= $unidadesCompra['faltantesSustitucion'] > 0 ? ' disabled' : '' ?>>
                                        Devolver al proveedor<?= $unidadesCompra['sustitucionesNecesarias'] > 0
                                            ? ' (descontará ' . $unidadesCompra['sustitucionesNecesarias']
                                                . ($unidadesCompra['sustitucionesNecesarias'] === 1 ? ' unidad sustituta)' : ' unidades sustitutas)') : '' ?>
                                    </option>
                                </select>
                            </label>
                        <?php endif; ?>
                        <button class="peligro" type="submit">Cancelar compra</button>
                    </form>
                </section>
            <?php else: ?>
                <p class="nota">Esta compra está cancelada. Se conserva su historial de recepción y devolución.</p>
            <?php endif; ?>
        </section>

    <?php else: ?>
        <section class="bloque">
            <h2>Compras registradas</h2>
            <form method="get" class="filtros">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <?php if (isset($parametrosBase['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <label for="buscar">Proveedor o número de compra
                    <input id="buscar" type="search" name="buscar" maxlength="100" value="<?= $h($filtros['buscar']) ?>">
                </label>
                <label for="estado">Estado
                    <select id="estado" name="estado">
                        <?php foreach ([
                            '' => 'Todos los estados',
                            'borrador' => 'En preparación',
                            'ordenada' => 'Ordenada',
                            'recibida' => 'Recibida',
                            'cancelada' => 'Cancelada',
                        ] as $valor => $etiqueta): ?>
                            <option value="<?= $h($valor) ?>"<?= $filtros['estado'] === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit">Aplicar filtros</button>
            </form>
            <p class="nota"><?= $h($listado['total']) ?> compras. Las compras en preparación se pueden editar; al ordenarlas, sus datos quedan protegidos para conservar el registro de lo solicitado.</p>
            <?php if ($listado['compras'] === []): ?>
                <p class="vacio">No hay compras que coincidan con estos filtros. Puedes preparar una compra; todavía no se generarán existencias.</p>
            <?php else: ?>
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Compra</th><th>Fecha</th><th>Proveedor</th><th>Almacén</th><th>Estado</th><th>Recepción</th><th>Acciones</th></tr></thead>
                        <tbody>
                        <?php foreach ($listado['compras'] as $fila): ?>
                            <tr>
                                <td><?= $h($fila['idCompra']) ?></td>
                                <td><?= $h($fila['fechaCompra']) ?></td>
                                <td><?= $h($fila['nombreProveedor']) ?></td>
                                <td><?= $h($fila['nombreAlmacen']) ?></td>
                                <td class="estado"><?= $h(match ($fila['estado']) {
                                    'borrador' => 'En preparación',
                                    'ordenada' => 'Ordenada',
                                    'recibida' => 'Recibida',
                                    'cancelada' => 'Cancelada',
                                }) ?></td>
                                <td><?= $h($fila['cantidadRecibida']) ?> / <?= $h($fila['cantidadSolicitada']) ?> unidades</td>
                                <td><a class="boton" href="comprasrecepcion.php?<?= $h(http_build_query(
                                    $parametrosBase + ['modo' => 'detalle', 'idCompra' => $fila['idCompra']]
                                )) ?>">Ver compra</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <nav class="paginacion" aria-label="Paginación de compras">
                    <?php if ($listado['pagina'] > 1): ?>
                        <a class="boton secundario" href="?<?= $h(http_build_query($parametrosLista + ['pagina' => $listado['pagina'] - 1])) ?>">Anterior</a>
                    <?php endif; ?>
                    <span>Página <?= $h($listado['pagina']) ?> de <?= $h($listado['paginas']) ?></span>
                    <?php if ($listado['pagina'] < $listado['paginas']): ?>
                        <a class="boton secundario" href="?<?= $h(http_build_query($parametrosLista + ['pagina' => $listado['pagina'] + 1])) ?>">Siguiente</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
