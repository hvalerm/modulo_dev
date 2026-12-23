<?php

function comprobarDisenoPestanas(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$raiz = __DIR__ . '/../Modulos/GESTALO/';
$paginas = [
    'Personal/Solicitudes/solicitudes.php' => '../../Nucleo/pestanas.css',
    'Personal/Historial/historial.php' => '../../Nucleo/pestanas.css',
    'Configuracion/Reservas/Listar/listar.php' => '../../../Nucleo/pestanas.css',
    'Configuracion/Plataformas/Elegir/elegir.php' => '../../../Nucleo/pestanas.css',
    'Configuracion/Plataformas/Configurar/configurar.php' => '../../../Nucleo/pestanas.css',
];

foreach ($paginas as $pagina => $rutaCss) {
    $fuente = file_get_contents($raiz . $pagina);
    comprobarDisenoPestanas(is_string($fuente)
        && str_contains($fuente, '<link rel="stylesheet" href="' . $rutaCss . '">'),
        $pagina . ' debe cargar la hoja compartida de pestañas.');
    comprobarDisenoPestanas(realpath(dirname($raiz . $pagina) . DIRECTORY_SEPARATOR . $rutaCss)
        === realpath($raiz . 'Nucleo/pestanas.css'),
        $pagina . ' debe apuntar a la hoja de estilos existente.');
    comprobarDisenoPestanas(!preg_match('/\.pestanas\s+a\s*\{/', $fuente),
        $pagina . ' no debe redefinir localmente el diseño de las pestañas.');
}

$css = file_get_contents($raiz . 'Nucleo/pestanas.css');
comprobarDisenoPestanas(is_string($css)
    && str_contains($css, 'background: #e8f1f5;')
    && str_contains($css, 'background: #d3e7f0;')
    && str_contains($css, 'border-bottom-color: #236d8e;')
    && str_contains($css, ':focus-visible')
    && str_contains($css, '@media (max-width: 560px)')
    && str_contains($css, '[aria-disabled="true"]'),
    'El estilo compartido debe distinguir pestaña activa, foco y estado deshabilitado.');

$ayudante = file_get_contents($raiz . 'Configuracion/util/pestanas_plataformas.php');
comprobarDisenoPestanas(is_string($ayudante)
    && !str_contains($ayudante, '<style>')
    && str_contains($ayudante, 'class="gestalo-pestanas-plataformas"'),
    'Las pestañas de plataformas deben usar exclusivamente el estilo compartido.');

echo "Diseño compartido de pestañas: todas las vistas cargan la hoja común. Sin BD.\n";
