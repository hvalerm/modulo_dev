<?php
function gestaloTelefonoInternacionalDigitos(?string $telefono): ?string
{
    $telefono = trim($telefono ?? '');
    if (!preg_match('/\A\+[1-9][0-9 ().-]*\z/', $telefono)) {
        return null;
    }
    $digitos = preg_replace('/[^0-9]/', '', $telefono);
    if (!is_string($digitos) || !preg_match('/\A[1-9][0-9]{7,14}\z/', $digitos)) {
        return null;
    }
    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Falta instalar las dependencias de GESTALO con Composer.');
    }
    require_once $autoload;
    $util = \libphonenumber\PhoneNumberUtil::getInstance();
    try {
        $numero = $util->parse($telefono, null);
    } catch (\libphonenumber\NumberParseException $e) {
        return null;
    }
    $regiones = $util->getRegionCodesForCountryCode($numero->getCountryCode());
    return $regiones !== [] && $regiones !== ['001'] ? $digitos : null;
}

function gestaloValidarDatosHuesped(
    int $idEmpresa,
    string $nombres,
    string $apellidos,
    string $tipoDocumento,
    string $numeroDocumento,
    ?string $fechaNacimiento,
    ?string $nacionalidad,
    ?string $telefono,
    ?string $correo,
    ?string $direccion,
    ?string $tipoAnterior = null,
    ?string $nacionalidadAnterior = null,
    string $entidad = 'huésped'
): array {
    $nombres = trim($nombres);
    $apellidos = trim($apellidos);
    $tipoDocumento = gestaloValidarTipoDocumento($tipoDocumento, $tipoAnterior);
    $numeroDocumento = trim($numeroDocumento);
    $nacionalidad = gestaloValidarNacionalidad($nacionalidad, $nacionalidadAnterior);
    $telefono = $telefono === null ? null : trim($telefono);
    $correo = $correo === null ? null : trim($correo);
    $direccion = $direccion === null ? null : trim($direccion);

    if ($idEmpresa < 1 || $nombres === '' || mb_strlen($nombres, 'UTF-8') > 100
        || $apellidos === '' || mb_strlen($apellidos, 'UTF-8') > 100
        || $numeroDocumento === '' || mb_strlen($numeroDocumento, 'UTF-8') > 30) {
        throw new InvalidArgumentException('Completa los datos obligatorios del ' . $entidad . ' con valores válidos.');
    }
    if ($fechaNacimiento !== null && $fechaNacimiento !== '') {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaNacimiento);
        $errores = DateTimeImmutable::getLastErrors();
        if ($fecha === false || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
            || $fecha->format('Y-m-d') !== $fechaNacimiento) {
            throw new InvalidArgumentException('La fecha de nacimiento no es válida.');
        }
    } else {
        $fechaNacimiento = null;
    }
    if ($telefono !== null && mb_strlen($telefono, 'UTF-8') > 30) {
        throw new InvalidArgumentException('El teléfono no puede superar los 30 caracteres.');
    }
    if ($entidad === 'huésped' && $telefono !== null && $telefono !== ''
        && gestaloTelefonoInternacionalDigitos($telefono) === null) {
        throw new InvalidArgumentException('Indica el teléfono con + y código de país, por ejemplo +51 999 123 456.');
    }
    if ($correo !== null && $correo !== '' && (mb_strlen($correo, 'UTF-8') > 254 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false)) {
        throw new InvalidArgumentException('El correo electrónico no es válido.');
    }
    if ($correo === '') {
        $correo = null;
    }
    if ($direccion !== null && mb_strlen($direccion, 'UTF-8') > 255) {
        throw new InvalidArgumentException('La dirección no puede superar los 255 caracteres.');
    }
    if ($telefono === '') {
        $telefono = null;
    }
    if ($direccion === '') {
        $direccion = null;
    }

    return [
        'nombres' => $nombres,
        'apellidos' => $apellidos,
        'tipoDocumento' => $tipoDocumento,
        'numeroDocumento' => $numeroDocumento,
        'fechaNacimiento' => $fechaNacimiento,
        'nacionalidad' => $nacionalidad,
        'telefono' => $telefono,
        'correo' => $correo,
        'direccion' => $direccion,
    ];
}

