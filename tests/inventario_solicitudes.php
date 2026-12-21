<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/solicitudes.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/personal_acceso.php';

function comprobarSolicitudInventario(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function esperarSolicitudInventarioInvalida(callable $accion, string $mensaje): void
{
    try {
        $accion();
    } catch (InvalidArgumentException | DomainException) {
        return;
    }
    throw new RuntimeException($mensaje);
}

$alta = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'alta',
    'motivo' => '  Falta material para las habitaciones  ',
    'idArticulo' => '8',
    'cantidadSolicitada' => '3',
    'descripcionPropuesta' => 'Jabón para el siguiente abastecimiento.',
]);
comprobarSolicitudInventario(
    $alta['tipoAccion'] === 'alta'
        && $alta['motivo'] === 'Falta material para las habitaciones'
        && $alta['cantidadSolicitada'] === '3'
        && $alta['idUnidades'] === [],
    'No normaliza una solicitud válida de artículos y cantidades.'
);

$movimiento = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'movimiento',
    'motivo' => '  Reubicar artículos  ',
    'descripcionPropuesta' => 'Mover los artículos al almacén.',
    'idArticulo' => '8',
    'idUnidades' => ['14', '15'],
    'tipoMovimiento' => 'traslado',
    'destino' => 'almacen:3',
]);
comprobarSolicitudInventario(
    $movimiento['idUnidades'] === ['14', '15']
        && $movimiento['tipoMovimiento'] === 'traslado'
        && $movimiento['destino'] === 'almacen:3',
    'No valida una propuesta de movimiento con varias unidades.'
);

$baja = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'baja',
    'motivo' => 'Unidad dañada',
    'idArticulo' => '8',
    'idUnidades' => ['14'],
    'descripcionPropuesta' => 'La carcasa está rota.',
]);
comprobarSolicitudInventario(
    $baja['tipoAccion'] === 'baja' && $baja['idUnidades'] === ['14'],
    'No valida una propuesta de baja con su justificación.'
);

esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'alta', 'motivo' => 'Solicitud', 'descripcionPropuesta' => 'Detalle', 'idArticulo' => '8',
        'cantidadSolicitada' => '0',
    ]),
    'Acepta una cantidad solicitada no positiva.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'movimiento', 'motivo' => 'Traslado', 'descripcionPropuesta' => 'Detalle', 'idArticulo' => '8',
        'idUnidades' => ['14', '14'], 'tipoMovimiento' => 'traslado',
        'destino' => 'almacen:3',
    ]),
    'Acepta unidades repetidas en una propuesta.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'movimiento', 'motivo' => 'Asignación', 'descripcionPropuesta' => 'Detalle', 'idArticulo' => '8',
        'idUnidades' => ['14'], 'tipoMovimiento' => 'asignacion_inmueble',
        'destino' => 'almacen:3',
    ]),
    'Acepta un almacén como destino de asignación a inmueble.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarPropuestaSolicitudInventario([
        'tipoAccion' => 'baja', 'motivo' => 'Solicitud', 'idArticulo' => '8',
        'idUnidades' => ['14'],
    ]),
    'Acepta una solicitud de baja sin descripción.'
);

$simple = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'sin_inventario', 'motivo' => '  Reponer material  ',
    'descripcionPropuesta' => '  Faltan artículos de limpieza.  ', 'idArticulo' => '8',
]);
comprobarSolicitudInventario($simple['tipoAccion'] === 'otra' && $simple['idArticulo'] === null
    && $simple['motivo'] === 'Reponer material' && $simple['descripcionPropuesta'] === 'Faltan artículos de limpieza.',
    'No conserva título y descripción de una solicitud sin inventario.');
$limite = gestaloValidarPropuestaSolicitudInventario([
    'tipoAccion' => 'sin_inventario', 'motivo' => str_repeat('ñ', 500),
    'descripcionPropuesta' => str_repeat('ñ', 500),
]);
comprobarSolicitudInventario(mb_strlen($limite['motivo'], 'UTF-8') === 500
    && mb_strlen($limite['descripcionPropuesta'], 'UTF-8') === 500,
    'Debe aceptar título y descripción de hasta 500 caracteres.');
foreach ([
    ['motivo' => ' ', 'descripcionPropuesta' => 'Detalle'],
    ['motivo' => 'Título', 'descripcionPropuesta' => ' '],
    ['motivo' => str_repeat('a', 501), 'descripcionPropuesta' => 'Detalle'],
    ['motivo' => 'Título', 'descripcionPropuesta' => str_repeat('a', 501)],
] as $campos) {
    esperarSolicitudInventarioInvalida(
        static fn() => gestaloValidarPropuestaSolicitudInventario(['tipoAccion' => 'sin_inventario'] + $campos),
        'Acepta una solicitud sin título o descripción válidos.'
    );
}

