<?php
function gestaloEtiquetaEventoCompra(string $tipoEvento): string
{
    return match ($tipoEvento) {
        'creada' => 'Compra en preparación creada',
        'editada' => 'Compra en preparación editada',
        'ordenada' => 'Compra ordenada',
        'recepcion' => 'Recepción registrada',
        'cancelada' => 'Compra cancelada',
        default => throw new InvalidArgumentException('El evento de compra no es válido.'),
    };
}

function gestaloRegistrarEventoCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCompra,
    int $idCuentaActor,
    string $tipoEvento
): void {
    if ($idEmpresa < 1 || $idCompra < 1 || $idCuentaActor < 1
        || !in_array($tipoEvento, ['creada', 'editada', 'ordenada', 'recepcion', 'cancelada'], true)) {
        throw new InvalidArgumentException('Los datos de auditoría de la compra no son válidos.');
    }
    $stmt = $pdo->prepare(
        'INSERT INTO vw_gestalo_compras_eventos
            (idEmpresa, idCompra, idCuentaActor, tipoEvento)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$idEmpresa, $idCompra, $idCuentaActor, $tipoEvento]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('No se pudo registrar la actividad de la compra.');
    }
}

function gestaloListarEventosCompra(PDO $pdo, int $idEmpresa, int $idCompra): array
{
    if ($idEmpresa < 1 || $idCompra < 1) {
        throw new InvalidArgumentException('La compra indicada no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT e.idEvento, e.tipoEvento, e.fechaEvento, e.idCuentaActor,
                c.nombreCuenta, c.correoCuenta
         FROM vw_gestalo_compras_eventos AS e
         LEFT JOIN vw_gestalo_cuentas AS c
           ON c.idEmpresa = e.idEmpresa AND c.idCuenta = e.idCuentaActor
         WHERE e.idEmpresa = ? AND e.idCompra = ?
         ORDER BY e.fechaEvento, e.idEvento'
    );
    $stmt->execute([$idEmpresa, $idCompra]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

