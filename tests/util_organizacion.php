<?php
declare(strict_types=1);

$util = __DIR__ . '/../Modulos/GESTALO/Nucleo/util';
require_once $util . '/confirmaciones.php';
require_once $util . '/personal_acceso.php';
require_once $util . '/solicitudes.php';
require_once $util . '/confirmaciones-reservas.php';

if (gestaloTelefonoInternacionalDigitos('+51 987 654 321') !== '51987654321'
    || gestaloTelefonoInternacionalDigitos('sin código internacional') !== null) {
    throw new RuntimeException('La validación de teléfonos debe cargar Composer desde su nueva ubicación.');
}
if (!isset(gestaloMonedas()['PEN'])) {
    throw new RuntimeException('El catálogo de monedas debe seguir disponible.');
}

echo "Entradas y recursos de utilidades: correctos. Sin BD.\n";
