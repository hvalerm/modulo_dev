<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Reservas/importes.php';

function comprobarCobros(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$saldo = gestaloSaldoCobroReserva('150.00', '100.00', ['10.00'], ['12.50', '7.50']);
comprobarCobros($saldo === [
    'donativos' => '10.00', 'devoluciones' => '20.00',
    'pendienteDevolucion' => '20.00', 'deuda' => '0.00',
], 'No se calcularon los importes y el excedente.');

$saldo = gestaloSaldoCobroReserva('150.00', '140.00', ['10.00'], ['20.00']);
comprobarCobros($saldo['pendienteDevolucion'] === '0.00' && $saldo['deuda'] === '20.00',
    'Una modificación posterior debe mostrar la deuda.');

foreach ([[null, '100.00'], ['0.00', null]] as [$cobrado, $total]) {
    $saldo = gestaloSaldoCobroReserva($cobrado, $total, [], []);
    comprobarCobros($saldo['pendienteDevolucion'] === null && $saldo['deuda'] === null,
        'Un importe desconocido no debe mostrarse como cero.');
}
comprobarCobros(gestaloSaldoCobroReserva('0.00', '0.00', [], [])['deuda'] === '0.00',
    'Cero conocido no debe tratarse como desconocido.');

try {
    gestaloSaldoCobroReserva('1.00', '1.00', ['-1.00'], []);
    throw new RuntimeException('Se aceptó una resolución negativa.');
} catch (InvalidArgumentException $e) {
    comprobarCobros($e->getMessage() !== '', 'No se explicó el importe inválido.');
}

echo "Cálculo de cobros de reservas: correcto.\n";
