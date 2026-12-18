<?php

function gestaloMostrarPestanasPlataformas(int $idEmpresa, bool $embed, string $actual, bool $flujoActivo = false): void
{
    $parametros = ['empresa' => $idEmpresa] + ($embed ? ['embed' => '1'] : []);
    $h = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $enlaces = [
        'seleccionar' => ['Seleccionar', '../Elegir/elegir.php?' . http_build_query($parametros)],
        'configurar' => ['Configurar', '../Configurar/configurar.php?' . http_build_query($parametros)],
    ];
    ?>
    <style>
        .gestalo-pestanas-plataformas { display: flex; flex-wrap: wrap; gap: 8px; margin: 20px 0; border-bottom: 1px solid #aebdc6; }
        .gestalo-pestanas-plataformas a, .gestalo-pestanas-plataformas span { padding: 10px 14px; color: #17668a; text-decoration: none; border-bottom: 3px solid transparent; }
        .gestalo-pestanas-plataformas [aria-current="page"] { border-color: #236d8e; color: #1b2a35; font-weight: 700; }
        .gestalo-pestanas-plataformas [aria-disabled="true"] { color: #6a7378; }
    </style>
    <nav class="gestalo-pestanas-plataformas" aria-label="Vistas de plataformas">
        <?php foreach ($enlaces as $clave => [$etiqueta, $url]): ?>
            <?php if ($clave === $actual): ?>
                <span aria-current="page"><?= $h($etiqueta) ?></span>
            <?php elseif ($flujoActivo): ?>
                <span aria-disabled="true"><?= $h($etiqueta) ?></span>
            <?php else: ?>
                <a href="<?= $h($url) ?>"><?= $h($etiqueta) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <?php if ($flujoActivo): ?>
        <p>Finaliza el recorrido o utiliza «Omitir por ahora» para cada plataforma antes de cambiar de pestaña.</p>
    <?php endif; ?>
    <noscript><p>Al cambiar de pestaña se perderán los cambios que no hayas guardado.</p></noscript>
    <script>
        document.addEventListener('click', evento => {
            const enlace = evento.target.closest('.gestalo-pestanas-plataformas a');
            if (!enlace || evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
            const seleccionar = document.getElementById('form-elegir');
            const configurar = document.getElementById('form-configurar');
            const seleccionModificada = seleccionar && Array.from(seleccionar.querySelectorAll('input[name="plataformas[]"]:not(:disabled)'))
                .some(casilla => casilla.checked !== (casilla.dataset.guardada === '1'));
            const configuracionModificada = configurar && (
                configurar.dataset.gestaloEdicionPendiente === '1'
                || (configurar.dataset.gestaloEstadoInicial !== undefined
                    && new URLSearchParams(new FormData(configurar)).toString() !== configurar.dataset.gestaloEstadoInicial)
            );
            if ((seleccionModificada || configuracionModificada)
                && !window.confirm('Hay cambios sin guardar. ¿Deseas descartarlos y cambiar de pestaña?')) {
                evento.preventDefault();
            }
        });
    </script>
    <?php
}
