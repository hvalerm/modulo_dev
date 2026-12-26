<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Propiedades/GastosFijos/gastos_fijos.php';

$fijo = ['tipo' => 'alquiler', 'nombre' => '', 'importe' => '0',
    'moneda' => 'PEN', 'diaCobro' => '31'];
$personalizado = ['tipo' => 'personalizado', 'nombre' => ' Internet ',
    'importe' => '10,5', 'moneda' => 'USD', 'diaCobro' => '1'];
$resultado = gestaloValidarGastosFijos([$fijo, $personalizado, $personalizado]);
if ($resultado[0]['importe'] !== '0.00' || $resultado[0]['nombre'] !== null
    || $resultado[1]['nombre'] !== 'Internet' || $resultado[1]['importe'] !== '10.50'
    || $resultado[2]['diaCobro'] !== 1) {
    throw new RuntimeException('Los gastos válidos no se normalizaron correctamente.');
}
$diasConCeros = gestaloValidarGastosFijos([
    array_replace($fijo, ['diaCobro' => '01']),
    array_replace($personalizado, ['diaCobro' => '0031']),
]);
if ($diasConCeros[0]['diaCobro'] !== 1 || $diasConCeros[1]['diaCobro'] !== 31) {
    throw new RuntimeException('Los días con ceros iniciales no se normalizaron correctamente.');
}

$invalidos = [
    [$fijo, $fijo],
    [array_replace($personalizado, ['nombre' => '  '])],
    [array_replace($fijo, ['diaCobro' => '32'])],
    [array_replace($fijo, ['diaCobro' => '00'])],
    [array_replace($fijo, ['diaCobro' => '032'])],
    [array_replace($fijo, ['moneda' => 'XXX'])],
    [array_replace($fijo, ['importe' => '-1'])],
    [array_replace($fijo, ['tipo' => 'internet'])],
    [array_replace($fijo, ['importe' => ['1']])],
];
foreach ($invalidos as $datos) {
    try {
        gestaloValidarGastosFijos($datos);
        throw new RuntimeException('Se aceptó un gasto inválido.');
    } catch (InvalidArgumentException $e) {
    }
}
$formulario = gestaloGastosFijosDesdeFormulario([
    'alquiler' => ['activo' => '1', 'importe' => '0', 'moneda' => 'PEN', 'diaCobro' => '31'],
    'mantenimiento' => ['importe' => '', 'moneda' => '', 'diaCobro' => ''],
], [7 => ['nombre' => 'Internet', 'importe' => '10', 'moneda' => 'USD', 'diaCobro' => '1']]);
if (count($formulario) !== 2 || $formulario[1]['nombre'] !== 'Internet') {
    throw new RuntimeException('El formulario no conserva los gastos seleccionados.');
}
echo "Validación de gastos fijos correcta. Sin BD.\n";
