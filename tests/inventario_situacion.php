<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';

function comprobarSituacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$filtros = gestaloValidarFiltrosSituacionInventario(1, '  jabón  ', 7, 'almacen', 'en_almacen');
comprobarSituacion($filtros === [
    'buscar' => 'jabón',
    'idCategoria' => 7,
    'ubicacion' => 'almacen',
    'estado' => 'en_almacen',
], 'No valida ni normaliza los filtros de situación.');
comprobarSituacion(
    gestaloValidarFiltrosSituacionInventario(1, '', null, '', '') === [
        'buscar' => '',
        'idCategoria' => null,
        'ubicacion' => '',
        'estado' => '',
    ],
    'No acepta filtros de situación vacíos.'
);

$etiquetas = [
    'en_almacen' => 'En almacén',
    'en_inmueble' => 'En inmueble',
    'en_mantenimiento' => 'En mantenimiento',
    'consumida' => 'Consumida',
    'retirada' => 'Retirada',
    'perdida' => 'Pérdida',
];
foreach ($etiquetas as $estado => $etiqueta) {
    comprobarSituacion(
        gestaloEtiquetaEstadoUnidadInventario($estado) === $etiqueta,
        'No muestra correctamente la etiqueta del estado ' . $estado . '.'
    );
}

foreach ([
    [0, '', null, '', ''],
    [1, str_repeat('á', 256), null, '', ''],
    [1, '', 0, '', ''],
    [1, '', null, 'ubicacion_invalida', ''],
    [1, '', null, '', 'estado_invalido'],
] as [$empresa, $buscar, $categoria, $ubicacion, $estado]) {
    try {
        gestaloValidarFiltrosSituacionInventario($empresa, $buscar, $categoria, $ubicacion, $estado);
        throw new RuntimeException('Acepta filtros de situación no válidos.');
    } catch (InvalidArgumentException $e) {
    }
}

try {
    gestaloEtiquetaEstadoUnidadInventario('estado_invalido');
    throw new RuntimeException('Acepta una etiqueta de estado inexistente.');
} catch (InvalidArgumentException $e) {
}

echo "Validación de situación de inventario: correcta.\n";
