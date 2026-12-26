<?php
function gestaloCobrosRegistrarAcumulado(
    PDO $pdo,
    int $empresa,
    array $reserva,
    string $importe,
    string $motivo
): int {
    $centavos = gestaloCentavos($importe);
    if ($centavos > 999999999999999) {
        throw new InvalidArgumentException('El acumulado supera el máximo permitido.');
    }
    $moneda = $reserva['monedaReserva'] ?? null;
    if (!is_string($moneda) || !preg_match('/\A[A-Z]{3}\z/', $moneda)) {
        throw new DomainException('No se conoce una moneda válida para registrar el acumulado.');
    }
    $revision = $pdo->prepare(
        'SELECT COALESCE(MAX(revision), 0) + 1 FROM vw_gestalo_cobro_acumulados
         WHERE idEmpresa = ? AND idEstancia = ?'
    );
    $revision->execute([$empresa, (int) $reserva['idEstancia']]);
    $numero = (int) $revision->fetchColumn();
    if ($numero < 1) throw new DomainException('No se pudo asignar la revisión del acumulado.');
    $insertar = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_acumulados
         (idEmpresa, idEstancia, revision, importe, moneda, idCuenta, motivo)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insertar->execute([
        $empresa, (int) $reserva['idEstancia'], $numero, gestaloImporte($centavos),
        $moneda, gestaloCobrosCuentaActual(), mb_substr(trim($motivo), 0, 500, 'UTF-8'),
    ]);
    return $numero;
}

function gestaloCobrosInsertarResolucion(
    PDO $pdo,
    int $empresa,
    int $idEstancia,
    string $tipo,
    string $moneda,
    string $importe,
    ?int $revisionLiquidacion,
    ?array $compromiso,
    ?string $tipoVinculo,
    string $motivo
): int {
    if (!in_array($tipo, ['donativo', 'devolucion'], true)) {
        throw new InvalidArgumentException('El tipo de resolución no es válido.');
    }
    $centavos = gestaloCentavos($importe);
    if ($centavos <= 0 || !preg_match('/\A[A-Z]{3}\z/', $moneda)) {
        throw new InvalidArgumentException('El importe o moneda de la resolución no es válido.');
    }
    if ($compromiso === null && $tipoVinculo !== null) {
        throw new InvalidArgumentException('No se puede asociar una resolución sin un compromiso identificado.');
    }
    if ($compromiso !== null && !in_array($tipoVinculo, ['origen_verificado', 'imputacion_autorizada'], true)) {
        throw new InvalidArgumentException('Indica si el vínculo del compromiso está verificado o fue imputado.');
    }
    $cabecera = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_resoluciones
         (idEmpresa, idEstancia, tipo, moneda, revisionLiquidacion) VALUES (?, ?, ?, ?, ?)'
    );
    $cabecera->execute([$empresa, $idEstancia, $tipo, $moneda, $revisionLiquidacion]);
    $idResolucion = (int) $pdo->lastInsertId();
    if ($idResolucion < 1) {
        throw new DomainException('No se pudo obtener el identificador de la resolución.');
    }
    $historial = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_resoluciones_historial
         (idEmpresa, idEstancia, idResolucion, revision, importe, revisionCompromiso,
          numeroCompromiso, tipoVinculoCompromiso, idCuenta, motivo)
         VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?)'
    );
    $historial->execute([
        $empresa, $idEstancia, $idResolucion, gestaloImporte($centavos),
        $compromiso['revision'] ?? null, $compromiso['numero'] ?? null, $tipoVinculo,
        gestaloCobrosCuentaActual(), mb_substr(trim($motivo), 0, 500, 'UTF-8'),
    ]);
    return $idResolucion;
}

