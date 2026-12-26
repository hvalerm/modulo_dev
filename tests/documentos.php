<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/documento.php';

function comprobarDocumento(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$tipos = gestaloTiposDocumento();
comprobarDocumento(isset($tipos['DNI - Perú'], $tipos['DNI - Argentina'], $tipos['PAS - Japón']),
    'El catálogo no distingue países o no incluye pasaportes.');
foreach (array_keys($tipos) as $tipo) {
    comprobarDocumento(gestaloValidarTipoDocumento($tipo) === $tipo, 'Una etiqueta del catálogo no puede guardarse.');
}
$largo = 'PAS - República Democrática del Congo';
comprobarDocumento(mb_strlen($largo, 'UTF-8') > 30 && gestaloValidarTipoDocumento($largo) === $largo,
    'Rechaza un documento con país de más de 30 caracteres.');
$datos = gestaloValidarDatosHuesped(1, 'Ana', 'Prueba', 'DNI - Perú', '12345678', null, null, null, null, null);
comprobarDocumento($datos['tipoDocumento'] === 'DNI - Perú', 'No conserva la etiqueta completa.');
comprobarDocumento(gestaloValidarTipoDocumento('DNI', 'DNI') === 'DNI', 'No permite conservar el tipo antiguo al editar.');
$limite = str_repeat('A', 60);
comprobarDocumento(gestaloValidarTipoDocumento($limite, $limite) === $limite,
    'Rechaza un valor anterior de exactamente 60 caracteres.');
foreach (['DNI', 'DNI - País inventado', ''] as $invalido) {
    try {
        gestaloValidarTipoDocumento($invalido);
        throw new RuntimeException('Acepta un valor ajeno al catálogo.');
    } catch (InvalidArgumentException $e) {
        comprobarDocumento($e->getMessage() !== '', 'El tipo inválido no genera un error explícito.');
    }
}
try {
    gestaloValidarTipoDocumento(str_repeat('A', 61), str_repeat('A', 61));
    throw new RuntimeException('Acepta más de 60 caracteres como valor antiguo.');
} catch (InvalidArgumentException $e) {
    comprobarDocumento($e->getMessage() !== '', 'No informa del límite excedido.');
}
ob_start();
gestaloCampoTipoDocumento('DNI', 'DNI');
$html = ob_get_clean();
comprobarDocumento(str_contains($html, 'value="DNI" selected') && str_contains($html, '(valor anterior)'),
    'La edición no muestra el tipo anterior seleccionado.');
comprobarDocumento(str_contains($html, 'id="filtroTipoDocumento"') && str_contains($html, '<svg')
    && str_contains($html, 'name="tipoDocumento" required'), 'No presenta filtro, SVG y combo obligatorio.');
ob_start();
gestaloCamposDocumento('DNI', '12345678', 'DNI');
$html = ob_get_clean();
comprobarDocumento(str_contains($html, 'value="DNI" selected')
    && str_contains($html, 'for="numeroDocumento"')
    && str_contains($html, 'name="numeroDocumento" maxlength="30" required value="12345678"'),
    'El grupo de documentos debe conservar el tipo anterior y el número obligatorio.');
echo "Documentos: validación, etiquetas y compatibilidad correctas.\n";
