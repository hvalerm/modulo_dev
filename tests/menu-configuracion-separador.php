<?php
declare(strict_types=1);

$construirMenu = require __DIR__ . '/../Modulos/GESTALO/menuLateral.php';
require_once __DIR__ . '/../Complementos/util/menuEmpresas.php';

$fuente = file_get_contents(__DIR__ . '/../Complementos/ModoAnfitrion/vistaAnfitrion.php');
if ($fuente === false) {
    throw new RuntimeException('No se pudo leer el renderizador del menú.');
}
$inicio = strpos($fuente, 'function slug(');
if ($inicio === false) {
    throw new RuntimeException('No se pudo localizar el renderizador del menú.');
}
$fin = strpos($fuente, "\n\$navHtml = '';", $inicio);
if ($fin === false) {
    throw new RuntimeException('No se pudo localizar el renderizador del menú.');
}
eval(substr($fuente, $inicio, $fin - $inicio));

function menuParaSeparador(callable $construirMenu, bool $multiempresa, int $cantidad): array
{
    $asignaciones = [];
    $grupos = [];
    foreach (range(1, $cantidad) as $idEmpresa) {
        $asignacion = [
            'idModulo' => 1, 'nombreModulo' => 'GESTALO', 'idEmpresa' => $idEmpresa,
            'nombreEmpresa' => 'Empresa ' . $idEmpresa, 'vigente' => 1, 'multiempresa' => $multiempresa,
        ];
        $definicion = $construirMenu($asignacion, '');
        $opciones = paginasEmpresa($definicion['principal'][2], $idEmpresa);
        $opciones[] = [
            'Configuración',
            paginasEmpresa($definicion['configuracion'][1], $idEmpresa),
            null,
            $definicion['configuracion'][3],
            $definicion['configuracion'][4],
        ];
        $grupos[] = [$asignacion['nombreEmpresa'], $opciones, null, 'empresa-' . $idEmpresa];
        $asignaciones[] = $asignacion;
    }
    return menuSegunEmpresas($definicion, $grupos, $asignaciones, $multiempresa, 'GESTALO')['principal'][2];
}

$h = static fn(string $texto): string => htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
foreach ([[false, 1], [true, 1], [true, 2]] as [$multiempresa, $cantidad]) {
    $items = menuParaSeparador($construirMenu, $multiempresa, $cantidad);
    $validas = [];
    $html = renderItems($items, 'modulo-1', ['GESTALO'], 1, $validas, '', $h);
    $doc = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $doc->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body><ul>' . $html . '</ul></body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    $xpath = new DOMXPath($doc);
    $consulta = '//span[@class="label" and text()="Configuración"]/parent::button/parent::li'
        . '/preceding-sibling::*[1][@class="sep" and @role="separator"]';
    if ($xpath->query($consulta)->length !== $cantidad) {
        throw new RuntimeException('Debe existir una línea inmediatamente antes de cada Configuración de GESTALO.');
    }
}

echo "Separador de Configuración: correcto. Sin BD.\n";
