<?php
declare(strict_types=1);

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Turnos/turnos.php');
$inicio = strpos($fuente, '<label>Personal<select name="idPersonal" required>', strpos($fuente, '<summary>Actualizar turno</summary>'));
$fin = strpos($fuente, '</select></label>', strpos($fuente, '<label>Alojamiento<select name="idAlojamiento">', $inicio));
if ($inicio === false || $fin === false) {
    throw new RuntimeException('No se encontraron los selectores del turno.');
}
$plantilla = substr($fuente, $inicio, $fin + strlen('</select></label>') - $inicio);
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$personal = [['idPersonal' => 1, 'nombres' => 'Ana', 'apellidos' => 'Prueba']];
$alojamientos = [['idAlojamiento' => 2, 'nombreAlojamiento' => 'Habitación']];

foreach ([
    ['turno' => ['idPersonal' => '1', 'idAlojamiento' => '2'], 'personal' => '1', 'alojamiento' => '2'],
    ['turno' => ['idPersonal' => '3', 'idAlojamiento' => '4'], 'personal' => '', 'alojamiento' => '4'],
    ['turno' => ['idPersonal' => '1', 'idAlojamiento' => null], 'personal' => '1', 'alojamiento' => ''],
] as $caso) {
    $turno = $caso['turno'];
    ob_start();
    eval('?>' . $plantilla);
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $documento->loadHTML('<?xml encoding="UTF-8"><form>' . $html . '</form>', LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($documento);
    foreach (['idPersonal' => 'personal', 'idAlojamiento' => 'alojamiento'] as $nombre => $clave) {
        $seleccionada = $xpath->query('//select[@name="' . $nombre . '"]/option[@selected]')->item(0);
        $valor = $seleccionada ? $seleccionada->getAttribute('value')
            : $xpath->query('//select[@name="' . $nombre . '"]/option')->item(0)->getAttribute('value');
        if ($valor !== $caso[$clave]) {
            throw new RuntimeException('El selector cambió una asignación sin elegirla explícitamente.');
        }
    }
    if ($caso['personal'] === ''
        && $xpath->query('//select[@name="idPersonal" and @required]/option[@selected and @disabled and @value=""]')->length !== 1) {
        throw new RuntimeException('El turno debe exigir seleccionar personal disponible.');
    }
}
echo "Selectores de turnos validados con datos simulados. Sin BD.\n";
