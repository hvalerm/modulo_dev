<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/documento.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/nacionalidad.php';

function comprobarNacionalidad(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$nacionalidades = gestaloNacionalidades();
$paises = [];
foreach (array_keys($nacionalidades) as $valor) {
    comprobarNacionalidad(gestaloValidarNacionalidad($valor) === $valor, 'Una etiqueta no puede guardarse.');
    $paises[] = explode(' - ', $valor, 2)[1];
}
$esperados = [];
foreach (array_keys(gestaloTiposDocumento()) as $tipo) {
    if (str_starts_with($tipo, 'PAS - ')) {
        $pais = substr($tipo, 6);
        if (!in_array($pais, ['Hong Kong', 'Macao', 'Taiwán', 'Kosovo'], true)) {
            $esperados[] = $pais;
        }
    }
}
sort($paises);
sort($esperados);
comprobarNacionalidad(count($paises) === 195 && $paises === $esperados,
    'El catálogo no cubre los 193 países miembros ONU y dos observadores.');

$datos = gestaloValidarDatosHuesped(1, 'Ana', 'Prueba', 'DNI - Perú', '12345678',
    null, ' Peruana - Perú ', null, null, null);
comprobarNacionalidad($datos['nacionalidad'] === 'Peruana - Perú', 'No conserva la etiqueta completa con acentos.');
foreach ([null, '', '  '] as $vacio) {
    comprobarNacionalidad(gestaloValidarNacionalidad($vacio, 'PE') === null, 'La nacionalidad vacía debe ser NULL.');
}
$datos = gestaloValidarDatosHuesped(1, 'Ana', 'Prueba', 'DNI - Perú', '12345678',
    null, 'PE', null, null, null, 'DNI - Perú', 'PE');
comprobarNacionalidad($datos['nacionalidad'] === 'PE', 'No permite conservar el código antiguo de este huésped.');
$limite = str_repeat('á', 50);
comprobarNacionalidad(gestaloValidarNacionalidad($limite, $limite) === $limite,
    'El límite debe contar caracteres UTF-8, no bytes.');
foreach ([['PE', null], ['PE', 'ES'], ['Peruana - País inventado', null],
          [str_repeat('á', 51), str_repeat('á', 51)]] as [$invalido, $anterior]) {
    try {
        gestaloValidarNacionalidad($invalido, $anterior);
        throw new RuntimeException('Acepta una nacionalidad no autorizada o demasiado larga.');
    } catch (InvalidArgumentException $e) {
        comprobarNacionalidad($e->getMessage() !== '', 'Falta el error explícito de validación.');
    }
}

ob_start();
gestaloCampoTipoDocumento('DNI - Perú');
gestaloCampoNacionalidad('PE', 'PE');
$html = ob_get_clean();
preg_match('/<select[^>]*name="nacionalidad"[^>]*>/', $html, $select);
comprobarNacionalidad(str_contains($html, 'name="tipoDocumento" required')
    && isset($select[0]) && !str_contains($select[0], 'required'),
    'El documento debe ser obligatorio y la nacionalidad opcional.');
comprobarNacionalidad(str_contains($html, 'value="PE" selected'),
    'No muestra la nacionalidad antigua seleccionada.');
comprobarNacionalidad(substr_count($html, 'type="button"') === 2 && substr_count($html, '<svg') === 2
    && str_contains($html, 'id="filtroNacionalidad"')
    && str_contains($html, 'id="filtroTipoDocumento"'),
    'Los filtros deben ser independientes y tener un SVG que no envíe el formulario.');
ob_start();
gestaloCampoNacionalidad('Nacionalidad inventada');
$html = ob_get_clean();
comprobarNacionalidad(str_contains($html, 'role="alert"')
    && !str_contains($html, 'value="Nacionalidad inventada"'),
    'Una opción inválida debe mostrar un error, no añadirse al combo.');

ob_start();
gestaloCamposNacionalidadNacimiento('PE', '1990-03-15', 'PE');
$html = ob_get_clean();
comprobarNacionalidad(str_contains($html, 'value="PE" selected')
    && str_contains($html, 'name="fechaNacimiento" type="date" value="1990-03-15"'),
    'El par nacionalidad/fecha debe conservar ambos valores al editar.');
ob_start();
gestaloCamposNacionalidadNacimiento(null, null);
$html = ob_get_clean();
comprobarNacionalidad(str_contains($html, 'name="fechaNacimiento" type="date" value=""')
    && !str_contains($html, 'required'),
    'Nacionalidad y fecha vacías deben seguir siendo opcionales.');
echo "Nacionalidades: 195 países, etiquetas, límite, compatibilidad y controles correctos.\n";
