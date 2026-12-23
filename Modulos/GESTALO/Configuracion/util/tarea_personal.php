<?php
function gestaloMostrarCrearTareaPersonal(
    int $idEmpresa,
    string $csrf,
    array $reservas,
    array $alojamientos,
    array $inmuebles,
    string $accionFormulario = ''
): void {
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $opciones = [
        'reserva' => array_map(static fn(array $e): array => [
            'id' => (string) $e['idEstancia'],
            'label' => 'Reserva ' . $e['idEstancia'] . ' — ' . trim(($e['nombreAlojamiento'] ?? '') . ' · ' . ($e['nombreInmueble'] ?? ''), ' ·'),
        ], $reservas),
        'alojamiento' => array_map(static fn(array $a): array => [
            'id' => (string) $a['idAlojamiento'],
            'label' => 'Alojamiento: ' . ($a['nombreAlojamiento'] ?? '') . ' — ' . ($a['nombreInmueble'] ?? ''),
        ], $alojamientos),
        'inmueble' => array_map(static fn(array $i): array => [
            'id' => (string) $i['idInmueble'],
            'label' => 'Inmueble: ' . ($i['nombreInmueble'] ?? ''),
        ], $inmuebles),
    ];
    ?>
    <style>
        #dialogoCrearTarea { width: min(720px, calc(100vw - 28px)); max-height: calc(100vh - 28px); border: 1px solid #dfe7ec; border-radius: 12px; padding: 0; color: #1b2a35; box-shadow: 0 18px 50px rgba(21,48,65,.24); }
        #dialogoCrearTarea::backdrop { background: rgba(27,42,53,.48); }
        #dialogoCrearTarea .dialogo { padding: 22px; }
        #dialogoCrearTarea h2 { margin: 0 0 6px; }
        #dialogoCrearTarea fieldset { margin: 12px 0; padding: 10px 12px; border: 1px solid #dfe7ec; border-radius: 8px; }
        #dialogoCrearTarea input[type="radio"] { width: auto; margin: 0; }
        #dialogoCrearTarea .personal-seleccionado { margin: 12px 0 16px; padding: 12px 14px; border-left: 5px solid #236d8e; border-radius: 8px; background: #edf7fb; }
        #dialogoCrearTarea .personal-seleccionado strong { display: block; margin-bottom: 3px; }
        #dialogoCrearTarea .ayuda-campo { display: block; margin-top: 6px; color: #587080; font-size: .88rem; font-weight: 400; }
        #dialogoCrearTarea .opciones-vinculo { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 12px; }
        #dialogoCrearTarea .opciones-vinculo label { display: grid; grid-template-columns: auto 1fr; gap: 7px; align-items: start; margin: 0; padding: 12px; border: 1px solid #b4c3cb; border-radius: 8px; background: #fff; cursor: pointer; }
        #dialogoCrearTarea .opciones-vinculo label:has(input:checked) { border: 2px solid #236d8e; background: #edf7fb; }
        #dialogoCrearTarea .opciones-vinculo strong { display: block; }
        #dialogoCrearTarea input[name="titulo"] { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        #dialogoCrearTarea textarea { width: 100%; min-height: 92px; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; resize: vertical; }
        #dialogoCrearTarea input[name="titulo"]:focus,
        #dialogoCrearTarea textarea:focus { outline: 3px solid #77b8d5; outline-offset: 2px; }
        #dialogoCrearTarea .instrucciones-lista { display: grid; gap: 10px; }
        #dialogoCrearTarea .instruccion-fila { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 10px; }
        #dialogoCrearTarea .instruccion-fila input[type="text"] { min-width: 0; width: 100%; margin: 0; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        #dialogoCrearTarea .instruccion-fila input[type="checkbox"] { width: 22px; height: 22px; margin: 0; }
        #dialogoCrearTarea .instruccion-fila:has(input[type="checkbox"]:not(:checked)) input[type="text"] { text-decoration: line-through; color: #587080; }
        #dialogoCrearTarea .agregar-instruccion { min-width: 42px; }
        #dialogoCrearTarea .dialogo-acciones { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        #dialogoCrearTarea .secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        @media (max-width: 760px) {
            #dialogoCrearTarea .opciones-vinculo { grid-template-columns: 1fr; }
            #dialogoCrearTarea .dialogo-acciones { flex-direction: column-reverse; }
            #dialogoCrearTarea .dialogo-acciones button { width: 100%; }
        }
    </style>
    <dialog id="dialogoCrearTarea" aria-labelledby="tituloCrearTarea">
        <form method="post" class="dialogo"<?= $accionFormulario !== '' ? ' action="' . $h($accionFormulario) . '"' : '' ?>>
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <input type="hidden" name="accion" value="personal_tarea_crear">
            <input type="hidden" name="idPersonal" id="crearIdPersonal">
            <input type="hidden" name="tipoDestino" id="crearTipoDestino" value="reserva">
            <input type="hidden" name="idDestino" id="crearIdDestino">
            <h2 id="tituloCrearTarea">Asignar tarea</h2>
            <p class="personal-seleccionado"><strong>Persona responsable</strong><span id="crearNombrePersonal"></span></p>
            <label>¿Cuándo debe hacerse?
                <input type="date" name="fecha" value="<?= $h(date('Y-m-d')) ?>" required>
                <span class="ayuda-campo">Se numera desde 1 entre las tareas de esta empresa para esa fecha.</span>
            </label>
            <fieldset>
                <legend>¿Dónde se realizará?</legend>
                <div class="opciones-vinculo">
                    <label><input type="radio" name="tipoDestinoRadio" value="reserva" checked><span><strong>Reserva concreta</strong><span class="ayuda-campo">Una visita o reserva específica.</span></span></label>
                    <label><input type="radio" name="tipoDestinoRadio" value="alojamiento"><span><strong>Habitación o unidad</strong><span class="ayuda-campo">Un alojamiento de la propiedad.</span></span></label>
                    <label><input type="radio" name="tipoDestinoRadio" value="inmueble"><span><strong>Propiedad</strong><span class="ayuda-campo">El inmueble o edificio completo.</span></span></label>
                </div>
            </fieldset>
            <label>Selecciona una opción
                <select id="crearSeleccionDestino" required>
                    <option value="">Primero elige Reserva, Alojamiento o Inmueble</option>
                </select>
            </label>
            <label>Título de la tarea
                <input type="text" name="titulo" maxlength="150" required>
                <span class="ayuda-campo">Resume en pocas palabras qué tarea se realizará.</span>
            </label>
            <fieldset>
                <legend>Instrucciones</legend>
                <div id="crearInstrucciones" class="instrucciones-lista">
                    <div class="instruccion-fila">
                        <input type="text" name="instrucciones[0][descripcion]" maxlength="500" aria-label="Instrucción 1">
                        <input type="checkbox" name="instrucciones[0][incluida]" value="1" checked aria-label="Incluir instrucción 1">
                        <button type="button" class="agregar-instruccion" aria-label="Agregar otra instrucción">+</button>
                    </div>
                </div>
                <span class="ayuda-campo">Desmarca una instrucción para excluirla. Las instrucciones vacías no se guardan.</span>
            </fieldset>
            <label>¿Qué debe hacer exactamente?
                <textarea name="descripcion" maxlength="500" required></textarea>
                <span class="ayuda-campo">Describe la tarea e incluye observaciones y materiales necesarios.</span>
            </label>
            <div class="dialogo-acciones">
                <button type="button" class="secundario" id="cancelarCrearTarea">Cancelar</button>
                <button type="submit">Asignar tarea</button>
            </div>
        </form>
    </dialog>
    <script>
    (() => {
        const dialogo = document.getElementById('dialogoCrearTarea');
        const idPersonal = document.getElementById('crearIdPersonal');
        const nombrePersonal = document.getElementById('crearNombrePersonal');
        const tipoDestino = document.getElementById('crearTipoDestino');
        const idDestino = document.getElementById('crearIdDestino');
        const seleccionDestino = document.getElementById('crearSeleccionDestino');
        const instrucciones = document.getElementById('crearInstrucciones');
        const opcionesDestino = <?= json_encode($opciones, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
        instrucciones.addEventListener('click', evento => {
            const boton = evento.target.closest('.agregar-instruccion');
            if (!boton) return;
            const fila = boton.closest('.instruccion-fila');
            const nueva = fila.cloneNode(true);
            const indice = instrucciones.children.length;
            const texto = nueva.querySelector('input[type="text"]');
            const incluida = nueva.querySelector('input[type="checkbox"]');
            texto.name = `instrucciones[${indice}][descripcion]`;
            texto.value = '';
            texto.setAttribute('aria-label', `Instrucción ${indice + 1}`);
            incluida.name = `instrucciones[${indice}][incluida]`;
            incluida.checked = true;
            incluida.setAttribute('aria-label', `Incluir instrucción ${indice + 1}`);
            boton.remove();
            instrucciones.appendChild(nueva);
            texto.focus();
        });
        function cargarOpcionesDestino(tipo) {
            tipoDestino.value = tipo;
            idDestino.value = '';
            seleccionDestino.innerHTML = '<option value="">Selecciona una opción</option>';
            opcionesDestino[tipo].forEach(opcion => {
                const option = document.createElement('option');
                option.value = opcion.id;
                option.textContent = opcion.label;
                seleccionDestino.appendChild(option);
            });
        }
        document.querySelectorAll('.abrir-tarea-personal').forEach(fila => {
            fila.addEventListener('click', () => {
                idPersonal.value = fila.dataset.id;
                nombrePersonal.textContent = fila.dataset.nombre;
                cargarOpcionesDestino('reserva');
                document.querySelectorAll('input[name="tipoDestinoRadio"]').forEach(radio => {
                    radio.checked = radio.value === 'reserva';
                });
                if (typeof dialogo.showModal === 'function') {
                    dialogo.showModal();
                } else {
                    dialogo.setAttribute('open', 'open');
                }
            });
            fila.addEventListener('keydown', evento => {
                if (evento.key === 'Enter' || evento.key === ' ') {
                    evento.preventDefault();
                    fila.click();
                }
            });
        });
        document.getElementById('cancelarCrearTarea').addEventListener('click', () => {
            if (typeof dialogo.close === 'function') dialogo.close();
            else dialogo.removeAttribute('open');
        });
        document.querySelectorAll('input[name="tipoDestinoRadio"]').forEach(radio => {
            radio.addEventListener('change', () => {
                if (radio.checked) cargarOpcionesDestino(radio.value);
            });
        });
        seleccionDestino.addEventListener('change', () => {
            idDestino.value = seleccionDestino.value;
        });
    })();
    </script>
    <?php
}
