<?php
function gestaloEstablecerClaveTemporalPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    string $clave,
    string $confirmacion
): void {
    $hash = gestaloValidarClaveNueva($clave, $confirmacion);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT idPersonal, correo FROM vw_gestalo_personal_acceso
             WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0 FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idPersonal]);
        $persona = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($persona === false) {
            throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
        }
        if (!is_string($persona['correo']) || filter_var($persona['correo'], FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('Registra un correo válido en la ficha antes de habilitar el acceso.');
        }
        $actualizar = $pdo->prepare(
            'UPDATE vw_gestalo_personal_acceso
             SET pwd = ?, debeCambiarPwd = 1
             WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
        );
        $actualizar->execute([$hash, $idEmpresa, $idPersonal]);
        if ($actualizar->rowCount() !== 1) {
            throw new DomainException('No se pudo preparar el acceso temporal del personal.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarClavePersonal(
    PDO $pdo,
    array $persona,
    string $claveActual,
    string $claveNueva,
    string $confirmacion
): void {
    $hashNuevo = gestaloValidarClaveNueva($claveNueva, $confirmacion);
    $idEmpresa = (int) ($persona['idEmpresa'] ?? 0);
    $idPersonal = (int) ($persona['idPersonal'] ?? 0);
    $correo = $persona['correo'] ?? null;
    if ($idEmpresa < 1 || $idPersonal < 1 || !is_string($correo)) {
        throw new InvalidArgumentException('La sesión del personal no es válida.');
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT pwd, debeCambiarPwd FROM vw_gestalo_personal_acceso
             WHERE idEmpresa = ? AND idPersonal = ? AND correo = ?
               AND habilitado = 1 AND eliminado = 0 FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idPersonal, $correo]);
        $acceso = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($acceso === false || !is_string($acceso['pwd'])) {
            throw new DomainException('El acceso ya no está disponible. Inicia sesión nuevamente.');
        }
        if ((int) $acceso['debeCambiarPwd'] !== 1
            && (!is_string($claveActual) || !password_verify($claveActual, $acceso['pwd']))) {
            throw new InvalidArgumentException('La contraseña actual no es correcta.');
        }
        $actualizar = $pdo->prepare(
            'UPDATE vw_gestalo_personal_acceso
             SET pwd = ?, debeCambiarPwd = 0
             WHERE idEmpresa = ? AND idPersonal = ? AND correo = ?'
        );
        $actualizar->execute([$hashNuevo, $idEmpresa, $idPersonal, $correo]);
        if ($actualizar->rowCount() !== 1) {
            throw new DomainException('No se pudo actualizar la contraseña.');
        }
        $pdo->commit();
        $_SESSION['debeCambiarPwd'] = false;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
