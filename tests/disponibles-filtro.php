<?php
declare(strict_types=1);

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/disponibles.php');
if ($fuente === false || !preg_match('/<!DOCTYPE html>[\s\S]*$/', $fuente, $plantilla)) {
    throw new RuntimeException('No se pudo leer la presentación de disponibilidad.');
}

function comprobarDisponibles(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

function renderizarDisponibles(array $plantilla, array $grupos, string $error = ''): DOMXPath
{
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $empresa = ['nombre_empresa' => 'Empresa de prueba'];
    $enlace = static fn(array $alojamiento): string => 'calendario.php?id=' . $alojamiento['idAlojamiento'];
    $dias = static fn(array $alojamiento): string => 'Sin próximo ingreso registrado';
    $fecha = static fn(array $alojamiento): string => 'No registrado';
    ob_start();
    eval('?>' . $plantilla[0]);
    $html = ob_get_clean();

    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $cargado = $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    comprobarDisponibles($cargado, 'No se pudo analizar la vista.');
    return new DOMXPath($documento);
}

$grupos = [
    [['esAlojamiento' => 1, 'nombreInmueble' => 'Hotel <Centro>', 'idAlojamiento' => 1, 'tipoMoneda' => 'PEN', 'precio' => '20.00']],
    [['esAlojamiento' => 0, 'nombreInmueble' => 'Casa Álamo', 'nombreAlojamiento' => 'Habitación', 'idAlojamiento' => 2, 'tipoMoneda' => 'PEN', 'precio' => '15.00']],
];
$vista = renderizarDisponibles($plantilla, $grupos);
comprobarDisponibles($vista->query('//h1[normalize-space()="Disponible para hoy"]')->length === 1, 'El acceso debe llamarse Disponible para hoy.');
comprobarDisponibles($vista->query('//div[@id="filtroInmuebles" and @hidden]//input[@id="buscarInmueble"]')->length === 1, 'Falta el filtro oculto sin JavaScript.');
comprobarDisponibles($vista->query('//a[@class="tarjeta" and @data-nombre-inmueble="Hotel <Centro>"]')->length === 1, 'El filtro no identifica el inmueble-alojamiento.');
comprobarDisponibles($vista->query('//section[@class="grupo-tabla" and @data-nombre-inmueble="Casa Álamo"]//table')->length === 1, 'El filtro no identifica la tabla del inmueble.');
comprobarDisponibles($vista->query('//script[@src="reservas-filtro.js"]')->length === 1, 'Falta el filtro compartido.');
comprobarDisponibles($vista->query('//a[@href="calendario.php?id=1"]')->length === 1, 'La tarjeta debe conservar su enlace.');
comprobarDisponibles($vista->query('//a[@href="calendario.php?id=2"]')->length === 1, 'La fila debe conservar su enlace.');
comprobarDisponibles($vista->query('//tbody/tr/td[1]/a[@href="calendario.php?id=2" and normalize-space(.)="Habitación"]')->length === 1,
    'El nombre debe conservar el acceso al calendario.');
comprobarDisponibles(preg_match('/tbody a\s*\{[^}]*color:\s*inherit;[^}]*font-weight:\s*700;[^}]*text-decoration:\s*none;/s', $fuente) === 1,
    'El nombre debe verse como texto en negrita, sin color de enlace ni subrayado.');
comprobarDisponibles(str_contains($fuente, 'tbody a::after') && str_contains($fuente, 'tbody tr:focus-within'),
    'La fila debe seguir siendo seleccionable y mostrar el foco del teclado.');

foreach ([renderizarDisponibles($plantilla, []), renderizarDisponibles($plantilla, $grupos, 'Error de prueba')] as $sinResultados) {
    comprobarDisponibles($sinResultados->query('//*[@id="filtroInmuebles"]')->length === 0, 'No debe mostrarse un filtro sin resultados o ante un error.');
    comprobarDisponibles($sinResultados->query('//script[@src="reservas-filtro.js"]')->length === 0, 'No debe cargarse el filtro sin resultados o ante un error.');
}

echo "Disponibles: filtro, tarjetas y tablas correctos.\n";
