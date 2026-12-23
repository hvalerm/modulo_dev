<?php
if (in_array($argv[1] ?? '', ['cargar-simulado', 'crear-simulado', 'cancelar-simulado'], true)) {
    class ConexionCargaSimulada extends PDO { public function __construct() {} }
    function gestaloIniciarSesionPersonal(): void { $_SESSION = ['csrf' => 'csrf-prueba']; }
    function getGestaloPDO(): PDO { return new ConexionCargaSimulada(); }
    function gestaloCrearTokenEmpresaPortal(int $empresa): string { return 'empresa-protegida'; }
    function gestaloSesionPersonalActual(PDO $pdo): ?array
    {
        return ['idEmpresa' => 1, 'correo' => 'personal@example.test', 'nombres' => 'Ana',
            'apellidos' => 'Prueba', 'debeCambiarPwd' => 0];
    }
    function gestaloCrearSolicitudInventario(PDO $pdo, int $empresa, string $correo, array $entrada): int
    {
        global $argv;
        if ($argv[1] === 'crear-simulado') return 42;
        throw new LogicException('Cargar opciones no debe crear solicitudes.');
    }
    function gestaloCancelarSolicitudPersonal(PDO $pdo, int $empresa, string $correo, int $solicitud): void {}
    function cabeceraSimulada(string $valor, bool $reemplazar = true, int $codigo = 0): void
    {
        $GLOBALS['cabeceraSimulada'] = $valor;
    }
    function gestaloListarArticulosSolicitud(PDO $pdo, int $empresa): array
    {
        return [['idArticulo' => 8, 'nombreArticulo' => 'Carro']];
    }
    function gestaloListarSolicitudesPersonal(PDO $pdo, int $empresa, string $correo): array { return []; }
    function gestaloListarUnidadesSolicitud(PDO $pdo, int $empresa, int $articulo, string $tipo, string $movimiento = ''): array
    {
        return [['idUnidad' => 14, 'estado' => 'en_almacen', 'nombreAlmacen' => 'Principal']];
    }
    function gestaloListarDestinosMovimiento(PDO $pdo, int $empresa): array
    {
        return ['almacenes' => [], 'inmuebles' => []];
    }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = ['empresa' => '1', 'seccion' => 'solicitudes'];
    $_POST = [
        'csrf' => 'csrf-prueba', 'accion' => 'cargar', 'tipoAccion' => 'movimiento',
        'idArticulo' => '8', 'tipoMovimiento' => 'inicio_mantenimiento',
        'motivo' => 'Título conservado', 'descripcionPropuesta' => 'Descripción conservada',
    ];
    if ($argv[1] === 'crear-simulado') $_POST['accion'] = 'crear';
    if ($argv[1] === 'cancelar-simulado') {
        $_POST['accion'] = 'cancelar';
        $_POST['idSolicitud'] = '42';
    }
    register_shutdown_function(static function (): void {
        if (isset($GLOBALS['cabeceraSimulada'])) echo $GLOBALS['cabeceraSimulada'];
    });
    $fuenteCarga = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Solicitudes/solicitudes.php');
    $fuenteCarga = preg_replace('/^require_once .*;\r?$/m', '', $fuenteCarga);
    $fuenteCarga = str_replace('header(', 'cabeceraSimulada(', $fuenteCarga);
    eval(substr($fuenteCarga, strlen('<?php')));
    exit;
}

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/solicitudes.php';

class ConsultaSolicitudSimulada extends PDOStatement
{
    public function __construct(private PdoSolicitudSimulado $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_contains($this->sql, 'INSERT INTO vw_gestalo_solicitudes_inventario_detalle')) {
            $this->pdo->detalles[] = $params;
        } elseif (str_contains($this->sql, 'INSERT INTO vw_gestalo_solicitudes_inventario')) {
            $this->pdo->cabeceras[] = $params;
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return 1; }
    public function closeCursor(): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return [[
            'idUnidad' => 14, 'idArticulo' => 8, 'estado' => 'en_almacen',
            'idAlmacen' => 5, 'idInmueble' => null, 'nombreArticulo' => 'Carro',
            'tipoArticulo' => 'duradero', 'nombreAlmacen' => 'Principal',
        ]];
    }
}

class PdoSolicitudSimulado extends PDO
{
    public array $cabeceras = [];
    public array $detalles = [];
    private bool $activa = false;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaSolicitudSimulada($this, $query);
    }
    public function beginTransaction(): bool { $this->activa = true; return true; }
    public function inTransaction(): bool { return $this->activa; }
    public function commit(): bool { $this->activa = false; return true; }
    public function rollBack(): bool { $this->activa = false; return true; }
    public function lastInsertId(?string $name = null): string|false { return '17'; }
}

