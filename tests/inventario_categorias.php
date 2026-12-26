<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';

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
$sugerencias = gestaloCatalogoCategoriasSugeridas();
$sugerenciasConsumibles = array_filter(
    $sugerencias,
    static fn(array $categoria): bool => $categoria['tipoArticulo'] === 'consumible'
);
$sugerenciasDuraderas = array_filter(
    $sugerencias,
    static fn(array $categoria): bool => $categoria['tipoArticulo'] === 'duradero'
);
comprobarCategoria(
    count($sugerenciasConsumibles) === 5 && count($sugerenciasDuraderas) === 6,
    'Las categorías sugeridas no están agrupadas por tipo de artículo.'
);

$pdoSinUso = new class extends PDO {
    public function __construct()
    {
    }
};
foreach ([null, [], ['desconocida'], ['limpieza', 'limpieza'], ['limpieza' => true]] as $seleccion) {
    try {
        gestaloPrepararCategoriasSugeridas($pdoSinUso, 1, $seleccion);
        throw new RuntimeException('Acepta una selección sugerida no válida.');
    } catch (InvalidArgumentException $e) {
    }
}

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
