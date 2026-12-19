<?php
require_once __DIR__ . '/consultas.php';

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

function gestaloIniciarSesionPersonal(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() !== 'GESTALO_PERSONAL') {
            throw new RuntimeException('La sesión activa no corresponde al portal del personal.');
        }
        return;
    }
    ini_set('session.use_strict_mode', '1');
    session_name('GESTALO_PERSONAL');
    session_set_cookie_params([
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function gestaloCerrarSesionPersonal(): void
{
    gestaloIniciarSesionPersonal();
    $_SESSION = [];
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy();
}

function gestaloBuscarAccesoPersonal(PDO $pdo, int $idEmpresa, string $correo): ?array
{
    if ($idEmpresa < 1 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT a.idPersonal, a.idEmpresa, a.correo, a.pwd, a.debeCambiarPwd,
                a.habilitado, a.eliminado, p.nombres, p.apellidos
         FROM vw_gestalo_personal_acceso AS a
         INNER JOIN vw_gestalo_personal AS p
           ON p.idEmpresa = a.idEmpresa AND p.idPersonal = a.idPersonal
         WHERE a.idEmpresa = ? AND a.correo = ?
           AND a.habilitado = 1 AND a.eliminado = 0'
    );
    $stmt->execute([$idEmpresa, mb_strtolower(trim($correo), 'UTF-8')]);
    $persona = $stmt->fetch(PDO::FETCH_ASSOC);
    return $persona === false ? null : $persona;
}

function gestaloAutenticarPersonal(PDO $pdo, int $idEmpresa, string $correo, string $clave): ?array
{
    if (strlen($clave) > 1024) {
        return null;
    }
    $persona = gestaloBuscarAccesoPersonal($pdo, $idEmpresa, $correo);
    if ($persona === null || !is_string($persona['pwd']) || !password_verify($clave, $persona['pwd'])) {
        return null;
    }
    return $persona;
}

function gestaloIniciarSesionAutenticadaPersonal(array $persona): void
{
    gestaloIniciarSesionPersonal();
    if (!isset($persona['idEmpresa'], $persona['idPersonal'], $persona['correo'])
        || (int) $persona['idEmpresa'] < 1 || (int) $persona['idPersonal'] < 1
        || !is_string($persona['correo']) || filter_var($persona['correo'], FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('La identidad del personal no es válida.');
    }
    session_regenerate_id(true);
    $_SESSION = [
        'idEmpresa' => (int) $persona['idEmpresa'],
        'idPersonal' => (int) $persona['idPersonal'],
        'correo' => $persona['correo'],
        'debeCambiarPwd' => (int) $persona['debeCambiarPwd'] === 1,
        'ultimaActividad' => time(),
        'huella' => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''),
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

function gestaloSesionPersonalActual(PDO $pdo): ?array
{
    gestaloIniciarSesionPersonal();
    if (!isset($_SESSION['idEmpresa'], $_SESSION['idPersonal'], $_SESSION['correo'])) {
        return null;
    }
    if (!is_int($_SESSION['ultimaActividad'] ?? null)
        || time() - $_SESSION['ultimaActividad'] > 1800
        || !is_string($_SESSION['huella'] ?? null)
        || !hash_equals($_SESSION['huella'], hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        gestaloCerrarSesionPersonal();
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT a.idPersonal, a.idEmpresa, a.correo, a.debeCambiarPwd,
                p.nombres, p.apellidos
         FROM vw_gestalo_personal_acceso AS a
         INNER JOIN vw_gestalo_personal AS p
           ON p.idEmpresa = a.idEmpresa AND p.idPersonal = a.idPersonal
         WHERE a.idEmpresa = ? AND a.idPersonal = ? AND a.correo = ?
           AND a.pwd IS NOT NULL AND a.habilitado = 1 AND a.eliminado = 0
           AND p.eliminado = 0'
    );
    $stmt->execute([(int) $_SESSION['idEmpresa'], (int) $_SESSION['idPersonal'], $_SESSION['correo']]);
    $persona = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($persona === false) {
        gestaloCerrarSesionPersonal();
        return null;
    }
    $_SESSION['ultimaActividad'] = time();
    $_SESSION['debeCambiarPwd'] = (int) $persona['debeCambiarPwd'] === 1;
    return $persona;
}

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
