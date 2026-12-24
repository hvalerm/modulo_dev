<?php
declare(strict_types=1);

$modulo = realpath(__DIR__ . '/../Modulos/GESTALO');
$css = realpath($modulo . '/Nucleo/accesos.css');
if ($css === false) throw new RuntimeException('Falta la hoja compartida de accesos.');

$archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulo, FilesystemIterator::SKIP_DOTS));
$paginas = 0;
foreach ($archivos as $archivo) {
    if ($archivo->getExtension() !== 'php') continue;
    $fuente = file_get_contents($archivo->getPathname());
    if (str_contains($fuente, 'class="gestalo-volver"')) {
        $paginas++;
        if (preg_match('/<link rel="stylesheet" href="([^"]*accesos\.css)">/', $fuente, $coincidencias) !== 1
            || realpath($archivo->getPath() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $coincidencias[1])) !== $css) {
            throw new RuntimeException('La página no carga la hoja de accesos: ' . $archivo->getPathname());
        }
    }
    foreach (preg_split('/\R/', $fuente) as $linea) {
        if (!preg_match('/<a\b.*\bvolver\b.*<\/a>/iu', $linea)) continue;
        if (!preg_match('/<a\s+class="([^"]+)"/', $linea, $clases)
            || !preg_match('/\b(?:gestalo-volver|boton-volver|boton|volver)\b/', $clases[1])) {
            throw new RuntimeException('Hay un acceso de regreso sin estilo: ' . $archivo->getPathname());
        }
    }
}
if ($paginas === 0) throw new RuntimeException('No se encontraron accesos con el estilo compartido.');
$crearPersonal = file_get_contents($modulo . '/Configuracion/MiPersonal/Crear/crear.php');
if ($crearPersonal === false || !str_contains($crearPersonal, 'class="gestalo-volver" href="<?= $h(\'../Listar/listar.php?\' . http_build_query($parametrosNavegacion)) ?>">Volver a Mi personal</a>')) {
    throw new RuntimeException('Crear personal debe volver al listado conservando el contexto.');
}
$actualizarPersonal = file_get_contents($modulo . '/Configuracion/MiPersonal/Actualizar/actualizar.php');
if ($actualizarPersonal === false || !str_contains($actualizarPersonal, 'class="gestalo-volver" href="<?= $h(\'../Listar/listar.php?\' . http_build_query($parametrosNavegacion)) ?>">Volver a Mi personal</a>')) {
    throw new RuntimeException('Actualizar personal debe volver al listado conservando el contexto.');
}
$habilitarPersonal = file_get_contents($modulo . '/Configuracion/MiPersonal/Habilitar/habilitar.php');
if ($habilitarPersonal === false || !str_contains($habilitarPersonal, 'class="gestalo-volver" href="<?= $h(\'../Listar/listar.php?\' . http_build_query($parametrosNavegacion)) ?>">Volver a Mi personal</a>')) {
    throw new RuntimeException('Habilitar personal debe volver al listado conservando el contexto.');
}
$eliminarPersonal = file_get_contents($modulo . '/Configuracion/MiPersonal/Eliminar/eliminar.php');
if ($eliminarPersonal === false || !str_contains($eliminarPersonal, 'class="gestalo-volver" href="<?= $h(\'../Listar/listar.php?\' . http_build_query($parametrosNavegacion)) ?>">Volver a Mi personal</a>')) {
    throw new RuntimeException('Eliminar personal debe volver al listado conservando el contexto.');
}
$accesoPersonal = file_get_contents($modulo . '/Configuracion/MiPersonal/Acceso/acceso.php');
if ($accesoPersonal === false || !str_contains($accesoPersonal, 'class="gestalo-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametros)) ?>">Volver a Mi personal</a>')) {
    throw new RuntimeException('Configurar acceso debe conservar el regreso al listado de personal.');
}
$estilos = file_get_contents($css);
if (!str_contains($estilos, '.gestalo-volver:hover')
    || !str_contains($estilos, '.gestalo-volver:focus-visible')
    || !str_contains($estilos, 'max-width: 100%')
    || !str_contains($estilos, 'min-height: 42px')) {
    throw new RuntimeException('Los accesos necesitan estados interactivos y espacio suficiente en pantallas pequeñas.');
}
echo "Accesos de regreso: $paginas páginas con estilo compartido; sin BD.\n";
