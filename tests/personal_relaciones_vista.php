<?php
declare(strict_types=1);

$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$idEmpresa = 1;
$csrf = 'token';
$turnos = [
    ['idTurno' => '1', 'idPersonal' => '3', 'idAlojamiento' => '4', 'nombres' => null, 'apellidos' => null,
        'nombreAlojamiento' => null, 'inicio' => '2026-12-20 08:00:00', 'fin' => '2026-12-20 12:00:00',
        'estado' => 'completado', 'eliminado' => 0, 'tieneFalta' => 0],
    ['idTurno' => '2', 'idPersonal' => '1', 'idAlojamiento' => null, 'nombres' => 'Ana', 'apellidos' => 'Prueba',
        'nombreAlojamiento' => null, 'inicio' => '2026-12-21 08:00:00', 'fin' => '2026-12-21 12:00:00',
        'estado' => 'completado', 'eliminado' => 0, 'tieneFalta' => 0],
];
$vacaciones = [
    ['nombres' => null, 'apellidos' => null, 'fechaInicio' => '2026-12-20', 'fechaFin' => '2026-12-21',
        'motivo' => '', 'estado' => 'finalizada', 'eliminado' => 0, 'comentarioRevision' => ''],
];
$faltas = [
    ['idFalta' => '1', 'nombres' => null, 'apellidos' => null, 'fechaInicio' => '2026-12-20',
        'fechaFin' => '2026-12-21', 'motivo' => '', 'eliminado' => 0],
];
foreach (['Turnos' => ['turnos', 2], 'Vacaciones' => ['vacaciones', 1], 'Faltas' => ['faltas', 1]] as $carpeta => [$archivo, $cantidad]) {
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/' . $carpeta . '/' . $archivo . '.php');
    $inicio = strpos($fuente, '<tbody>');
    $fin = strpos($fuente, '</tbody>', $inicio);
    if ($inicio === false || $fin === false) throw new RuntimeException('No se encontró el listado de ' . $archivo . '.');
    ob_start();
    eval('?>' . substr($fuente, $inicio, $fin + strlen('</tbody>') - $inicio));
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $documento->loadHTML('<?xml encoding="UTF-8"><table>' . $html . '</table>', LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($documento);
    if ($xpath->query('//tr')->length !== $cantidad
        || !str_contains($xpath->query('//tr[1]/td[1]')->item(0)->textContent, 'Personal no disponible')) {
        throw new RuntimeException('El listado debe conservar el registro y señalar el personal no disponible.');
    }
    if ($carpeta === 'Turnos'
        && (trim($xpath->query('//tr[1]/td[2]')->item(0)->textContent) !== 'Alojamiento no disponible'
            || trim($xpath->query('//tr[2]/td[2]')->item(0)->textContent) !== 'General'
            || trim($xpath->query('//tr[2]/td[1]')->item(0)->textContent) !== 'Ana Prueba')) {
        throw new RuntimeException('El listado debe distinguir relaciones no disponibles de turnos generales.');
    }
}
echo "Relaciones no disponibles validadas con datos simulados. Sin BD.\n";
