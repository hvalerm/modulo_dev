<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Personal/Acceso/personal_acceso.php';

function comprobarPreferenciaAcceso(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

class PdoPreferenciaAccesoPrueba extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($query === 'CALL sp_gestalo_guardar_vigencia_enlace_personal(?, ?)') {
            $query = 'INSERT INTO configuracion_empresa (idEmpresa, vigenciaEnlacePersonal)
                      VALUES (?, ?)
                      ON CONFLICT(idEmpresa) DO UPDATE
                      SET vigenciaEnlacePersonal = excluded.vigenciaEnlacePersonal';
        }
        return parent::prepare($query, $options);
    }
}

$pdo = new PdoPreferenciaAccesoPrueba('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec('CREATE TABLE configuracion_empresa (idEmpresa INTEGER PRIMARY KEY, vigenciaEnlacePersonal INTEGER NOT NULL DEFAULT 48)');
$pdo->exec(
    'CREATE VIEW vw_gestalo_vigencia_enlace_personal AS
     SELECT idEmpresa, vigenciaEnlacePersonal FROM configuracion_empresa'
);

comprobarPreferenciaAcceso(
    gestaloVigenciaEnlacePersonal($pdo, 1) === 48,
    'Una empresa sin fila de configuración debe usar la vigencia predeterminada.'
);
gestaloGuardarVigenciaEnlacePersonal($pdo, 1, 72);
comprobarPreferenciaAcceso(
    gestaloVigenciaEnlacePersonal($pdo, 1) === 72,
    'La vigencia guardada no se lee desde la vista.'
);
gestaloGuardarVigenciaEnlacePersonal($pdo, 1, 168);
comprobarPreferenciaAcceso(
    gestaloVigenciaEnlacePersonal($pdo, 1) === 168,
    'No se actualiza la vigencia existente.'
);

try {
    gestaloGuardarVigenciaEnlacePersonal($pdo, 1, 36);
    throw new RuntimeException('Se aceptó una vigencia fuera de las opciones permitidas.');
} catch (InvalidArgumentException) {
}

echo "Pruebas de preferencias de acceso personal: correctas.\n";
