<?php
function gestaloValidarClaveNueva(string $clave, string $confirmacion): string
{
    if (strlen($clave) < 12 || strlen($clave) > 72) {
        throw new InvalidArgumentException('La contraseña debe tener entre 12 y 72 bytes.');
    }
    if (!hash_equals($clave, $confirmacion)) {
        throw new InvalidArgumentException('Las contraseñas no coinciden.');
    }
    $hash = password_hash($clave, PASSWORD_DEFAULT);
    if (!is_string($hash)) {
        throw new RuntimeException('No se pudo proteger la contraseña.');
    }
    return $hash;
}

function gestaloVigenciaEnlacePersonal(PDO $pdo, int $idEmpresa): int
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa del enlace no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT vigenciaEnlacePersonal
         FROM vw_gestalo_vigencia_enlace_personal
         WHERE idEmpresa = ?'
    );
    $stmt->execute([$idEmpresa]);
    $valor = $stmt->fetchColumn();
    if ($valor === false) {
        return 48;
    }
    $horas = filter_var($valor, FILTER_VALIDATE_INT);
    if ($horas === false || !in_array($horas, [24, 48, 72, 168], true)) {
        throw new RuntimeException('La vigencia guardada para los enlaces temporales no es válida.');
    }
    return $horas;
}

function gestaloGuardarVigenciaEnlacePersonal(PDO $pdo, int $idEmpresa, int $horas): void
{
    if ($idEmpresa < 1 || !in_array($horas, [24, 48, 72, 168], true)) {
        throw new InvalidArgumentException('La vigencia del enlace no es válida.');
    }
    $stmt = $pdo->prepare('CALL sp_gestalo_guardar_vigencia_enlace_personal(?, ?)');
    $stmt->execute([$idEmpresa, $horas]);
    $stmt->closeCursor();
}

