<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../../Nucleo/util/Personal/Acceso/personal_acceso.php';
require_once __DIR__ . '/../../../Nucleo/util/Confirmaciones/confirmaciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$idCuenta = (int) ($_SESSION['usuario_id'] ?? 0);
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
$csrf = $_SESSION['csrf'];
$parametros = ['empresa' => $idEmpresa];
$idEntrada = $metodo === 'POST' ? ($_POST['idPersonal'] ?? null) : ($_GET['idPersonal'] ?? null);
$idPersonal = $idEntrada === null ? null
    : filter_var($idEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$error = '';
$mensaje = $_SESSION['gestalo_personal_acceso_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_acceso_mensaje'][$idEmpresa]);
$enlaceTemporalSesion = $_SESSION['gestalo_personal_acceso_enlace'][$idEmpresa] ?? null;
unset($_SESSION['gestalo_personal_acceso_enlace'][$idEmpresa]);
$persona = null;
$opciones = [];
$urlPortal = null;

try {
    if (!cuentaPuedeAdministrarConfirmacionesGestalo(getPDO(), $idCuenta, $idEmpresa)) {
        http_response_code(403);
        exit('Solo Administrador y Anfitrión pueden configurar el acceso del personal.');
    }
    $urlPortal = '../../../Personal/Solicitudes/acceso.php?' . http_build_query(['empresa' => gestaloCrearTokenEmpresaPortal($idEmpresa)]);
    $pdo = getGestaloPDO();
    $opciones = gestaloListarPersonal($pdo, $idEmpresa);
    if ($idPersonal === false || ($metodo === 'POST' && $idPersonal === null)) {
        http_response_code(400);
        $error = 'Selecciona una persona válida.';
    } elseif ($idPersonal !== null) {
        $persona = gestaloBuscarDatosPersonal($pdo, $idEmpresa, (int) $idPersonal);
        if ($persona === null) {
            http_response_code(404);
            $error = 'El personal no existe, fue eliminado o no pertenece a esta empresa.';
        }
    }
    if ($metodo === 'POST' && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (!is_string($_POST['claveTemporal'] ?? null)
            || !is_string($_POST['confirmarClave'] ?? null)) {
            http_response_code(400);
            $error = 'Las contraseñas indicadas no son válidas.';
        } else {
            gestaloClaveCifradoPersonal();
            gestaloEstablecerClaveTemporalPersonal(
                $pdo,
                $idEmpresa,
                (int) $idPersonal,
                $_POST['claveTemporal'],
                $_POST['confirmarClave']
            );
            $enlaceTemporalCreado = gestaloCrearEnlaceTemporalPersonal(
                $pdo,
                $idEmpresa,
                (int) $idPersonal
            );
            $_SESSION['gestalo_personal_acceso_mensaje'][$idEmpresa] =
                'Se configuró una contraseña temporal. La persona deberá cambiarla al primer acceso.';
            if ($enlaceTemporalCreado !== null) {
                $_SESSION['gestalo_personal_acceso_enlace'][$idEmpresa] = $enlaceTemporalCreado;
            }
            header('Location: acceso.php?' . http_build_query($parametros + ['idPersonal' => $idPersonal]), true, 303);
            exit;
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo configurar el acceso del personal: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo configurar el acceso. Inténtalo más tarde.';
}
$urlEnlaceTemporal = null;
if (is_array($enlaceTemporalSesion)) {
    $urlEnlaceTemporal = $enlaceTemporalSesion;
} elseif ($error === '' && $persona !== null && (int) ($persona['habilitado'] ?? 0) === 1) {
    try {
        $urlEnlaceTemporal = gestaloCrearEnlaceTemporalPersonal($pdo, $idEmpresa, (int) $idPersonal);
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo generar el enlace temporal del personal: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo generar el enlace de acceso. Comunícate con el administrador del sistema.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso del personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 760px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        h1 { margin: 0; }
        .contexto { margin: 12px 0 20px; padding: 14px 16px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        label { display: block; margin-top: 16px; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input:focus, select:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        .ayuda { display: block; margin-top: 6px; color: #587080; font-size: .9rem; font-weight: 400; }
        .acciones { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 22px; }
        button, .boton { display: inline-block; min-height: 42px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        .generador-clave { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
        .generador-clave button { background: #fff; border: 1px solid #236d8e; color: #236d8e; }
        #estadoClave { min-height: 22px; color: #405663; font-size: .9rem; }
        .enlace-temporal { margin-top: 18px; padding: 14px; border: 1px solid #b7d8e8; border-radius: 8px; background: #edf7fb; }
        .enlace-temporal code { display: block; margin: 10px 0; padding: 10px; border-radius: 6px; background: #fff; }
        .enlace-temporal .acciones { margin-top: 10px; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; background: #e7f4e9; color: #245c32; }
        .error { background: #fff0ef; color: #8c241d; }
        code { overflow-wrap: anywhere; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 18px; } .acciones { flex-direction: column; } .acciones > * { text-align: center; } }
    </style>
</head>
<body>
<main>
    <p><a class="gestalo-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametros)) ?>">Volver a Mi personal</a></p>
    <h1>Acceso a solicitudes</h1>
    <p class="contexto">Configura el acceso de <strong><?= $h($empresa['nombre_empresa']) ?></strong>. El personal solo podrá presentar y consultar sus solicitudes; no podrá resolverlas ni modificar existencias.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($mensaje !== ''): ?><p class="aviso" role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <label for="idPersonal">Persona
        <select id="idPersonal" name="idPersonal" form="seleccionar" required>
            <option value="">Selecciona personal habilitado o inhabilitado</option>
            <?php foreach ($opciones as $opcion): ?>
                <option value="<?= $h($opcion['idPersonal']) ?>"<?= (string) $opcion['idPersonal'] === (string) $idPersonal ? ' selected' : '' ?>>
                    <?= $h($opcion['apellidos'] . ', ' . $opcion['nombres'] . ' — ' . $opcion['tipoDocumento'] . ' ' . $opcion['numeroDocumento']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <form id="seleccionar" method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <noscript><button type="submit">Cargar persona</button></noscript>
    </form>
    <?php if ($persona !== null): ?>
        <p>Correo para iniciar sesión: <strong><?= $h($persona['correo'] ?? 'No registrado') ?></strong></p>
        <?php if (is_string($persona['correo']) && $persona['correo'] !== ''): ?>
            <form method="post">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="idPersonal" value="<?= $h($idPersonal) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <label for="claveTemporal">Contraseña temporal
                    <input id="claveTemporal" name="claveTemporal" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
                    <span class="ayuda">Usa al menos 12 caracteres. La contraseña se guarda como hash y no se vuelve a mostrar.</span>
                </label>
                <label for="confirmarClave">Repite la contraseña temporal
                    <input id="confirmarClave" name="confirmarClave" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
                </label>
                <div class="generador-clave">
                    <button type="button" id="generarClave">Generar contraseña aleatoria</button>
                    <button type="button" id="alternarClave" aria-pressed="false">Mostrar</button>
                </div>
                <p id="estadoClave" role="status" aria-live="polite"></p>
                <div class="acciones"><button type="submit">Definir contraseña temporal</button></div>
            </form>
            <?php if ($urlEnlaceTemporal !== null): ?>
                <section class="enlace-temporal" aria-label="Enlace temporal de acceso">
                    <strong>Enlace de acceso temporal</strong>
                    <p class="ayuda">El enlace abre el cambio de contraseña directamente. Caduca en <?= $h(gestaloVigenciaEnlacePersonal($pdo, $idEmpresa)) ?> horas y deja de funcionar al cambiar la contraseña.</p>
                    <code id="enlaceTemporal"><?= $h($urlEnlaceTemporal['ruta']) ?></code>
                    <div class="acciones">
                        <button type="button" id="copiarEnlaceTemporal">Copiar enlace</button>
                        <button type="button" id="compartirEnlaceWhatsapp">Compartir por WhatsApp</button>
                        <span id="estadoEnlace" role="status" aria-live="polite"></span>
                    </div>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <p class="aviso error">Registra primero un correo único en los datos de esta persona.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($urlPortal !== null): ?><p>Comparte con el personal este acceso: <a href="<?= $h($urlPortal) ?>">Portal de solicitudes</a></p><?php endif; ?>
    <div class="acciones"><a class="boton secundario" href="../Listar/listar.php?<?= $h(http_build_query($parametros)) ?>">Volver al personal</a></div>
</main>
<script>
    document.getElementById('idPersonal').addEventListener('change', event => {
        if (event.target.value) document.getElementById('seleccionar').requestSubmit();
    });
    const claveTemporal = document.getElementById('claveTemporal');
    const confirmarClave = document.getElementById('confirmarClave');
    const generarClave = document.getElementById('generarClave');
    const alternarClave = document.getElementById('alternarClave');
    const estadoClave = document.getElementById('estadoClave');

    if (claveTemporal && confirmarClave && generarClave && alternarClave) {
        const grupos = [
            'abcdefghijkmnpqrstuvwxyz',
            'ABCDEFGHJKLMNPQRSTUVWXYZ',
            '23456789',
            '!@$%&*-_',
        ];
        const todos = grupos.join('');

        function enteroSeguro(maximo) {
            if (!window.crypto || !window.crypto.getRandomValues) {
                return Math.floor(Math.random() * maximo);
            }
            const limite = Math.floor(0x100000000 / maximo) * maximo;
            const dato = new Uint32Array(1);
            do {
                window.crypto.getRandomValues(dato);
            } while (dato[0] >= limite);
            return dato[0] % maximo;
        }

        function generarAleatoria(longitud = 18) {
            const caracteres = grupos.map(grupo => grupo[enteroSeguro(grupo.length)]);
            while (caracteres.length < longitud) {
                caracteres.push(todos[enteroSeguro(todos.length)]);
            }
            for (let i = caracteres.length - 1; i > 0; i--) {
                const j = enteroSeguro(i + 1);
                [caracteres[i], caracteres[j]] = [caracteres[j], caracteres[i]];
            }
            return caracteres.join('');
        }

        generarClave.addEventListener('click', () => {
            const clave = generarAleatoria();
            claveTemporal.value = clave;
            confirmarClave.value = clave;
            claveTemporal.type = 'text';
            confirmarClave.type = 'text';
            alternarClave.textContent = 'Ocultar';
            alternarClave.setAttribute('aria-pressed', 'true');
            estadoClave.textContent = 'Contraseña aleatoria creada. Compártela de forma segura con el empleado.';
        });

        alternarClave.addEventListener('click', () => {
            const visible = claveTemporal.type === 'text';
            claveTemporal.type = visible ? 'password' : 'text';
            confirmarClave.type = visible ? 'password' : 'text';
            alternarClave.textContent = visible ? 'Mostrar' : 'Ocultar';
            alternarClave.setAttribute('aria-pressed', visible ? 'false' : 'true');
        });
    }

    const copiarEnlaceTemporal = document.getElementById('copiarEnlaceTemporal');
    const compartirEnlaceWhatsapp = document.getElementById('compartirEnlaceWhatsapp');
    const enlaceTemporal = document.getElementById('enlaceTemporal');
    const estadoEnlace = document.getElementById('estadoEnlace');
    if (enlaceTemporal) {
        const enlaceCompleto = new URL(enlaceTemporal.textContent, window.location.origin).href;
        enlaceTemporal.textContent = enlaceCompleto;
    }
    if (copiarEnlaceTemporal && enlaceTemporal) {
        copiarEnlaceTemporal.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(enlaceTemporal.textContent);
                estadoEnlace.textContent = 'Enlace copiado.';
            } catch (error) {
                estadoEnlace.textContent = 'Selecciona el enlace y cópialo manualmente.';
            }
        });
    }
    if (compartirEnlaceWhatsapp && enlaceTemporal) {
        compartirEnlaceWhatsapp.addEventListener('click', () => {
            const mensaje = 'Acceso temporal a GESTALO: ' + enlaceTemporal.textContent
                + '\nAl ingresar, cambia la contraseña temporal antes de continuar.';
            window.open('https://wa.me/?text=' + encodeURIComponent(mensaje), '_blank', 'noopener,noreferrer');
        });
    }
</script>
</body>
</html>
