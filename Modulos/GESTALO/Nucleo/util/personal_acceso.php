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

function gestaloArchivoPreferenciasAccesoPersonal(): string
{
    return __DIR__ . '/personal_acceso_preferencias.json';
}

function gestaloVigenciaEnlacePersonal(int $idEmpresa): int
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa del enlace no es válida.');
    }
    $archivo = gestaloArchivoPreferenciasAccesoPersonal();
    if (!is_file($archivo)) {
        return 48;
    }
    $contenido = file_get_contents($archivo);
    if (!is_string($contenido) || $contenido === '') {
        return 48;
    }
    $preferencias = json_decode($contenido, true);
    if (!is_array($preferencias)) {
        return 48;
    }
    $horas = $preferencias[(string) $idEmpresa] ?? 48;
    return in_array((int) $horas, [24, 48, 72, 168], true) ? (int) $horas : 48;
}

function gestaloGuardarVigenciaEnlacePersonal(int $idEmpresa, int $horas): void
{
    if ($idEmpresa < 1 || !in_array($horas, [24, 48, 72, 168], true)) {
        throw new InvalidArgumentException('La vigencia del enlace no es válida.');
    }
    $archivo = gestaloArchivoPreferenciasAccesoPersonal();
    $directorio = dirname($archivo);
    if (!is_dir($directorio) || !is_writable($directorio)) {
        throw new RuntimeException('El directorio de preferencias no permite guardar la vigencia.');
    }
    $preferencias = [];
    if (is_file($archivo)) {
        $contenido = file_get_contents($archivo);
        if (is_string($contenido) && $contenido !== '') {
            $leidas = json_decode($contenido, true);
            if (is_array($leidas)) {
                $preferencias = $leidas;
            }
        }
    }
    $preferencias[(string) $idEmpresa] = $horas;
    ksort($preferencias, SORT_NUMERIC);
    $temporal = $archivo . '.tmp';
    $json = json_encode($preferencias, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (!is_string($json) || file_put_contents($temporal, $json . PHP_EOL, LOCK_EX) === false) {
        @unlink($temporal);
        throw new RuntimeException('No se pudo guardar la vigencia del enlace.');
    }
    if (DIRECTORY_SEPARATOR === '\\' && is_file($archivo)) {
        $backup = $archivo . '.bak';
        if (!copy($archivo, $backup)) {
            @unlink($temporal);
            throw new RuntimeException('No se pudo preparar la vigencia del enlace.');
        }
        if (!@unlink($archivo)) {
            @unlink($backup);
            @unlink($temporal);
            throw new RuntimeException('No se pudo actualizar la vigencia del enlace.');
        }
        if (!rename($temporal, $archivo)) {
            @unlink($temporal);
            @rename($backup, $archivo);
            throw new RuntimeException('No se pudo actualizar la vigencia del enlace.');
        }
        @unlink($backup);
        return;
    }
    if (!rename($temporal, $archivo)) {
        @unlink($temporal);
        throw new RuntimeException('No se pudo actualizar la vigencia del enlace.');
    }
}

function gestaloFirmaEnlacePersonal(int $idEmpresa, int $idPersonal, int $expira, string $pwdHash): string
{
    $datos = $idEmpresa . ':' . $idPersonal . ':' . $expira;
    return hash_hmac('sha256', $datos, $pwdHash);
}

function gestaloClaveCifradoPersonal(): string
{
    $clave = getenv('GESTALO_ENC_KEY');
    if ($clave === false || $clave === '') {
        throw new RuntimeException('Falta configurar GESTALO_ENC_KEY.');
    }
    if (strlen($clave) !== 32) {
        throw new RuntimeException('GESTALO_ENC_KEY debe contener exactamente 32 bytes de texto literal.');
    }
    if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
        throw new RuntimeException('El cifrado de enlaces del personal requiere OpenSSL.');
    }
    return $clave;
}

function gestaloCifrarValorEnlacePersonal(string $valor, string $clave, string $contexto): string
{
    $nonce = random_bytes(12);
    $tag = '';
    $cifrado = openssl_encrypt($valor, 'aes-256-gcm', $clave, OPENSSL_RAW_DATA, $nonce, $tag, $contexto, 16);
    if ($cifrado === false) {
        throw new RuntimeException('No se pudo cifrar el enlace del personal.');
    }
    return rtrim(strtr(base64_encode($nonce . $tag . $cifrado), '+/', '-_'), '=');
}

function gestaloDescifrarValorEnlacePersonal(string $valor, string $clave, string $contexto): ?string
{
    if (!preg_match('/\A[A-Za-z0-9_-]{39,1024}\z/', $valor)) {
        return null;
    }
    $contenido = base64_decode(strtr($valor, '-_', '+/'), true);
    if ($contenido === false || strlen($contenido) < 29
        || rtrim(strtr(base64_encode($contenido), '+/', '-_'), '=') !== $valor) {
        return null;
    }
    $resultado = openssl_decrypt(substr($contenido, 28), 'aes-256-gcm', $clave, OPENSSL_RAW_DATA,
        substr($contenido, 0, 12), substr($contenido, 12, 16), $contexto);
    return $resultado === false ? null : $resultado;
}

