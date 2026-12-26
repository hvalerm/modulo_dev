<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/Compras/compras.php';

function comprobarCompra(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function esperarCompraInvalida(callable $accion, string $mensaje): void
{
    try {
        $accion();
    } catch (InvalidArgumentException | DomainException) {
        return;
    }
    throw new RuntimeException($mensaje);
}

$formulario = [
    'idProveedor' => '5',
    'idAlmacenDestino' => '8',
    'fechaCompra' => '2026-12-18',
    'moneda' => 'PEN',
    'observaciones' => '  Compra de prueba  ',
    'lineas' => [
        [
            'idArticulo' => '11',
            'cantidadSolicitada' => '3',
            'costoUnitario' => '0012.3',
            'fechaVencimiento' => '2027-01-31',
        ],
        [
            'idArticulo' => '11',
            'cantidadSolicitada' => '2',
            'costoUnitario' => '0',
            'fechaVencimiento' => '',
        ],
        [
            'idArticulo' => '',
            'cantidadSolicitada' => '',
            'costoUnitario' => '',
            'fechaVencimiento' => '',
        ],
    ],
];
$datos = gestaloValidarFormularioCompra($formulario);
comprobarCompra($datos['idProveedor'] === '5'
    && $datos['idAlmacenDestino'] === '8'
    && $datos['observaciones'] === 'Compra de prueba'
    && $datos['lineas'][0]['costoUnitario'] === '12.30'
    && $datos['lineas'][0]['cantidadSolicitada'] === '3'
    && $datos['lineas'][0]['fechaVencimiento'] === '2027-01-31'
    && count($datos['lineas']) === 2,
    'No normaliza encabezado y líneas válidas, permite líneas repetidas o ignora una línea vacía.');

$compraGrande = $formulario;
$compraGrande['lineas'] = array_fill(0, 51, $formulario['lineas'][0]);
comprobarCompra(count(gestaloValidarFormularioCompra($compraGrande)['lineas']) === 51,
    'Aplica un límite funcional no aprobado al número de líneas de una compra.');

$edicion = gestaloValidarFormularioCompra([
    'idProveedor' => '5',
    'idAlmacenDestino' => '8',
    'fechaCompra' => '2026-12-18',
    'moneda' => 'PEN',
    'observaciones' => '',
    'lineas' => [
        [
            'idDetalleCompra' => '17',
            'idArticulo' => '11',
            'cantidadSolicitada' => '3',
            'costoUnitario' => '12.30',
            'fechaVencimiento' => '2027-01-31',
        ],
        [
            'idDetalleCompra' => '18',
            'idArticulo' => '',
            'cantidadSolicitada' => '',
            'costoUnitario' => '',
            'fechaVencimiento' => '',
            'eliminar' => '1',
        ],
    ],
]);
comprobarCompra($edicion['eliminarDetalleCompra'] === ['18']
    && count($edicion['lineas']) === 1
    && gestaloValidarFormularioCompra($edicion) === $edicion,
    'No conserva de forma estable la lista explícita de líneas por quitar al confirmar un borrador.');

esperarCompraInvalida(
    static fn() => gestaloValidarFormularioCompra(array_replace_recursive($formulario, [
        'lineas' => [['cantidadSolicitada' => '0']],
    ])),
    'Acepta cantidades solicitadas no positivas.'
);
esperarCompraInvalida(
    static fn() => gestaloValidarFormularioCompra(array_replace_recursive($formulario, [
        'lineas' => [['costoUnitario' => '-1']],
    ])),
    'Acepta un costo unitario negativo.'
);
esperarCompraInvalida(
    static fn() => gestaloValidarFormularioCompra(array_replace_recursive($formulario, [
        'fechaCompra' => '2026-02-31',
    ])),
    'Acepta una fecha de compra inexistente.'
);
esperarCompraInvalida(
    static fn() => gestaloValidarFormularioCompra(array_replace_recursive($formulario, [
        'lineas' => [['fechaVencimiento' => '2027-02-29']],
    ])),
    'Acepta una fecha de vencimiento inexistente.'
);
esperarCompraInvalida(
    static fn() => gestaloValidarFormularioCompra(array_replace_recursive($formulario, [
        'moneda' => 'XXX',
    ])),
    'Acepta una moneda fuera del catálogo.'
);
esperarCompraInvalida(
    static function () use ($formulario): void {
        $sinLineas = $formulario;
        $sinLineas['lineas'] = [];
        gestaloValidarFormularioCompra($sinLineas);
    },
    'Acepta un borrador sin líneas.'
);

$devolucion = gestaloValidarFormularioMovimiento([
    'tipoMovimiento' => 'devolucion_proveedor',
    'idArticulo' => '11',
    'idUnidades' => ['21'],
    'motivo' => 'Devolución al proveedor',
]);
$unidadAlmacen = [
    'estado' => 'en_almacen',
    'idAlmacen' => '8',
    'idInmueble' => null,
    'tipoArticulo' => 'consumible',
];
$transicion = gestaloConstruirTransicionUnidadInventario('devolucion_proveedor', $unidadAlmacen);
comprobarCompra($devolucion['tipoMovimiento'] === 'devolucion_proveedor'
    && gestaloUnidadAdmiteMovimiento($unidadAlmacen, 'devolucion_proveedor')
    && $transicion['estadoNuevo'] === 'retirada'
    && $transicion['idAlmacenOrigen'] === 8
    && $transicion['idAlmacenDestino'] === null,
    'No prepara una devolución trazable desde una unidad disponible en almacén.');

$unidadEnInmueble = $unidadAlmacen;
$unidadEnInmueble['estado'] = 'en_inmueble';
$unidadEnInmueble['idAlmacen'] = null;
$unidadEnInmueble['idInmueble'] = '4';
comprobarCompra(!gestaloUnidadAdmiteMovimiento($unidadEnInmueble, 'devolucion_proveedor'),
    'Permite devolver directamente una unidad que ya no está en un almacén.');

$pdoAuditoria = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdoAuditoria->exec('
    CREATE TABLE vw_gestalo_compras_eventos (
        idEvento INTEGER PRIMARY KEY AUTOINCREMENT, idEmpresa INTEGER, idCompra INTEGER,
        idCuentaActor INTEGER, tipoEvento TEXT, fechaEvento TEXT DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE vw_gestalo_cuentas (
        idEmpresa INTEGER, idCuenta INTEGER, nombreCuenta TEXT, correoCuenta TEXT
    );
    INSERT INTO vw_gestalo_cuentas VALUES (4, 12, "María Admin", "maria@ejemplo.test")
');
gestaloRegistrarEventoCompra($pdoAuditoria, 4, 25, 12, 'creada');
gestaloRegistrarEventoCompra($pdoAuditoria, 4, 25, 12, 'ordenada');
gestaloRegistrarEventoCompra($pdoAuditoria, 4, 25, 12, 'recepcion');
gestaloRegistrarEventoCompra($pdoAuditoria, 4, 25, 12, 'cancelada');
$eventos = gestaloListarEventosCompra($pdoAuditoria, 4, 25);
comprobarCompra(count($eventos) === 4
    && $eventos[0]['tipoEvento'] === 'creada'
    && $eventos[2]['tipoEvento'] === 'recepcion'
    && $eventos[3]['tipoEvento'] === 'cancelada'
    && $eventos[3]['nombreCuenta'] === 'María Admin'
    && gestaloEtiquetaEventoCompra('creada') === 'Compra en preparación creada'
    && gestaloEtiquetaEventoCompra('editada') === 'Compra en preparación editada'
    && gestaloEtiquetaEventoCompra('cancelada') === 'Compra cancelada',
    'No conserva y presenta quién creó, ordenó o canceló la compra.');
esperarCompraInvalida(
    static fn() => gestaloRegistrarEventoCompra($pdoAuditoria, 4, 25, 12, 'desconocido'),
    'Acepta un tipo de evento de compra no definido.'
);

echo "Validación de compras y devoluciones de inventario: correcta.\n";
echo "Auditoría de eventos de compra: correcta.\n";
