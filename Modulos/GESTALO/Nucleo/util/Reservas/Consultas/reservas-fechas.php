<?php
function gestaloFechaLocalReserva(string $fecha, string $hora, DateTimeZone $zona): DateTimeImmutable
{
    $texto = $fecha . ' ' . $hora;
    $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $texto, new DateTimeZone('UTC'));
    if ($local === false || $local->format('Y-m-d H:i:s') !== $texto) {
        throw new InvalidArgumentException('La fecha o el horario del inmueble no es válido.');
    }
    $instante = $local->getTimestamp();
    $transiciones = $zona->getTransitions($instante - 172800, $instante + 172800);
    if ($transiciones === false) {
        throw new UnexpectedValueException('No se pudieron consultar las transiciones de la zona horaria.');
    }
    $candidatos = [];
    foreach ($transiciones as $transicion) {
        $candidato = (new DateTimeImmutable('@' . ($instante - $transicion['offset'])))->setTimezone($zona);
        if ($candidato->format('Y-m-d H:i:s') === $texto) {
            $candidatos[$candidato->getTimestamp()] = $candidato;
        }
    }
    if (count($candidatos) !== 1) {
        throw new DomainException('La fecha y hora local no existe o es ambigua por el cambio de horario.');
    }
    return reset($candidatos);
}

function gestaloZonaReserva(?string $nombre): ?DateTimeZone
{
    static $identificadores = null, $zonas = [];
    $identificadores ??= array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    if ($nombre === null || !isset($identificadores[$nombre])) return null;
    return $zonas[$nombre] ??= new DateTimeZone($nombre);
}

function gestaloFechaReservaLocal(?string $utc, ?string $zona, string $formato = 'd/m/Y H:i'): ?string
{
    if ($utc === null || $utc === '') return null;
    $instante = gestaloFechaSqlReserva($utc);
    $zonaLocal = gestaloZonaReserva($zona);
    if ($instante === null || $zonaLocal === null) {
        throw new DomainException('La reserva tiene una fecha o zona horaria inválida. Contacta al administrador.');
    }
    return $instante->setTimezone($zonaLocal)->format($formato);
}

function gestaloMostrarFechaReserva(?string $utc, ?string $zona, string $sinFecha = 'No registrada'): string
{
    if ($utc === null || $utc === '') return $sinFecha;
    try {
        return gestaloFechaReservaLocal($utc, $zona) . ' (' . $zona . ')';
    } catch (DomainException $e) {
        error_log('GESTALO: ' . $e->getMessage());
        return 'Fecha o zona horaria no válida';
    }
}

function gestaloParsearFechaReserva(?string $valor, string $campo, ?string $zona, ?string $anterior = null): ?string
{
    if ($valor === null || trim($valor) === '') {
        return null;
    }
    $valor = trim($valor);
    $formatos = ['Y-m-d\TH:i', 'Y-m-d H:i:s'];
    $fecha = false;
    foreach ($formatos as $formato) {
        $candidata = DateTimeImmutable::createFromFormat('!' . $formato, $valor, new DateTimeZone('UTC'));
        $errores = DateTimeImmutable::getLastErrors();
        if ($candidata !== false
            && ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0))
            && $candidata->format($formato) === $valor) {
            $fecha = $candidata;
            break;
        }
    }
    if (!$fecha) {
        throw new InvalidArgumentException('La fecha de ' . $campo . ' no es válida.');
    }
    $zonaLocal = gestaloZonaReserva($zona);
    if ($zonaLocal === null) {
        throw new DomainException('La reserva no tiene una zona horaria válida. Contacta al administrador.');
    }
    $formato = str_contains($valor, 'T') ? 'Y-m-d\TH:i' : 'Y-m-d H:i:s';
    if ($anterior !== null && gestaloFechaReservaLocal($anterior, $zona, $formato) === $valor) {
        return $anterior;
    }
    return gestaloFechaLocalReserva($fecha->format('Y-m-d'), $fecha->format('H:i:s'), $zonaLocal)
        ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function gestaloFechasUtcModificacion(array $datos, array $actual): array
{
    $fechas = [];
    foreach (['previstoCheckIn' => 'previsto check-in', 'previstoCheckOut' => 'previsto check-out',
        'checkIn' => 'check-in', 'checkOut' => 'check-out'] as $campo => $etiqueta) {
        $valor = $datos[$campo] ?? '';
        if (!is_string($valor)) throw new InvalidArgumentException('La fecha de ' . $etiqueta . ' no es válida.');
        $fechas[$campo] = gestaloParsearFechaReserva($valor, $etiqueta, $actual['zonaHoraria'], $actual[$campo]);
    }
    return $fechas;
}

function gestaloValidarRangoReserva(?string $entrada, ?string $salida, string $prefijo): void
{
    if ($entrada !== null && $salida !== null && $salida <= $entrada) {
        throw new InvalidArgumentException('La salida ' . $prefijo . ' debe ser posterior a la entrada ' . $prefijo . '.');
    }
}

function gestaloFechaSqlReserva(?string $valor): ?DateTimeImmutable
{
    if ($valor === null) {
        return null;
    }
    static $utc = null;
    $utc ??= new DateTimeZone('UTC');
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $valor, $utc);
    $errores = DateTimeImmutable::getLastErrors();
    if ($fecha === false
        || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
        || $fecha->format('Y-m-d H:i:s') !== $valor) {
        return null;
    }
    return $fecha;
}

function gestaloCriteriosCheckout(array $reserva, string $salida, string $base, string $cargoTardio, string $importe): array
{
    $entrada = gestaloFechaSqlReserva($reserva['checkIn'] ?? null);
    $prevista = gestaloFechaSqlReserva($reserva['previstoCheckOut'] ?? null);
    $real = gestaloFechaSqlReserva($salida);
    if ($entrada === null || $prevista === null || $real === null || $real <= $entrada) {
        throw new InvalidArgumentException('La salida real debe ser posterior al check-in y la reserva debe tener una salida prevista válida.');
    }
    if (!in_array($base, ['previstas', 'confirmadas'], true)) {
        throw new InvalidArgumentException('Elige si el cobro llega hasta la salida prevista o la salida real.');
    }
    $tardia = $real > $prevista;
    if ($tardia && !in_array($cargoTardio, ['si', 'no'], true)) {
        throw new InvalidArgumentException('Indica si se aplicará un cargo por salida tardía.');
    }
    $centavos = 0;
    if ($tardia && $cargoTardio === 'si') {
        $centavos = gestaloCentavos($importe);
        if ($centavos <= 0 || $centavos > 9999999999999) {
            throw new InvalidArgumentException('Ingresa un cargo tardío positivo dentro del límite permitido.');
        }
    }
    return [
        'checkOut' => $salida, 'baseCobro' => $base, 'salidaTardia' => $tardia,
        'cargoTardio' => gestaloImporte($centavos),
    ];
}

