<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';

class ConexionAccionesSimulada extends PDO
{
    public array $consultas = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaAccionesSimulada($this, $query);
    }
}

class ConsultaAccionesSimulada extends PDOStatement
{
    private array $parametros = [];
    public function __construct(private ConexionAccionesSimulada $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->parametros = $params ?? [];
        $this->pdo->consultas[] = [$this->sql, $this->parametros];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM vw_gestalo_categorias AS c')) {
            return [
                ['idCategoria' => 10, 'nombreCategoria' => 'Limpieza', 'habilitado' => 1],
                ['idCategoria' => 20, 'nombreCategoria' => 'Muebles', 'habilitado' => 0],
                ['idCategoria' => 30, 'nombreCategoria' => 'Vacía', 'habilitado' => 1],
            ];
        }
        if (str_contains($this->sql, 'FROM vw_gestalo_articulos AS a')) {
            if (!str_contains($this->sql, 'WHERE a.idEmpresa = ?')
                || $this->parametros !== [1]) {
                throw new LogicException('El catálogo debe consultarse una vez y limitarse por empresa.');
            }
            if (str_contains($this->sql, 'INNER JOIN vw_gestalo_unidades_inventario')) {
                throw new LogicException('El catálogo debe incluir artículos sin unidades.');
            }
            return [
                ['idArticulo' => 1, 'idCategoria' => 10, 'nombreArticulo' => 'Jabón',
                    'habilitado' => 1, 'tipoArticulo' => 'consumible'],
                ['idArticulo' => 3, 'idCategoria' => 10, 'nombreArticulo' => 'Esponja </script><script>alert(1)</script>',
                    'habilitado' => 1, 'tipoArticulo' => 'consumible'],
                ['idArticulo' => 2, 'idCategoria' => 20, 'nombreArticulo' => 'Silla',
                    'habilitado' => 1, 'tipoArticulo' => 'duradero'],
            ];
        }
        if (str_contains($this->sql, 'FROM vw_gestalo_unidades_inventario AS u')) {
            return ($this->parametros[1] ?? null) !== 1 ? [] : [[
                'idUnidad' => 3, 'idArticulo' => 1, 'estado' => 'en_almacen', 'idAlmacen' => 4,
                'idInmueble' => null, 'idInmuebleAlmacen' => null, 'nombreAlmacen' => 'Almacén', 'nombreInmueble' => null,
                'nombreArticulo' => 'Jabón', 'tipoArticulo' => 'consumible', 'requiereVencimiento' => 0,
                'fechaVencimiento' => null, 'fechaRegistro' => '2026-01-01 10:00:00',
            ]];
        }
        if (str_contains($this->sql, 'FROM vw_gestalo_ubicaciones_inventario')) return [
            ['tipoUbicacion' => 'inmueble', 'idUbicacion' => 6, 'etiquetaUbicacion' => 'Casa (Inmueble)'],
            ['tipoUbicacion' => 'almacen', 'idUbicacion' => 7, 'etiquetaUbicacion' => 'Depósito (Independiente)'],
        ];
        throw new LogicException('Consulta simulada inesperada: ' . $this->sql);
    }
}

$conexion = new ConexionAccionesSimulada();
function requerirSesion(): void {}
function empresaModulo(string $nombre): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Prueba']; }
function getPDO(): PDO { global $conexion; return $conexion; }
function getGestaloPDO(): PDO { global $conexion; return $conexion; }
function cuentaPuedeAdministrarConfirmacionesGestalo(PDO $pdo, int $cuenta, int $empresa): bool { return true; }
function gestaloLeerDecision(string $accion, int $empresa, string $csrf): array
{
    if (isset($_POST['gestalo_token'])) {
        $_POST = [
            'empresa' => '1', 'csrf' => $csrf, 'idArticulo' => '1', 'tipoMovimiento' => 'baja',
        ];
        return ['error' => '', 'aceptada' => true, 'cancelada' => false, 'pendiente' => null];
    }
    return ['error' => '', 'cancelada' => false, 'pendiente' => null];
}
function gestaloConfirmarProcesamiento(array &$confirmacion, PDO $pdo, string $accion, int $empresa, string $nombre): bool
{
    $confirmacion['pendiente'] = ['titulo' => 'Simulación'];
    return false;
}
function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje): void {}

