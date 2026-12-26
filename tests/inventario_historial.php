<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';

function comprobarHistorialInventario(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function esperarFiltroHistorialInvalido(array $filtros, string $mensaje): void
{
    try {
        gestaloValidarFiltrosHistorialInventario(4, $filtros);
    } catch (InvalidArgumentException) {
        return;
    }
    throw new RuntimeException($mensaje);
}

$filtros = gestaloValidarFiltrosHistorialInventario(4, [
    'buscar' => '  jabón  ',
    'tipoMovimiento' => 'recepcion',
    'desde' => '2024-02-29',
    'hasta' => '2024-03-01',
    'idUnidad' => '18',
    'pagina' => '2',
]);
comprobarHistorialInventario($filtros === [
    'buscar' => 'jabón',
    'tipoMovimiento' => 'recepcion',
    'desde' => '2024-02-29',
    'hasta' => '2024-03-01',
    'idUnidad' => '18',
    'pagina' => 2,
], 'No normaliza filtros válidos del historial de inventario.');

$predeterminados = gestaloValidarFiltrosHistorialInventario(4, []);
comprobarHistorialInventario($predeterminados === [
    'buscar' => '',
    'tipoMovimiento' => '',
    'desde' => '',
    'hasta' => '',
    'idUnidad' => '',
    'pagina' => 1,
], 'No aplica los filtros predeterminados del historial.');

comprobarHistorialInventario(
    gestaloEtiquetaTipoMovimientoInventario('ajuste') === 'Ajuste de inventario',
    'No etiqueta los ajustes de inventario ya registrados.'
);

esperarFiltroHistorialInvalido(
    ['desde' => '2025-02-29'],
    'Acepta una fecha de inicio inexistente.'
);
esperarFiltroHistorialInvalido(
    ['desde' => '2025-03-02', 'hasta' => '2025-03-01'],
    'Acepta un período cuyo inicio es posterior a su fin.'
);
esperarFiltroHistorialInvalido(
    ['tipoMovimiento' => 'borrar'],
    'Acepta un tipo de movimiento fuera del catálogo.'
);
esperarFiltroHistorialInvalido(
    ['idUnidad' => '0'],
    'Acepta un identificador de unidad no positivo.'
);
esperarFiltroHistorialInvalido(
    ['pagina' => '0'],
    'Acepta una página no positiva.'
);

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('
    CREATE TABLE vw_gestalo_movimientos_inventario (
        idMovimiento INTEGER, idEmpresa INTEGER, idUnidad INTEGER,
        idDetalleSolicitud INTEGER, idDetalleCompra INTEGER,
        idCuentaConfirmadora INTEGER, fechaConfirmacion TEXT, tipoMovimiento TEXT,
        estadoAnterior TEXT, estadoNuevo TEXT, idAlmacenOrigen INTEGER,
        idInmuebleOrigen INTEGER, idAlmacenDestino INTEGER, idInmuebleDestino INTEGER,
        fechaMovimiento TEXT, motivo TEXT
    );
    CREATE TABLE vw_gestalo_unidades_inventario (idEmpresa INTEGER, idUnidad INTEGER, idArticulo INTEGER);
    CREATE TABLE vw_gestalo_articulos (idEmpresa INTEGER, idArticulo INTEGER, nombreArticulo TEXT);
    CREATE TABLE vw_gestalo_almacenes (idEmpresa INTEGER, idAlmacen INTEGER, nombreAlmacen TEXT, idInmueble INTEGER);
    CREATE TABLE vw_gestalo_inmuebles (idEmpresa INTEGER, idInmueble INTEGER, nombreInmueble TEXT);
    CREATE TABLE vw_gestalo_solicitudes_inventario_detalle (idEmpresa INTEGER, idDetalleSolicitud INTEGER, idSolicitud INTEGER);
    CREATE TABLE vw_gestalo_solicitudes_inventario (
        idEmpresa INTEGER, idSolicitud INTEGER, idCuentaSolicitante INTEGER, correoSolicitante TEXT
    );
    CREATE TABLE vw_gestalo_personal (idEmpresa INTEGER, correo TEXT, nombres TEXT, apellidos TEXT);
    CREATE TABLE vw_gestalo_cuentas (idEmpresa INTEGER, idCuenta INTEGER, nombreCuenta TEXT, correoCuenta TEXT);
    CREATE TABLE vw_gestalo_compras_detalle (idEmpresa INTEGER, idDetalleCompra INTEGER, idCompra INTEGER);
    CREATE TABLE vw_gestalo_compras (idEmpresa INTEGER, idCompra INTEGER)
');
$pdo->exec("
    INSERT INTO vw_gestalo_unidades_inventario VALUES (4, 18, 3), (5, 18, 3);
    INSERT INTO vw_gestalo_articulos VALUES (4, 3, 'Jabón'), (5, 3, 'Jabón');
    INSERT INTO vw_gestalo_almacenes VALUES (4, 2, 'Central', NULL);
    INSERT INTO vw_gestalo_inmuebles VALUES (4, 9, 'Suite 9');
    INSERT INTO vw_gestalo_solicitudes_inventario_detalle VALUES (4, 5, 6);
    INSERT INTO vw_gestalo_solicitudes_inventario VALUES (4, 6, NULL, 'ana@ejemplo.test');
    INSERT INTO vw_gestalo_personal VALUES (4, 'ana@ejemplo.test', 'Ana', 'Luz');
    INSERT INTO vw_gestalo_cuentas VALUES (4, 12, 'María Admin', 'maria@ejemplo.test');
    INSERT INTO vw_gestalo_compras_detalle VALUES (4, 7, 847);
    INSERT INTO vw_gestalo_compras VALUES (4, 847);
");
$insertarMovimiento = $pdo->prepare(
    'INSERT INTO vw_gestalo_movimientos_inventario
     VALUES (?, ?, 18, ?, ?, 12, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$insertarMovimiento->execute([
    101, 4, null, 7, '2025-03-01 10:00:00', 'recepcion', null, 'en_almacen',
    null, null, 2, null, '2025-03-01 10:00:00', 'Recepción de compra',
]);
$insertarMovimiento->execute([
    102, 4, 5, null, '2025-03-02 10:00:00', 'traslado', 'en_almacen', 'en_inmueble',
    2, null, null, 9, '2025-03-02 10:00:00', 'Traslado a suite',
]);
$insertarMovimiento->execute([
    103, 5, null, null, '2025-03-03 10:00:00', 'recepcion', null, 'en_almacen',
    null, null, null, null, '2025-03-03 10:00:00', 'Otra empresa',
]);

$paginaUno = gestaloListarHistorialInventario($pdo, 4);
comprobarHistorialInventario(
    $paginaUno['total'] === 2 && $paginaUno['movimientos'][0]['idMovimiento'] === 102,
    'No limita por empresa ni ordena el historial cronológicamente.'
);
comprobarHistorialInventario(
    $paginaUno['movimientos'][0]['nombreInmuebleDestino'] === 'Suite 9'
        && (int) $paginaUno['movimientos'][0]['idSolicitud'] === 6
        && $paginaUno['movimientos'][0]['nombreCuentaConfirmadora'] === 'María Admin'
        && $paginaUno['movimientos'][0]['nombresSolicitante'] === 'Ana',
    'No resuelve la ubicación, referencia o responsables de una solicitud y su movimiento.'
);
$fechaFiltrada = gestaloListarHistorialInventario($pdo, 4, [
    'desde' => '2025-03-01',
    'hasta' => '2025-03-01',
]);
comprobarHistorialInventario(
    $fechaFiltrada['total'] === 1 && $fechaFiltrada['movimientos'][0]['idMovimiento'] === 101,
    'El filtro inclusivo de fecha no incluye el día final correctamente.'
);
$compraFiltrada = gestaloListarHistorialInventario($pdo, 4, ['buscar' => '847']);
comprobarHistorialInventario(
    $compraFiltrada['total'] === 1 && (int) $compraFiltrada['movimientos'][0]['idCompra'] === 847,
    'No permite buscar una compra referenciada.'
);
$unidadFiltrada = gestaloListarHistorialInventario($pdo, 4, [
    'tipoMovimiento' => 'recepcion',
    'idUnidad' => '18',
]);
comprobarHistorialInventario(
    $unidadFiltrada['total'] === 1 && $unidadFiltrada['movimientos'][0]['idMovimiento'] === 101,
    'No aplica en conjunto los filtros de tipo y unidad.'
);

for ($idMovimiento = 200; $idMovimiento <= 250; $idMovimiento++) {
    $insertarMovimiento->execute([
        $idMovimiento, 4, null, null, '2024-01-01 00:00:00', 'ajuste', 'en_almacen',
        'en_almacen', null, null, 2, null, '2024-01-01 00:00:00', 'Conteo',
    ]);
}
$paginaDos = gestaloListarHistorialInventario($pdo, 4, ['pagina' => '2']);
comprobarHistorialInventario(
    $paginaDos['total'] === 53 && $paginaDos['paginas'] === 2
        && $paginaDos['pagina'] === 2 && count($paginaDos['movimientos']) === 3,
    'No calcula correctamente el conteo o la paginación del historial.'
);

$errorMysql = new PDOException('Unknown column');
$errorMysql->errorInfo = ['42S22', 1054, 'Unknown column'];
comprobarHistorialInventario(
    str_contains(gestaloMensajeErrorInterfazHistorial($errorMysql), 'interfaces requeridas'),
    'No informa cuando falta una columna requerida por el historial.'
);

$errorVista = new PDOException('View invalid');
$errorVista->errorInfo = ['HY000', 1356, 'View invalid'];
comprobarHistorialInventario(
    str_contains(gestaloMensajeErrorInterfazHistorial($errorVista), 'vista requerida'),
    'No identifica una vista del historial inválida.'
);

$errorPermiso = new PDOException('Access denied');
$errorPermiso->errorInfo = ['42000', 1142, 'Access denied'];
comprobarHistorialInventario(
    str_contains(gestaloMensajeErrorInterfazHistorial($errorPermiso), 'permisos'),
    'No identifica permisos insuficientes en el historial.'
);

echo "Validación de filtros del historial de inventario: correcta.\n";
echo "Consulta y paginación del historial de inventario: correctas.\n";
