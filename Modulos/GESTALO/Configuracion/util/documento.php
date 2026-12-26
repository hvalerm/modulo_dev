<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/Personas/documentos.php';
require_once __DIR__ . '/combo.php';

function gestaloCampoTipoDocumento(string $valor, ?string $anterior = null): void
{
    gestaloComboFiltrable('tipoDocumento', 'Tipo de documento', gestaloTiposDocumento(), $valor,
        $anterior, true, 'PAS = Pasaporte. Se guarda la sigla y el país seleccionados.',
        'Filtrar documentos por sigla o país');
}

function gestaloCamposDocumento(string $tipo, string $numero, ?string $tipoAnterior = null): void
{
    ?>
    <div class="gestalo-combo-pareja">
        <?php gestaloCampoTipoDocumento($tipo, $tipoAnterior); ?>
        <label for="numeroDocumento">Número de documento</label>
        <input id="numeroDocumento" name="numeroDocumento" maxlength="30" required value="<?= htmlspecialchars($numero, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    </div>
    <?php
}
