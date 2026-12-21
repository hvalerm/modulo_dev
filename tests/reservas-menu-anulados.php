<?php
declare(strict_types=1);

putenv('DB_NAME_GESTALO');
$construirMenu = require __DIR__ . '/../Modulos/GESTALO/menuLateral.php';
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
    comprobarAccesoAnulados($accesos[5][0] === 'Confirmados' && $accesos[6][0] === 'Anulados'
        && $accesos[6][1] === null && $accesos[6][3] === 'anulados' && $accesos[7] === '-',
        'Anulados debe ser un acceso directo debajo de Confirmados.');
    $ruta = parse_url($accesos[6][2], PHP_URL_PATH);
    parse_str((string) parse_url($accesos[6][2], PHP_URL_QUERY), $parametros);
    comprobarAccesoAnulados($ruta === '../Modulos/GESTALO/Configuracion/Reservas/Listar/listar.php'
        && $parametros === ['estado' => 'anulada', 'empresa' => '7'],
        'El acceso debe abrir el listado de anuladas para la empresa correcta.');
    $filtros = gestaloValidarFiltrosListadoReservas($parametros);
    comprobarAccesoAnulados($filtros['vista'] === 'todas' && $filtros['estado'] === 'anulada',
        'El filtro del listado debe seleccionar las reservas anuladas.');
}

$acciones = gestaloAccionesListadoReserva(['estado' => 'anulada']);
comprobarAccesoAnulados($acciones['revertir'] && !$acciones['modificar'] && !$acciones['confirmar']
    && !$acciones['anular'] && !$acciones['cancelar'],
    'Las reservas anuladas solo deben ofrecer revertir la anulación.');

echo "Acceso Anulados: orden, empresa y filtro correctos.\n";
