<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/anterioressinconfirmar.php');
$plantilla = substr($fuente, strpos($fuente, '?>') + 2);
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$decision = ['pendiente' => null];
$idEmpresa = 1;
$nombreEmpresa = 'Empresa de pruebas';
$csrf = 'csrf-prueba';
$_SESSION = ['csrf' => $csrf];
$_GET = [];
$mensaje = $error = '';
$parametros = ['empresa' => 1];
$datos = [
    [
        'idEstancia' => 10, 'nombres' => 'Ana', 'apellidos' => 'Prueba',
        'nombreAlojamiento' => 'Cuarto 3', 'nombreInmueble' => 'Casa del Sol',
        'previstoCheckIn' => '2001-01-01 19:00:00', 'previstoCheckOut' => '2001-01-03 16:00:00',
        'zonaHoraria' => 'America/Lima', 'monedaReserva' => 'PEN', 'totalReserva' => '220.00',
    ],
    [
        'idEstancia' => 11, 'nombres' => 'Beto <script>', 'apellidos' => 'Prueba',
        'nombreAlojamiento' => 'Suite', 'nombreInmueble' => 'Casa del Mar',
        'previstoCheckIn' => '2001-02-01 19:00:00', 'previstoCheckOut' => '2001-02-04 16:00:00',
        'zonaHoraria' => 'America/Lima', 'monedaReserva' => 'PEN', 'totalReserva' => '300.00',
    ],
];
foreach ([$datos, []] as $reservas) {
    ob_start();
    eval('?>' . $plantilla);
    $html = ob_get_clean();
    if (($argv[1] ?? '') === '--html' && $reservas !== []) {
        $directorio = str_replace('\\', '/', realpath(__DIR__ . '/../Modulos/GESTALO/Nucleo'));
        echo str_replace('<head>', '<head><base href="file:///' . $h($directorio) . '/">', $html);
        exit;
    }
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    $xpath = new DOMXPath($documento);
    if ($reservas !== []) {
        if ($xpath->query('//tbody/tr')->length !== 2
            || $xpath->query('//tbody/tr//form[@method="post"]/button[text()="Validar la estancia"]')->length !== 2
            || $xpath->query('//tbody/tr//input[@name="csrf" and @value="csrf-prueba"]')->length !== 2
            || $xpath->query('//tbody/tr//input[@name="empresa" and @value="1"]')->length !== 2
            || $xpath->query('//input[@id="filtro-reservas"]')->length !== 1
            || !str_contains($html, 'Beto &lt;script&gt;')) {
            throw new RuntimeException('El listado debe mostrar todas las reservas con acciones protegidas y datos escapados.');
        }
    } elseif ($xpath->query('//table|//form')->length !== 0
        || !str_contains($html, 'No hay reservas anteriores sin confirmar.')) {
        throw new RuntimeException('Sin pendientes se debe explicar el resultado sin ofrecer una validacion.');
    }
}
echo "Anteriores sin confirmar: listado y estado vacio correctos.\n";
