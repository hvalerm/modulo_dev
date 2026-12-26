<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../../Nucleo/util/Personal/Acceso/personal_acceso.php';
require_once __DIR__ . '/../../util/interacciones.php';
require_once __DIR__ . '/../../util/documento.php';
require_once __DIR__ . '/../../util/nacionalidad.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$confirmacion = gestaloLeerDecision('personal_crear', $idEmpresa, $_SESSION['csrf']);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_creado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_creado'][$idEmpresa]);
$accesoCreado = $_SESSION['gestalo_personal_acceso_creado'][$idEmpresa] ?? null;
unset($_SESSION['gestalo_personal_acceso_creado'][$idEmpresa]);
$parametrosNavegacion = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosNavegacion['embed'] = '1';
}
$campos = ['nombres', 'apellidos', 'tipoDocumento', 'numeroDocumento',
    'fechaNacimiento', 'nacionalidad', 'telefono', 'correo', 'direccion'];
$datos = [];
foreach ($campos as $campo) {
    $datos[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
}

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'personal_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                if (!$confirmacion['sinCambios']) {
                    $datosValidados = gestaloValidarDatosHuesped(
                        $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
                        $datos['numeroDocumento'], $datos['fechaNacimiento'],
                        $datos['nacionalidad'], $datos['telefono'], $datos['correo'], $datos['direccion'],
                        null, null, 'personal'
                    );
                    $accesoTemporal = null;
                    if (is_string($datosValidados['correo']) && filter_var($datosValidados['correo'], FILTER_VALIDATE_EMAIL) !== false) {
                        gestaloClaveCifradoPersonal();
                    }
                    $idPersonalCreado = gestaloCrearPersonal($pdo, $idEmpresa, $datosValidados, $accesoTemporal);
                    if ($accesoTemporal !== null) {
                        $enlace = gestaloCrearEnlaceTemporalPersonal($pdo, $idEmpresa, $idPersonalCreado);
                        $_SESSION['gestalo_personal_acceso_creado'][$idEmpresa] = [
                            'clave' => $accesoTemporal['clave'],
                            'ruta' => $enlace['ruta'] ?? null,
                            'expira' => $enlace['expira'] ?? null,
                        ];
                    }
                }
                $_SESSION['gestalo_personal_creado'][$idEmpresa] = 'El personal se creó correctamente.';
                header('Location: crear.php?' . http_build_query($parametrosNavegacion), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo crear el personal: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo crear el personal. Inténtalo más tarde.';
        }
    }
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 900px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .contexto-empresa { margin: 12px 0 20px; padding: 14px 16px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; }
        .contexto-empresa strong { font-size: 1.2em; }
        fieldset { margin: 18px 0 0; padding: 18px; border: 1px solid #dfe7ec; border-radius: 10px; }
        legend { padding: 0 8px; color: #405663; font-weight: 750; }
        .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; font-weight: 650; }
        input, textarea { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input:focus, textarea:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        textarea { min-height: 90px; resize: vertical; }
        .ayuda { display: block; margin-top: 6px; color: #587080; font-size: .88rem; font-weight: 400; }
        .gestalo-combo-pareja.gestalo-con-edad { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, .5fr); }
        .gestalo-con-edad > .etiqueta-edad { grid-column: 3; grid-row: 3; }
        .gestalo-con-edad > .campo-edad { grid-column: 3; grid-row: 4; }
        .gestalo-con-edad > .ayuda-edad { grid-column: 2 / -1; }
        .advertencia-nacimiento { padding: 10px; border-left: 3px solid #b78416; border-radius: 6px; background: #fff5db; color: #785215; }
        .gestalo-con-edad > [hidden] { display: none; }
        .obligatorio { color: #9a2d25; }
        .acciones { display: flex; align-items: center; gap: 10px; margin-top: 22px; }
        button, .boton { display: inline-block; min-height: 42px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .boton-secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .acceso-temporal { margin-top: 18px; padding: 16px; border: 1px solid #b7d8e8; border-radius: 9px; background: #edf7fb; }
        .acceso-temporal code { display: block; margin: 8px 0; padding: 10px; overflow-wrap: anywhere; border-radius: 6px; background: #fff; }
        .acceso-temporal .acciones { margin-top: 10px; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 18px; } .cuadricula { grid-template-columns: 1fr; } fieldset { padding: 14px; } .acciones { align-items: stretch; flex-direction: column; } .acciones .boton, .acciones button { text-align: center; } }
        @media (max-width: 650px) {
            .gestalo-combo-pareja.gestalo-con-edad { grid-template-columns: 1fr; }
            .gestalo-con-edad > .etiqueta-edad, .gestalo-con-edad > .campo-edad,
            .gestalo-con-edad > .ayuda-edad { grid-column: 1; grid-row: auto; }
        }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas"><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosNavegacion)) ?>">Volver a Mi personal</a></p>
    <h1>Crear personal</h1>
    <p class="contexto-empresa">Creando personal para <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if (is_array($accesoCreado) && isset($accesoCreado['clave'])): ?>
        <section class="acceso-temporal" aria-label="Acceso temporal del personal creado">
            <strong>Acceso temporal generado</strong>
            <p>Envía estos datos de forma segura al nuevo personal. Deberá cambiar la contraseña al entrar.</p>
            <label>Contraseña temporal
                <code id="claveTemporalCreada"><?= $h($accesoCreado['clave']) ?></code>
            </label>
            <?php if (is_string($accesoCreado['ruta'] ?? null)): ?>
                <label>Enlace de acceso
                    <code id="enlaceTemporalCreado"><?= $h($accesoCreado['ruta']) ?></code>
                </label>
            <?php endif; ?>
            <div class="acciones">
                <?php if (is_string($accesoCreado['ruta'] ?? null)): ?>
                    <button type="button" id="copiarAccesoCreado">Copiar enlace de acceso</button>
                <?php endif; ?>
                <span id="estadoAccesoCreado" role="status" aria-live="polite"></span>
            </div>
        </section>
    <?php elseif ($mensaje !== '' && $datos['correo'] !== ''): ?>
        <p class="aviso error">El personal se creó, pero no se pudo mostrar el acceso temporal. Configúralo desde Acceso a solicitudes.</p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
        <fieldset>
            <legend>Datos básicos</legend>
            <div class="cuadricula">
                <label>Nombres <span class="obligatorio" aria-hidden="true">*</span><input name="nombres" maxlength="100" required value="<?= $h($datos['nombres']) ?>"><span class="ayuda">Como aparece en el documento o registro.</span></label>
                <label>Apellidos <span class="obligatorio" aria-hidden="true">*</span><input name="apellidos" maxlength="100" required value="<?= $h($datos['apellidos']) ?>"></label>
            </div>
        </fieldset>
        <fieldset>
            <legend>Documento de identidad</legend>
            <?php gestaloCamposDocumento($datos['tipoDocumento'], $datos['numeroDocumento']); ?>
        </fieldset>
        <fieldset>
            <legend>Datos adicionales <span class="ayuda">Todos son opcionales</span></legend>
            <div class="cuadricula">
                <?php gestaloCamposNacionalidadNacimiento($datos['nacionalidad'], $datos['fechaNacimiento'], null, true); ?>
                <label>Teléfono<input name="telefono" maxlength="30" value="<?= $h($datos['telefono']) ?>"><span class="ayuda">Incluye la información necesaria para contactar a la persona.</span></label>
                <label>Correo<input name="correo" type="email" maxlength="254" value="<?= $h($datos['correo']) ?>"></label>
            </div>
            <label>Dirección<textarea name="direccion" maxlength="255"><?= $h($datos['direccion']) ?></textarea></label>
        </fieldset>
        <div class="acciones">
            <button type="submit">Crear personal</button>
            <a class="boton boton-secundario" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosNavegacion)) ?>">Cancelar y volver</a>
        </div>
    </form>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<script>
    (() => {
        const nacimiento = document.getElementById('fechaNacimiento');
        const edad = document.getElementById('edadPersonal');
        const advertencia = document.getElementById('advertenciaNacimiento');
        const diasDelMes = (anio, mes) => [31, anio % 4 === 0 && (anio % 100 !== 0 || anio % 400 === 0) ? 29 : 28,
            31, 30, 31, 30, 31, 31, 30, 31, 30, 31][mes - 1];
        const leerFecha = valor => {
            const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(valor);
            if (!partes) return null;
            const [anio, mes, dia] = partes.slice(1).map(Number);
            return anio >= 1 && mes >= 1 && mes <= 12 && dia >= 1 && dia <= diasDelMes(anio, mes)
                ? { anio, mes, dia } : null;
        };
        const fechaHoy = () => {
            const hoy = new Date();
            return { anio: hoy.getFullYear(), mes: hoy.getMonth() + 1, dia: hoy.getDate() };
        };
        const calcularEdad = (fecha, hoy) => hoy.anio - fecha.anio
            - (hoy.mes < fecha.mes || (hoy.mes === fecha.mes && hoy.dia < fecha.dia) ? 1 : 0);
        const actualizarEdad = () => {
            edad.setCustomValidity('');
            nacimiento.setCustomValidity('');
            advertencia.hidden = true;
            const fecha = leerFecha(nacimiento.value);
            const valor = fecha === null ? null : calcularEdad(fecha, fechaHoy());
            edad.value = valor === null || valor < 0 ? '' : String(valor);
            if (valor !== null && valor < 0) nacimiento.setCustomValidity('La fecha de nacimiento no puede ser futura.');
        };
        const actualizarNacimiento = () => {
            edad.setCustomValidity('');
            advertencia.hidden = true;
            if (edad.value === '') {
                if (edad.validity.badInput) return;
                nacimiento.value = '';
                nacimiento.setCustomValidity('');
                advertencia.hidden = true;
                return;
            }
            const valor = Number(edad.value);
            const hoy = fechaHoy();
            if (!Number.isSafeInteger(valor) || valor < 0 || valor >= hoy.anio) {
                edad.setCustomValidity('Indica una edad válida en años completos, igual o mayor que cero.');
                return;
            }
            const anterior = leerFecha(nacimiento.value);
            const base = anterior ?? hoy;
            const crearFecha = anio => ({ anio, mes: base.mes, dia: Math.min(base.dia, diasDelMes(anio, base.mes)) });
            let fecha = crearFecha(hoy.anio - valor);
            if (calcularEdad(fecha, hoy) < valor) fecha = crearFecha(fecha.anio - 1);
            if (fecha.anio < 1) {
                edad.setCustomValidity('La edad indicada produce una fecha de nacimiento fuera del rango válido.');
                return;
            }
            nacimiento.value = `${String(fecha.anio).padStart(4, '0')}-${String(fecha.mes).padStart(2, '0')}-${String(fecha.dia).padStart(2, '0')}`;
            nacimiento.setCustomValidity('');
            advertencia.textContent = anterior
                ? 'Para calcular se usaron el día y mes de la fecha anterior. La edad no permite conocerlos: verifica que sean correctos.'
                : 'Se usaron el día y mes de hoy. La edad no permite conocerlos: verifica y corrige la fecha real de nacimiento.';
            if (fecha.dia !== base.dia) advertencia.textContent += ' El día se ajustó al último válido de ese mes.';
            advertencia.hidden = false;
        };
        nacimiento.addEventListener('input', actualizarEdad);
        nacimiento.addEventListener('change', actualizarEdad);
        edad.addEventListener('input', actualizarNacimiento);
        actualizarEdad();
    })();
    const copiarAccesoCreado = document.getElementById('copiarAccesoCreado');
    const estadoAccesoCreado = document.getElementById('estadoAccesoCreado');
    if (copiarAccesoCreado) {
        const enlaceTemporalCreado = document.getElementById('enlaceTemporalCreado');
        const enlace = new URL(enlaceTemporalCreado.textContent, window.location.origin).href;
        enlaceTemporalCreado.textContent = enlace;
        copiarAccesoCreado.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(enlace);
                estadoAccesoCreado.textContent = 'Enlace de acceso copiado.';
            } catch (error) {
                estadoAccesoCreado.textContent = 'Selecciona el enlace de acceso para copiarlo.';
            }
        });
    }
</script>
</body>
</html>
