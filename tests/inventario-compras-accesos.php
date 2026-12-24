<?php
declare(strict_types=1);

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Inventario/ComprasRecepcion/comprasrecepcion.php');
if ($fuente === false || !preg_match('/<p class="acciones">[\s\S]*?<\/p>/', $fuente, $bloque)) {
    throw new RuntimeException('No se encontraron los accesos de Compras.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$parametrosBase = ['empresa' => 7, 'embed' => '1'];
$parametrosListar = $parametrosBase + ['modo' => 'listar'];
$parametrosCrear = $parametrosBase + ['modo' => 'crear'];
ob_start();
eval('?>' . $bloque[0]);
$html = ob_get_clean();
$documento = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$documento->loadHTML('<?xml encoding="UTF-8">' . $html);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$xpath = new DOMXPath($documento);
foreach ([
    'Situación del inventario' => '../Situacion/situacion.php',
    'Acciones' => '../RegistrarMovimiento/registrarmovimiento.php',
] as $etiqueta => $ruta) {
    $enlaces = $xpath->query('//a[normalize-space(.)="' . $etiqueta . '" and contains(concat(" ", normalize-space(@class), " "), " boton-enlace ")]');
    if ($enlaces->length !== 1) throw new RuntimeException('Falta el acceso destacado ' . $etiqueta . '.');
    $href = $enlaces->item(0)->getAttribute('href');
    parse_str((string) parse_url($href, PHP_URL_QUERY), $parametros);
    if (parse_url($href, PHP_URL_PATH) !== $ruta || $parametros !== ['empresa' => '7', 'embed' => '1']) {
        throw new RuntimeException('El acceso ' . $etiqueta . ' no conserva destino y contexto.');
    }
}
echo "Accesos de Compras: nombres, destinos y contexto correctos.\n";
