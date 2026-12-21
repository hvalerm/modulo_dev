<?php
require_once __DIR__ . '/../../Nucleo/util/personal_acceso.php';
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';

gestaloIniciarSesionPersonal();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}
if (isset($_SESSION['idPersonal'])
    && (!is_string($_POST['csrf'] ?? null) || !is_string($_SESSION['csrf'] ?? null)
        || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
    http_response_code(403);
    exit('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
}
$idEmpresa = filter_var($_SESSION['idEmpresa'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
gestaloCerrarSesionPersonal();
header('Location: acceso.php' . ($idEmpresa === false || $idEmpresa === null ? '' : '?' . http_build_query(['empresa' => $idEmpresa])), true, 303);
exit;
