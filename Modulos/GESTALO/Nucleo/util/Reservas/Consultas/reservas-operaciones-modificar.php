<?php
function gestaloModificarReserva(PDO $pdo, int $idEmpresa, int $idEstancia, array $datos, ?array $confirmados = null): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
        }
        if ($confirmados !== null) {
            foreach ($confirmados as $campo => $valor) {
                if ($campo === 'planTarifas' || $campo === 'planHuespedes') continue;
                if (!array_key_exists($campo, $actual) || $actual[$campo] !== $valor) {
                    throw new DomainException('La reserva cambió desde la confirmación. Revisa y solicita nuevamente la modificación.');
                }
            }
        }
        if (in_array($actual['estado'], ['reservada', 'en curso'], true)) {
            if ($actual['estado'] === 'en curso' && $datos['checkOut'] !== $actual['checkOut']) {
                throw new DomainException('Registra la salida real desde Check-out.');
            }
            $inicio = $actual['estado'] === 'reservada' ? $datos['previstoCheckIn'] : $datos['checkIn'];
            $fin = $actual['estado'] === 'reservada' ? $datos['previstoCheckOut'] : ($datos['checkOut'] ?? $datos['previstoCheckOut']);
            if ($inicio === null || $fin === null || $fin <= $inicio) {
                throw new DomainException('Una reserva activa necesita fechas de entrada y salida completas y válidas.');
            }
            gestaloComprobarDisponibilidadReserva($pdo, $idEmpresa, (int) $actual['idAlojamiento'], $inicio, $fin, $idEstancia);
        }
        $plan = gestaloPlanTarifasReserva($pdo, $idEmpresa, $actual, $datos);
        if ($plan !== null) gestaloValidarCargoCancelacionConTotal($actual, $plan['total']);
        if ($confirmados === null
            && (($plan['cargosRetirados'] ?? []) !== [] || ($plan['cargosNuevos'] ?? []) !== [])) {
            throw new DomainException('Confirma los cargos extra antes de modificar la reserva.');
        }
        if ($confirmados !== null && ($confirmados['planTarifas'] ?? null) !== $plan) {
            throw new DomainException('Las tarifas cambiaron desde la confirmación. Revisa nuevamente la modificación.');
        }
        $planHuespedes = isset($datos['huespedes'])
            ? gestaloPrepararHuespedesModificacion($pdo, $idEmpresa, $actual, $datos['huespedes'], true)
            : null;
        if ($confirmados !== null && ($confirmados['planHuespedes'] ?? null) !== $planHuespedes) {
            throw new DomainException('Los huéspedes cambiaron desde la confirmación. Revisa nuevamente la modificación.');
        }
        if ($plan !== null) {
            $eliminarNocheCargo = $pdo->prepare(
                'DELETE FROM vw_gestalo_estancias_cargos_extra_noches
                 WHERE idEmpresa = ? AND idEstancia = ? AND idCargoExtra = ? AND fecha = ?'
            );
            $eliminarCargo = $pdo->prepare(
                'DELETE FROM vw_gestalo_estancias_cargos_extra WHERE idEmpresa = ? AND idEstancia = ? AND idCargoExtra = ?'
            );
            foreach ($plan['cargosRetirados'] as $cargo) {
                foreach ($cargo['nochesRetiradas'] as $fecha) {
                    $eliminarNocheCargo->execute([$idEmpresa, $idEstancia, $cargo['id'], $fecha]);
                }
                if (count($cargo['nochesRetiradas']) === count($cargo['noches'])) {
                    $eliminarCargo->execute([$idEmpresa, $idEstancia, $cargo['id']]);
                }
            }
            if ($plan['persistidas']) {
                $eliminar = $pdo->prepare('DELETE FROM vw_gestalo_estancias_noches WHERE idEmpresa = ? AND idEstancia = ? AND fecha = ?');
                foreach (array_diff_key($plan['anteriores'], $plan['noches']) as $fecha => $precio) {
                    $eliminar->execute([$idEmpresa, $idEstancia, $fecha]);
                }
            }
            $insertar = $pdo->prepare('INSERT INTO vw_gestalo_estancias_noches (idEmpresa, idEstancia, fecha, precioNoche) VALUES (?, ?, ?, ?)');
            $nuevas = $plan['persistidas'] ? array_diff_key($plan['noches'], $plan['anteriores']) : $plan['noches'];
            foreach ($nuevas as $fecha => $precio) {
                $insertar->execute([$idEmpresa, $idEstancia, $fecha, $precio]);
            }
            if ($plan['cargosNuevos'] !== []) {
                $insertarCargo = $pdo->prepare(
                    'INSERT INTO vw_gestalo_estancias_cargos_extra (idEmpresa, idEstancia, importeNoche, descripcion)
                     VALUES (?, ?, ?, ?)'
                );
                $insertarNocheCargo = $pdo->prepare(
                    'INSERT INTO vw_gestalo_estancias_cargos_extra_noches (idEmpresa, idEstancia, idCargoExtra, fecha)
                     VALUES (?, ?, ?, ?)'
                );
                foreach ($plan['cargosNuevos'] as $cargo) {
                    $insertarCargo->execute([
                        $idEmpresa, $idEstancia, $cargo['importe'],
                        $cargo['descripcion'] === '' ? null : $cargo['descripcion'],
                    ]);
                    $idCargo = (int) $pdo->lastInsertId();
                    if ($idCargo < 1) {
                        throw new RuntimeException('No se pudo identificar el nuevo cargo extra de la reserva.');
                    }
                    foreach ($cargo['noches'] as $fecha) {
                        $insertarNocheCargo->execute([$idEmpresa, $idEstancia, $idCargo, $fecha]);
                    }
                }
            }
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias
             SET previstoCheckIn = ?, previstoCheckOut = ?, checkIn = ?, checkOut = ?, precioNoche = ?, totalReserva = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute([
            $datos['previstoCheckIn'], $datos['previstoCheckOut'],
            $datos['checkIn'], $datos['checkOut'], $plan['precioNoche'] ?? $actual['precioNoche'],
            $plan['total'] ?? $actual['totalReserva'], $idEmpresa, $idEstancia,
        ]);
        if ($planHuespedes !== null && $planHuespedes['cambio']) {
            $retirados = array_diff($planHuespedes['acompanantesAnteriores'], $planHuespedes['acompanantes']);
            if ($retirados !== []) {
                $eliminar = $pdo->prepare(
                    'DELETE FROM vw_gestalo_estancias_acompanantes WHERE idEmpresa = ? AND idEstancia = ? AND idHuesped = ?'
                );
                foreach ($retirados as $id) {
                    $eliminar->execute([$idEmpresa, $idEstancia, $id]);
                }
            }
            if ($planHuespedes['titular'] !== $planHuespedes['titularAnterior']) {
                $titular = $pdo->prepare(
                    'UPDATE vw_gestalo_estancias SET idHuespedTitular = ? WHERE idEmpresa = ? AND idEstancia = ?'
                );
                $titular->execute([$planHuespedes['titular'], $idEmpresa, $idEstancia]);
            }
            $agregados = array_diff($planHuespedes['acompanantes'], $planHuespedes['acompanantesAnteriores']);
            if ($agregados !== []) {
                $insertar = $pdo->prepare(
                    'INSERT INTO vw_gestalo_estancias_acompanantes (idEmpresa, idEstancia, idHuesped) VALUES (?, ?, ?)'
                );
                foreach ($agregados as $id) {
                    $insertar->execute([$idEmpresa, $idEstancia, $id]);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

