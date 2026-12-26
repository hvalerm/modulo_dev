<?php
function gestaloBuscarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idPersonal < 1) {
        throw new InvalidArgumentException('El personal indicado no es válido.');
    }
    $sql = 'SELECT nombres, apellidos, tipoDocumento, numeroDocumento, habilitado
            FROM vw_gestalo_personal WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $personal = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($personal === false) {
        return null;
    }
    $personal['habilitado'] = (string) $personal['habilitado'];
    return $personal;
}

function gestaloBuscarDatosPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idPersonal < 1) {
        throw new InvalidArgumentException('El personal indicado no es válido.');
    }
    $sql = 'SELECT nombres, apellidos, tipoDocumento, numeroDocumento, fechaNacimiento,
                   nacionalidad, telefono, correo, direccion
            FROM vw_gestalo_personal WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $personal = $stmt->fetch(PDO::FETCH_ASSOC);
    return $personal === false ? null : $personal;
}

function gestaloActualizarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $datos, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarDatosPersonal($pdo, $idEmpresa, $idPersonal, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El personal cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $validados = gestaloValidarDatosHuesped(
            $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
            $datos['numeroDocumento'], $datos['fechaNacimiento'], $datos['nacionalidad'],
            $datos['telefono'], $datos['correo'], $datos['direccion'],
            $actual['tipoDocumento'], $actual['nacionalidad'], 'personal'
        );
        gestaloComprobarCorreoPersonalUnico($pdo, $idEmpresa, $validados['correo'], $idPersonal);
        if ($validados['correo'] === null && $actual['correo'] !== null) {
            $solicitudes = $pdo->prepare(
                'SELECT COUNT(*) FROM vw_gestalo_solicitudes_inventario
                 WHERE idEmpresa = ? AND correoSolicitante = ?'
            );
            $solicitudes->execute([$idEmpresa, $actual['correo']]);
            if ((int) $solicitudes->fetchColumn() > 0) {
                throw new DomainException('No se puede quitar el correo porque conserva solicitudes vinculadas.');
            }
        }
        if ($actual !== $validados) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_personal
                 SET nombres = ?, apellidos = ?, tipoDocumento = ?, numeroDocumento = ?,
                     fechaNacimiento = ?, nacionalidad = ?, telefono = ?, correo = ?, direccion = ?
                 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
            );
            $stmt->execute([
                $validados['nombres'], $validados['apellidos'], $validados['tipoDocumento'],
                $validados['numeroDocumento'], $validados['fechaNacimiento'], $validados['nacionalidad'],
                $validados['telefono'], $validados['correo'], $validados['direccion'], $idEmpresa, $idPersonal,
            ]);
        }
        $pdo->commit();
        return $actual !== $validados;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarHabilitadoPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $habilitado, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El personal cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $estado = $habilitado ? '1' : '0';
        if ($actual['habilitado'] !== $estado) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_personal SET habilitado = ? WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
            );
            $stmt->execute([$estado, $idEmpresa, $idPersonal]);
        }
        $pdo->commit();
        return $actual['habilitado'] !== $estado;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