function comprobarFormularioPersonal(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$pdo = new PdoSolicitudSimulado();
$id = gestaloCrearSolicitudInventario($pdo, 1, 'personal@example.test', [
    'tipoAccion' => 'sin_inventario', 'motivo' => 'Falta material',
    'descripcionPropuesta' => 'Necesitamos jabón.', 'idArticulo' => '8',
]);
$detalle = $pdo->detalles[0];
comprobarFormularioPersonal($id === 17 && $pdo->cabeceras[0] === [1, 'personal@example.test', 'Falta material']
    && $detalle[2] === null && $detalle[3] === null && $detalle[4] === 'otra'
    && json_decode($detalle[5], true)['descripcion'] === 'Necesitamos jabón.',
    'Una solicitud simple debe guardar título y descripción sin artículo ni unidad.');

$pdo = new PdoSolicitudSimulado();
gestaloCrearSolicitudInventario($pdo, 1, 'personal@example.test', [
    'tipoAccion' => 'movimiento', 'motivo' => 'Revisar carro',
    'descripcionPropuesta' => 'La rueda requiere reparación.', 'idArticulo' => '8',
    'idUnidades' => ['14'], 'tipoMovimiento' => 'inicio_mantenimiento',
]);
$detalle = $pdo->detalles[0];
$propuesta = json_decode($detalle[5], true);
comprobarFormularioPersonal($detalle[2] === 14 && $detalle[4] === 'movimiento'
    && $propuesta['descripcion'] === 'La rueda requiere reparación.'
    && $propuesta['tipoMovimiento'] === 'inicio_mantenimiento',
    'Una solicitud de movimiento debe conservar la descripción y sus datos estructurados.');

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Solicitudes/solicitudes.php');
$inicio = strpos($fuente, '<!DOCTYPE html>');
comprobarFormularioPersonal($inicio !== false, 'No se encontró la vista del formulario.');
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$persona = ['nombres' => 'Ana', 'apellidos' => 'Prueba'];
$idEmpresa = 1;
$tokenEmpresa = 'empresa-protegida';
$seccion = 'solicitudes';
$csrf = 'prueba';
$error = '';
$confirmacionTarea = null;
$mensajeTarea = '';
$creada = $cancelada = false;
$motivoFormulario = 'Título conservado';
$descripcionFormulario = "Descripción conservada\ncon detalle";
$inventarioAbierto = true;
$tipoAccion = 'movimiento';
$tipoMovimiento = 'inicio_mantenimiento';
$articuloSeleccionado = '8';
$cantidadFormulario = '1';
$destinoFormulario = $unidadFormulario = '';
$unidadesFormulario = ['14'];
$tiposAccion = ['movimiento' => 'Movimiento'];
$tiposFormulario = ['sin_inventario' => 'Sin datos de inventario'] + $tiposAccion;
$tiposMovimiento = ['inicio_mantenimiento' => 'Mantenimiento'];
$articulos = [['idArticulo' => 8, 'nombreArticulo' => 'Carro']];
$unidades = [['idUnidad' => 14, 'estado' => 'en_almacen', 'nombreAlmacen' => 'Principal']];
$destinos = ['almacenes' => [], 'inmuebles' => []];
$estados = ['pendiente' => 'Pendiente'];
$solicitudes = [[
    'idSolicitud' => 17, 'fechaSolicitud' => '2026-01-01', 'estado' => 'pendiente',
    'motivo' => 'Título histórico', 'respuestaAnfitrion' => null,
    'detalles' => [[
        'tipoAccion' => 'movimiento', 'nombreArticulo' => 'Carro',
        'datosPropuestos' => ['descripcion' => 'Detalle conservado', 'tipoMovimiento' => 'inicio_mantenimiento'],
        'idUnidad' => 14, 'decision' => null, 'movimientoRegistrado' => false,
    ]],
]];
$etiquetaAccion = static fn(string $tipo): string => $tiposAccion[$tipo] ?? $tipo;
$etiquetaMovimiento = static fn(string $tipo): string => $tiposMovimiento[$tipo] ?? $tipo;
ob_start();
eval('?>' . substr($fuente, $inicio));
$html = ob_get_clean();
$documento = new DOMDocument();
$documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
$vista = new DOMXPath($documento);
$formulario = $vista->query('//form[@id="solicitud-form"]')->item(0);
$titulo = $vista->query('//form[@id="solicitud-form"]//input[@name="motivo"]')->item(0);
$descripcion = $vista->query('//form[@id="solicitud-form"]//textarea[@name="descripcionPropuesta"]')->item(0);
comprobarFormularioPersonal($formulario->getAttribute('method') === 'post'
    && $titulo->getAttribute('value') === 'Título conservado' && $titulo->hasAttribute('required')
    && $descripcion->textContent === $descripcionFormulario && $descripcion->hasAttribute('required'),
    'El formulario debe conservar título y descripción al cargar opciones.');
comprobarFormularioPersonal($vista->query('//form[@id="solicitud-form"]/details[@open]//select[@name="tipoAccion"]')->length === 1
    && $vista->query('//form[@id="solicitud-form"]//button[@name="accion"]')->item(0)->getAttribute('value') === 'crear'
    && $vista->query('//button[@id="cargarOpciones" and @value="cargar" and @formnovalidate]')->length === 1,
    'Los datos de inventario deben ser desplegables y cargar opciones no debe enviar una solicitud.');
comprobarFormularioPersonal(str_contains($html, 'Título histórico') && str_contains($html, 'Detalle conservado')
    && str_contains($html, 'Pendiente') && str_contains($html, '2026-01-01'),
    'El historial debe conservar título o motivo, descripción, estado y fecha.');

$inventarioAbierto = false;
$tipoAccion = 'sin_inventario';
ob_start();
eval('?>' . substr($fuente, $inicio));
$htmlSimple = ob_get_clean();
$documentoSimple = new DOMDocument();
$documentoSimple->loadHTML('<?xml encoding="UTF-8">' . $htmlSimple, LIBXML_NOERROR | LIBXML_NOWARNING);
$vistaSimple = new DOMXPath($documentoSimple);
comprobarFormularioPersonal($vistaSimple->query('//form[@id="solicitud-form"]/details[not(@open)]')->length === 1
    && $vistaSimple->query('//select[@name="tipoAccion"]/option[@value="sin_inventario" and @selected]')->length === 1,
    'La solicitud debe empezar sin datos de inventario y con el desplegable cerrado.');

$proceso = proc_open([PHP_BINARY, __FILE__, 'cargar-simulado'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $tuberias);
comprobarFormularioPersonal(is_resource($proceso), 'No se pudo iniciar la prueba de carga.');
fclose($tuberias[0]);
$htmlCarga = stream_get_contents($tuberias[1]);
fclose($tuberias[1]);
$errores = stream_get_contents($tuberias[2]);
fclose($tuberias[2]);
$codigo = proc_close($proceso);
comprobarFormularioPersonal($codigo === 0 && $errores === '' && is_string($htmlCarga),
    'Cargar opciones falló o intentó crear una solicitud: ' . $errores);
$documentoCarga = new DOMDocument();
$documentoCarga->loadHTML('<?xml encoding="UTF-8">' . $htmlCarga, LIBXML_NOERROR | LIBXML_NOWARNING);
$vistaCarga = new DOMXPath($documentoCarga);
comprobarFormularioPersonal($vistaCarga->query('//input[@name="motivo"]')->item(0)->getAttribute('value') === 'Título conservado'
    && $vistaCarga->query('//textarea[@name="descripcionPropuesta"]')->item(0)->textContent === 'Descripción conservada'
    && $vistaCarga->query('//details[@open]//input[@name="idUnidades[]"][@value="14"]')->length === 1,
    'Cargar opciones debe conservar título y descripción y mostrar las unidades sin guardar.');
foreach (['crear-simulado' => 'creada=42', 'cancelar-simulado' => 'cancelada=42'] as $caso => $resultado) {
    $proceso = proc_open([PHP_BINARY, __FILE__, $caso], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $tuberias);
    comprobarFormularioPersonal(is_resource($proceso), 'No se pudo iniciar la prueba de redirección.');
    fclose($tuberias[0]);
    $ubicacion = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    $codigo = proc_close($proceso);
    comprobarFormularioPersonal($codigo === 0 && $errores === ''
        && str_contains($ubicacion, 'seccion=solicitudes') && str_contains($ubicacion, $resultado)
        && str_contains($ubicacion, 'empresa=empresa-protegida'),
        'Al crear o cancelar debe volver a Solicitudes: ' . $errores);
}
echo "Solicitud de personal: formulario y escritura simulada correctos. Sin BD.\n";