function gestaloCifrarIdEnlacePersonal(int $id, string $clave, string $contexto): string
{
    return gestaloCifrarValorEnlacePersonal((string) $id, $clave, $contexto);
}

function gestaloDescifrarIdEnlacePersonal(string $valor, string $clave, string $contexto): ?int
{
    if (strlen($valor) > 63) {
        return null;
    }
    $id = gestaloDescifrarValorEnlacePersonal($valor, $clave, $contexto);
    if ($id === null || !preg_match('/\A[1-9][0-9]*\z/', $id)) {
        return null;
    }
    $entero = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $entero === false ? null : $entero;
}

function gestaloCrearTokenVistaPersonal(int $idEmpresa, string $correo): string
{
    $correo = trim($correo);
    if ($idEmpresa < 1 || strlen($correo) > 254 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('La empresa o el correo del enlace no son válidos.');
    }
    $datos = json_encode(['empresa' => $idEmpresa, 'correo' => $correo], JSON_THROW_ON_ERROR);
    return gestaloCifrarValorEnlacePersonal($datos, gestaloClaveCifradoPersonal(), 'gestalo:vista-personal');
}

function gestaloLeerTokenVistaPersonal(string $token): ?array
{
    $datos = gestaloDescifrarValorEnlacePersonal($token, gestaloClaveCifradoPersonal(), 'gestalo:vista-personal');
    if ($datos === null) {
        return null;
    }
    $persona = json_decode($datos, true);
    if (!is_array($persona) || !is_int($persona['empresa'] ?? null) || $persona['empresa'] < 1
        || !is_string($persona['correo'] ?? null) || strlen($persona['correo']) > 254
        || filter_var($persona['correo'], FILTER_VALIDATE_EMAIL) === false) {
        return null;
    }
    return $persona;
}

function gestaloCrearEnlaceTemporalPersonal(PDO $pdo, int $idEmpresa, int $idPersonal): ?array
{
    $clave = gestaloClaveCifradoPersonal();
    $stmt = $pdo->prepare(
        'SELECT idPersonal, idEmpresa, correo, pwd, debeCambiarPwd, habilitado, eliminado
         FROM vw_gestalo_personal_acceso
         WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
    );
    $stmt->execute([$idEmpresa, $idPersonal]);
    $persona = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($persona === false
        || (int) $persona['habilitado'] !== 1
        || (int) $persona['debeCambiarPwd'] !== 1
        || !is_string($persona['pwd'])
        || !is_string($persona['correo'])
        || filter_var($persona['correo'], FILTER_VALIDATE_EMAIL) === false) {
        return null;
    }
    $expira = time() + gestaloVigenciaEnlacePersonal($idEmpresa) * 3600;
    $token = gestaloFirmaEnlacePersonal($idEmpresa, $idPersonal, $expira, $persona['pwd']);
    $ruta = '/Modulos/GESTALO/Personal/Solicitudes/acceso.php?' . http_build_query([
        'empresa' => gestaloCifrarIdEnlacePersonal($idEmpresa, $clave, 'gestalo:empresa:' . $expira),
        'personal' => gestaloCifrarIdEnlacePersonal($idPersonal, $clave, 'gestalo:personal:' . $idEmpresa . ':' . $expira),
        'expira' => $expira,
        'token' => $token,
    ]);
    return ['ruta' => $ruta, 'expira' => $expira];
}

function gestaloValidarEnlaceTemporalPersonal(
    PDO $pdo,
    string $empresa,
    string $personal,
    int $expira,
    string $token
): ?array
{
    $clave = gestaloClaveCifradoPersonal();
    if ($expira < time()
        || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        return null;
    }
    $idEmpresa = gestaloDescifrarIdEnlacePersonal($empresa, $clave, 'gestalo:empresa:' . $expira);
    if ($idEmpresa === null) {
        return null;
    }
    $idPersonal = gestaloDescifrarIdEnlacePersonal($personal, $clave, 'gestalo:personal:' . $idEmpresa . ':' . $expira);
    if ($idPersonal === null) {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT a.idPersonal, a.idEmpresa, a.correo, a.pwd, a.debeCambiarPwd,
                a.habilitado, a.eliminado, p.nombres, p.apellidos
         FROM vw_gestalo_personal_acceso a
         INNER JOIN vw_gestalo_personal p
           ON p.idEmpresa = a.idEmpresa AND p.idPersonal = a.idPersonal
         WHERE a.idEmpresa = ? AND a.idPersonal = ?
           AND a.habilitado = 1 AND a.eliminado = 0
           AND a.debeCambiarPwd = 1 AND a.pwd IS NOT NULL
           AND p.eliminado = 0'
    );
    $stmt->execute([$idEmpresa, $idPersonal]);
    $persona = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($persona === false || !is_string($persona['pwd'])) {
        return null;
    }
    $esperado = gestaloFirmaEnlacePersonal($idEmpresa, $idPersonal, $expira, $persona['pwd']);
    return hash_equals($esperado, $token) ? $persona : null;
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

function gestaloSesionCoincideConAccesoPersonal(array $persona, int $idEmpresa, string $correo): bool
{
    return (int) $persona['idEmpresa'] === $idEmpresa
        && ($correo === '' || mb_strtolower($persona['correo'], 'UTF-8') === mb_strtolower($correo, 'UTF-8'));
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
