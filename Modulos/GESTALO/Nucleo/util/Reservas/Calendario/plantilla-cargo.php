<template id="plantillaCargo">
                <fieldset>
                    <legend>Cargo extra</legend>
                    <label>Importe por noche (<?= $h($alojamiento['tipoMoneda']) ?>)
                        <input data-campo="importe" inputmode="decimal" maxlength="14" pattern="[0-9]{1,11}([.,][0-9]{1,2})?" required>
                    </label>
                    <label>Descripción opcional<input data-campo="descripcion" maxlength="255"></label>
                    <fieldset><legend>Noches a las que se aplica</legend><div data-noches></div></fieldset>
                    <button type="button" data-quitar>Quitar cargo</button>
                </fieldset>
            </template>
