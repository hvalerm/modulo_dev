<?php
declare(strict_types=1);

class ConexionCrearAlmacenSimulada extends PDO { public function __construct() {} }
function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Prueba']; }
function getGestaloPDO(): PDO { return new ConexionCrearAlmacenSimulada(); }
function gestaloListarInmuebles(PDO $pdo, int $empresa): array
{
    if ($empresa !== 1) throw new LogicException('La consulta debe limitarse a la empresa.');
    return [[
        'idInmueble' => 6, 'nombreInmueble' => '<Casa>', 'direccionInmueble' => 'Calle & 1', 'habilitado' => 1,
    ]];
}
function gestaloLeerDecision(string $accion, int $empresa, string $csrf): array
{
    return ['error' => '', 'cancelada' => false, 'pendiente' => null];
}
function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje): void {}
function gestaloConfirmarProcesamiento(array &$confirmacion, PDO $pdo, string $accion, int $empresa, string $nombre): bool
{
    throw new LogicException('Actualizar la vista no debe iniciar una creación.');
}
function comprobarVistaAlmacen(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}
function renderizarCrearAlmacen(array $post = []): DOMXPath
{
    $_SESSION = ['csrf' => 'csrf-prueba'];
    $_GET = [];
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post === [] ? 'GET' : 'POST';
    http_response_code(200);
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Inventario/Almacenes/Crear/crear.php');
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    ob_start();
    eval(substr($fuente, strlen('<?php')));
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $cargado = $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    comprobarVistaAlmacen($cargado, 'No se pudo analizar el formulario.');
    return new DOMXPath($documento);
}

$vista = renderizarCrearAlmacen();
comprobarVistaAlmacen(
    $vista->query('//input[@id="esInmueble" and not(@checked)]')->length === 1
    && $vista->query('//*[@id="almacen-independiente" and not(@hidden)]')->length === 1
    && $vista->query('//*[@id="almacen-inmueble" and @hidden]')->length === 1
    && $vista->query('//input[@id="nombreAlmacen" and @required]')->length === 1,
    'El formulario debe iniciar como almacén independiente.'
);
$vista = renderizarCrearAlmacen([
    'csrf' => 'csrf-prueba', 'actualizarVista' => '1', 'esInmueble' => '1', 'idInmueble' => '6',
]);
comprobarVistaAlmacen(
    $vista->query('//*[@id="almacen-independiente" and @hidden]')->length === 1
    && $vista->query('//*[@id="almacen-inmueble" and not(@hidden)]')->length === 1
    && $vista->query('//select[@id="idInmueble" and @required]/option[@value="6" and @selected]')->length === 1
    && $vista->query('//*[@id="datos-inmueble" and not(@hidden)]')->length === 1
    && $vista->query('//*[@id="nombre-inmueble"]')->item(0)->textContent === '<Casa>'
    && $vista->query('//*[@id="direccion-inmueble"]')->item(0)->textContent === 'Calle & 1'
    && $vista->query('//*[@id="nombre-inmueble"]/script')->length === 0,
    'La selección sin JavaScript debe mostrar los datos escapados del inmueble.'
);
renderizarCrearAlmacen(['csrf' => 'incorrecto', 'actualizarVista' => '1', 'esInmueble' => '1']);
comprobarVistaAlmacen(http_response_code() === 403, 'Actualizar la vista debe validar el token CSRF.');

echo "Vista de creación de almacén: correcta.\n";
