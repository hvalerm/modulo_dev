<?php
require_once __DIR__ . '/moneda.php';

function gestaloCamposTarifa(string $moneda, string $precio, string $sufijo = '', bool $bloqueado = false, bool $obligatorio = true): void
{
    $h = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $id = 'tipoMoneda' . $sufijo;
    $idPrecio = 'precio' . $sufijo;
    ?>
    <?php gestaloSelectorMoneda($id, $id, $moneda, gestaloMonedas(),
        etiqueta: 'Tipo de moneda', obligatorio: $obligatorio, bloqueado: $bloqueado); ?>
    <label for="<?= $h($idPrecio) ?>">Precio</label>
    <input id="<?= $h($idPrecio) ?>" name="<?= $h($idPrecio) ?>" type="number" min="0" max="99999999999.99" step="0.01"
        inputmode="decimal" <?= $obligatorio ? 'required' : '' ?> value="<?= $h($precio) ?>" <?= $bloqueado ? 'disabled' : '' ?>>
    <?php
}
