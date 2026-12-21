<?php
function gestaloComboFiltrable(
    string $id, string $etiqueta, array $opciones, string $valor,
    ?string $anterior, bool $obligatorio, string $ayuda, string $etiquetaFiltro
): void {
    $h = static fn(string $texto): string => htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $idFiltro = 'filtro' . ucfirst($id);
    $idLimpiar = 'limpiarFiltro' . ucfirst($id);
    ?>
    <div class="gestalo-combo-filtrable">
        <style>
            .gestalo-filtro-combo { display: flex; gap: 8px; align-items: center; }
            .gestalo-filtro-combo input { flex: 1; min-width: 0; }
            .gestalo-filtro-combo .gestalo-limpiar-combo { flex-shrink: 0; display: flex; align-items: center; margin: 7px 0 0; padding: 11px; background: #b52b2b; }
            .gestalo-limpiar-combo svg { width: 22px; height: 22px; }
            .gestalo-combo-filtrable select { display: block; width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
            .gestalo-combo-pareja { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 16px; }
            .gestalo-combo-pareja > .gestalo-combo-filtrable { display: contents; }
            .gestalo-combo-pareja > .gestalo-combo-filtrable > * { grid-column: 1; }
            .gestalo-combo-pareja .gestalo-combo-etiqueta { grid-row: 3; }
            .gestalo-combo-pareja > .gestalo-combo-filtrable > select { grid-row: 4; }
            .gestalo-combo-pareja > label { grid-column: 2; grid-row: 3; }
            .gestalo-combo-pareja > input { grid-column: 2; grid-row: 4; }
            @media (max-width: 650px) {
                .gestalo-combo-pareja { grid-template-columns: 1fr; }
                .gestalo-combo-pareja > .gestalo-combo-filtrable { display: block; grid-column: 1; }
                .gestalo-combo-pareja > label, .gestalo-combo-pareja > input { grid-column: 1; grid-row: auto; }
            }
        </style>
        <label for="<?= $h($idFiltro) ?>"><?= $h($etiquetaFiltro) ?></label>
        <div class="gestalo-filtro-combo">
            <input id="<?= $h($idFiltro) ?>" type="search" autocomplete="off" aria-controls="<?= $h($id) ?>">
            <button class="gestalo-limpiar-combo" id="<?= $h($idLimpiar) ?>" type="button" title="Borrar filtro" aria-label="<?= $h('Borrar filtro: ' . $etiqueta) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
            </button>
        </div>
        <label class="gestalo-combo-etiqueta" for="<?= $h($id) ?>"><?= $h($etiqueta) ?></label>
        <select id="<?= $h($id) ?>" name="<?= $h($id) ?>" <?= $obligatorio ? 'required' : '' ?> aria-describedby="<?= $h($id . 'Ayuda') ?>">
            <option value=""><?= $obligatorio ? 'Selecciona una opción' : 'Sin especificar' ?></option>
            <?php if ($anterior !== null && $anterior !== '' && !isset($opciones[$anterior])): ?>
                <option value="<?= $h($anterior) ?>" <?= $valor === $anterior ? 'selected' : '' ?>><?= $h($anterior) ?> (valor anterior)</option>
            <?php endif; ?>
            <?php foreach ($opciones as $tipo => $nombre): ?>
                <option value="<?= $h($tipo) ?>" title="<?= $h($nombre) ?>" data-busqueda="<?= $h($nombre) ?>" <?= $valor === $tipo ? 'selected' : '' ?>><?= $h($tipo) ?></option>
            <?php endforeach; ?>
        </select>
        <p id="<?= $h($id . 'Ayuda') ?>"><?= $h($ayuda) ?></p>
        <?php if ($valor !== '' && !isset($opciones[$valor]) && $valor !== $anterior): ?>
            <p class="aviso error" role="alert"><?= $h($etiqueta) ?>: el valor enviado no pertenece al catálogo. Selecciona una opción válida.</p>
        <?php endif; ?>
        <script>
        window.addEventListener('DOMContentLoaded', () => {
            const combo = document.getElementById(<?= json_encode($id) ?>);
            const filtro = document.getElementById(<?= json_encode($idFiltro) ?>);
            window.gestaloFiltrarCombo(filtro, combo, opcion => opcion.textContent + ' ' + (opcion.dataset.busqueda || ''));
            document.getElementById(<?= json_encode($idLimpiar) ?>).addEventListener('click', () => {
                filtro.value = '';
                filtro.dispatchEvent(new Event('input', { bubbles: true }));
                filtro.focus();
            });
        });
        </script>
    </div>
    <?php
}
