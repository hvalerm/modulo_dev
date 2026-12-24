<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/inventario.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$filtros = [
    'buscar' => '',
    'tipoMovimiento' => '',
    'desde' => '',
    'hasta' => '',
    'idUnidad' => '',
    'pagina' => 1,
];
$historial = ['movimientos' => [], 'pagina' => 1, 'paginas' => 1, 'total' => 0, 'porPagina' => 50];
$error = '';
try {
    $historial = gestaloListarHistorialInventario(getGestaloPDO(), $idEmpresa, $_GET);
    $filtros = $historial['filtros'];
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo consultar el historial del inventario: ' . $e->getMessage());
    http_response_code(503);
    $error = $e instanceof PDOException
        ? gestaloMensajeErrorInterfazHistorial($e)
        : 'No se pudo cargar el historial del inventario. Inténtalo más tarde.';
}
$tiposMovimiento = [
    '' => 'Todos los movimientos',
    'recepcion' => 'Recepción de compra',
    'traslado' => 'Traslado',
    'asignacion_inmueble' => 'Asignación a inmueble',
    'devolucion_proveedor' => 'Devolución al proveedor',
    'inicio_mantenimiento' => 'Inicio de mantenimiento',
    'fin_mantenimiento' => 'Fin de mantenimiento',
    'consumo' => 'Consumo',
    'baja' => 'Baja o retiro',
    'perdida' => 'Pérdida',
    'ajuste' => 'Ajuste de inventario',
];
$parametros = ['empresa' => $idEmpresa] + $filtros;
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$ubicacion = static function (array $movimiento, string $extremo) use ($h): string {
    $idAlmacen = $movimiento['idAlmacen' . $extremo] ?? null;
    $nombreAlmacen = $movimiento['nombreAlmacen' . $extremo] ?? null;
    $idInmueble = $movimiento['idInmueble' . $extremo] ?? $movimiento['idInmuebleAlmacen' . $extremo] ?? null;
    $nombreInmueble = $movimiento['nombreInmueble' . $extremo] ?? null;
    if ($idInmueble !== null) {
        return is_string($nombreInmueble) && $nombreInmueble !== ''
            ? $nombreInmueble . ' (Inmueble)' : 'Inmueble #' . (int) $idInmueble;
    }
    if ($idAlmacen !== null) {
        return is_string($nombreAlmacen) && $nombreAlmacen !== ''
            ? $nombreAlmacen . ' (Independiente)' : 'Almacén #' . (int) $idAlmacen;
    }
    return 'Sin ubicación';
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Historial de inventario | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1380px; margin: auto; padding: 26px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 4px 16px rgba(30,65,82,.06); }
        .migas, .ayuda { color: #587080; }
        h1 { margin: 0; }
        .intro { max-width: 900px; line-height: 1.55; }
        .filtros { display: grid; grid-template-columns: minmax(200px, 2fr) minmax(190px, 1fr) minmax(145px, 1fr) minmax(145px, 1fr) minmax(130px, .7fr) auto; gap: 12px; align-items: end; margin: 20px 0; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 10px 11px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; color: inherit; font: inherit; }
        input[type="search"] { border-style: dotted; }
        input:focus, select:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button, .boton { display: inline-flex; min-height: 42px; align-items: center; justify-content: center; padding: 10px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .resumen { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin: 18px 0 10px; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 9px; }
        table { width: 100%; min-width: 1050px; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #e3e9ed; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; color: #344b58; }
        tbody tr:last-child td { border-bottom: 0; }
        .tipo { display: inline-block; padding: 4px 9px; border-radius: 999px; background: #e4f0f7; color: #23566e; font-weight: 700; white-space: nowrap; }
        .unidad { white-space: nowrap; font-weight: 650; }
        .estado { color: #405663; }
        .motivo { min-width: 160px; max-width: 280px; overflow-wrap: anywhere; }
        .vacio, .error { padding: 13px; border-radius: 8px; }
        .vacio { background: #f3f6f8; }
        .error { background: #fff0ef; color: #8c241d; }
        .paginacion { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; margin-top: 18px; }
        .paginacion a, .paginacion span { min-width: 38px; padding: 8px 10px; border: 1px solid #cbd6dc; border-radius: 7px; color: #23566e; text-align: center; text-decoration: none; }
        .paginacion [aria-current="page"] { border-color: #236d8e; background: #236d8e; color: #fff; font-weight: 700; }
        .nota { margin-top: 12px; font-size: .92rem; }
        @media (max-width: 1000px) { .filtros { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 18px; } .filtros { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main>
    <p class="migas">GESTALO › Inventario</p>
    <h1>Historial de inventario</h1>
    <p class="intro">Consulta los movimientos que ya se registraron para las unidades de <strong><?= $h($empresa['nombre_empresa']) ?></strong>. Aquí aparecen recepciones, traslados, asignaciones, consumos, retiros, pérdidas y movimientos ejecutados desde solicitudes; consultar el historial no cambia el inventario.</p>
    <p class="ayuda">Los filtros de fecha usan UTC. Las ubicaciones muestran el nombre actual del catálogo; el movimiento conserva los identificadores registrados en su momento. Aprobaciones sin movimiento y borradores de compra no aparecen como movimientos de inventario.</p>

    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Artículo, motivo, ubicación o referencia
            <input name="buscar" type="search" maxlength="100" value="<?= $h($filtros['buscar']) ?>">
        </label>
        <label>Tipo de movimiento
            <select name="tipoMovimiento">
                <?php foreach ($tiposMovimiento as $valor => $etiqueta): ?>
                    <option value="<?= $h($valor) ?>" <?= $filtros['tipoMovimiento'] === $valor ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Desde (UTC)<input name="desde" type="date" value="<?= $h($filtros['desde']) ?>"></label>
        <label>Hasta (UTC)<input name="hasta" type="date" value="<?= $h($filtros['hasta']) ?>"></label>
        <label>Unidad #<input name="idUnidad" type="number" min="1" step="1" value="<?= $h($filtros['idUnidad']) ?>"></label>
        <button type="submit">Aplicar filtros</button>
    </form>

    <?php if ($error === ''): ?>
        <div class="resumen">
            <strong><?= $h(number_format((int) $historial['total'], 0, ',', '.')) ?> movimientos</strong>
            <span class="ayuda">Página <?= (int) $historial['pagina'] ?> de <?= (int) $historial['paginas'] ?> · hasta <?= (int) $historial['porPagina'] ?> registros por página</span>
        </div>
        <?php if (!$historial['movimientos']): ?>
            <p class="vacio">No se registraron movimientos con estos filtros. Prueba otro período o quita algún filtro.</p>
        <?php else: ?>
            <div class="tabla-contenedor">
                <table>
                    <thead>
                    <tr>
                        <th>Fecha (UTC)</th>
                        <th>Movimiento</th>
                        <th>Artículo y unidad</th>
                        <th>Cambio de estado</th>
                        <th>Origen</th>
                        <th>Destino</th>
                        <th>Referencia y responsables</th>
                        <th>Motivo</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($historial['movimientos'] as $movimiento):
                        $fecha = (string) $movimiento['fechaMovimiento'];
                        $fechaIso = str_replace(' ', 'T', $fecha) . 'Z';
                        $fechaConfirmacion = is_string($movimiento['fechaConfirmacion'])
                            ? $movimiento['fechaConfirmacion'] : '';
                        $mostrarFechaConfirmacion = $fechaConfirmacion !== '' && $fechaConfirmacion !== $fecha;
                        $estadoAnterior = $movimiento['estadoAnterior'] === null
                            ? 'No aplica' : gestaloEtiquetaEstadoUnidadInventario((string) $movimiento['estadoAnterior']);
                        $estadoNuevo = gestaloEtiquetaEstadoUnidadInventario((string) $movimiento['estadoNuevo']);
                    ?>
                        <tr>
                            <td>
                                <time datetime="<?= $h($fechaIso) ?>"><?= $h($fecha) ?> UTC</time>
                                <?php if ($mostrarFechaConfirmacion):
                                    $fechaConfirmacionIso = str_replace(' ', 'T', $fechaConfirmacion) . 'Z';
                                ?>
                                    <br><small>Confirmación: <time datetime="<?= $h($fechaConfirmacionIso) ?>"><?= $h($fechaConfirmacion) ?> UTC</time></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="tipo"><?= $h(gestaloEtiquetaTipoMovimientoInventario((string) $movimiento['tipoMovimiento'])) ?></span></td>
                            <td>
                                <strong><?= $h($movimiento['nombreArticulo']) ?></strong><br>
                                <span class="unidad">Unidad #<?= (int) $movimiento['idUnidad'] ?></span>
                            </td>
                            <td class="estado"><?= $h($estadoAnterior) ?> → <?= $h($estadoNuevo) ?></td>
                            <td><?= $h($ubicacion($movimiento, 'Origen')) ?></td>
                            <td><?= $h($ubicacion($movimiento, 'Destino')) ?></td>
                            <td>
                                <?php if ($movimiento['idCompra'] !== null): ?>
                                    <div>Compra #<?= (int) $movimiento['idCompra'] ?> · línea #<?= (int) $movimiento['idDetalleCompra'] ?></div>
                                <?php endif; ?>
                                <?php if ($movimiento['idSolicitud'] !== null): ?>
                                    <div>Solicitud #<?= (int) $movimiento['idSolicitud'] ?></div>
                                    <?php
                                        $nombreSolicitante = $movimiento['idCuentaSolicitante'] !== null
                                            ? (string) ($movimiento['nombreCuentaSolicitante'] ?? '')
                                            : trim((string) ($movimiento['nombresSolicitante'] ?? '')
                                                . ' ' . (string) ($movimiento['apellidosSolicitante'] ?? ''));
                                        $correoSolicitante = $movimiento['idCuentaSolicitante'] !== null
                                            ? (string) ($movimiento['correoCuentaSolicitante'] ?? '')
                                            : (string) ($movimiento['correoSolicitante'] ?? '');
                                    ?>
                                    <div>Solicitado por: <?= $h($nombreSolicitante !== ''
                                        ? $nombreSolicitante
                                        : ($correoSolicitante !== '' ? $correoSolicitante : 'Identidad no disponible')) ?>
                                        <?php if ($nombreSolicitante !== '' && $correoSolicitante !== ''): ?>
                                            · <?= $h($correoSolicitante) ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <div>Ejecutado por:
                                    <?php if ($movimiento['idCuentaConfirmadora'] === null): ?>
                                        Identidad no disponible en este registro
                                    <?php else:
                                        $nombreCuenta = trim((string) ($movimiento['nombreCuentaConfirmadora'] ?? ''));
                                        $correoCuenta = (string) ($movimiento['correoCuentaConfirmadora'] ?? '');
                                    ?>
                                        <?= $h($nombreCuenta !== '' ? $nombreCuenta : 'Cuenta #' . (int) $movimiento['idCuentaConfirmadora']) ?>
                                        <?= $correoCuenta !== '' ? ' · ' . $h($correoCuenta) : '' ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="motivo"><?= is_string($movimiento['motivo']) && $movimiento['motivo'] !== ''
                                ? nl2br($h($movimiento['motivo'])) : 'Sin motivo indicado' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($historial['paginas'] > 1): ?>
                <nav class="paginacion" aria-label="Paginación del historial">
                    <?php if ($historial['pagina'] > 1):
                        $anterior = $parametros;
                        $anterior['pagina'] = $historial['pagina'] - 1;
                    ?>
                        <a href="historial.php?<?= $h(http_build_query($anterior)) ?>" rel="prev">Anterior</a>
                    <?php endif; ?>
                    <?php
                        $inicioPagina = max(1, $historial['pagina'] - 2);
                        $finPagina = min($historial['paginas'], $historial['pagina'] + 2);
                        for ($numero = $inicioPagina; $numero <= $finPagina; $numero++):
                            $enlacePagina = $parametros;
                            $enlacePagina['pagina'] = $numero;
                    ?>
                        <?php if ($numero === $historial['pagina']): ?>
                            <span aria-current="page"><?= $numero ?></span>
                        <?php else: ?>
                            <a href="historial.php?<?= $h(http_build_query($enlacePagina)) ?>"><?= $numero ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($historial['pagina'] < $historial['paginas']):
                        $siguiente = $parametros;
                        $siguiente['pagina'] = $historial['pagina'] + 1;
                    ?>
                        <a href="historial.php?<?= $h(http_build_query($siguiente)) ?>" rel="next">Siguiente</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
