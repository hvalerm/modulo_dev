<?php
$modulo = realpath(__DIR__ . '/../Modulos/GESTALO');
$css = realpath($modulo . '/Nucleo/tablas.css');
$js = realpath($modulo . '/Nucleo/tablas.js');
if ($css === false || $js === false) {
    throw new RuntimeException('Faltan los recursos compartidos de tablas.');
}

$archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulo, FilesystemIterator::SKIP_DOTS));
$paginas = 0;
foreach ($archivos as $archivo) {
    if ($archivo->getExtension() !== 'php') continue;
    $fuente = file_get_contents($archivo->getPathname());
    if (!preg_match('/<table\b/i', $fuente) || !preg_match('/<thead\b/i', $fuente)) continue;
    $paginas++;
    foreach (['css' => $css, 'js' => $js] as $extension => $esperado) {
        $patron = $extension === 'css'
            ? '/<link\s+rel="stylesheet"\s+href="((?:[^"]*\/)?tablas\.css)">/'
            : '/<script\s+src="((?:[^"]*\/)?tablas\.js)"\s+defer><\/script>/';
        if (preg_match_all($patron, $fuente, $coincidencias) !== 1
            || realpath($archivo->getPath() . '/' . $coincidencias[1][0]) !== $esperado) {
            throw new RuntimeException('La página no carga el recurso compartido: ' . $archivo->getPathname());
        }
    }
}
if ($paginas === 0) throw new RuntimeException('No se encontraron tablas para comprobar.');
echo "Recursos responsive disponibles en $paginas páginas con tablas de datos. Sin BD.\n";
