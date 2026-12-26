<?php
function gestaloCobrosCuentaActual(): int
{
    $cuenta = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($cuenta === false) {
        throw new DomainException('No se pudo identificar la cuenta de la sesión para registrar el historial financiero.');
    }
    return (int) $cuenta;
}

function gestaloCobrosIniciarTransaccion(PDO $pdo): void
{
    if ($pdo->inTransaction()) {
        throw new LogicException('El flujo financiero debe controlar su propia transacción.');
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }
    $pdo->beginTransaction();
}

function gestaloCobrosBloquearReserva(
    PDO $pdo,
    int $empresa,
    int $idEstancia,
    ?int $idAlojamiento = null
): array {
    if (!$pdo->inTransaction()) {
        throw new LogicException('El bloqueo financiero requiere una transacción activa.');
    }
    gestaloBloquearEmpresa($pdo, $empresa);
    if ($idAlojamiento === null) {
        $consulta = $pdo->prepare(
            'SELECT idAlojamiento FROM vw_gestalo_estancias WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $consulta->execute([$empresa, $idEstancia]);
        $idAlojamiento = $consulta->fetchColumn();
        if ($idAlojamiento === false) {
            throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
        }
        $idAlojamiento = (int) $idAlojamiento;
    }
    $alojamiento = $pdo->prepare(
        'SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento
         FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idAlojamiento = ?'
        . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $alojamiento->execute([$empresa, $idAlojamiento]);
    $alojamientoActual = $alojamiento->fetch(PDO::FETCH_ASSOC);
    if ($alojamientoActual === false) {
        throw new DomainException('El alojamiento asociado no existe o no pertenece a esta empresa.');
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $reservas = $pdo->prepare(
            'SELECT idEstancia FROM vw_gestalo_estancias
             WHERE idEmpresa = ? AND idAlojamiento = ? ORDER BY idEstancia FOR UPDATE'
        );
        $reservas->execute([$empresa, $idAlojamiento]);
        $reservas->fetchAll(PDO::FETCH_COLUMN);
    }
    $reserva = gestaloBuscarReserva($pdo, $empresa, $idEstancia, true);
    if ($reserva === null || (int) $reserva['idAlojamiento'] !== $idAlojamiento) {
        throw new DomainException('La reserva o su alojamiento cambiaron. Vuelve a revisar la operación.');
    }
    return $reserva;
}

