<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/monedas.php';

function gestaloSelectorMoneda(
    string $id,
    string $nombre,
    string $valor,
    array $monedas,
    string $etiqueta = 'Moneda',
    string $vacio = 'Selecciona una moneda',
    bool $obligatorio = false,
    bool $bloqueado = false,
    ?string $descripcion = null,
    ?string $monedaSugerida = null
): void {
    static $estilosMostrados = false;
    $h = static fn(string $texto): string => htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $filtro = 'filtro' . ucfirst($id);
    $estado = 'estadoFiltro' . ucfirst($id);
    if (!$estilosMostrados):
        $estilosMostrados = true;
        ?>
        <style>
            .gestalo-selector-moneda { min-width: 0; }
            .gestalo-selector-moneda .gestalo-etiqueta-moneda { display: block; margin: 0 0 7px; color: #263f4c; font-weight: 700; }
            .gestalo-selector-moneda select, .gestalo-selector-moneda input[type=search] { display: block; width: 100%; min-width: 0; min-height: 46px; margin: 0; padding: 10px 12px; border: 1px solid #aebfc8; border-radius: 8px; background: #fff; color: #1b2a35; font: inherit; }
            .gestalo-controles-moneda { margin-bottom: 16px; }
            .gestalo-controles-moneda[hidden] { display: none; }
            .gestalo-fila-moneda { display: flex; gap: 8px; }
            .gestalo-fila-moneda input { flex: 1 1 auto; }
            .gestalo-selector-moneda .gestalo-limpiar-moneda { display: grid; flex: 0 0 46px; width: 46px; min-width: 46px; min-height: 46px; margin: 0; padding: 10px; place-items: center; border: 1px solid #aebfc8; border-radius: 8px; background: #fff; color: #405e6c; cursor: pointer; }
            .gestalo-selector-moneda .gestalo-limpiar-moneda:hover:not(:disabled) { background: #e8f4f8; }
            .gestalo-limpiar-moneda svg { width: 20px; height: 20px; }
            .gestalo-selector-moneda :is(input, select, button):focus-visible { outline: 3px solid #81bcd4; outline-offset: 3px; }
            .gestalo-estado-moneda { margin: 6px 0 0; color: #526977; font-size: .88rem; font-weight: 400; }
        </style>
    <?php endif; ?>
    <div class="gestalo-selector-moneda">
        <div class="gestalo-controles-moneda" hidden>
            <label class="gestalo-etiqueta-moneda" for="<?= $h($filtro) ?>">Filtrar por código, símbolo, nombre o país</label>
            <div class="gestalo-fila-moneda">
                <input id="<?= $h($filtro) ?>" type="search" autocomplete="off" aria-controls="<?= $h($id) ?>"
                    aria-describedby="<?= $h($estado) ?>" <?= $bloqueado ? 'disabled' : '' ?>>
                <button class="gestalo-limpiar-moneda" type="button" title="Borrar filtro" aria-label="Borrar filtro de monedas" <?= $bloqueado ? 'disabled' : '' ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                </button>
            </div>
            <p id="<?= $h($estado) ?>" class="gestalo-estado-moneda" role="status" aria-live="polite"></p>
        </div>
        <label class="gestalo-etiqueta-moneda" for="<?= $h($id) ?>"><?= $h($etiqueta) ?></label>
        <select id="<?= $h($id) ?>" name="<?= $h($nombre) ?>" <?= $obligatorio ? 'required' : '' ?> <?= $bloqueado ? 'disabled' : '' ?>
            <?= $descripcion !== null ? 'aria-describedby="' . $h($descripcion) . '"' : '' ?>
            <?= $monedaSugerida !== null ? 'data-moneda-sugerida="' . $h($monedaSugerida) . '"' : '' ?>>
            <option value=""><?= $h($vacio) ?></option>
            <?php foreach ($monedas as $codigo => $datos): ?>
                <option value="<?= $h($codigo) ?>" <?= $codigo === $valor ? 'selected' : '' ?>><?= $h($codigo . ' - ' . $datos['simbolo'] . ' - ' . $datos['nombre'] . ' - ' . implode(', ', $datos['paises'])) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
}
