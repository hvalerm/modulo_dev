<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/consultas.php';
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
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$confirmacion = gestaloLeerDecision('huesped_vetar', $idEmpresa, $_SESSION['csrf']);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_huesped_estado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_huesped_estado'][$idEmpresa]);
$filtros = [];
foreach (['buscar' => 100, 'documento' => 30] as $campo => $limite) {
    $valor = $_GET[$campo] ?? '';
    if (!is_string($valor) || mb_strlen(trim($valor), 'UTF-8') > $limite) {
        http_response_code(400);
        $error = 'Los filtros de huéspedes no son válidos.';
        $valor = '';
    }
    $filtros[$campo] = trim($valor);
}
$buscar = $filtros['buscar'];
$documento = $filtros['documento'];
$desdeListado = ($_GET['origen'] ?? null) === 'listar';
$parametrosListado = ['empresa' => $idEmpresa] + $filtros;
if (($_GET['embed'] ?? null) === '1') $parametrosListado['embed'] = '1';
if ($desdeListado) {
    $estadoListado = $_GET['estado'] ?? '';
    if (!is_string($estadoListado) || !in_array($estadoListado, ['', 'vetado', 'permitido'], true)) {
        http_response_code(400);
        $error = 'El estado seleccionado no es válido.';
    } else {
        $parametrosListado['estado'] = $estadoListado;
    }
}
if ($desdeListado && $confirmacion['cancelada'] && $error === '') {
    $_SESSION['gestalo_huesped_estado'][$idEmpresa] = 'Acción cancelada. No se realizaron cambios.';
    header('Location: ../Listar/listar.php?' . http_build_query($parametrosListado), true, 303);
    exit;
}

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $idHuesped = filter_var($_POST['idHuesped'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $vetado = $_POST['vetado'] ?? null;
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif ($idHuesped === false || !in_array($vetado, ['0', '1'], true)) {
        http_response_code(400);
        $error = 'El huésped o la acción indicada no son válidos.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'huesped_vetar', $idEmpresa, $empresa['nombre_empresa'])) {
                $cambio = gestaloCambiarVetadoHuesped($pdo, $idEmpresa, $idHuesped, $vetado === '1', $confirmacion['antes']);
                $mensaje = !$cambio ? 'No hay cambios que guardar.' : ($vetado === '1' ? 'El huésped quedó vetado.' : 'El huésped quedó permitido.');
                $_SESSION['gestalo_huesped_estado'][$idEmpresa] = $mensaje;
                $ruta = $desdeListado ? '../Listar/listar.php' : 'vetar.php';
                header('Location: ' . $ruta . '?' . http_build_query($parametrosListado), true, 303);
                exit;
            }
        } catch (InvalidArgumentException | DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo cambiar el estado del huésped: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo cambiar el estado del huésped.';
        }
    }
}

$huespedes = [];
if ($error === '') {
    try {
        $huespedes = gestaloListarHuespedes(getGestaloPDO(), $idEmpresa, $buscar, $documento);
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo listar huéspedes: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar los huéspedes.';
    }
}
if ($error !== '') $confirmacion['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vetar/Permitir huéspedes | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; } body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; }
        .contexto-empresa strong { font-size: 1.2em; } .filtros { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; align-items: end; }
        label { font-weight: 600; } input { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        button { padding: 11px 16px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .vetar { background: #b52b2b; } .permitir { background: #24743b; } .tabla-contenedor { margin-top: 18px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; } th, td { padding: 10px; border-bottom: 1px solid #dce4e8; text-align: left; }
        th { background: #f5f8fa; } .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; } .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .filtros { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/tablas.css">
    <script src="../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <h1>Vetar/Permitir huéspedes</h1>
    <p class="contexto-empresa">Cambiando estado de huéspedes de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Nombre<input name="buscar" type="search" maxlength="100" value="<?= $h($buscar) ?>"></label>
        <label>Documento<input name="documento" type="search" maxlength="30" value="<?= $h($documento) ?>"></label>
        <button type="submit">Actualizar huéspedes</button>
    </form>
    <div class="tabla-contenedor">
        <table>
            <thead><tr><th>Huésped</th><th>Documento</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($huespedes as $huesped): ?>
                <?php $vetado = (int) $huesped['vetado'] === 1; ?>
                <tr>
                    <td><?= $h(trim($huesped['apellidos'] . ', ' . $huesped['nombres'])) ?></td>
                    <td><?= $h($huesped['tipoDocumento'] . ' ' . $huesped['numeroDocumento']) ?></td>
                    <td><?= $vetado ? 'Vetado' : 'Permitido' ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
                            <input type="hidden" name="idHuesped" value="<?= $h($huesped['idHuesped']) ?>">
                            <input type="hidden" name="vetado" value="<?= $vetado ? '0' : '1' ?>">
                            <button type="submit" class="<?= $vetado ? 'permitir' : 'vetar' ?>"><?= $vetado ? 'Permitir' : 'Vetar' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$huespedes): ?><tr><td colspan="4">No hay huéspedes que coincidan con los filtros.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
</body>
</html>
