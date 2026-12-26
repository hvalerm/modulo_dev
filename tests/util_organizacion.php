<?php
declare(strict_types=1);

$util = __DIR__ . '/../Modulos/GESTALO/Nucleo/util';
require_once $util . '/Compartidos/db.php';
require_once $util . '/Confirmaciones/confirmaciones.php';
require_once $util . '/Personal/Acceso/personal_acceso.php';
require_once $util . '/Solicitudes/solicitudes.php';
require_once $util . '/Confirmaciones/Reservas/confirmaciones-reservas.php';

if (glob($util . '/*.php') !== []) {
    throw new RuntimeException('Los PHP de util deben estar organizados en sus carpetas funcionales.');
}
$utilAnfitrion = realpath(__DIR__ . '/../Complementos/util');
if ($utilAnfitrion === false || realpath(gestaloDirectorioUtil()) !== $utilAnfitrion) {
    throw new RuntimeException('El conector de GESTALO debe localizar las utilidades del anfitrión.');
}
if (gestaloTelefonoInternacionalDigitos('+51 987 654 321') !== '51987654321'
    || gestaloTelefonoInternacionalDigitos('sin código internacional') !== null) {
    throw new RuntimeException('La validación de teléfonos debe cargar Composer desde su nueva ubicación.');
}
if (!isset(gestaloMonedas()['PEN'])) {
    throw new RuntimeException('El catálogo de monedas debe seguir disponible.');
}

echo "Entradas y recursos de utilidades: correctos. Sin BD.\n";
