<template id="plantillaAcompanante">
                <fieldset>
                    <legend>Acompañante</legend>
                    <label>Tipo
                        <select data-campo="tipo"><option value="existente">Huésped existente</option><option value="nuevo">Huésped nuevo</option></select>
                    </label>
                    <div data-existente>
                        <?php $filtroAcompanante('idHuesped', 'Filtrar por nombre o documento', 'Huésped'); ?>
                        <label>Huésped
                            <select data-campo="idHuesped" required>
                                <option value="">Selecciona un huésped</option>
                                <?php foreach ($huespedes as $huesped): ?>
                                    <option value="<?= $h($huesped['idHuesped']) ?>" data-vetado="<?= $h((int) $huesped['vetado']) ?>"><?= $h($huesped['nombres'] . ' ' . $huesped['apellidos'] . ' — ' . $huesped['tipoDocumento'] . ' ' . $huesped['numeroDocumento'] . ((int) $huesped['vetado'] === 1 ? ' — VETADO' : '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <input type="hidden" data-campo="estadoVetado">
                        <p class="aviso error" data-aviso-vetado role="alert" hidden>Este acompañante está marcado como vetado.</p>
                    </div>
                    <div data-nuevo>
                        <label>Nombres<input data-campo="nombres" maxlength="100" required></label>
                        <label>Apellidos<input data-campo="apellidos" maxlength="100" required></label>
                        <?php $filtroAcompanante('tipoDocumento', 'Filtrar documentos por sigla o país', 'Tipo de documento'); ?>
                        <label>Tipo de documento<select data-campo="tipoDocumento" required>
                            <option value="">Selecciona una opción</option>
                            <?php foreach (gestaloTiposDocumento() as $tipo => $nombre): ?>
                                <option value="<?= $h($tipo) ?>" data-busqueda="<?= $h($nombre) ?>"><?= $h($tipo . ' — ' . $nombre) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label>Número de documento<input data-campo="numeroDocumento" maxlength="30" required></label>
                        <label>Fecha de nacimiento<input type="date" data-campo="fechaNacimiento"></label>
                        <?php $filtroAcompanante('nacionalidad', 'Filtrar por nacionalidad o país', 'Nacionalidad'); ?>
                        <label>Nacionalidad<select data-campo="nacionalidad">
                            <option value="">Sin especificar</option>
                            <?php foreach (array_keys(gestaloNacionalidades()) as $nacionalidad): ?>
                                <option value="<?= $h($nacionalidad) ?>"><?= $h($nacionalidad) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label>Teléfono (opcional)<input data-campo="telefono" type="tel" maxlength="30" placeholder="+51 999 123 456"><span class="ayuda">Si lo indicas, incluye + y el código de país.</span></label>
                        <label>Correo<input type="email" data-campo="correo" maxlength="254"></label>
                        <label>Dirección<textarea data-campo="direccion" maxlength="255"></textarea></label>
                    </div>
                    <button type="button" data-quitar>Quitar acompañante</button>
                </fieldset>
            </template>
