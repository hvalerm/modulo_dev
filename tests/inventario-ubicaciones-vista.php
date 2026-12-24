<?php
declare(strict_types=1);

class ConexionUbicacionesSimulada extends PDO { public function __construct() {} }
function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Prueba']; }
function getGestaloPDO(): PDO { return new ConexionUbicacionesSimulada(); }
function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje): void {}
function gestaloEtiquetaTipoMovimientoInventario(string $tipo): string { return 'Traslado'; }
function gestaloEtiquetaEstadoUnidadInventario(string $estado): string { return 'Disponible'; }
function gestaloListarAlmacenes(PDO $pdo, int $empresa, string $buscar, string $estado): array
{
    return [
        ['idAlmacen' => 1, 'idInmueble' => null, 'nombreAlmacen' => 'Depósito', 'direccion' => '', 'habilitado' => 1],
        ['idAlmacen' => 2, 'idInmueble' => 6, 'nombreAlmacen' => 'Casa', 'direccion' => '', 'habilitado' => 1],
    ];
}
function gestaloListarHistorialInventario(PDO $pdo, int $empresa, array $entrada): array
{
    return [
        'filtros' => ['buscar' => '', 'tipoMovimiento' => '', 'desde' => '', 'hasta' => '', 'idUnidad' => '', 'pagina' => 1],
        'pagina' => 1, 'paginas' => 1, 'total' => 1, 'porPagina' => 50,
        'movimientos' => [[
            'fechaMovimiento' => '2026-01-01 10:00:00', 'fechaConfirmacion' => null,
            'tipoMovimiento' => 'traslado', 'nombreArticulo' => 'Artículo', 'idUnidad' => 1,
            'estadoAnterior' => 'en_almacen', 'estadoNuevo' => 'en_almacen',
            'idAlmacenOrigen' => 1, 'nombreAlmacenOrigen' => 'Depósito',
            'idInmuebleOrigen' => null, 'idInmuebleAlmacenOrigen' => null,
            'idAlmacenDestino' => 2, 'nombreAlmacenDestino' => 'Casa',
            'idInmuebleDestino' => null, 'idInmuebleAlmacenDestino' => 6, 'nombreInmuebleDestino' => 'Casa',
            'idCompra' => null, 'idSolicitud' => null, 'idCuentaConfirmadora' => null, 'motivo' => '',
        ]],
    ];
}
function comprobarUbicacionVista(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}
function renderizarUbicacion(string $ruta): DOMXPath
{
    $_SESSION = ['csrf' => 'csrf-prueba'];
    $_GET = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/' . $ruta);
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    ob_start();
    eval(substr($fuente, strlen('<?php')));
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $cargado = $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    comprobarUbicacionVista($cargado, 'No se pudo analizar la vista.');
    return new DOMXPath($documento);
}

$listado = renderizarUbicacion('Configuracion/Inventario/Almacenes/Listar/listar.php');
comprobarUbicacionVista(
    $listado->query('//td[normalize-space(.)="Depósito (Independiente)"]')->length === 1
    && $listado->query('//td[normalize-space(.)="Casa (Inmueble)"]')->length === 1,
    'El listado debe distinguir los almacenes independientes de los inmuebles.'
);
$historial = renderizarUbicacion('Inventario/Historial/historial.php');
comprobarUbicacionVista(
    $historial->query('//td[normalize-space(.)="Depósito (Independiente)"]')->length === 1
    && $historial->query('//td[normalize-space(.)="Casa (Inmueble)"]')->length === 1,
    'El historial debe distinguir los almacenes independientes de los inmuebles.'
);
echo "Etiquetas de ubicaciones: correctas.\n";
