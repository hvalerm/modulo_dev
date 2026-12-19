<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/inventario.php';

function comprobarAlmacen(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$datos = gestaloValidarDatosAlmacen(1, '  Depósito principal  ', '  Calle Central  ');
comprobarAlmacen(
    $datos === ['nombreAlmacen' => 'Depósito principal', 'direccion' => 'Calle Central'],
    'No valida ni normaliza los datos del almacén.'
);
comprobarAlmacen(
    gestaloValidarDatosAlmacen(1, str_repeat('á', 100), str_repeat('ñ', 255))['direccion'] === str_repeat('ñ', 255),
    'No acepta las longitudes máximas definidas para el almacén.'
);
comprobarAlmacen(
    gestaloValidarDatosAlmacen(1, 'Almacén sin dirección', '')['direccion'] === '',
    'No acepta una dirección opcional vacía.'
);

foreach ([
    [0, 'Almacén', 'Calle'],
    [1, '', 'Calle'],
    [1, str_repeat('á', 101), 'Calle'],
    [1, 'Almacén', str_repeat('ñ', 256)],
] as [$empresa, $nombre, $direccion]) {
    try {
        gestaloValidarDatosAlmacen($empresa, $nombre, $direccion);
        throw new RuntimeException('Acepta datos de almacén no válidos.');
    } catch (InvalidArgumentException $e) {
    }
}

echo "Validación de almacenes de inventario: correcta.\n";
