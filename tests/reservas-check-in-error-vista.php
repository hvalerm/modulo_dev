<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Reservas/Consultas/reservas-consulta.php';

function gestaloMostrarInteracciones($decision, string $mensaje): void {}
function gestaloNotificarCambioMenu(int $empresa, bool $cambio): void {}

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Reservas/Confirmar/confirmar.php');
$plantilla = substr($fuente, strpos($fuente, '?>') + 2);
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$decision = ['pendiente' => null];
$retorno = ['empresa' => 1];
$idEmpresa = 1;
$nombreEmpresa = 'Empresa';
$csrf = 'csrf-prueba';
$id = 10;
$mensaje = '';
$error = 'El check-in debe ser anterior a la salida prevista.';
$metodo = 'POST';
$_GET = [];
$_POST = ['checkInConfirmado' => '2026-12-24T12:23'];
$reserva = [
    'idEstancia' => 10, 'nombres' => 'Ana', 'apellidos' => 'Prueba',
    'nombreAlojamiento' => 'Cuarto', 'zonaHoraria' => 'America/Lima',
    'previstoCheckIn' => '2026-12-22 14:00:00', 'previstoCheckOut' => '2026-12-23 11:00:00',
    'monedaReserva' => 'PEN', 'totalReserva' => '55.00',
];
$reservas = [$reserva];
$detalleReservado = ['noches' => [], 'cargos' => []];
foreach ([$reserva, null] as $seleccionada) {
    ob_start();
    eval('?>' . $plantilla);
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    $xpath = new DOMXPath($documento);
    $avisos = $xpath->query('//*[@role="alert"]');
    if ($avisos->length !== 1 || $avisos->item(0)->textContent !== $error) {
        throw new RuntimeException('El error debe mostrarse una sola vez.');
    }
    if ($seleccionada !== null) {
        if ($xpath->query('//input[@name="checkInConfirmado" and @aria-describedby="error-check-in"]')->length !== 1
            || $xpath->query('//input[@name="checkInConfirmado" and @value="2026-12-24T12:23"]')->length !== 1
            || $xpath->query('//form[@method="post"]/label/following-sibling::*[1][@id="error-check-in"]')->length !== 1
            || $xpath->query('//*[@id="error-check-in"]/following-sibling::*[1][self::button]')->length !== 1) {
            throw new RuntimeException('El error debe aparecer entre la fecha de entrada y el boton Check-In.');
        }
    } elseif ($xpath->query('//main/p[@role="alert"]')->length !== 1) {
        throw new RuntimeException('Sin formulario, el error debe seguir visible al inicio.');
    }
}
foreach ([
    ['metodo' => 'GET', 'entrada' => null, 'esperado' => '2026-12-22T09:00'],
    ['metodo' => 'POST', 'entrada' => '', 'esperado' => ''],
] as $caso) {
    $metodo = $caso['metodo'];
    $_POST = $caso['entrada'] === null ? [] : ['checkInConfirmado' => $caso['entrada']];
    $seleccionada = $reserva;
    $error = '';
    ob_start();
    eval('?>' . $plantilla);
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    $xpath = new DOMXPath($documento);
    $entrada = $xpath->query('//input[@name="checkInConfirmado"]')->item(0);
    if ($entrada === null || $entrada->getAttribute('value') !== $caso['esperado']) {
        throw new RuntimeException('La entrada debe usar la hora local prevista o conservar el valor enviado.');
    }
    if ($xpath->query('//section[@class="aviso"]/p[starts-with(normalize-space(.), "Ingreso previsto: 22/12/2026 09:00 (America/Lima)")]/following-sibling::*[1][starts-with(normalize-space(.), "Salida prevista:")]')->length !== 1) {
        throw new RuntimeException('El ingreso previsto debe aparecer antes de la salida prevista en la zona del alojamiento.');
    }
}
echo "Check-in: ubicacion de errores correcta.\n";
