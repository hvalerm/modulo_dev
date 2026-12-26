<?php
declare(strict_types=1);

class ConexionListadoGastosSimulada extends PDO { public function __construct() {} }
function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Empresa']; }
function getGestaloPDO(): PDO { return new ConexionListadoGastosSimulada(); }
function gestaloListarInmuebles(PDO $pdo, int $empresa, string $nombre, string $direccion, string $zona, bool $eliminados, string $estado): array
{
    if ($empresa !== 1 || $eliminados) throw new RuntimeException('El listado no debe incluir inmuebles eliminados.');
    return [['idInmueble' => 12, 'nombreInmueble' => 'Casa <principal>', 'direccionInmueble' => 'Calle',
        'zonaHoraria' => 'America/Lima', 'habilitado' => 1, 'eliminado' => 0]];
}
function gestaloBuscarInmueble(PDO $pdo, int $empresa, int $inmueble): ?array
{
    return $empresa === 1 && $inmueble === 12
        ? ['nombreInmueble' => 'Casa <principal>', 'eliminado' => 0] : null;
}
function gestaloListarGastosMensuales(PDO $pdo, int $empresa, int $actor, int $inmueble): array
{
    $GLOBALS['lecturasGastos']++;
    if ($empresa !== 1 || $actor !== 9 || $inmueble !== 12) throw new RuntimeException('El gasto no se aisló por empresa y actor.');
    if ($GLOBALS['falloGastos']) throw new PDOException('Fallo simulado.');
    return $GLOBALS['filasGastos'];
}
function gestaloMostrarInteracciones(?array $estado, string $mensaje, bool $filtrosCombo = true): void {}
function gestaloNotificarCambioMenu(int $empresa, bool $cambio): void {}
function gestaloMostrarFiltroResultadosCargados(): void {}
function comprobarListadoGastos(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}
function renderizarListadoGastos(array $get): string
{
    $_SESSION = ['csrf' => 'token', 'usuario_id' => 9];
    $_GET = $get;
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    http_response_code(200);
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Listar/listar.php');
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    ob_start();
    eval(substr($fuente, strlen('<?php')));
    return ob_get_clean();
}

$GLOBALS['lecturasGastos'] = 0;
$GLOBALS['falloGastos'] = false;
$GLOBALS['filasGastos'] = [
    ['configurado' => 1, 'nombreGasto' => '<Alquiler>', 'importe' => '10.00',
        'moneda' => 'PEN', 'diaCobro' => 1, 'habilitado' => 1],
    ['configurado' => 1, 'nombreGasto' => 'Internet', 'importe' => '0.00',
        'moneda' => 'USD', 'diaCobro' => 15, 'habilitado' => 0],
    ['configurado' => 0, 'nombreGasto' => 'Administracion'],
];
$pagina = renderizarListadoGastos(['empresa' => '1']);
comprobarListadoGastos(str_contains($pagina, '<th>Gastos</th>')
    && !str_contains($pagina, '<th>Acciones</th>')
    && str_contains($pagina, 'data-dialogo="inmueble-12"')
    && str_contains($pagina, 'class="seleccionar-inmueble" aria-label="Gestionar Casa &lt;principal&gt;"')
    && str_contains($pagina, 'id="ver-gastos-12" data-inmueble="12"')
    && str_contains($pagina, 'src="gastos-posicion.js"')
    && !str_contains($pagina, '<tr tabindex="0" role="button"')
    && str_contains($pagina, 'gastos=12')
    && $GLOBALS['lecturasGastos'] === 0,
    'La tabla debe ofrecer gastos sin consultar todos los inmuebles y conservar las acciones de fila.');
$popup = renderizarListadoGastos(['empresa' => '1', 'gastos' => '12', 'filtroNombre' => 'Casa']);
comprobarListadoGastos(str_contains($popup, '<dialog open id="gastos-inmueble"')
    && str_contains($popup, 'Casa &lt;principal&gt;')
    && str_contains($popup, '&lt;Alquiler&gt;')
    && str_contains($popup, 'Internet')
    && str_contains($popup, 'deshabilitado')
    && !str_contains($popup, 'Administracion')
    && str_contains($popup, 'filtroNombre=Casa')
    && str_contains($popup, 'data-cerrar-gastos href="listar.php?empresa=1&amp;filtroNombre=Casa')
    && str_contains($popup, '#ver-gastos-12"'),
    'El popup debe mostrar los gastos configurados, escapar sus nombres y conservar filtros.');
$lecturas = $GLOBALS['lecturasGastos'];
$ajeno = renderizarListadoGastos(['empresa' => '1', 'gastos' => '99']);
comprobarListadoGastos(http_response_code() === 409 && $GLOBALS['lecturasGastos'] === $lecturas
    && !str_contains($ajeno, '<dialog open id="gastos-inmueble"'),
    'No se deben consultar ni mostrar gastos de un inmueble ajeno o inexistente.');
$GLOBALS['filasGastos'] = [];
$vacio = renderizarListadoGastos(['empresa' => '1', 'gastos' => '12']);
comprobarListadoGastos(str_contains($vacio, 'no tiene gastos fijos configurados'),
    'El popup debe explicar cuando no hay gastos configurados.');
$GLOBALS['falloGastos'] = true;
$error = renderizarListadoGastos(['empresa' => '1', 'gastos' => '12']);
comprobarListadoGastos(http_response_code() === 503 && str_contains($error, 'No se pudieron cargar los inmuebles o sus gastos')
    && !str_contains($error, 'no tiene gastos fijos configurados'),
    'Un fallo de lectura debe mostrarse y no confundirse con una lista vacía.');
echo "Listado de gastos validado con PDO simulado. Sin BD.\n";
