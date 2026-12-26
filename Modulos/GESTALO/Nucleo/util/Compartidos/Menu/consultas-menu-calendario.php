<?php
function gestaloBuscarAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.nombreAlojamiento, a.disponible, a.precio, a.tipoMoneda,
                i.nombreInmueble, i.zonaHoraria, i.horaEntrada, i.horaSalida
         FROM vw_gestalo_alojamientos a
         INNER JOIN vw_gestalo_inmuebles i
             ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ?
             AND a.habilitado = 1 AND a.eliminado = 0
             AND i.habilitado = 1 AND i.eliminado = 0'
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    return $alojamiento === false ? null : $alojamiento;
}

function gestaloReservasCalendario(PDO $pdo, int $idEmpresa, int $idAlojamiento, DateTimeZone $zona): array
{
    $stmt = $pdo->prepare(
        "SELECT previstoCheckIn, previstoCheckOut, checkIn, checkOut, estado
         FROM vw_gestalo_estancias
         WHERE idEmpresa = ? AND idAlojamiento = ? AND estado IN ('reservada', 'en curso')
         ORDER BY checkIn, idEstancia"
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $utc = new DateTimeZone('UTC');
    $reservas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $reserva) {
        $entrada = $reserva['estado'] === 'reservada'
            ? $reserva['previstoCheckIn']
            : $reserva['checkIn'];
        $salida = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckOut'] : null;
        if (!is_string($entrada) || ($reserva['estado'] === 'reservada' && !is_string($salida))) {
            throw new UnexpectedValueException('Una reserva activa no tiene fechas completas.');
        }
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $entrada, $utc);
        $fin = $salida === null ? null : DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $salida, $utc);
        if ($inicio === false || $fin === false
            || $inicio->format('Y-m-d H:i:s') !== $entrada
            || ($fin !== null && ($fin->format('Y-m-d H:i:s') !== $salida || $fin <= $inicio))) {
            throw new UnexpectedValueException('Una reserva activa tiene fechas invalidas.');
        }
        $diaInicio = $inicio->setTimezone($zona)->format('Y-m-d');
        $diaFin = $fin?->setTimezone($zona)->format('Y-m-d');
        $reservas[] = [
            'inicio' => $diaInicio, 'fin' => $diaFin,
            'inicioUTC' => $inicio->getTimestamp(), 'finUTC' => $fin?->getTimestamp(),
        ];
    }
    return $reservas;
}

