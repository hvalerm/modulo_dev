<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/inventario.php';

function comprobarArticulo(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$datos = gestaloValidarDatosArticulo(1, 7, '  Detergente  ', '  Uso general  ', '1');
comprobarArticulo($datos === [
    'idCategoria' => '7',
    'nombreArticulo' => 'Detergente',
    'descripcion' => 'Uso general',
    'requiereVencimiento' => '1',
], 'No valida ni normaliza los datos del artículo.');
comprobarArticulo(
    gestaloValidarDatosArticulo(1, 7, str_repeat('á', 150), str_repeat('ñ', 1000), '0')['descripcion'] === str_repeat('ñ', 1000),
    'No acepta los máximos de longitud definidos para el artículo.'
);

foreach ([
    [0, 7, 'Artículo', '', '0'],
    [1, 0, 'Artículo', '', '0'],
    [1, 7, '', '', '0'],
    [1, 7, str_repeat('á', 151), '', '0'],
    [1, 7, 'Artículo', str_repeat('ñ', 1001), '0'],
    [1, 7, 'Artículo', '', '2'],
] as [$empresa, $idCategoria, $nombre, $descripcion, $requiereVencimiento]) {
    try {
        gestaloValidarDatosArticulo($empresa, $idCategoria, $nombre, $descripcion, $requiereVencimiento);
        throw new RuntimeException('Acepta datos de artículo no válidos.');
    } catch (InvalidArgumentException $e) {
    }
}

echo "Validación de artículos de inventario: correcta.\n";
