<?php
require_once __DIR__ . '/monedas.php';

function gestaloValidarGastosFijos(mixed $entrada): array
{
    if (!is_array($entrada) || !array_is_list($entrada)) {
        throw new InvalidArgumentException('Los gastos fijos no son válidos.');
    }

    $gastos = [];
    $fijos = [];
    foreach ($entrada as $gasto) {
        if (!is_array($gasto)
            || array_diff(array_keys($gasto), ['tipo', 'nombre', 'importe', 'moneda', 'diaCobro'])
            || !is_string($gasto['tipo'] ?? null)
            || !is_string($gasto['nombre'] ?? null)
            || !is_string($gasto['importe'] ?? null)
            || !is_string($gasto['moneda'] ?? null)
            || !is_string($gasto['diaCobro'] ?? null)) {
            throw new InvalidArgumentException('Completa los datos de cada gasto fijo.');
        }

        $tipo = $gasto['tipo'];
        $nombre = trim($gasto['nombre']);
        if (!in_array($tipo, ['alquiler', 'mantenimiento', 'administracion', 'personalizado'], true)) {
            throw new InvalidArgumentException('El tipo de gasto fijo no es válido.');
        }
        if ($tipo === 'personalizado') {
            if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
                throw new InvalidArgumentException('Indica un nombre de gasto de hasta 100 caracteres.');
            }
        } elseif ($nombre !== '') {
            throw new InvalidArgumentException('Las categorías predefinidas no admiten un nombre personalizado.');
        } elseif (isset($fijos[$tipo])) {
            throw new InvalidArgumentException('Las categorías de gastos fijos no pueden repetirse.');
        } else {
            $fijos[$tipo] = true;
        }

        if (!preg_match('/\A0*(?:[1-9]|[12][0-9]|3[01])\z/', $gasto['diaCobro'])) {
            throw new InvalidArgumentException('Selecciona un día de cobro entre 1 y 31.');
        }
        $gastos[] = [
            'tipo' => $tipo,
            'nombre' => $tipo === 'personalizado' ? $nombre : null,
            'importe' => gestaloValidarPrecio($gasto['importe']),
            'moneda' => gestaloValidarTipoMoneda($gasto['moneda']),
            'diaCobro' => (int) $gasto['diaCobro'],
        ];
    }
    return $gastos;
}

function gestaloGastosFijosDesdeFormulario(mixed $fijos, mixed $personalizados): array
{
    if (!is_array($fijos) || !is_array($personalizados)
        || array_diff(array_keys($fijos), ['alquiler', 'mantenimiento', 'administracion'])) {
        throw new InvalidArgumentException('Los gastos fijos no son válidos.');
    }
    $entrada = [];
    foreach ($fijos as $tipo => $gasto) {
        if (!is_array($gasto) || array_diff(array_keys($gasto), ['activo', 'importe', 'moneda', 'diaCobro'])
            || (array_key_exists('activo', $gasto) && $gasto['activo'] !== '1')) {
            throw new InvalidArgumentException('Las opciones de gastos fijos no son válidas.');
        }
        foreach (['importe', 'moneda', 'diaCobro'] as $campo) {
            if (array_key_exists($campo, $gasto) && !is_string($gasto[$campo])) {
                throw new InvalidArgumentException('Los datos del gasto fijo no son válidos.');
            }
        }
        if (isset($gasto['activo'])) {
            $entrada[] = ['tipo' => $tipo, 'nombre' => '', 'importe' => $gasto['importe'] ?? null,
                'moneda' => $gasto['moneda'] ?? null, 'diaCobro' => $gasto['diaCobro'] ?? null];
        }
    }
    foreach ($personalizados as $gasto) {
        if (!is_array($gasto) || array_diff(array_keys($gasto), ['nombre', 'importe', 'moneda', 'diaCobro'])) {
            throw new InvalidArgumentException('Los gastos personalizados no son válidos.');
        }
        $entrada[] = ['tipo' => 'personalizado', 'nombre' => $gasto['nombre'] ?? null,
            'importe' => $gasto['importe'] ?? null, 'moneda' => $gasto['moneda'] ?? null,
            'diaCobro' => $gasto['diaCobro'] ?? null];
    }
    return gestaloValidarGastosFijos($entrada);
}
