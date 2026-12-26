<?php
function gestaloLeerDecision(string $accion, int $idEmpresa, string $csrf): array
{
    $estado = ['aceptada' => false, 'cancelada' => false, 'confirmacionOmitida' => false,
        'pendiente' => null, 'error' => '', 'sinCambios' => false];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST'
        || (!isset($_POST['gestalo_decision']) && !isset($_POST['gestalo_token']))) {
        return $estado;
    }
    $rechazar = static function (int $codigo, string $mensaje) use ($estado): array {
        http_response_code($codigo);
        error_log('GESTALO: confirmación rechazada: ' . $mensaje);
        return array_replace($estado, ['error' => $mensaje]);
    };
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        return $rechazar(403, 'Solicitud no válida. Recarga la página e inténtalo de nuevo.');
    }
    if (array_diff(array_keys($_POST), ['empresa', 'csrf', 'gestalo_token', 'gestalo_decision', 'accion'])
        || !in_array($_POST['gestalo_decision'] ?? null, ['aceptar', 'cancelar'], true)
        || !is_string($_POST['gestalo_token'] ?? null)
        || !preg_match('/\A[a-f0-9]{64}\z/', $_POST['gestalo_token'])) {
        return $rechazar(400, 'La decisión o los datos de confirmación fueron alterados.');
    }
    $token = $_POST['gestalo_token'];
    $registro = $_SESSION['gestalo_confirmaciones'][$token] ?? null;
    if (!is_array($registro) || $registro['accion'] !== $accion || $registro['empresa'] !== $idEmpresa) {
        return $rechazar(409, 'Esta confirmación no corresponde a la acción o ya fue utilizada.');
    }
    unset($_SESSION['gestalo_confirmaciones'][$token]);
    if ($registro['expira'] < time()) {
        return $rechazar(410, 'La confirmación expiró. Solicita nuevamente la acción.');
    }
    $decision = $_POST['gestalo_decision'];
    $_POST = $registro['datos'] + ['empresa' => (string) $idEmpresa, 'csrf' => $csrf];
    $estado['aceptada'] = $decision === 'aceptar';
    $estado['cancelada'] = $decision === 'cancelar';
    $estado['datos'] = $registro['datos'];
    $estado['antes'] = $registro['antes'];
    $estado['detalles'] = $registro['detalles'];
    return $estado;
}
