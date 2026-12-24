<?php
declare(strict_types=1);

class ConexionPopupSimulada extends PDO { public function __construct() {} }
function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Prueba']; }
function getGestaloPDO(): PDO { return new ConexionPopupSimulada(); }
function gestaloListarInmuebles(PDO $pdo, int $empresa): array
{
    return [['idInmueble' => 6, 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle 1', 'habilitado' => 0]];
}
function gestaloListarCategorias(PDO $pdo, int $empresa): array
{
    if (!empty($GLOBALS['categoriasVaciasSimuladas'])) return [];
    return [
        ['idCategoria' => 10, 'nombreCategoria' => 'Limpieza', 'tipoArticulo' => 'consumible', 'habilitado' => 1],
        ['idCategoria' => 20, 'nombreCategoria' => 'Muebles', 'tipoArticulo' => 'duradero', 'habilitado' => 0],
    ];
}
function gestaloEtiquetaTipoArticulo(string $tipo): string { return ucfirst($tipo); }
function gestaloLeerDecision(string $accion, int $empresa, string $csrf): array
{
    return ['error' => '', 'cancelada' => false, 'pendiente' => null];
}
function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje): void {}
function gestaloConfirmarProcesamiento(array &$confirmacion, PDO $pdo, string $accion, int $empresa, string $nombre): bool
{
    if (!empty($GLOBALS['requiereConfirmacionSimulada'])) {
        $confirmacion['pendiente'] = ['titulo' => 'Confirmación simulada'];
        return false;
    }
    $confirmacion['datos'] = [
        'nombreCategoria' => 'Limpieza', 'tipoArticulo' => 'consumible',
        'idCategoria' => '10', 'nombreArticulo' => 'Jabón', 'descripcion' => '', 'requiereVencimiento' => '0',
        'nombreProveedor' => 'Proveedor', 'identificacionFiscal' => '', 'correo' => '', 'telefono' => '',
    ];
    return true;
}
function gestaloCrearCategoria(PDO $pdo, int $empresa, string $nombre, string $tipo): int { return 30; }
function gestaloCrearArticulo(PDO $pdo, int $empresa, int $categoria, string $nombre, string $descripcion, string $vence): int { return 42; }
function gestaloCrearProveedor(PDO $pdo, int $empresa, string $nombre, string $identificacion, string $correo, string $telefono): int { return 50; }
function comprobarPopup(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}
function renderizarPopup(string $seccion, array $get, array $sesion = [], array $post = []): string
{
    $_SESSION = $sesion + ['csrf' => 'csrf-prueba'];
    $_GET = $get;
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post === [] ? 'GET' : 'POST';
    $ruta = __DIR__ . '/../Modulos/GESTALO/Configuracion/Inventario/' . $seccion . '/Crear/crear.php';
    $fuente = file_get_contents($ruta);
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    ob_start();
    eval(substr($fuente, strlen('<?php')));
    return ob_get_clean();
}

$modo = $argv[1] ?? '';
$flujoProveedor = str_repeat('a', 32);
if (in_array($modo, ['guardar-categoria', 'guardar-articulo', 'guardar-proveedor', 'guardar-categoria-articulo'], true)) {
    register_shutdown_function(static function () use ($modo, $flujoProveedor): void {
        $valido = match ($modo) {
            'guardar-categoria' => ($_SESSION['gestalo_categoria_popup'][1] ?? null) === 30,
            'guardar-articulo' => ($_SESSION['gestalo_articulo_popup'][1] ?? null) === ['categoria' => 10, 'articulo' => 42],
            'guardar-proveedor' => ($_SESSION['gestalo_proveedor_popup'][1][$flujoProveedor] ?? null) === ['id' => 50, 'nombre' => 'Proveedor'],
            'guardar-categoria-articulo' => ($_SESSION['gestalo_categoria_articulo_popup'][1][$flujoProveedor] ?? null)
                === ['id' => 30, 'nombre' => 'Limpieza', 'tipo' => 'consumible'],
        };
        if (!$valido || (in_array($modo, ['guardar-categoria', 'guardar-articulo'], true) && !isset($_SESSION['gestalo_movimiento_mensaje'][1]))) {
            fwrite(STDERR, "No se conservó el resultado de la creación simulada.\n");
            exit(1);
        }
        echo "Guardado simulado de popup correcto: $modo.\n";
    });
    $seccion = match ($modo) {
        'guardar-categoria', 'guardar-categoria-articulo' => 'Categorias', 'guardar-articulo' => 'Articulos', 'guardar-proveedor' => 'Proveedores',
    };
    renderizarPopup($seccion,
        ['popup' => match ($modo) {
            'guardar-proveedor' => 'compras', 'guardar-categoria-articulo' => 'articulo', default => 'acciones',
        }, 'empresa' => '1', 'flujo' => $flujoProveedor], [], ['csrf' => 'csrf-prueba']);
    exit(1);
}

foreach (['Categorias', 'Articulos'] as $seccion) {
    $html = renderizarPopup($seccion, ['popup' => 'acciones', 'empresa' => '1', 'idCategoria' => '10']);
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    $xpath = new DOMXPath($documento);
    comprobarPopup($xpath->query('//button[@type="submit" and @class="guardar" and normalize-space(.)="Guardar"]')->length === 1
        && $xpath->query('//button[@type="button" and @class="cancelar" and normalize-space(.)="Cancelar"]')->length === 1,
        'El popup debe ofrecer Guardar y Cancelar.');
    if ($seccion === 'Articulos') {
        comprobarPopup($xpath->query('//select[@name="idCategoria"]/option[@value="10" and @selected]')->length === 1
            && $xpath->query('//select[@name="idCategoria"]/option[@value="20"]')->length === 0,
            'Debe preseleccionar la categoría habilitada y no ofrecer categorías inhabilitadas.');
    }
}
$categoria = renderizarPopup('Categorias', ['popup' => 'acciones'], ['gestalo_categoria_popup' => [1 => 30]]);
comprobarPopup(str_contains($categoria, "tipo: 'gestalo-popup-creado', empresa: 1, categoria: 30")
    && !isset($_SESSION['gestalo_categoria_popup'][1]), 'La categoría creada debe notificarse una sola vez.');
$articulo = renderizarPopup('Articulos', ['popup' => 'acciones'], [
    'gestalo_articulo_popup' => [1 => ['categoria' => 10, 'articulo' => 42]],
]);
comprobarPopup(str_contains($articulo, "tipo: 'gestalo-popup-creado', empresa: 1, categoria: 10, articulo: 42")
    && !isset($_SESSION['gestalo_articulo_popup'][1]), 'El artículo creado debe notificarse una sola vez.');
$normalArticulo = renderizarPopup('Articulos', ['embed' => '1']);
$documentoArticulo = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$documentoArticulo->loadHTML('<?xml encoding="UTF-8">' . $normalArticulo);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$enlaceArticulos = (new DOMXPath($documentoArticulo))->query('//a[normalize-space(.)="Volver a artículos" and contains(concat(" ", normalize-space(@class), " "), " boton-volver ")]');
comprobarPopup($enlaceArticulos->length === 1, 'El regreso a artículos debe mostrarse como botón secundario.');
$hrefArticulos = $enlaceArticulos->item(0)->getAttribute('href');
parse_str((string) parse_url($hrefArticulos, PHP_URL_QUERY), $parametrosArticulos);
comprobarPopup(parse_url($hrefArticulos, PHP_URL_PATH) === '../Listar/listar.php'
    && $parametrosArticulos === ['empresa' => '1', 'embed' => '1'],
    'El regreso a artículos debe conservar el destino, la empresa y el modo embebido.');
comprobarPopup(!str_contains($articulo, 'Volver a artículos'), 'El popup no debe mostrar el regreso al listado.');
$selectorCategoria = (new DOMXPath($documentoArticulo))->query('//select[@id="idCategoria"]/following-sibling::a[@id="crear-categoria" and @aria-label="Crear categoría"]');
comprobarPopup($selectorCategoria->length === 1, 'Debe existir un acceso para crear categorías junto al selector.');
parse_str((string) parse_url($selectorCategoria->item(0)->getAttribute('href'), PHP_URL_QUERY), $parametrosCategoria);
comprobarPopup($parametrosCategoria === ['empresa' => '1', 'embed' => '1'], 'El acceso a categorías debe conservar el contexto.');
$GLOBALS['categoriasVaciasSimuladas'] = true;
$sinCategorias = renderizarPopup('Articulos', ['popup' => 'acciones']);
comprobarPopup(str_contains($sinCategorias, 'id="crear-categoria"') && str_contains($sinCategorias, 'id="idCategoria"')
    && str_contains($sinCategorias, 'id="nombreArticulo"') && str_contains($sinCategorias, 'id="cancelar-popup"'),
    'Debe poder crearse una categoría y cancelarse el artículo aunque no haya categorías habilitadas.');
$GLOBALS['categoriasVaciasSimuladas'] = false;
$categoriaArticulo = renderizarPopup('Categorias', ['popup' => 'articulo', 'flujo' => $flujoProveedor], [
    'gestalo_categoria_articulo_popup' => [1 => [
        $flujoProveedor => ['id' => 30, 'nombre' => 'Categoría "</script>', 'tipo' => 'duradero'],
        str_repeat('b', 32) => ['id' => 31, 'nombre' => 'Otra', 'tipo' => 'consumible'],
    ]],
]);
comprobarPopup(str_contains($categoriaArticulo, 'data-id="30" data-nombre="Categoría &quot;&lt;/script&gt;" data-tipo="duradero"')
    && str_contains($categoriaArticulo, '>Guardar</button>') && str_contains($categoriaArticulo, '>Cancelar</button>')
    && !isset($_SESSION['gestalo_categoria_articulo_popup'][1][$flujoProveedor])
    && isset($_SESSION['gestalo_categoria_articulo_popup'][1][str_repeat('b', 32)]),
    'La categoría debe escaparse y notificarse una sola vez sin consumir resultados de otras ventanas.');
$normal = renderizarPopup('Categorias', []);
comprobarPopup(str_contains($normal, '>Crear categoría</button>') && !str_contains($normal, 'id="cancelar-popup"'),
    'La página normal de creación debe conservar su comportamiento.');
$normalCategoria = renderizarPopup('Categorias', ['embed' => '1']);
$documentoCategoria = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$documentoCategoria->loadHTML('<?xml encoding="UTF-8">' . $normalCategoria);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$enlaceCategorias = (new DOMXPath($documentoCategoria))->query('//a[normalize-space(.)="Volver a categorías" and contains(concat(" ", normalize-space(@class), " "), " boton-volver ")]');
comprobarPopup($enlaceCategorias->length === 1, 'El regreso a categorías debe mostrarse como botón secundario.');
$hrefCategorias = $enlaceCategorias->item(0)->getAttribute('href');
parse_str((string) parse_url($hrefCategorias, PHP_URL_QUERY), $parametrosCategorias);
comprobarPopup(parse_url($hrefCategorias, PHP_URL_PATH) === '../Listar/listar.php'
    && $parametrosCategorias === ['empresa' => '1', 'embed' => '1'],
    'El regreso a categorías debe conservar el destino, la empresa y el modo embebido.');
comprobarPopup(!str_contains($categoria, 'Volver a categorías')
    && !str_contains($categoriaArticulo, 'Volver a categorías'),
    'Los popups de categoría no deben mostrar el regreso al listado.');
$proveedor = renderizarPopup('Proveedores', ['popup' => 'compras', 'flujo' => $flujoProveedor], [
    'gestalo_proveedor_popup' => [1 => [
        $flujoProveedor => ['id' => 50, 'nombre' => 'Proveedor "</script>'],
        str_repeat('b', 32) => ['id' => 51, 'nombre' => 'Otro'],
    ]],
]);
comprobarPopup(str_contains($proveedor, 'data-id="50" data-nombre="Proveedor &quot;&lt;/script&gt;"')
    && str_contains($proveedor, '>Guardar</button>') && str_contains($proveedor, '>Cancelar</button>')
    && !isset($_SESSION['gestalo_proveedor_popup'][1][$flujoProveedor])
    && isset($_SESSION['gestalo_proveedor_popup'][1][str_repeat('b', 32)]),
    'El proveedor creado debe notificarse una sola vez, escapar el nombre y no consumir resultados de otras ventanas.');
$normalProveedor = renderizarPopup('Proveedores', ['embed' => '1']);
comprobarPopup(str_contains($normalProveedor, '>Crear proveedor</button>') && !str_contains($normalProveedor, 'id="cancelar-popup"'),
    'La página normal de proveedores debe conservar su comportamiento.');
$documentoProveedor = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$documentoProveedor->loadHTML('<?xml encoding="UTF-8">' . $normalProveedor);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$enlaceVolver = (new DOMXPath($documentoProveedor))->query('//a[normalize-space(.)="Volver a proveedores" and contains(concat(" ", normalize-space(@class), " "), " boton-volver ")]');
comprobarPopup($enlaceVolver->length === 1, 'El regreso a proveedores debe mostrarse como botón secundario.');
$hrefVolver = $enlaceVolver->item(0)->getAttribute('href');
parse_str((string) parse_url($hrefVolver, PHP_URL_QUERY), $parametrosVolver);
comprobarPopup(parse_url($hrefVolver, PHP_URL_PATH) === '../Listar/listar.php'
    && $parametrosVolver === ['empresa' => '1', 'embed' => '1'],
    'El regreso debe conservar el destino, la empresa y el modo embebido.');
comprobarPopup(!str_contains($proveedor, 'Volver a proveedores'), 'El popup no debe mostrar el regreso al listado.');
$normalAlmacen = renderizarPopup('Almacenes', ['embed' => '1']);
$documentoAlmacen = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$documentoAlmacen->loadHTML('<?xml encoding="UTF-8">' . $normalAlmacen);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$enlaceAlmacenes = (new DOMXPath($documentoAlmacen))->query('//a[normalize-space(.)="Volver a almacenes" and contains(concat(" ", normalize-space(@class), " "), " boton-volver ")]');
comprobarPopup($enlaceAlmacenes->length === 1, 'El regreso a almacenes debe mostrarse como botón secundario.');
$selectorAlmacen = new DOMXPath($documentoAlmacen);
comprobarPopup($selectorAlmacen->query('//select[@name="idInmueble"]/option[@value=""]')->length === 1
    && $selectorAlmacen->query('//select[@name="idInmueble"]/option[@value="6" and contains(., "Casa") and contains(., "Inhabilitado")]')->length === 1,
    'Crear almacén debe permitir escoger una ubicación independiente o un inmueble inhabilitado.');
$hrefAlmacenes = $enlaceAlmacenes->item(0)->getAttribute('href');
parse_str((string) parse_url($hrefAlmacenes, PHP_URL_QUERY), $parametrosAlmacenes);
comprobarPopup(parse_url($hrefAlmacenes, PHP_URL_PATH) === '../Listar/listar.php'
    && $parametrosAlmacenes === ['empresa' => '1', 'embed' => '1'],
    'El regreso a almacenes debe conservar el destino, la empresa y el modo embebido.');
$GLOBALS['requiereConfirmacionSimulada'] = true;
$pendiente = renderizarPopup('Categorias', ['popup' => 'acciones'], [], [
    'csrf' => 'csrf-prueba', 'nombreCategoria' => 'Limpieza', 'tipoArticulo' => 'consumible',
]);
comprobarPopup(str_contains($pendiente, '<main inert>') && !isset($_SESSION['gestalo_categoria_popup'][1]),
    'La confirmación pendiente no debe crear ni notificar una categoría.');
$pendienteProveedor = renderizarPopup('Proveedores', ['popup' => 'compras', 'flujo' => $flujoProveedor], [], [
    'csrf' => 'csrf-prueba', 'nombreProveedor' => 'Proveedor',
]);
comprobarPopup(str_contains($pendienteProveedor, '<main inert>') && !isset($_SESSION['gestalo_proveedor_popup'][1][$flujoProveedor]),
    'La confirmación pendiente no debe crear ni notificar un proveedor.');
$pendienteCategoriaArticulo = renderizarPopup('Categorias', ['popup' => 'articulo', 'flujo' => $flujoProveedor], [], [
    'csrf' => 'csrf-prueba', 'nombreCategoria' => 'Limpieza', 'tipoArticulo' => 'consumible',
]);
comprobarPopup(str_contains($pendienteCategoriaArticulo, '<main inert>')
    && !isset($_SESSION['gestalo_categoria_articulo_popup'][1][$flujoProveedor]),
    'La confirmación pendiente no debe crear la categoría desde artículos.');
$GLOBALS['requiereConfirmacionSimulada'] = false;
$invalido = renderizarPopup('Articulos', ['popup' => 'acciones'], [], ['csrf' => 'incorrecto']);
comprobarPopup(http_response_code() === 403 && str_contains($invalido, 'Solicitud no válida')
    && !isset($_SESSION['gestalo_articulo_popup'][1]), 'El popup debe rechazar un token CSRF incorrecto.');
$invalidoProveedor = renderizarPopup('Proveedores', ['popup' => 'compras', 'flujo' => $flujoProveedor], [], ['csrf' => 'incorrecto']);
comprobarPopup(http_response_code() === 403 && str_contains($invalidoProveedor, 'Solicitud no válida')
    && !isset($_SESSION['gestalo_proveedor_popup'][1][$flujoProveedor]), 'El popup de proveedor debe rechazar un token CSRF incorrecto.');
$invalidoCategoriaArticulo = renderizarPopup('Categorias', ['popup' => 'articulo', 'flujo' => $flujoProveedor], [], ['csrf' => 'incorrecto']);
comprobarPopup(http_response_code() === 403 && str_contains($invalidoCategoriaArticulo, 'Solicitud no válida')
    && !isset($_SESSION['gestalo_categoria_articulo_popup'][1][$flujoProveedor]),
    'El popup de categoría debe rechazar un token CSRF incorrecto.');
echo "Formularios emergentes: controles, selección y notificación correctos.\n";
