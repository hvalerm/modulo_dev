<?php
$pagina = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/actualizar.php');
$inicio = strpos($pagina, '<section aria-labelledby="tituloAlojamientos">');
$fin = $inicio === false ? false : strpos($pagina, '</section>', $inicio);
if ($inicio === false || $fin === false) {
    throw new RuntimeException('No se encontro la seccion de alojamientos asignados.');
}
$seccion = substr($pagina, $inicio, $fin + strlen('</section>') - $inicio);
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$idEmpresa = 7;
$alojamientos = [];
foreach ([null, 0, 1] as $tipo) {
    foreach ([false, true] as $integrado) {
        $_GET = $integrado ? ['embed' => '1'] : [];
        $inmueble = $tipo === null ? null : [
            'idInmueble' => 12, 'nombreInmueble' => 'Casa de prueba', 'esAlojamiento' => $tipo,
        ];
        ob_start();
        eval('?>' . $seccion);
        $html = ob_get_clean();
        if ($tipo === 0) {
            $destino = '../../Alojamientos/Crear/crear.php?empresa=7&amp;idInmueble=12&amp;nuevo=1'
                . ($integrado ? '&amp;embed=1' : '');
            $inicioCabecera = strpos($html, '<div class="cabecera-alojamientos">');
            $finCabecera = $inicioCabecera === false ? false : strpos($html, '</div>', $inicioCabecera);
            $boton = strpos($html, 'href="' . $destino . '">Crear alojamiento</a>');
            if ($inicioCabecera === false || $finCabecera === false || $boton === false
                || $boton < $inicioCabecera || $boton > $finCabecera) {
                throw new RuntimeException('Crear alojamiento debe estar en la cabecera y conservar inmueble, empresa, nuevo y embed.');
            }
        } elseif (str_contains($html, '>Crear alojamiento</a>')) {
            throw new RuntimeException('No debe ofrecerse crear alojamiento sin inmueble o para uno completo.');
        }
    }
}
echo "Actualizar inmueble: Crear alojamiento correcto en los seis casos. Sin BD.\n";
