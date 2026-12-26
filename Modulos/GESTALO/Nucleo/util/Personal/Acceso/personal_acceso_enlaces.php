<?php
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

function gestaloCrearTokenEmpresaPortal(int $idEmpresa): string
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa del enlace no es válida.');
    }
    return gestaloCifrarIdEnlacePersonal($idEmpresa, gestaloClaveCifradoPersonal(), 'gestalo:empresa-portal');
}

function gestaloLeerEmpresaPortal(mixed $valor): ?int
{
    if (!is_string($valor) || $valor === '') {
        return null;
    }
    if (strlen($valor) < 39 && preg_match('/\A[1-9][0-9]*\z/', $valor)) {
        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }
    return gestaloDescifrarIdEnlacePersonal($valor, gestaloClaveCifradoPersonal(), 'gestalo:empresa-portal');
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
    $expira = time() + gestaloVigenciaEnlacePersonal($pdo, $idEmpresa) * 3600;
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

