<?php
declare(strict_types=1);

$nucleo = __DIR__ . '/../Modulos/GESTALO/Nucleo';
$pagina = file_get_contents($nucleo . '/calendario.php');
if ($pagina === false) {
    throw new RuntimeException('No se pudo leer la página del calendario.');
}
preg_match_all("~require __DIR__ \\. '(/util/Reservas/Calendario/[^']+\\.php)'~", $pagina, $coincidencias);
if (count($coincidencias[1]) !== 2) {
    throw new RuntimeException('El calendario debe cargar las plantillas de acompañantes y cargos.');
}

function gestaloTiposDocumento(): array
{
    return ['DNI' => 'Documento nacional'];
}

function gestaloNacionalidades(): array
{
    return ['Peruana' => 'Perú'];
}

function renderizarPlantillasCalendario(string $nucleo, array $rutas, array $huespedes): string
{
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $filtroAcompanante = static function (string $campo, string $etiqueta, string $combo) use ($h): void {
        echo '<input data-filtro="' . $h($campo) . '" aria-label="' . $h($etiqueta . ': ' . $combo) . '">';
    };
    $alojamiento = ['tipoMoneda' => 'PEN&'];
    ob_start();
    foreach ($rutas as $ruta) {
        require $nucleo . $ruta;
    }
    return ob_get_clean();
}

$vacio = renderizarPlantillasCalendario($nucleo, $coincidencias[1], []);
$html = renderizarPlantillasCalendario($nucleo, $coincidencias[1], [[
    'idHuesped' => 7,
    'nombres' => '<Ana>',
    'apellidos' => 'Ejemplo',
    'vetado' => 1,
    'tipoDocumento' => 'DNI',
    'numeroDocumento' => '123',
]]);
foreach (['id="plantillaAcompanante"', 'id="plantillaCargo"', 'data-campo="idHuesped"',
    'data-vetado="1"', 'data-campo="importe"', 'data-noches', 'PEN&amp;', '&lt;Ana&gt;'] as $elemento) {
    if (!str_contains($html, $elemento)) {
        throw new RuntimeException('Falta un dato o control del calendario: ' . $elemento);
    }
}
if (str_contains($vacio, '&lt;Ana&gt;') || str_contains($html, '<Ana>')) {
    throw new RuntimeException('Los huéspedes deben reflejar los datos recibidos y escapar su contenido.');
}

echo "Plantillas del calendario: correctas. Sin BD.\n";
