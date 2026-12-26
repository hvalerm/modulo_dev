<?php

function gestaloCentavos(string $valor): int
{
    $valor = str_replace(',', '.', trim($valor));
    if (PHP_INT_SIZE < 8 || !preg_match('/\A[0-9]{1,13}(?:\.[0-9]{1,2})?\z/', $valor)) {
        throw new InvalidArgumentException('El importe no es válido o supera el máximo permitido.');
    }
    [$entero, $decimal] = array_pad(explode('.', $valor, 2), 2, '');
    return (int) $entero * 100 + (int) str_pad($decimal, 2, '0');
}

function gestaloImporte(int $centavos): string
{
    return intdiv($centavos, 100) . '.' . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
}

function gestaloSaldoCobroReserva(?string $cobrado, ?string $total, array $donativos, array $devoluciones): array
{
    $sumar = static function (array $importes): int {
        $suma = 0;
        foreach ($importes as $importe) {
            if (!is_string($importe)) {
                throw new InvalidArgumentException('El importe de la resolución no es válido.');
            }
            $centavos = gestaloCentavos($importe);
            if ($centavos > PHP_INT_MAX - $suma) {
                throw new InvalidArgumentException('La suma de resoluciones supera el máximo permitido.');
            }
            $suma += $centavos;
        }
        return $suma;
    };
    $donado = $sumar($donativos);
    $devuelto = $sumar($devoluciones);
    $centavosCobrado = $cobrado === null ? null : gestaloCentavos($cobrado);
    $centavosTotal = $total === null ? null : gestaloCentavos($total);
    $pendiente = null;
    $deuda = null;
    if ($centavosCobrado !== null && $centavosTotal !== null) {
        if ($donado > PHP_INT_MAX - $centavosTotal
            || $devuelto > PHP_INT_MAX - $centavosTotal - $donado) {
            throw new InvalidArgumentException('El saldo supera el máximo permitido.');
        }
        $diferencia = $centavosCobrado - ($centavosTotal + $donado + $devuelto);
        $pendiente = gestaloImporte(max($diferencia, 0));
        $deuda = gestaloImporte(max(-$diferencia, 0));
    }
    return [
        'donativos' => gestaloImporte($donado),
        'devoluciones' => gestaloImporte($devuelto),
        'pendienteDevolucion' => $pendiente,
        'deuda' => $deuda,
    ];
}

function gestaloTotalReserva(string $precio, string $entrada, string $salida): array
{
    $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $entrada, new DateTimeZone('UTC'));
    $fin = DateTimeImmutable::createFromFormat('!Y-m-d', $salida, new DateTimeZone('UTC'));
    if ($inicio === false || $fin === false || $inicio->format('Y-m-d') !== $entrada
        || $fin->format('Y-m-d') !== $salida || $fin <= $inicio) {
        throw new InvalidArgumentException('Las fechas de la reserva no son válidas.');
    }
    $noches = (int) $inicio->diff($fin)->days;
    $centavos = gestaloCentavos($precio);
    if ($centavos > 0 && $noches > intdiv(999999999999999, $centavos)) {
        throw new InvalidArgumentException('El total de la reserva supera el máximo permitido.');
    }
    return ['noches' => $noches, 'precio' => gestaloImporte($centavos), 'total' => gestaloImporte($centavos * $noches)];
}

function gestaloCalcularCancelacion(array $reserva, array $entrada): array
{
    $modalidad = $entrada['modalidadCancelacion'] ?? null;
    if (!in_array($modalidad, ['gratuita', 'total', 'monto', 'porcentaje'], true)) {
        throw new InvalidArgumentException('Selecciona cómo se cobrará la cancelación.');
    }
    $total = $reserva['totalReserva'] ?? null;
    $moneda = $reserva['monedaReserva'] ?? null;
    if (!is_string($total) || !is_string($moneda) || $moneda === '') {
        throw new DomainException('La reserva no tiene total y moneda registrados. Contacta al administrador.');
    }
    $base = gestaloCentavos($total);
    $valor = null;
    $cargo = 0;
    if ($modalidad === 'total') {
        $cargo = $base;
    } elseif ($modalidad === 'monto' || $modalidad === 'porcentaje') {
        $valor = gestaloCentavos(is_string($entrada['valorCancelacion'] ?? null) ? $entrada['valorCancelacion'] : '');
        if ($valor <= 0 || ($modalidad === 'monto' && $valor > $base)
            || ($modalidad === 'porcentaje' && $valor > 10000)) {
            throw new InvalidArgumentException('El importe o porcentaje debe ser mayor que cero y no superar el total o el 100 %.');
        }
        $cargo = $modalidad === 'monto'
            ? $valor
            : intdiv($base, 10000) * $valor + intdiv(($base % 10000) * $valor + 5000, 10000);
    }
    if ($modalidad !== 'gratuita' && $cargo <= 0) {
        throw new InvalidArgumentException('El cargo debe ser mayor que cero. Para no cobrar, selecciona cancelación gratuita.');
    }
    $estado = $modalidad === 'gratuita' ? null : ($entrada['estadoCobro'] ?? null);
    if ($modalidad !== 'gratuita' && !in_array($estado, ['pendiente', 'cobrado'], true)) {
        throw new InvalidArgumentException('Indica si el cargo está pendiente o cobrado.');
    }
    return [
        'modalidadCancelacion' => $modalidad, 'valorCancelacion' => $valor === null ? null : gestaloImporte($valor),
        'montoCancelacion' => gestaloImporte($cargo), 'estadoCobroCancelacion' => $estado,
    ];
}
