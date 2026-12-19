<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/inventario.php';

function comprobarCategoria(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$datos = gestaloValidarDatosCategoria(1, '  Limpieza  ', 'consumible');
comprobarCategoria(
    $datos === ['nombreCategoria' => 'Limpieza', 'tipoArticulo' => 'consumible'],
    'No valida ni normaliza el nombre y tipo de categoría.'
);
comprobarCategoria(
    gestaloValidarDatosCategoria(1, str_repeat('á', 100), 'duradero')['nombreCategoria'] === str_repeat('á', 100),
    'No acepta un nombre de 100 caracteres Unicode.'
);
comprobarCategoria(
    gestaloEtiquetaTipoArticulo('consumible') === 'Consumible'
        && gestaloEtiquetaTipoArticulo('duradero') === 'Duradero',
    'No muestra las etiquetas de tipo de artículo.'
);

foreach ([
    [0, 'Limpieza', 'consumible'],
    [1, '', 'consumible'],
    [1, str_repeat('á', 101), 'consumible'],
    [1, 'Limpieza', 'inventariable'],
] as [$empresa, $nombre, $tipo]) {
    try {
        gestaloValidarDatosCategoria($empresa, $nombre, $tipo);
        throw new RuntimeException('Acepta datos de categoría no válidos.');
    } catch (InvalidArgumentException $e) {
    }
}

echo "Validación de categorías de inventario: correcta.\n";
