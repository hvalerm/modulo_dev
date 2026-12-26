<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Reservas/Consultas/reservas-consulta.php';

$reserva = ['checkIn' => '2026-12-22 20:00:00', 'previstoCheckOut' => '2026-12-23 16:00:00'];

foreach (['2026-12-23 15:59:00', '2026-12-23 16:00:00'] as $salida) {
    $criterios = gestaloCriteriosCheckout($reserva, $salida, 'previstas', '', '');
    if ($criterios['salidaTardia'] || $criterios['cargoTardio'] !== '0.00') {
        throw new RuntimeException('Una salida a tiempo no debe generar cargo tardío.');
    }
}
$criterios = gestaloCriteriosCheckout($reserva, '2026-12-23 16:01:00', 'confirmadas', 'si', '12.50');
if (!$criterios['salidaTardia'] || $criterios['cargoTardio'] !== '12.50'
    || $criterios['baseCobro'] !== 'confirmadas') {
    throw new RuntimeException('No se conserva la decisión de salida tardía y cobro real.');
}
$criterios = gestaloCriteriosCheckout($reserva, '2026-12-24 16:00:00', 'previstas', 'no', '');
if (!$criterios['salidaTardia'] || $criterios['cargoTardio'] !== '0.00') {
    throw new RuntimeException('La salida tardía sin cargo debe conservarse sin importe.');
}
foreach ([
    ['2026-12-23 16:01:00', 'previstas', '', ''],
    ['2026-12-23 16:01:00', 'previstas', 'si', '0'],
    ['2026-12-22 20:00:00', 'previstas', '', ''],
    ['2026-12-23 15:00:00', 'otra', '', ''],
] as [$salida, $base, $cargo, $importe]) {
    try {
        gestaloCriteriosCheckout($reserva, $salida, $base, $cargo, $importe);
    } catch (InvalidArgumentException $e) {
        continue;
    }
    throw new RuntimeException('Se aceptaron criterios de salida inválidos.');
}

echo "Criterios de check-out correctos.\n";
