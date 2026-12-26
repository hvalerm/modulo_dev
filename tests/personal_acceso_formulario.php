<?php

if (getenv('GESTALO_PRUEBA_ACCESO') === '1') {
    register_shutdown_function(static function (): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    });
    if (getenv('GESTALO_PRUEBA_SALIDA') === '1') {
        require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Personal/Acceso/personal_acceso.php';
        gestaloIniciarSesionPersonal();
        $_SESSION['idEmpresa'] = 123;
        $_SESSION['idPersonal'] = 7;
        $_SESSION['csrf'] = 'csrf-de-prueba';
        require __DIR__ . '/../Modulos/GESTALO/Personal/Solicitudes/salir.php';
    } else {
        require __DIR__ . '/../Modulos/GESTALO/Personal/Solicitudes/acceso.php';
    }
    exit;
}

function comprobarAccesoFormulario(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function solicitarAccesoFormulario(string $consulta, ?array $datos = null, bool $salida = false, ?string $clavePrueba = null): array
{
    $cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'php-cgi' . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
    if (!is_file($cgi)) {
        throw new RuntimeException('La prueba requiere php-cgi junto al ejecutable PHP.');
    }
    $cuerpo = $datos === null ? '' : http_build_query($datos);
    $entorno = getenv();
    foreach (['DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME_GESTALO', 'GESTALO_ENC_KEY'] as $variable) {
        unset($entorno[$variable]);
    }
    $entorno = array_merge($entorno, [
        'GESTALO_PRUEBA_ACCESO' => '1',
        'GESTALO_PRUEBA_SALIDA' => $salida ? '1' : '0',
        'SCRIPT_FILENAME' => __FILE__,
        'SCRIPT_NAME' => '/personal_acceso_formulario.php',
        'REQUEST_METHOD' => $datos === null ? 'GET' : 'POST',
        'HTTPS' => 'on',
        'QUERY_STRING' => $consulta,
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        'CONTENT_LENGTH' => (string) strlen($cuerpo),
        'REDIRECT_STATUS' => '1',
    ]);
    if ($clavePrueba !== null) {
        $entorno['GESTALO_ENC_KEY'] = $clavePrueba;
    }
    $proceso = proc_open(
        [$cgi, '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'cgi.force_redirect=0'],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $tuberias,
        null,
        $entorno
    );
    if (!is_resource($proceso)) {
        throw new RuntimeException('No se pudo iniciar php-cgi para la prueba.');
    }
    fwrite($tuberias[0], $cuerpo);
    fclose($tuberias[0]);
    $respuesta = stream_get_contents($tuberias[1]);
    fclose($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[2]);
    $codigo = proc_close($proceso);
    $erroresEsperados = [
        '',
        'GESTALO: no se pudo autenticar al personal: Falta configurar DB_NAME_GESTALO.',
        'GESTALO: no se pudo autenticar al personal: Falta configurar GESTALO_ENC_KEY.',
        'GESTALO: no se pudo generar el enlace de salida del personal: Falta configurar GESTALO_ENC_KEY.',
    ];
    comprobarAccesoFormulario($codigo === 0 && in_array(trim($errores), $erroresEsperados, true) && is_string($respuesta),
        'Falló la ejecución de php-cgi: ' . $errores);
    $partes = preg_split("/\r?\n\r?\n/", $respuesta, 2);
    comprobarAccesoFormulario(count($partes) === 2, 'La respuesta CGI no contiene cabeceras y cuerpo.');
    preg_match('/^Status:\s*(\d{3})/mi', $partes[0], $estado);
    return [(int) ($estado[1] ?? 200), $partes[0], $partes[1]];
}

function formularioAcceso(string $html): DOMXPath
{
    $documento = new DOMDocument();
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($documento);
}

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Personal/Acceso/personal_acceso.php';
$sesion = ['idEmpresa' => 123, 'correo' => 'Persona@example.test'];
comprobarAccesoFormulario(gestaloSesionCoincideConAccesoPersonal($sesion, 123, ''), 'El enlace sin correo debe conservar el acceso existente.');
comprobarAccesoFormulario(gestaloSesionCoincideConAccesoPersonal($sesion, 123, 'persona@example.test'), 'El correo debe compararse sin distinguir mayúsculas.');
comprobarAccesoFormulario(!gestaloSesionCoincideConAccesoPersonal($sesion, 123, 'otra@example.test'), 'Una sesión de otra persona no debe abrirse automáticamente.');
comprobarAccesoFormulario(!gestaloSesionCoincideConAccesoPersonal($sesion, 456, 'persona@example.test'), 'Una sesión de otra empresa no debe abrirse automáticamente.');

$claveAnterior = getenv('GESTALO_ENC_KEY');
$clavePrueba = str_repeat('x', 32);
putenv('GESTALO_ENC_KEY=' . $clavePrueba);
$tokenVista = gestaloCrearTokenVistaPersonal(123, 'ana+turno@example.test');
$tokenEmpresa = gestaloCrearTokenEmpresaPortal(123);
comprobarAccesoFormulario(gestaloLeerEmpresaPortal($tokenEmpresa) === 123
    && gestaloLeerEmpresaPortal('123') === 123
    && gestaloLeerEmpresaPortal($tokenEmpresa . 'x') === null
    && gestaloLeerEmpresaPortal([]) === null,
    'El identificador cifrado debe recuperarse, mantener enlaces antiguos y rechazar valores alterados.');
comprobarAccesoFormulario(!str_contains($tokenVista, 'ana+turno@example.test')
    && gestaloLeerTokenVistaPersonal($tokenVista) === ['empresa' => 123, 'correo' => 'ana+turno@example.test'],
    'El enlace cifrado debe recuperar empresa y correo sin mostrarlos en texto claro.');
[$estado, , $html] = solicitarAccesoFormulario('vista=' . $tokenVista, null, false, $clavePrueba);
$vista = formularioAcceso($html);
comprobarAccesoFormulario($estado === 503 && $vista->query('//input[@name="correo"]')->item(0)->getAttribute('value') === 'ana+turno@example.test'
    && $vista->query('//input[@name="empresa"]')->length === 0
    && $vista->query('//form')->item(0)->getAttribute('action') === 'acceso.php?vista=' . $tokenVista,
    'El enlace cifrado debe precargar los datos, conservar el token y no enviar la empresa en claro.');
[$estado, , $html] = solicitarAccesoFormulario('vista=' . $tokenVista, [
    'empresa' => '999', 'correo' => 'editado@example.test',
], false, $clavePrueba);
$vista = formularioAcceso($html);
comprobarAccesoFormulario($estado === 503 && $vista->query('//input[@name="empresa"]')->length === 0
    && $vista->query('//input[@name="correo"]')->item(0)->getAttribute('value') === 'editado@example.test',
    'La empresa debe proceder del enlace cifrado y no exponerse en el formulario; el correo enviado debe poder editarse.');
$tokenAlterado = ($tokenVista[0] === 'A' ? 'B' : 'A') . substr($tokenVista, 1);
foreach (['vista=' . $tokenAlterado, 'vista%5B%5D=incorrecto', 'vista=incorrecto', 'vista=' . str_repeat('a', 1025)] as $consulta) {
    [$estado, , $html] = solicitarAccesoFormulario($consulta, null, false, $clavePrueba);
    comprobarAccesoFormulario($estado === 422 && str_contains($html, 'El enlace de acceso no es válido')
        && formularioAcceso($html)->query('//form')->length === 0, 'Un enlace cifrado inválido debe rechazarse sin mostrar el formulario.');
}
[$estado, , $html] = solicitarAccesoFormulario('vista=' . $tokenVista, null, false, str_repeat('y', 32));
comprobarAccesoFormulario($estado === 422 && formularioAcceso($html)->query('//form')->length === 0,
    'Un enlace generado con otra clave debe rechazarse.');
[$estado, , $html] = solicitarAccesoFormulario('vista=' . $tokenVista . '&personal=mezclado', null, false, $clavePrueba);
comprobarAccesoFormulario($estado === 422 && formularioAcceso($html)->query('//form')->length === 0,
    'No deben mezclarse enlaces de vista y enlaces temporales.');
[$estado, , $html] = solicitarAccesoFormulario('vista=' . $tokenVista);
comprobarAccesoFormulario($estado === 503 && formularioAcceso($html)->query('//form')->length === 0,
    'Sin la clave configurada no debe mostrarse un formulario con datos incorrectos.');
[$estado, , $html] = solicitarAccesoFormulario('empresa=123');
comprobarAccesoFormulario($estado === 503 && formularioAcceso($html)->query('//form')->length === 0,
    'Sin clave no debe generarse un formulario con la empresa en claro.');
if ($claveAnterior === false) {
    putenv('GESTALO_ENC_KEY');
} else {
    putenv('GESTALO_ENC_KEY=' . $claveAnterior);
}

foreach (['', 'empresa=0', 'empresa=abc', 'empresa%5B%5D=1', 'empresa=' . $tokenEmpresa . 'x'] as $consulta) {
    [$estado, , $html] = solicitarAccesoFormulario($consulta, null, false, $clavePrueba);
    comprobarAccesoFormulario($estado === 422, 'Un enlace sin empresa válida debe rechazarse.');
    comprobarAccesoFormulario(str_contains($html, 'Solicita un enlace válido'), 'Falta la explicación del enlace inválido.');
    comprobarAccesoFormulario(formularioAcceso($html)->query('//form')->length === 0, 'No debe mostrarse un formulario sin empresa válida.');
}

putenv('GESTALO_ENC_KEY=' . $clavePrueba);
[$estado, $cabeceras] = solicitarAccesoFormulario('empresa=123&correo=ana%2Bturno%40example.test', null, false, $clavePrueba);
preg_match('/^Location:\s*acceso\.php\?empresa=([A-Za-z0-9_-]+)&correo=([^\s]+)\s*$/mi', $cabeceras, $ubicacion);
comprobarAccesoFormulario($estado === 303 && isset($ubicacion[1], $ubicacion[2])
    && gestaloLeerEmpresaPortal($ubicacion[1]) === 123
    && urldecode($ubicacion[2]) === 'ana+turno@example.test',
    'El enlace antiguo debe redirigir a una URL con empresa cifrada y conservar el correo.');
foreach ([['empresa=' . $tokenEmpresa, null],
    ['empresa=123', ['empresa' => '123', 'correo' => 'personal@example.test']],
    ['empresa=' . $tokenEmpresa, ['empresa' => $tokenEmpresa, 'correo' => 'personal@example.test']]] as [$consulta, $datos]) {
    [$estado, , $html] = solicitarAccesoFormulario($consulta, $datos, false, $clavePrueba);
    $vista = formularioAcceso($html);
    $empresa = $vista->query('//form/input[@name="empresa"]');
    $formulario = $vista->query('//form');
    comprobarAccesoFormulario($estado === 503, 'La prueba debe detenerse antes de conectar, al faltar la configuración de base de datos.');
    $valor = $empresa->length === 1 ? $empresa->item(0)->getAttribute('value') : '';
    comprobarAccesoFormulario($empresa->length === 1 && $empresa->item(0)->getAttribute('type') === 'hidden'
        && $valor !== '123' && gestaloLeerEmpresaPortal($valor) === 123,
        'La empresa debe enviarse cifrada en el campo oculto.');
    comprobarAccesoFormulario($formulario->length === 1 && $formulario->item(0)->getAttribute('action') === 'acceso.php?empresa=' . $valor,
        'La URL del formulario debe conservar la empresa cifrada.');
}

[$estado, $cabeceras, $html] = solicitarAccesoFormulario('empresa=' . $tokenEmpresa . '&correo=ana%2Bturno%40example.test', null, false, $clavePrueba);
$correo = formularioAcceso($html)->query('//input[@name="correo"]');
comprobarAccesoFormulario($estado === 503 && $correo->length === 1
    && $correo->item(0)->getAttribute('value') === 'ana+turno@example.test', 'El correo del enlace debe precargarse correctamente.');
comprobarAccesoFormulario(preg_match('/^Referrer-Policy:\s*no-referrer\s*$/mi', $cabeceras) === 1,
    'La URL con correo no debe enviarse en la cabecera Referer.');

foreach (['correo=incorrecto', 'correo%5B%5D=persona%40example.test', 'correo=', 'correo=' . str_repeat('a', 255)] as $consulta) {
    [$estado, , $html] = solicitarAccesoFormulario('empresa=123&' . $consulta, null, false, $clavePrueba);
    comprobarAccesoFormulario($estado === 422 && str_contains($html, 'El correo del enlace no es válido'),
        'El correo inválido de la URL debe explicarse sin consultar la base.');
}
[$estado, , $html] = solicitarAccesoFormulario('empresa=123&correo=original%40example.test', [
    'empresa' => '123', 'correo' => 'editado@example.test',
], false, $clavePrueba);
$correo = formularioAcceso($html)->query('//input[@name="correo"]');
comprobarAccesoFormulario($estado === 503 && $correo->item(0)->getAttribute('value') === 'editado@example.test',
    'El correo enviado debe prevalecer sobre el correo original del enlace.');

[$estado, , $html] = solicitarAccesoFormulario('empresa=123', ['empresa' => '0'], false, $clavePrueba);
comprobarAccesoFormulario($estado === 422 && str_contains($html, 'Solicita un enlace válido'), 'El POST debe validar la empresa recibida.');

[$estado, , $html] = solicitarAccesoFormulario('empresa=cifrada&personal=cifrado&token=prueba&expira=1');
comprobarAccesoFormulario($estado === 503 && !str_contains($html, 'Solicita un enlace válido'),
    'Un enlace temporal no debe pasar por la validación numérica del acceso normal.');

[$estado, $cabeceras] = solicitarAccesoFormulario('', ['csrf' => 'csrf-de-prueba'], true, $clavePrueba);
preg_match('/^Location:\s*acceso\.php\?empresa=([A-Za-z0-9_-]+)\s*$/mi', $cabeceras, $ubicacion);
comprobarAccesoFormulario($estado === 303 && isset($ubicacion[1])
    && $ubicacion[1] !== '123' && gestaloLeerEmpresaPortal($ubicacion[1]) === 123,
    'Al cerrar sesión debe conservarse la empresa cifrada en la redirección.');
[$estado, $cabeceras, $html] = solicitarAccesoFormulario('', ['csrf' => 'csrf-de-prueba'], true);
comprobarAccesoFormulario($estado === 503 && stripos($cabeceras, 'Location:') === false
    && str_contains($html, 'Se cerró la sesión'), 'Sin clave debe cerrarse la sesión e informar el error.');
[$estado, $cabeceras] = solicitarAccesoFormulario('', ['csrf' => 'incorrecto'], true);
comprobarAccesoFormulario($estado === 403 && stripos($cabeceras, 'Location:') === false,
    'Cerrar sesión debe seguir rechazando una solicitud sin CSRF válido.');

if ($claveAnterior === false) {
    putenv('GESTALO_ENC_KEY');
} else {
    putenv('GESTALO_ENC_KEY=' . $claveAnterior);
}
echo "Pruebas del formulario de acceso del personal correctas.\n";
