<?php
function gestaloComprobarCorreoPersonalUnico(PDO $pdo, int $idEmpresa, ?string $correo, ?int $idExcluir = null): void
{
    if ($correo === null || $correo === '') {
        return;
    }
    $sql = 'SELECT idPersonal FROM vw_gestalo_personal WHERE idEmpresa = ? AND correo = ?';
    $parametros = [$idEmpresa, $correo];
    if ($idExcluir !== null) {
        $sql .= ' AND idPersonal <> ?';
        $parametros[] = $idExcluir;
    }
    $stmt = $pdo->prepare($sql . ' LIMIT 1');
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Ese correo ya está asociado a otra persona de esta empresa.');
    }
}

function gestaloGenerarClaveTemporalAleatoria(int $longitud = 18): string
{
    if ($longitud < 12 || $longitud > 72) {
        throw new InvalidArgumentException('La longitud de la contraseña temporal no es válida.');
    }
    $grupos = [
        'abcdefghijkmnpqrstuvwxyz',
        'ABCDEFGHJKLMNPQRSTUVWXYZ',
        '23456789',
        '!@$%&*-_',
    ];
    $todos = implode('', $grupos);
    $caracteres = [];
    foreach ($grupos as $grupo) {
        $caracteres[] = $grupo[random_int(0, strlen($grupo) - 1)];
    }
    while (count($caracteres) < $longitud) {
        $caracteres[] = $todos[random_int(0, strlen($todos) - 1)];
    }
    for ($i = count($caracteres) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$caracteres[$i], $caracteres[$j]] = [$caracteres[$j], $caracteres[$i]];
    }
    return implode('', $caracteres);
}

function gestaloCrearPersonal(PDO $pdo, int $idEmpresa, array $datos, ?array &$accesoCreado = null): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloComprobarCorreoPersonalUnico($pdo, $idEmpresa, $datos['correo']);
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_personal
             (idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
              fechaNacimiento, nacionalidad, telefono, correo, direccion)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
            $datos['numeroDocumento'], $datos['fechaNacimiento'], $datos['nacionalidad'],
            $datos['telefono'], $datos['correo'], $datos['direccion'],
        ]);
        $idPersonal = (int) $pdo->lastInsertId();
        $accesoCreado = null;
        if (is_string($datos['correo']) && filter_var($datos['correo'], FILTER_VALIDATE_EMAIL) !== false) {
            $claveTemporal = gestaloGenerarClaveTemporalAleatoria();
            $hash = password_hash($claveTemporal, PASSWORD_DEFAULT);
            if (!is_string($hash)) {
                throw new RuntimeException('No se pudo proteger la contraseña temporal.');
            }
            $actualizar = $pdo->prepare(
                'UPDATE vw_gestalo_personal_acceso
                 SET pwd = ?, debeCambiarPwd = 1
                 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
            );
            $actualizar->execute([$hash, $idEmpresa, $idPersonal]);
            if ($actualizar->rowCount() !== 1) {
                throw new DomainException('No se pudo activar el acceso temporal del personal.');
            }
            $accesoCreado = ['clave' => $claveTemporal];
        }
        $pdo->commit();
        return $idPersonal;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

