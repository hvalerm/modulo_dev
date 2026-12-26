<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';

function comprobarProveedor(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$datos = gestaloValidarDatosProveedor(1, '  Proveedor Central  ', '  12345678901  ', ' compras@example.com ', ' +51 999 123 456 ');
comprobarProveedor($datos === [
    'nombreProveedor' => 'Proveedor Central',
    'identificacionFiscal' => '12345678901',
    'correo' => 'compras@example.com',
    'telefono' => '+51 999 123 456',
], 'No valida ni normaliza los datos del proveedor.');
comprobarProveedor(
    gestaloValidarDatosProveedor(1, str_repeat('á', 150), str_repeat('1', 40), 'correo@example.com', str_repeat('9', 30))['nombreProveedor'] === str_repeat('á', 150),
    'No acepta las longitudes máximas definidas para el proveedor.'
);
$correoMaximo = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 61);
comprobarProveedor(
    strlen($correoMaximo) === 254 && gestaloValidarDatosProveedor(1, 'Proveedor', '', $correoMaximo, '')['correo'] === $correoMaximo,
    'No acepta un correo válido de 254 caracteres.'
);
comprobarProveedor(
    gestaloValidarDatosProveedor(1, 'Proveedor sin contacto', '', '', '') === [
        'nombreProveedor' => 'Proveedor sin contacto',
        'identificacionFiscal' => '',
        'correo' => '',
        'telefono' => '',
    ],
    'No acepta datos de contacto opcionales vacíos.'
);

foreach ([
    [0, 'Proveedor', '', '', ''],
    [1, '', '', '', ''],
    [1, str_repeat('á', 151), '', '', ''],
    [1, 'Proveedor', str_repeat('1', 41), '', ''],
    [1, 'Proveedor', '', 'correo sin espacio@example.com', ''],
    [1, 'Proveedor', '', 'correo-inválido', ''],
    [1, 'Proveedor', '', '', str_repeat('9', 31)],
] as [$empresa, $nombre, $identificacionFiscal, $correo, $telefono]) {
    try {
        gestaloValidarDatosProveedor($empresa, $nombre, $identificacionFiscal, $correo, $telefono);
        throw new RuntimeException('Acepta datos de proveedor no válidos.');
    } catch (InvalidArgumentException $e) {
    }
}

echo "Validación de proveedores de inventario: correcta.\n";
