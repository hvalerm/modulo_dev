<?php
function gestaloMonedas(): array
{
    static $monedas = null;
    if ($monedas === null) {
        $contenido = file_get_contents(__DIR__ . '/monedas.json');
        if ($contenido === false) {
            throw new RuntimeException('No se pudo cargar el catalogo de monedas.');
        }
        try {
            $catalogo = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('El catalogo de monedas no es valido.', 0, $e);
        }
        if (!is_array($catalogo['monedas'] ?? null) || $catalogo['monedas'] === []) {
            throw new RuntimeException('El catalogo de monedas esta vacio o incompleto.');
        }
        foreach ($catalogo['monedas'] as $datos) {
            if (!is_array($datos) || !is_string($datos['nombre'] ?? null) || trim($datos['nombre']) === '') {
                throw new RuntimeException('El catalogo de monedas contiene una moneda sin nombre valido.');
            }
        }
        $monedas = $catalogo['monedas'];
    }
    return $monedas;
}

function gestaloValidarTipoMoneda(string $moneda): string
{
    $moneda = trim($moneda);
    if (!isset(gestaloMonedas()[$moneda])) {
        throw new InvalidArgumentException('Selecciona una moneda valida del catalogo.');
    }
    return $moneda;
}

function gestaloValidarPrecio(string $precio): string
{
    $precio = str_replace(',', '.', trim($precio));
    if (preg_match('/\A[0-9]{1,11}(?:\.[0-9]{1,2})?\z/', $precio) !== 1) {
        throw new InvalidArgumentException('Ingresa un precio entre 0 y 99999999999.99, con hasta dos decimales.');
    }
    [$entero, $decimales] = array_pad(explode('.', $precio, 2), 2, '');
    return (ltrim($entero, '0') ?: '0') . '.' . str_pad($decimales, 2, '0');
}
