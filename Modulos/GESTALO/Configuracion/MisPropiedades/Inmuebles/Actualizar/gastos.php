<?php
if (!isset($inmueble, $idEmpresa, $h)) {
    http_response_code(404);
    exit;
}
?>
<section id="gastos-mensuales" aria-labelledby="tituloGastos">
    <h2 id="tituloGastos">Gastos fijos mensuales</h2>
    <p>Puedes usar los botones individuales disponibles o actualizar todos los cambios al final. El día de pago es informativo; los cargos son simulados, no pagos realizados.</p>
    <p>Al guardar un gasto, los cambios pendientes de otros formularios no se guardan.</p>
    <p>Al guardar o reactivar un gasto se crea o actualiza su cargo del mes actual. Los meses anteriores conservan su historial.</p>
    <?php if ($errorGastos !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($errorGastos) ?></p>
        <p><a class="boton" href="<?= $h($urlRecargaGastos) ?>">Volver a cargar el inmueble</a></p>
    <?php endif; ?>
    <?php
    $esPostGasto = static fn(array $gasto): bool => $accionInteraccion === 'gasto_mensual'
        && is_string($_POST['idGasto'] ?? null) && $_POST['idGasto'] === (string) $gasto['idGasto'];
    $restaurado = ($errorGastos !== '' || ($confirmacion['cancelada'] ?? false))
        && ($confirmacion['pendiente'] ?? null) === null;
    $camposComunes = static function (?array $gasto) use ($h, $idEmpresa, $idInmueble, $esPostGasto): void {
        ?>
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="idInmueble" value="<?= $h($idInmueble) ?>">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
        <input type="hidden" name="accion" value="gasto_mensual">
        <?php if ($gasto !== null): ?>
            <input type="hidden" name="idGasto" value="<?= $h($gasto['idGasto']) ?>">
            <input type="hidden" name="revision" value="<?= $h($esPostGasto($gasto) && is_string($_POST['revision'] ?? null)
                ? $_POST['revision'] : $gasto['versionActual']) ?>">
        <?php endif;
    };
    $camposConfiguracion = static function (?array $gasto, string $idNuevo = 'nuevo') use ($h, $monedaPreferida, $accionInteraccion): void {
        $id = $gasto === null ? $idNuevo : (string) $gasto['idGasto'];
        $esPersonalizado = $gasto === null || $gasto['tipoGasto'] === 'personalizado';
        $esPost = $accionInteraccion === 'gasto_mensual'
            && (($gasto === null && $idNuevo === 'nuevo' && ($_POST['accionGasto'] ?? null) === 'crear_personalizado')
                || ($gasto !== null && is_string($_POST['idGasto'] ?? null) && $_POST['idGasto'] === $id
                    && in_array($_POST['accionGasto'] ?? null, ['actualizar', 'reactivar'], true)));
        $valor = static function (string $campo, string $columna, string $defecto = '') use ($gasto, $esPost): string {
            if ($esPost && is_string($_POST[$campo] ?? null)) return $_POST[$campo];
            return (string) ($gasto[$columna] ?? $defecto);
        };
        ?>
        <div class="gasto-campos" id="campos-gasto-<?= $h($id) ?>">
            <?php if ($esPersonalizado): ?>
                <label>Nombre del gasto
                    <input name="nombre" maxlength="100" required value="<?= $h($valor('nombre', 'nombreGasto')) ?>">
                </label>
            <?php endif; ?>
            <label>Monto mensual
                <input name="importe" type="number" min="0" max="99999999999.99" step="0.01"
                       inputmode="decimal" required value="<?= $h($valor('importe', 'importe')) ?>">
            </label>
            <?php gestaloSelectorMoneda('moneda-gasto-' . $id, 'moneda',
                $valor('moneda', 'moneda', $monedaPreferida ?? ''), gestaloMonedas(), obligatorio: true); ?>
            <label>Día de pago
                <input name="diaCobro" type="number" min="1" max="31" step="1" required
                       value="<?= $h($valor('diaCobro', 'diaCobro')) ?>">
            </label>
        </div>
        <?php
    };
    $camposDecision = static function (array $gasto, bool $obligatorio) use ($h, $cargosActuales, $fechaGastos): void {
        $cargoActual = $cargosActuales[$gasto['idGasto']];
        ?>
        <p><?= $cargoActual === null ? 'No existe un cargo simulado para el mes actual.'
            : 'Cargo simulado del mes actual: ' . $h($cargoActual['importe'] . ' ' . $cargoActual['moneda'])
                . ' (' . ($cargoActual['estado'] === 'vigente' ? 'vigente' : 'deshabilitado') . ').' ?></p>
        <input type="hidden" name="periodoCargo" value="<?= $h($fechaGastos->format('Y-m')) ?>">
        <input type="hidden" name="versionCargo" value="<?= $h($cargoActual['versionCargo'] ?? 'ausente') ?>">
        <label for="decision-<?= $h($gasto['idGasto']) ?>">¿Qué hacer con el cargo del mes actual?</label>
        <select id="decision-<?= $h($gasto['idGasto']) ?>" name="decisionCargo" <?= $obligatorio ? 'required' : '' ?>>
            <option value="">Selecciona una opción</option>
            <?php if ($cargoActual === null): ?>
                <option value="crear">Crear y conservar el cargo</option>
                <option value="sin_cargo">No crear un cargo</option>
            <?php else: ?>
                <option value="mantener">Conservar el cargo</option>
                <option value="deshabilitar">Deshabilitar el cargo</option>
            <?php endif; ?>
        </select>
        <?php
    };
    $predefinidos = [];
    $personalizados = [];
    foreach ($gastosMensuales as $gasto) {
        if ($gasto['tipoGasto'] === 'personalizado') {
            $personalizados[] = $gasto;
        } else {
            $predefinidos[$gasto['tipoGasto']] = $gasto;
        }
    }
    ?>
    <fieldset class="gastos-fijos">
        <legend>Gastos fijos mensuales</legend>
        <p>Selecciona los gastos que corresponden al inmueble. El día de pago es informativo.</p>
    <?php foreach (['alquiler' => 'Es alquilado', 'mantenimiento' => 'Mantenimiento', 'administracion' => 'Administración'] as $tipo => $etiqueta):
        if (!isset($predefinidos[$tipo])) continue;
        $gasto = $predefinidos[$tipo];
        $configurado = (int) $gasto['configurado'] === 1;
        $activo = (int) $gasto['habilitado'] === 1;
        $marcado = $activo;
        if ($accionInteraccion === 'gasto_mensual' && !($confirmacion['cancelada'] ?? false)
            && is_string($_POST['idGasto'] ?? null) && $_POST['idGasto'] === (string) $gasto['idGasto']) {
            if (in_array($_POST['accionGasto'] ?? null, ['actualizar', 'reactivar'], true)) $marcado = true;
            if (($_POST['accionGasto'] ?? null) === 'deshabilitar') $marcado = false;
        }
        ?>
        <form method="post" class="gasto-fijo" data-lote="fijo" data-activo="<?= $activo ? '1' : '0' ?>" data-configurado="<?= $configurado ? '1' : '0' ?>"<?= $restaurado && $esPostGasto($gasto)
            && (in_array($_POST['accionGasto'] ?? null, ['actualizar', 'reactivar'], true)
                || ($errorGastos !== '' && ($_POST['accionGasto'] ?? null) === 'deshabilitar'))
            ? ' data-cambios-pendientes="1"' : '' ?>>
            <?php $camposComunes($gasto); ?>
            <div class="gasto-fila">
                <label class="check">
                    <input type="checkbox" name="gastoActivo" value="1" class="gasto-activo" aria-controls="campos-gasto-<?= $h($gasto['idGasto']) ?>"
                        <?= $marcado ? 'checked' : '' ?>> <?= $h($etiqueta) ?>
                </label>
                <?php $camposConfiguracion($gasto); ?>
            </div>
            <div class="gasto-guardar">
                <?php if (!$configurado): ?>
                <noscript><button type="submit" name="accionGasto" value="actualizar">Guardar gasto</button></noscript>
                <?php else: ?>
                <button type="submit" name="accionGasto" value="<?= $activo ? 'actualizar' : 'reactivar' ?>">
                    <?= $activo ? 'Guardar gasto' : 'Reactivar gasto' ?>
                </button>
                <?php endif; ?>
            </div>
            <div class="gasto-desactivar">
                <?php if ($activo): ?>
                    <?php $camposDecision($gasto, false); ?>
                    <button type="submit" name="accionGasto" value="deshabilitar" formnovalidate>Deshabilitar gasto</button>
                <?php elseif ($configurado): ?>
                    <p>Gasto deshabilitado. Márcalo para revisar sus datos y reactivarlo.</p>
                <?php endif; ?>
            </div>
        </form>
    <?php endforeach; ?>
    <div id="gastos-personalizados">
    <?php foreach ($personalizados as $gasto):
        $activo = (int) $gasto['habilitado'] === 1;
        ?>
        <div class="gasto-personalizado">
            <p>Estado: <?= $activo ? 'Activo' : 'Deshabilitado' ?>.</p>
            <form method="post" data-lote="personalizado" data-activo="<?= $activo ? '1' : '0' ?>"<?= $restaurado && $esPostGasto($gasto)
                && in_array($_POST['accionGasto'] ?? null, ['actualizar', 'reactivar'], true)
                ? ' data-cambios-pendientes="1"' : '' ?>>
                <?php $camposComunes($gasto); ?>
                <div class="gasto-fila"><?php $camposConfiguracion($gasto); ?></div>
                <input type="hidden" name="accionGasto" value="<?= $activo ? 'actualizar' : 'reactivar' ?>">
                <button type="submit"><?= $activo ? 'Guardar gasto' : 'Reactivar gasto' ?></button>
            </form>
            <details>
                <summary><?= $activo ? 'Deshabilitar o quitar gasto' : 'Quitar gasto' ?></summary>
                <form method="post" data-lote="decision">
                    <?php $camposComunes($gasto); $camposDecision($gasto, true); ?>
                    <label>Acción para la actualización conjunta
                        <select name="accionPendiente">
                            <option value="">Sin acción conjunta</option>
                            <?php if ($activo): ?><option value="deshabilitar">Deshabilitar gasto</option><?php endif; ?>
                            <option value="eliminar_personalizado">Quitar gasto definitivamente</option>
                        </select>
                    </label>
                    <?php if ($activo): ?><button type="submit" name="accionGasto" value="deshabilitar">Deshabilitar gasto</button><?php endif; ?>
                    <button type="submit" name="accionGasto" value="eliminar_personalizado">Quitar gasto definitivamente</button>
                </form>
            </details>
        </div>
    <?php endforeach; ?>
    </div>
    <?php if ($gastosMensuales !== []): ?>
        <div id="gastos-nuevos">
            <div id="nuevo-gasto" class="gasto-personalizado" data-abrir="<?= $accionInteraccion === 'gasto_mensual'
                && ($_POST['accionGasto'] ?? null) === 'crear_personalizado' ? '1' : '0' ?>">
                <form method="post" data-lote="nuevo"<?= $restaurado && $accionInteraccion === 'gasto_mensual'
                    && ($_POST['accionGasto'] ?? null) === 'crear_personalizado'
                    ? ' data-cambios-pendientes="1"' : '' ?>>
                    <?php $camposComunes(null); ?>
                    <div class="gasto-fila"><?php $camposConfiguracion(null); ?></div>
                    <input type="hidden" name="accionGasto" value="crear_personalizado">
                    <button type="submit">Guardar gasto</button>
                    <button type="button" class="quitar-gasto-nuevo" hidden>Quitar gasto</button>
                </form>
            </div>
        </div>
        <button type="button" id="agregar-gasto" aria-controls="gastos-nuevos" hidden>+ Agregar otro gasto fijo</button>
        <template id="plantilla-gasto-nuevo">
            <div class="gasto-personalizado">
                <form method="post" data-lote="nuevo">
                    <?php $camposComunes(null); ?>
                    <div class="gasto-fila"><?php $camposConfiguracion(null, 'nuevo-__INDEX__'); ?></div>
                    <input type="hidden" name="accionGasto" value="crear_personalizado">
                    <button type="submit">Guardar gasto</button>
                    <button type="button" class="quitar-gasto-nuevo">Quitar gasto</button>
                </form>
            </div>
        </template>
    <?php endif; ?>
    </fieldset>
</section>
