<?php
$pagina = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Crear/detalle.php');
$inicioEnlaces = strpos($pagina, '$urlNuevoInmueble =');
$finEnlaces = $inicioEnlaces === false ? false : strpos($pagina, '?>', $inicioEnlaces);
$inicioFicha = strpos($pagina, '<main>');
$finFicha = strpos($pagina, '</main>');
if ($inicioEnlaces === false || $finEnlaces === false || $inicioFicha === false || $finFicha === false) {
    throw new RuntimeException('No se encontraron los enlaces o la ficha del inmueble.');
}
$enlaces = substr($pagina, $inicioEnlaces, $finEnlaces - $inicioEnlaces);
$ficha = substr($pagina, $inicioFicha, $finFicha + strlen('</main>') - $inicioFicha);

foreach ([false, true] as $completo) {
    foreach ([false, true] as $integrado) {
        $idEmpresa = 7;
        $idInmueble = 12;
        $_GET = $integrado ? ['embed' => '1'] : [];
        $empresa = ['nombre_empresa' => 'Empresa de prueba'];
        $error = '';
        $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $inmueble = [
            'idInmueble' => $idInmueble, 'nombreInmueble' => 'Casa de prueba',
            'direccionInmueble' => 'Calle de prueba', 'zonaHoraria' => 'America/Lima',
            'horaEntrada' => '15:00:00', 'horaSalida' => '11:00:00',
            'habilitado' => 1, 'esAlojamiento' => (int) $completo, 'eliminado' => 0,
        ];
        $alojamientoUnico = $completo ? [
            'nombreAlojamiento' => 'Casa de prueba', 'descripcion' => 'Alojamiento completo',
            'disponible' => 1, 'habilitado' => 1,
        ] : null;
        eval($enlaces);
        ob_start();
        eval('?>' . $ficha);
        $html = ob_get_clean();
        $destino = $integrado ? 'crear.php?empresa=7&amp;embed=1' : 'crear.php?empresa=7';
        if (!str_contains($html, 'href="' . $destino . '">Nuevo inmueble</a>')) {
            throw new RuntimeException('Nuevo inmueble no abre el formulario nuevo con la empresa y el modo correctos.');
        }
        if (!str_contains($html, 'Casa de prueba')
            || str_contains($html, 'Crear alojamiento para este inmueble') === $completo
            || str_contains($html, 'Alojamiento del inmueble completo') !== $completo) {
            throw new RuntimeException('La ficha no conserva los datos o las acciones del tipo de inmueble.');
        }
    }
}
echo "Ficha de inmueble: Nuevo inmueble correcto en ambos tipos y modos. Sin BD.\n";
