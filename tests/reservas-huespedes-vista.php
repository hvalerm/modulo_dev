<?php
declare(strict_types=1);

function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Empresa']; }
function getGestaloPDO(): ?PDO { return null; }
function gestaloParametrosRetornoListadoReservas(array $get, int $empresa): array { return ['empresa' => $empresa]; }
function gestaloLeerDecision(string $accion, int $empresa, string $csrf): array
{
    return ['error' => '', 'cancelada' => false, 'pendiente' => null];
}
function gestaloListarReservas($pdo, int $empresa): array
{
    return [['idEstancia' => 10, 'nombres' => 'Ana', 'apellidos' => 'Uno', 'nombreAlojamiento' => 'Casa', 'estado' => 'reservada']];
}
function gestaloBuscarReserva($pdo, int $empresa, int $id): array
{
    return [
        'idEstancia' => 10, 'idHuespedTitular' => 1, 'nombreAlojamiento' => 'Casa',
        'nombres' => 'Ana', 'apellidos' => 'Uno', 'estado' => 'reservada', 'zonaHoraria' => 'UTC',
        'previstoCheckIn' => '2026-03-01 10:00:00', 'previstoCheckOut' => '2026-03-02 10:00:00',
        'checkIn' => null, 'checkOut' => null, 'precioNoche' => null, 'monedaReserva' => null,
    ];
}
function gestaloListarHuespedes($pdo, int $empresa): array
{
    return [
        ['idHuesped' => 1, 'nombres' => 'Ana', 'apellidos' => 'Uno', 'tipoDocumento' => 'DNI', 'numeroDocumento' => '1', 'vetado' => '0'],
        ['idHuesped' => 2, 'nombres' => 'Beto', 'apellidos' => 'Dos', 'tipoDocumento' => 'DNI', 'numeroDocumento' => '2', 'vetado' => '0'],
        ['idHuesped' => 3, 'nombres' => 'Álvaro </script>', 'apellidos' => 'Tres', 'tipoDocumento' => 'DNI', 'numeroDocumento' => '3', 'vetado' => '1'],
    ];
}
function gestaloAcompanantesReserva($pdo, int $empresa, int $id): array { return [gestaloListarHuespedes($pdo, $empresa)[1]]; }
function gestaloCargosExtraReserva($pdo, int $empresa, int $id): array { return []; }
function gestaloFechaReservaLocal(?string $fecha, string $zona, string $formato): ?string
{
    return $fecha === null ? null : str_replace(' ', 'T', substr($fecha, 0, 16));
}
function gestaloMostrarInteracciones($estado, string $mensaje): void
{
    echo '<script>window.gestaloFiltrarCombo = () => {};</script>';
}
function gestaloNotificarCambioMenu(int $empresa, bool $cambio): void {}
function gestaloCamposDocumento(string $tipo, string $numero): void {}
function gestaloCamposNacionalidadNacimiento(string $nacionalidad, string $fecha): void {}

$_SESSION = ['csrf' => 'csrf-prueba'];
$_GET = ['idEstancia' => '10'];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Reservas/Modificar/modificar.php');
$fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
ob_start();
eval(substr($fuente, strlen('<?php')));
$html = ob_get_clean();
if (($argv[1] ?? '') === '--html') {
    echo $html;
    exit;
}
$documento = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$documento->loadHTML('<?xml encoding="UTF-8">' . $html);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$xpath = new DOMXPath($documento);
foreach ([
    '//button[@id="editar-titular"]//*[local-name()="svg"]',
    '//dialog[@id="dialogo-huesped"]//input[@id="filtro-huesped"]',
    '//dialog[@id="dialogo-huesped"]//select[@id="combo-huesped"]',
    '//dialog[@id="dialogo-huesped"]//button[@id="crear-huesped"]',
    '//dialog[@id="dialogo-crear-huesped"]//iframe[@id="formulario-huesped"]',
    '//form[@id="modificarReserva"]//input[@id="huespedes-seleccionados"]',
] as $consulta) {
    if ($xpath->query($consulta)->length !== 1) throw new RuntimeException('Falta el control: ' . $consulta);
}
$datos = json_decode($xpath->query('//script[@id="datos-huespedes"]')->item(0)->textContent, true, 512, JSON_THROW_ON_ERROR);
if ($datos[2]['nombres'] !== 'Álvaro </script>' || str_contains($html, 'Álvaro </script>')) {
    throw new RuntimeException('El catálogo debe conservar los nombres sin permitir inyectar HTML.');
}
$flujo = str_repeat('a', 32);
$_SESSION['gestalo_huesped_popup'][1][$flujo] = [
    'id' => 4, 'nombres' => 'Celia', 'apellidos' => 'Nueva', 'tipoDocumento' => 'DNI', 'numeroDocumento' => '4',
];
$_GET = ['empresa' => '1', 'popup' => 'reserva', 'flujo' => $flujo];
$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisHuespedes/Crear/crear.php');
$fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
ob_start();
eval(substr($fuente, strlen('<?php')));
$htmlCrear = ob_get_clean();
$documentoCrear = new DOMDocument();
libxml_use_internal_errors(true);
$documentoCrear->loadHTML('<?xml encoding="UTF-8">' . $htmlCrear);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$crear = new DOMXPath($documentoCrear);
if ($crear->query('//form//button[@type="submit" and normalize-space(.)="Guardar"]')->length !== 1
    || $crear->query('//form//button[@id="retroceder-popup" and normalize-space(.)="Retroceder"]')->length !== 1
    || json_decode($crear->query('//script[@id="huesped-creado"]')->item(0)->textContent, true, 512, JSON_THROW_ON_ERROR)['id'] !== 4
    || isset($_SESSION['gestalo_huesped_popup'][1][$flujo])) {
    throw new RuntimeException('El popup debe ofrecer sus acciones y devolver una sola vez el huésped creado.');
}
echo "Vista de modificación de huéspedes correcta.\n";
