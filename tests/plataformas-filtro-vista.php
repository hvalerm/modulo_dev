<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/pestanas_plataformas.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/moneda.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones-filtros.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones-dialogos.php';

class ConsultaFiltroPlataformasSimulada extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchColumn(int $column = 0): mixed { return 'PEN'; }
    public function closeCursor(): bool { return true; }
}
class ConexionFiltroPlataformasSimulada extends PDO
{
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaFiltroPlataformasSimulada();
    }
}
function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Prueba']; }
function getGestaloPDO(): PDO { return new ConexionFiltroPlataformasSimulada(); }
function gestaloLeerDecision(string $accion, int $empresa, string $csrf): array
{
    return ['error' => '', 'cancelada' => false, 'pendiente' => null];
}
function gestaloPlataformasHabilitadas(PDO $pdo, int $empresa): array
{
    return [
        ['idPlataforma' => 1, 'nombrePlataforma' => 'Directo'],
        ['idPlataforma' => 2, 'nombrePlataforma' => 'Águila'],
        ['idPlataforma' => 3, 'nombrePlataforma' => 'Booking'],
    ];
}
function gestaloPlataformasConfiguracionPendiente(PDO $pdo, int $empresa, array $opciones): array { return []; }
function gestaloDatosConfiguracionPlataforma(PDO $pdo, int $empresa, int $id): array
{
    foreach (gestaloPlataformasHabilitadas($pdo, $empresa) as $plataforma) {
        if ($plataforma['idPlataforma'] === $id) {
            return ['plataforma' => $plataforma, 'configuracion' => ['modalidadCobro' => 'gratuito', 'condiciones' => 'Original']];
        }
    }
    throw new DomainException('Plataforma inexistente.');
}
function gestaloEsPlataformaDirecta(string $nombre): bool { return $nombre === 'Directo'; }
function gestaloMetodosPagoCargo(): array { return []; }

$entrada = PHP_SAPI === 'cli-server' ? $_GET : match ($argv[1] ?? '') {
    'flujo' => ['empresa' => '1', 'idPlataforma' => '2', 'flujo' => '1'],
    'seleccionada' => ['empresa' => '1', 'idPlataforma' => '2'],
    default => ['empresa' => '1'],
};
$_SESSION = ['csrf' => 'csrf-prueba', 'gestalo_configuracion_plataformas' => [1 => [2]]];
$_GET = $entrada;
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Plataformas/Configurar/configurar.php');
$fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
ob_start();
eval(substr($fuente, strlen('<?php')));
$html = ob_get_clean();
if (PHP_SAPI === 'cli-server') {
    echo $html;
    return;
}
$documento = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$cargado = $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
if (!$cargado) throw new RuntimeException('No se pudo analizar la página de plataformas.');
$vista = new DOMXPath($documento);
$cacheEsperada = ($argv[1] ?? '') === 'flujo' ? '0' : '1';
if (PHP_SAPI !== 'cli-server'
    && $vista->query('//script[@src="configurar-plataforma.js" and @data-cache-permitida="' . $cacheEsperada . '"]')->length !== 1) {
    throw new RuntimeException('El controlador debe recibir el indicador correcto de cache.');
}
if (($argv[1] ?? '') === 'flujo') {
    if ($vista->query('//*[@id="controles-filtro-plataforma"]')->length !== 0) {
        throw new RuntimeException('El recorrido no debe mostrar el filtro del selector.');
    }
} elseif ($vista->query('//*[@id="controles-filtro-plataforma" and @hidden]//input[@id="filtro-plataforma" and not(@name)]')->length !== 1
    || $vista->query('//label[@for="filtro-plataforma" and normalize-space(.)="Filtrar plataformas seleccionadas"]')->length !== 1
    || $vista->query('//label[@for="seleccionar-plataforma" and normalize-space(.)="Plataforma seleccionada"]')->length !== 1
    || $vista->query('//select[@id="seleccionar-plataforma" and @required]/option[@value="2"]')->length !== 1
    || $vista->query('//noscript/button[normalize-space(.)="Cargar plataforma"]')->length !== 1) {
    throw new RuntimeException('El filtro debe dejar disponible el selector completo sin JavaScript.');
}
if (isset($entrada['idPlataforma'])
    && ($vista->query('//input[@id="filtroMoneda" and @type="search" and not(@name)]')->length !== 1
        || $vista->query('//select[@id="moneda" and @name="moneda" and @data-moneda-sugerida="PEN"]/option[@value="PEN" and contains(text(), "Perú")]')->length !== 1)) {
    throw new RuntimeException('El selector de moneda de plataforma debe incluir filtro, pais y moneda sugerida.');
}
echo "Vista de filtro de plataformas: correcta.\n";
