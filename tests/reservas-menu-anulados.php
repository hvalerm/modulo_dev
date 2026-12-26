<?php
declare(strict_types=1);

putenv('DB_NAME_GESTALO');
$construirMenu = require __DIR__ . '/../Modulos/GESTALO/menuLateral.php';
if (function_exists('gestaloValidarFiltrosListadoReservas') || function_exists('getGestaloPDO')) {
    throw new RuntimeException('El menú no debe cargar consultas ni conexión de base de datos.');
}
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../Complementos/util/menuEmpresas.php';

function comprobarAccesoAnulados(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

foreach ([false, true] as $multiempresa) {
    $menu = $construirMenu([
        'idModulo' => 1, 'nombreModulo' => 'GESTALO', 'idEmpresa' => 7, 'multiempresa' => $multiempresa,
    ], '');
    $accesos = $menu['principal'][2][1][1];
    if ($multiempresa) $accesos = paginasEmpresa($accesos, 7);
    comprobarAccesoAnulados($accesos[5][0] === 'En curso'
        && $accesos[6][0] === 'Anteriores sin confirmar' && $accesos[6][3] === 'anteriores-sin-confirmar'
        && $accesos[7] === '-'
        && $accesos[8][0] === 'Anulados' && $accesos[8][1] === null
        && $accesos[8][3] === 'anulados'
        && $accesos[9][0] === 'Cancelados' && $accesos[9][1] === null
        && $accesos[9][3] === 'cancelados'
        && $accesos[10][0] === 'Historial' && $accesos[10][3] === 'historial'
        && count($accesos) === 11,
        'El grupo de historial debe seguir el orden Anulados, Cancelados e Historial.');
    parse_str((string) parse_url($accesos[6][2], PHP_URL_QUERY), $parametrosAnteriores);
    comprobarAccesoAnulados(parse_url($accesos[6][2], PHP_URL_PATH) === '../Modulos/GESTALO/Nucleo/anterioressinconfirmar.php'
        && $parametrosAnteriores === ['empresa' => '7'],
        'Anteriores sin confirmar debe conservar la empresa en ambos modos del menu.');
    $ruta = parse_url($accesos[8][2], PHP_URL_PATH);
    parse_str((string) parse_url($accesos[8][2], PHP_URL_QUERY), $parametros);
    comprobarAccesoAnulados($ruta === '../Modulos/GESTALO/Configuracion/Reservas/Listar/listar.php'
        && $parametros === ['estado' => 'anulada', 'empresa' => '7'],
        'El acceso debe abrir el listado de anuladas para la empresa correcta.');
    $filtros = gestaloValidarFiltrosListadoReservas($parametros);
    comprobarAccesoAnulados($filtros['vista'] === 'todas' && $filtros['estado'] === 'anulada',
        'El filtro del listado debe seleccionar las reservas anuladas.');
    $rutaCancelados = parse_url($accesos[9][2], PHP_URL_PATH);
    parse_str((string) parse_url($accesos[9][2], PHP_URL_QUERY), $parametrosCancelados);
    comprobarAccesoAnulados($rutaCancelados === '../Modulos/GESTALO/Configuracion/Reservas/Listar/listar.php'
        && $parametrosCancelados === ['estado' => 'cancelada', 'empresa' => '7'],
        'El acceso Cancelados debe abrir el listado de reservas canceladas para la empresa correcta.');
    $filtrosCancelados = gestaloValidarFiltrosListadoReservas($parametrosCancelados);
    comprobarAccesoAnulados($filtrosCancelados['vista'] === 'todas' && $filtrosCancelados['estado'] === 'cancelada',
        'El filtro del listado debe seleccionar las reservas canceladas.');
    $rutaHistorial = parse_url($accesos[10][2], PHP_URL_PATH);
    parse_str((string) parse_url($accesos[10][2], PHP_URL_QUERY), $parametrosHistorial);
    comprobarAccesoAnulados($rutaHistorial === '../Modulos/GESTALO/Configuracion/Reservas/Listar/listar.php'
        && $parametrosHistorial === ['historial' => '1', 'empresa' => '7'],
        'Historial debe abrir el listado de la empresa correcta.');
    $retorno = gestaloParametrosRetornoListadoReservas(
        $parametrosHistorial + ['embed' => '1', 'vista' => 'anteriores', 'buscar' => 'Ana', 'pagina' => '2'],
        7
    );
    comprobarAccesoAnulados($retorno['historial'] === '1' && $retorno['vista'] === 'anteriores'
        && $retorno['buscar'] === 'Ana' && $retorno['pagina'] === '2' && $retorno['embed'] === '1',
        'Volver al historial debe conservar los filtros y el modo integrado.');
}

$acciones = gestaloAccionesListadoReserva(['estado' => 'anulada']);
comprobarAccesoAnulados($acciones['revertir'] && !$acciones['modificar'] && !$acciones['confirmar']
    && !$acciones['anular'] && !$acciones['cancelar'],
    'Las reservas anuladas solo deben ofrecer revertir la anulación.');

echo "Acceso Anulados: orden, empresa y filtro correctos.\n";