function comprobarAcciones(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

function renderizarAcciones(array $get, array $post = []): DOMXPath
{
    global $conexion;
    $conexion->consultas = [];
    $_SESSION = ['usuario_id' => 1, 'csrf' => 'csrf-prueba'];
    $_GET = $get;
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post === [] ? 'GET' : 'POST';
    http_response_code(200);
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Inventario/RegistrarMovimiento/registrarmovimiento.php');
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    ob_start();
    eval(substr($fuente, strlen('<?php')));
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $cargado = $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    comprobarAcciones($cargado, 'No se pudo analizar la página de acciones.');
    return new DOMXPath($documento);
}

$vista = renderizarAcciones([]);
comprobarAcciones($vista->query('//select[@id="idCategoria"]/option[@value="10"]')->length === 1
    && $vista->query('//select[@id="idArticulo" and @disabled]')->length === 1
    && $vista->query('//select[@id="tipoMovimiento" and @disabled]')->length === 1,
    'Antes de elegir categoría no deben estar disponibles el artículo ni el tipo.');
comprobarAcciones(count($conexion->consultas) === 3, 'Debe consultar una sola vez el catálogo al abrir la página.');
$catalogo = json_decode($vista->query('//script[@id="catalogo-acciones"]')->item(0)->textContent, true, 512, JSON_THROW_ON_ERROR);
comprobarAcciones(count($catalogo['articulos']) === 3
    && $catalogo['articulos'][1]['categoria'] === '10'
    && str_contains($catalogo['articulos'][1]['etiqueta'], '</script>')
    && $vista->query('//script')->length === 4
    && isset($catalogo['tipos']['consumible']['consumo'])
    && !isset($catalogo['tipos']['duradero']['consumo']),
    'El catálogo enviado al navegador debe incluir artículos y operaciones por tipo.');
comprobarAcciones($vista->query('//select[@id="idCategoria"]/following-sibling::a[@data-crear="categoria" and @aria-label="Crear categoría"]')->length === 1
    && $vista->query('//select[@id="idArticulo"]/following-sibling::a[@data-crear="articulo" and @aria-label="Crear artículo"]')->length === 1
    && $vista->query('//dialog[@id="dialogo-crear"]//iframe[@id="formulario-crear"]')->length === 1,
    'Cada selector debe ofrecer su acceso accesible y una ventana de creación.');

$vista = renderizarAcciones(['embed' => '1']);
$compras = $vista->query('//p[@class="nota"]/a[normalize-space(.)="Compras" and @class="enlace-contextual"]');
comprobarAcciones($compras->length === 1, 'El acceso a Compras debe permanecer dentro de la explicación.');
$hrefCompras = $compras->item(0)->getAttribute('href');
parse_str((string) parse_url($hrefCompras, PHP_URL_QUERY), $parametrosCompras);
comprobarAcciones(parse_url($hrefCompras, PHP_URL_PATH) === '../ComprasRecepcion/comprasrecepcion.php'
    && $parametrosCompras === ['empresa' => '1', 'embed' => '1'],
    'El enlace a Compras debe conservar destino, empresa y modo embebido.');
$acceso = $vista->query('//a[normalize-space(.)="Situación del inventario" and contains(concat(" ", normalize-space(@class), " "), " boton-enlace ")]');
comprobarAcciones($acceso->length === 1, 'Debe mostrarse el acceso destacado a Situación del inventario.');
$href = $acceso->item(0)->getAttribute('href');
parse_str((string) parse_url($href, PHP_URL_QUERY), $parametros);
comprobarAcciones(parse_url($href, PHP_URL_PATH) === '../Situacion/situacion.php'
    && $parametros === ['empresa' => '1', 'embed' => '1'],
    'El acceso a Situación debe conservar destino, empresa y modo embebido.');

$vista = renderizarAcciones(['idCategoria' => '10']);
comprobarAcciones($vista->query('//select[@id="idArticulo"]/option[@value="1"]')->length === 1
    && $vista->query('//select[@id="idArticulo"]/option[@value="3"]')->length === 1
    && $vista->query('//select[@id="idArticulo"]/option[@value="2"]')->length === 0
    && $vista->query('//select[@id="tipoMovimiento" and @disabled]')->length === 1,
    'La categoría debe mostrar todos sus artículos, incluidos los que no tienen unidades.');

$vista = renderizarAcciones(['idCategoria' => '10', 'idArticulo' => '1']);
comprobarAcciones($vista->query('//select[@id="tipoMovimiento"]/option[@value="consumo"]')->length === 1
    && $vista->query('//select[@id="tipoMovimiento"]/option[@value="inicio_mantenimiento"]')->length === 0
    && $vista->query('//select[@id="tipoMovimiento" and @required]')->length === 0,
    'Un artículo consumible debe mostrar sus tipos sin impedir cambiar la categoría.');
$vista = renderizarAcciones(['idCategoria' => '10', 'idArticulo' => '1', 'tipoMovimiento' => 'traslado']);
comprobarAcciones(
    $vista->query('//select[@id="destino"]/option[@value="inmueble:6" and contains(., "Casa (Inmueble)")]')->length === 1
    && $vista->query('//select[@id="destino"]/option[@value="almacen:7" and contains(., "Depósito (Independiente)")]')->length === 1
    && $vista->query('//td[normalize-space(.)="Almacén (Independiente)"]')->length === 1,
    'Los destinos deben conservar su tipo y mostrar la etiqueta de ubicación canónica.'
);
$confirmacionMovimiento = gestaloPrepararDatosMovimiento($conexion, 1, 'Prueba', [
    'tipoMovimiento' => 'baja', 'idArticulo' => '1', 'idUnidades' => ['3'],
]);
$ubicacionConfirmada = array_values(array_filter($confirmacionMovimiento['detalles'],
    static fn(array $detalle): bool => $detalle['etiqueta'] === 'Ubicación actual'));
comprobarAcciones(count($ubicacionConfirmada) === 1
    && $ubicacionConfirmada[0]['nuevo'] === 'Almacén (Independiente)',
    'La confirmación debe identificar el almacén independiente.');
$consultaDestinos = array_values(array_filter($conexion->consultas,
    static fn(array $consulta): bool => str_contains($consulta[0], 'FROM vw_gestalo_ubicaciones_inventario')));
comprobarAcciones(count($consultaDestinos) === 1
    && $consultaDestinos[0][1] === [1]
    && str_contains($consultaDestinos[0][0], 'admiteTrasladoEntrada = 1'),
    'Los destinos deben limitarse a la empresa y a ubicaciones que admitan entradas.');
$vista = renderizarAcciones(['idCategoria' => '20', 'idArticulo' => '2']);
comprobarAcciones($vista->query('//select[@id="tipoMovimiento"]/option[@value="inicio_mantenimiento"]')->length === 1
    && $vista->query('//select[@id="tipoMovimiento"]/option[@value="consumo"]')->length === 0,
    'Un artículo duradero debe mostrar sus tipos de operación aplicables.');

$vista = renderizarAcciones(['idCategoria' => '30']);
comprobarAcciones($vista->query('//p[contains(., "No hay artículos registrados en esta categoría")]')->length === 1,
    'Una categoría vacía debe explicar por qué no hay artículos.');
$vista = renderizarAcciones(['idCategoria' => '10', 'idArticulo' => '3']);
comprobarAcciones($vista->query('//select[@id="tipoMovimiento"]/option[@value="consumo"]')->length === 1,
    'Un artículo sin unidades debe permitir consultar sus tipos de operación.');
$vista = renderizarAcciones(['idCategoria' => '10', 'idArticulo' => '3', 'tipoMovimiento' => 'consumo']);
comprobarAcciones($vista->query('//p[contains(., "No hay unidades de este artículo disponibles")]')->length === 1,
    'Si el artículo no tiene unidades, debe informarse al elegir una operación.');
$vista = renderizarAcciones(['idCategoria' => '10', 'idArticulo' => '2']);
comprobarAcciones($vista->query('//p[contains(., "Selecciona un artículo de la categoría elegida")]')->length === 1
    && $vista->query('//select[@id="tipoMovimiento" and @disabled]')->length === 1,
    'Al cambiar de categoría debe descartarse el artículo anterior.');
$vista = renderizarAcciones([], ['idCategoria' => '10', 'idArticulo' => '2', 'tipoMovimiento' => 'baja', 'csrf' => 'csrf-prueba']);
comprobarAcciones(http_response_code() === 400
    && $vista->query('//*[@role="alert" and contains(., "no pertenece a la categoría")]')->length === 1,
    'No debe admitirse una acción para un artículo de otra categoría.');
$vista = renderizarAcciones(['idCategoria' => '99']);
comprobarAcciones(http_response_code() === 400
    && $vista->query('//*[@role="alert" and contains(., "no pertenece a esta empresa")]')->length === 1,
    'No debe admitirse una categoría ajena a la empresa.');
$vista = renderizarAcciones(['idCategoria' => '10'], ['gestalo_token' => 'simulado']);
comprobarAcciones(http_response_code() === 200
    && $vista->query('//input[@name="idCategoria" and @value="10"]')->length === 1,
    'La categoría debe mantenerse al recuperar los datos de la confirmación.');

echo "Acciones de inventario: categoría, artículo y tipos correctos.\n";
