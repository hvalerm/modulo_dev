<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/Personas/nacionalidades.php';
require_once __DIR__ . '/combo.php';

function gestaloCampoNacionalidad(?string $valor, ?string $anterior = null): void
{
    gestaloComboFiltrable('nacionalidad', 'Nacionalidad', gestaloNacionalidades(), $valor ?? '',
        $anterior, false, 'Opcional. Se guarda la nacionalidad y el país seleccionados.',
        'Filtrar por nacionalidad o país');
}

function gestaloCamposNacionalidadNacimiento(?string $nacionalidad, ?string $fecha, ?string $anterior = null, bool $mostrarEdad = false): void
{
    ?>
    <div class="gestalo-combo-pareja<?= $mostrarEdad ? ' gestalo-con-edad' : '' ?>">
        <?php gestaloCampoNacionalidad($nacionalidad, $anterior); ?>
        <label for="fechaNacimiento">Fecha de nacimiento</label>
        <input id="fechaNacimiento" name="fechaNacimiento" type="date" value="<?= htmlspecialchars($fecha ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <?php if ($mostrarEdad): ?>
            <label for="edadPersonal" class="etiqueta-edad">Edad (años)</label>
            <input id="edadPersonal" class="campo-edad" type="number" min="0" step="1" aria-describedby="ayudaEdad advertenciaNacimiento">
            <span id="ayudaEdad" class="ayuda ayuda-edad">Opcional. La edad se calcula desde la fecha de nacimiento; no se guarda por separado.</span>
            <span id="advertenciaNacimiento" class="ayuda ayuda-edad advertencia-nacimiento" role="status" hidden></span>
        <?php endif; ?>
    </div>
    <?php
}
