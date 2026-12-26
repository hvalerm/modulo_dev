<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../util/interacciones.php';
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
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('personal_eliminar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_eliminado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_eliminado'][$idEmpresa]);
$parametrosNavegacion = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosNavegacion['embed'] = '1';
}
$filtros = [];
foreach (['buscar' => 100, 'documento' => 30] as $campo => $limite) {
    $valor = $_GET[$campo] ?? '';
    if (!is_string($valor) || mb_strlen(trim($valor), 'UTF-8') > $limite) {
        http_response_code(400);
        $error = 'Los filtros de personal no son válidos.';
        $valor = '';
    }
    $filtros[$campo] = trim($valor);
}
$desdeListado = ($_GET['origen'] ?? null) === 'listar';
$parametrosListado = ['empresa' => $idEmpresa] + $filtros;
if (($_GET['embed'] ?? null) === '1') $parametrosListado['embed'] = '1';
if ($desdeListado) {
    $estadoListado = $_GET['estado'] ?? '';
    if (!is_string($estadoListado) || !in_array($estadoListado, ['', 'habilitado', 'inhabilitado', 'eliminado'], true)) {
        http_response_code(400);
        $error = 'El estado seleccionado no es válido.';
    } else {
        $parametrosListado['estado'] = $estadoListado;
    }
}
$seleccion = null;
if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $idPersonal = filter_var($_POST['idPersonal'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif ($idPersonal === false) {
        http_response_code(400);
        $error = 'El personal indicado no es válido.';
    } else {
        try {
            $pdo = getGestaloPDO();
            $paso = $_POST['paso'] ?? null;
            if (!$confirmacion['aceptada'] && $paso === 'iniciar') {
                $persona = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal);
                if ($persona === null) {
                    throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
                }
                $tareas = gestaloTareasPendientesPersonal($pdo, $idEmpresa, $idPersonal);
                if ($tareas) {
                    foreach ($_SESSION['gestalo_selecciones_personal'] ?? [] as $token => $registro) {
                        if ($registro['expira'] < time()) {
                            unset($_SESSION['gestalo_selecciones_personal'][$token]);
                        }
                    }
                    if (count($_SESSION['gestalo_selecciones_personal'] ?? []) >= 20) {
                        throw new DomainException('Hay demasiadas selecciones pendientes. Cancela alguna o espera unos minutos.');
                    }
                    $token = bin2hex(random_bytes(32));
                    $_SESSION['gestalo_selecciones_personal'][$token] = [
                        'empresa' => $idEmpresa, 'idPersonal' => $idPersonal,
                        'personal' => $persona, 'tareas' => $tareas, 'expira' => time() + 600,
                    ];
                    $destinos = array_values(array_filter(gestaloListarPersonal($pdo, $idEmpresa),
                        static fn(array $destino): bool => (int) $destino['idPersonal'] !== $idPersonal));
                    $seleccion = ['empresa' => $idEmpresa, 'idPersonal' => $idPersonal,
                        'nombre' => trim($persona['nombres'] . ' ' . $persona['apellidos']),
                        'token' => $token, 'tareas' => $tareas, 'destinos' => $destinos];
                } else {
                    $_POST['asignaciones'] = [];
                }
            } elseif (!$confirmacion['aceptada'] && in_array($paso, ['continuar', 'cancelar'], true)) {
                $token = $_POST['seleccion_token'] ?? null;
                if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
                    throw new InvalidArgumentException('La selección de tareas no es válida.');
                }
                $registro = $_SESSION['gestalo_selecciones_personal'][$token] ?? null;
                if (!is_array($registro) || $registro['empresa'] !== $idEmpresa || $registro['idPersonal'] !== $idPersonal) {
                    throw new DomainException('La selección de tareas no corresponde a esta acción o ya fue utilizada.');
                }
                unset($_SESSION['gestalo_selecciones_personal'][$token]);
                if ($registro['expira'] < time()) {
                    throw new DomainException('La selección de tareas expiró. Solicita nuevamente la eliminación.');
                }
                if ($paso === 'cancelar') {
                    $confirmacion['cancelada'] = true;
                } elseif ($registro['personal'] !== gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal)
                    || $registro['tareas'] !== gestaloTareasPendientesPersonal($pdo, $idEmpresa, $idPersonal)) {
                    throw new DomainException('El personal o sus tareas cambiaron. Solicita nuevamente la eliminación.');
                }
            } elseif (!$confirmacion['aceptada']) {
                throw new InvalidArgumentException('La acción de eliminación no es válida.');
            }
            if (!$confirmacion['cancelada'] && $seleccion === null
                && gestaloConfirmarProcesamiento($confirmacion, $pdo, 'personal_eliminar', $idEmpresa, $empresa['nombre_empresa'])) {
                gestaloEliminarPersonal($pdo, $idEmpresa, $idPersonal, $confirmacion['datos']['asignaciones'], $confirmacion['antes']);
                $_SESSION['gestalo_personal_eliminado'][$idEmpresa] = 'El personal se eliminó lógicamente y sus tareas pendientes se actualizaron.';
                $ruta = $desdeListado ? '../Listar/listar.php' : 'eliminar.php';
                header('Location: ' . $ruta . '?' . http_build_query($parametrosListado), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo eliminar el personal: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo procesar la eliminación del personal. Inténtalo más tarde.';
        }
    }
}
if ($desdeListado && $confirmacion['cancelada'] && $error === '') {
    $_SESSION['gestalo_personal_eliminado'][$idEmpresa] = 'Acción cancelada. No se realizaron cambios.';
    header('Location: ../Listar/listar.php?' . http_build_query($parametrosListado), true, 303);
    exit;
}
$personal = [];
if ($error === '') {
    try {
        $personal = gestaloListarPersonal(getGestaloPDO(), $idEmpresa, $filtros['buscar'], $filtros['documento']);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo listar el personal para eliminar: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cargar el personal. Inténtalo más tarde.';
    }
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
    $seleccion = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Eliminar personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .contexto-empresa { margin: 12px 0 20px; padding: 14px 16px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; }
        .contexto-empresa strong { font-size: 1.2em; }
        .filtros { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; align-items: end; }
        label { font-weight: 600; } input { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { padding: 11px 16px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .eliminar { background: #b52b2b; } .tabla-contenedor { margin-top: 18px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; } th, td { padding: 10px; border-bottom: 1px solid #dce4e8; text-align: left; }
        th { background: #f5f8fa; } .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; } .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .filtros { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/tablas.css">
    <script src="../../../Nucleo/tablas.js" defer></script>
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null || $seleccion !== null ? ' inert' : '' ?>>
    <p class="migas"><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosNavegacion)) ?>">Volver a Mi personal</a></p>
    <h1>Eliminar personal</h1>
    <?php if ($desdeListado): ?><p><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosListado)) ?>">Volver al personal</a></p><?php endif; ?>
    <p class="contexto-empresa">Eliminación lógica del personal de <strong><?= $h($empresa['nombre_empresa']) ?></strong>. Las tareas activas pueden reasignarse antes de confirmar.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Nombre<input name="buscar" type="search" maxlength="100" value="<?= $h($filtros['buscar']) ?>"></label>
        <label>Documento<input name="documento" type="search" maxlength="30" value="<?= $h($filtros['documento']) ?>"></label>
        <button type="submit">Actualizar personal</button>
    </form>
    <?php if ($error === ''): ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Personal</th><th>Documento</th><th>Estado</th><th>Acción</th></tr></thead>
                <tbody>
                <?php foreach ($personal as $persona): ?>
                    <tr>
                        <td><?= $h(trim($persona['apellidos'] . ', ' . $persona['nombres'])) ?></td>
                        <td><?= $h($persona['tipoDocumento'] . ' ' . $persona['numeroDocumento']) ?></td>
                        <td><?= (int) $persona['habilitado'] === 1 ? 'Habilitado' : 'Inhabilitado' ?></td>
                        <td>
                            <form method="post">
                                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="idPersonal" value="<?= $h($persona['idPersonal']) ?>">
                                <button type="submit" name="paso" value="iniciar" class="eliminar"
                                        aria-label="<?= $h('Eliminar ' . $persona['nombres'] . ' ' . $persona['apellidos']) ?>">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$personal): ?><tr><td colspan="4">No hay personal que coincida con los filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : '', null, $seleccion); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
</body>
</html>
