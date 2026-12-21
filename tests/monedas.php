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
        || !str_contains($html, 'Filtrar monedas por código, símbolo, nombre o país')
        || !str_contains($html, 'name="tipoMoneda' . $sufijo . '"')) {
        throw new RuntimeException('El control no muestra los nombres o no conserva el campo del formulario.');
    }
}
echo "Monedas: nombres y formato correctos para todo el catalogo en ambos formularios. Sin BD.\n";
