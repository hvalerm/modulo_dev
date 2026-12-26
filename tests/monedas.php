<?php
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/tarifa.php';

foreach (['', 'Alojamiento'] as $sufijo) {
    ob_start();
    gestaloCamposTarifa('PEN', '120.00', $sufijo);
    $html = ob_get_clean();
    foreach (gestaloMonedas() as $codigo => $datos) {
        $texto = $codigo . ' - ' . $datos['simbolo'] . ' - ' . $datos['nombre']
            . ' - ' . implode(', ', $datos['paises']);
        $opcion = '<option value="' . $codigo . '" ' . ($codigo === 'PEN' ? 'selected' : '')
            . '>' . htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</option>';
        if (!str_contains($html, $opcion)) {
            throw new RuntimeException('Formato o seleccion incorrectos para ' . $codigo);
        }
    }
    if (!str_contains($html, 'PEN - S/. - sol peruano - Perú')
        || !str_contains($html, 'USD - $ - dólar estadounidense - ')
        || !str_contains($html, 'EUR - € - euro - ')
        || !str_contains($html, 'Filtrar por código, símbolo, nombre o país')
        || !str_contains($html, 'name="tipoMoneda' . $sufijo . '"')) {
        throw new RuntimeException('El control no muestra los nombres o no conserva el campo del formulario.');
    }
}
ob_start();
gestaloSelectorMoneda('moneda', 'gastos[moneda]', 'USD', gestaloMonedas(),
    obligatorio: true, monedaSugerida: 'PEN');
$html = ob_get_clean();
$documento = new DOMDocument();
$anterior = libxml_use_internal_errors(true);
$documento->loadHTML('<?xml encoding="UTF-8">' . $html);
libxml_clear_errors();
libxml_use_internal_errors($anterior);
$vista = new DOMXPath($documento);
if ($vista->query('//input[@id="filtroMoneda" and @type="search" and not(@name) and not(@required)]')->length !== 1
    || $vista->query('//select[@id="moneda" and @name="gastos[moneda]" and @required and @data-moneda-sugerida="PEN"]/option[@value="USD" and @selected]')->length !== 1
    || $vista->query('//*[@class="gestalo-controles-moneda" and @hidden]')->length !== 1) {
    throw new RuntimeException('El selector debe preservar atributos del formulario y ofrecer una alternativa sin JavaScript.');
}
echo "Monedas: nombres y formato correctos para todo el catalogo en ambos formularios. Sin BD.\n";
