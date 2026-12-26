<?php
declare(strict_types=1);

class ConexionCrearInmuebleSimulada extends PDO { public function __construct() {} }
function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Prueba']; }
function gestaloLeerDecision(string $accion, int $empresa, string $csrf): array
{
    return ['error' => '', 'cancelada' => false, 'pendiente' => null];
}
function getGestaloPDO(): PDO { return new ConexionCrearInmuebleSimulada(); }
function gestaloMonedaPreferida(PDO $pdo, int $empresa): ?string { return 'PEN'; }
function gestaloListarInmuebles(PDO $pdo, int $empresa, string $nombre, string $direccion, string $zona): array { return []; }
function gestaloMonedas(): array { return []; }
function gestaloSelectorMoneda(string $id, string $nombre, string $valor, array $monedas, bool $obligatorio = false): void {}
function gestaloCamposTarifa(mixed ...$argumentos): void {}
function gestaloMostrarInteracciones(mixed ...$argumentos): void {}
function gestaloMostrarFiltroResultadosCargados(): void {}

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Crear/crear.php');
$fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
foreach ([['post' => [], 'esperado' => '0'],
    ['post' => ['csrf' => 'invalido', 'gastosPersonalizados' => [2 => [], 9 => []]], 'esperado' => '10']] as $caso) {
    $_SESSION = ['csrf' => 'prueba'];
    $_GET = [];
    $_POST = $caso['post'];
    $_SERVER['REQUEST_METHOD'] = $_POST === [] ? 'GET' : 'POST';
    ob_start();
    eval(substr($fuente, strlen('<?php')));
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    $script = (new DOMXPath($documento))->query('//script[@src="crear-gastos.js"]')->item(0);
    if (!$script || $script->getAttribute('data-siguiente-gasto') !== $caso['esperado']) {
        throw new RuntimeException('El contador de gastos no conserva los índices enviados.');
    }
}
echo "Crear inmueble: contador inicial y recuperación de índices correctos. Sin BD.\n";
