<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/solicitudes.php';

function comprobarSolicitudInventario(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function esperarSolicitudInventarioInvalida(callable $accion, string $mensaje): void
{
    try {
        $accion();
    } catch (InvalidArgumentException | DomainException) {
        return;
    }
    throw new RuntimeException($mensaje);
}

$alta = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'alta',
    'motivo' => '  Falta material para las habitaciones  ',
    'idArticulo' => '8',
    'cantidadSolicitada' => '3',
    'descripcionPropuesta' => 'Jabón para el siguiente abastecimiento.',
]);
comprobarSolicitudInventario(
    $alta['tipoAccion'] === 'alta'
        && $alta['motivo'] === 'Falta material para las habitaciones'
        && $alta['cantidadSolicitada'] === '3'
        && $alta['idUnidades'] === [],
    'No normaliza una solicitud válida de artículos y cantidades.'
);

$movimiento = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'movimiento',
    'motivo' => '  Reubicar artículos  ',
    'idArticulo' => '8',
    'idUnidades' => ['14', '15'],
    'tipoMovimiento' => 'traslado',
    'destino' => 'almacen:3',
]);
comprobarSolicitudInventario(
    $movimiento['idUnidades'] === ['14', '15']
        && $movimiento['tipoMovimiento'] === 'traslado'
        && $movimiento['destino'] === 'almacen:3',
    'No valida una propuesta de movimiento con varias unidades.'
);

$baja = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'baja',
    'motivo' => 'Unidad dañada',
    'idArticulo' => '8',
    'idUnidades' => ['14'],
    'descripcionPropuesta' => 'La carcasa está rota.',
]);
comprobarSolicitudInventario(
    $baja['tipoAccion'] === 'baja' && $baja['idUnidades'] === ['14'],
    'No valida una propuesta de baja con su justificación.'
);

esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'alta', 'motivo' => 'Solicitud', 'idArticulo' => '8',
        'cantidadSolicitada' => '0',
    ]),
    'Acepta una cantidad solicitada no positiva.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'movimiento', 'motivo' => 'Traslado', 'idArticulo' => '8',
        'idUnidades' => ['14', '14'], 'tipoMovimiento' => 'traslado',
        'destino' => 'almacen:3',
    ]),
    'Acepta unidades repetidas en una propuesta.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'movimiento', 'motivo' => 'Asignación', 'idArticulo' => '8',
        'idUnidades' => ['14'], 'tipoMovimiento' => 'asignacion_inmueble',
        'destino' => 'almacen:3',
    ]),
    'Acepta un almacén como destino de asignación a inmueble.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'baja', 'motivo' => 'Solicitud', 'idArticulo' => '8',
        'idUnidades' => ['14'],
    ]),
    'Acepta una solicitud de baja sin descripción.'
);

$errorMysql = new PDOException('Unknown column');
$errorMysql->errorInfo = ['42S22', 1054, 'Unknown column'];
comprobarSolicitudInventario(
    str_contains(gestaloMensajeErrorInterfazSolicitudes($errorMysql), 'interfaces requeridas'),
    'No informa cuando falta una columna requerida por la interfaz de solicitudes.'
);

$errorVista = new PDOException('View invalid');
$errorVista->errorInfo = ['HY000', 1356, 'View invalid'];
comprobarSolicitudInventario(
    str_contains(gestaloMensajeErrorInterfazSolicitudes($errorVista), 'vista requerida'),
    'No identifica una vista de solicitudes inválida.'
);

$errorPermiso = new PDOException('Access denied');
$errorPermiso->errorInfo = ['42000', 1142, 'Access denied'];
comprobarSolicitudInventario(
    str_contains(gestaloMensajeErrorInterfazSolicitudes($errorPermiso), 'permisos'),
    'No identifica permisos insuficientes en solicitudes.'
);

$hash = gestaloValidarClaveNueva('Clave temporal 2026!', 'Clave temporal 2026!');
comprobarSolicitudInventario(
    password_verify('Clave temporal 2026!', $hash),
    'La contraseña del personal no se guarda mediante un hash verificable.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarClaveNueva('corta', 'corta'),
    'Acepta una contraseña menor al mínimo establecido.'
);

echo "Validación de solicitudes de inventario y acceso del personal: correcta.\n";