$errorMysql = new PDOException('Unknown column');
$errorMysql->errorInfo = ['42S22', 1054, 'Unknown column'];
comprobarSolicitudInventario(
    str_contains(gestaloMensajeErrorInterfazSolicitudes($errorMysql), 'interfaces requeridas'),
    'No informa cuando falta una columna requerida por la interfaz de solicitudes.'
);

$errorVista = new PDOException('View invalid');
$errorVista->errorInfo = ['HY000', 1356, 'View invalid'];
comprobarSolicitudInventario(
    str_contains(gestaloMensajeErrorInterfazSolicitudes($errorVista), 'vista requerida'),
    'No identifica una vista de solicitudes inválida.'
);

$errorPermiso = new PDOException('Access denied');
$errorPermiso->errorInfo = ['42000', 1142, 'Access denied'];
comprobarSolicitudInventario(
    str_contains(gestaloMensajeErrorInterfazSolicitudes($errorPermiso), 'permisos'),
    'No identifica permisos insuficientes en solicitudes.'
);

$hash = gestaloValidarClaveNueva('Clave temporal 2026!', 'Clave temporal 2026!');
comprobarSolicitudInventario(
    password_verify('Clave temporal 2026!', $hash),
    'La contraseña del personal no se guarda mediante un hash verificable.'
);
esperarSolicitudInventarioInvalida(
    static fn() => gestaloValidarClaveNueva('corta', 'corta'),
    'Acepta una contraseña menor al mínimo establecido.'
);

$vistaAccesoPersonal = file_get_contents(
    __DIR__ . '/../Modulos/GESTALO/Configuracion/MiPersonal/Acceso/acceso.php'
);
comprobarSolicitudInventario(
    is_string($vistaAccesoPersonal)
    && str_contains($vistaAccesoPersonal, 'Generar contraseña aleatoria')
    && str_contains($vistaAccesoPersonal, 'window.crypto.getRandomValues')
    && str_contains($vistaAccesoPersonal, 'confirmarClave.value = clave'),
    'El acceso del personal no ofrece generación aleatoria y confirmado de la contraseña temporal.'
);

$expira = time() + 172800;
$firma = gestaloFirmaEnlacePersonal(1, 7, $expira, '$2y$test-password-hash');
comprobarSolicitudInventario(
    preg_match('/\A[a-f0-9]{64}\z/', $firma) === 1
    && hash_equals($firma, gestaloFirmaEnlacePersonal(1, 7, $expira, '$2y$test-password-hash'))
    && !hash_equals($firma, gestaloFirmaEnlacePersonal(1, 8, $expira, '$2y$test-password-hash')),
    'La firma de enlaces temporales no identifica empresa, personal y expiración.'
);
comprobarSolicitudInventario(
    gestaloVigenciaEnlacePersonal(999999) === 48,
    'La vigencia predeterminada de enlaces temporales debe ser 48 horas.'
);

$vistaAcceso = file_get_contents(
    __DIR__ . '/../Modulos/GESTALO/Personal/Solicitudes/acceso.php'
);
comprobarSolicitudInventario(
    is_string($vistaAcceso)
    && str_contains($vistaAcceso, 'gestaloValidarEnlaceTemporalPersonal')
    && str_contains($vistaAcceso, 'clave.php'),
    'El portal no reconoce enlaces temporales ni redirige al cambio de contraseña.'
);

$preferenciasPersonal = file_get_contents(
    __DIR__ . '/../Modulos/GESTALO/Configuracion/Preferencias/Confirmaciones/confirmaciones.php'
);
comprobarSolicitudInventario(
    is_string($preferenciasPersonal)
    && str_contains($preferenciasPersonal, 'vigenciaEnlacePersonal')
    && str_contains($preferenciasPersonal, '48'),
    'Preferencias no configura la vigencia de los enlaces temporales.'
);

$vistaConfiguracionAcceso = file_get_contents(
    __DIR__ . '/../Modulos/GESTALO/Configuracion/MiPersonal/Acceso/acceso.php'
);
comprobarSolicitudInventario(
    is_string($vistaConfiguracionAcceso)
    && str_contains($vistaConfiguracionAcceso, 'gestalo_personal_acceso_enlace')
    && str_contains($vistaConfiguracionAcceso, 'copiarEnlaceTemporal')
    && str_contains($vistaConfiguracionAcceso, 'compartirEnlaceWhatsapp')
    && str_contains($vistaConfiguracionAcceso, 'https://wa.me/?text='),
    'Definir la contraseña temporal no conserva ni muestra el enlace con copiar y WhatsApp.'
);

echo "Validación de solicitudes de inventario y acceso del personal: correcta.\n";
