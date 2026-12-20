<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/inventario.php';

function comprobarMovimiento(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function esperarMovimientoInvalido(callable $accion, string $mensaje): void
{
    try {
        $accion();
    } catch (InvalidArgumentException | DomainException) {
        return;
    }
    throw new RuntimeException($mensaje);
}

$formulario = gestaloValidarFormularioMovimiento([
    'tipoMovimiento' => 'traslado',
    'idArticulo' => '8',
    'idUnidades' => ['14', '15'],
    'destino' => 'almacen:3',
    'motivo' => '  Cambio de ubicación  ',
]);
comprobarMovimiento($formulario === [
    'tipoMovimiento' => 'traslado',
    'motivo' => 'Cambio de ubicación',
    'idArticulo' => '8',
    'idUnidades' => ['14', '15'],
    'destino' => 'almacen:3',
], 'No normaliza una operación válida con varias unidades.');

$operacionesConsumible = gestaloTiposOperacionDisponiblesPorTipoArticulo('consumible');
$operacionesDuradero = gestaloTiposOperacionDisponiblesPorTipoArticulo('duradero');
comprobarMovimiento(
    $operacionesConsumible === ['traslado', 'asignacion_inmueble', 'baja', 'perdida', 'consumo']
        && $operacionesDuradero === [
            'traslado', 'asignacion_inmueble', 'baja', 'perdida',
            'inicio_mantenimiento', 'fin_mantenimiento',
        ],
    'No filtra las operaciones por tipo de artículo o no conserva las operaciones comunes.'
);
esperarMovimientoInvalido(
    static fn() => gestaloTiposOperacionDisponiblesPorTipoArticulo('otro'),
    'Acepta un tipo de artículo desconocido para cargar operaciones.'
);

$recepcion = gestaloValidarFormularioMovimiento([
    'tipoMovimiento' => 'recepcion',
    'idDetalleCompra' => '20',
    'cantidad' => '4',
    'motivo' => '',
]);
comprobarMovimiento($recepcion === [
    'tipoMovimiento' => 'recepcion',
    'motivo' => '',
    'idDetalleCompra' => '20',
    'cantidad' => '4',
], 'No acepta la recepción parcial de una compra.');

$almacen = [
    'estado' => 'en_almacen',
    'idAlmacen' => '3',
    'idInmueble' => null,
    'tipoArticulo' => 'duradero',
];
$traslado = gestaloConstruirTransicionUnidadInventario(
    'traslado',
    $almacen,
    ['tipo' => 'inmueble', 'id' => 6]
);
comprobarMovimiento($traslado === [
    'estadoAnterior' => 'en_almacen',
    'estadoNuevo' => 'en_inmueble',
    'idAlmacenOrigen' => 3,
    'idInmuebleOrigen' => null,
    'idAlmacenDestino' => null,
    'idInmuebleDestino' => 6,
], 'No construye correctamente un traslado a inmueble.');

$asignacion = gestaloConstruirTransicionUnidadInventario(
    'asignacion_inmueble',
    $almacen,
    ['tipo' => 'inmueble', 'id' => 6]
);
comprobarMovimiento($asignacion['estadoNuevo'] === 'en_inmueble'
    && $asignacion['idInmuebleDestino'] === 6,
    'No asigna una unidad de almacén a un inmueble.');

$duraderoInmueble = [
    'estado' => 'en_inmueble',
    'idAlmacen' => null,
    'idInmueble' => '6',
    'tipoArticulo' => 'duradero',
];
$inicio = gestaloConstruirTransicionUnidadInventario('inicio_mantenimiento', $duraderoInmueble);
comprobarMovimiento($inicio['estadoNuevo'] === 'en_mantenimiento'
    && $inicio['idInmuebleDestino'] === 6,
    'El inicio de mantenimiento no conserva la ubicación física.');
$enMantenimiento = $duraderoInmueble;
$enMantenimiento['estado'] = 'en_mantenimiento';
$fin = gestaloConstruirTransicionUnidadInventario('fin_mantenimiento', $enMantenimiento);
comprobarMovimiento($fin['estadoNuevo'] === 'en_inmueble'
    && $fin['idInmuebleDestino'] === 6,
    'El fin de mantenimiento no restaura el estado según la ubicación.');

$consumible = [
    'estado' => 'en_almacen',
    'idAlmacen' => '3',
    'idInmueble' => null,
    'tipoArticulo' => 'consumible',
];
$consumo = gestaloConstruirTransicionUnidadInventario('consumo', $consumible);
comprobarMovimiento($consumo['estadoNuevo'] === 'consumida'
    && $consumo['idAlmacenDestino'] === null
    && $consumo['idInmuebleDestino'] === null,
    'El consumo no marca la unidad como consumida y sin ubicación.');
$baja = gestaloConstruirTransicionUnidadInventario('baja', $almacen);
$perdida = gestaloConstruirTransicionUnidadInventario('perdida', $almacen);
comprobarMovimiento($baja['estadoNuevo'] === 'retirada' && $perdida['estadoNuevo'] === 'perdida',
    'La baja o pérdida no deja la unidad en su estado terminal.');

esperarMovimientoInvalido(
    static fn() => gestaloValidarFormularioMovimiento([
        'tipoMovimiento' => 'traslado', 'idArticulo' => '8',
        'idUnidades' => ['14', '14'], 'destino' => 'almacen:3',
    ]),
    'Acepta unidades duplicadas.'
);
esperarMovimientoInvalido(
    static fn() => gestaloValidarFormularioMovimiento([
        'tipoMovimiento' => 'asignacion_inmueble', 'idArticulo' => '8',
        'idUnidades' => ['14'], 'destino' => 'almacen:3',
    ]),
    'Acepta un almacén como destino de asignación a inmueble.'
);
esperarMovimientoInvalido(
    static fn() => gestaloValidarFormularioMovimiento([
        'tipoMovimiento' => 'recepcion', 'idDetalleCompra' => '20', 'cantidad' => '0',
    ]),
    'Acepta una recepción sin unidades.'
);
esperarMovimientoInvalido(
    static fn() => gestaloConstruirTransicionUnidadInventario('consumo', $almacen),
    'Permite consumir una unidad duradera.'
);
esperarMovimientoInvalido(
    static fn() => gestaloConstruirTransicionUnidadInventario(
        'traslado',
        $almacen,
        ['tipo' => 'almacen', 'id' => 3]
    ),
    'Acepta trasladar una unidad a su misma ubicación.'
);

echo "Validación de movimientos de inventario: correcta.\n";
