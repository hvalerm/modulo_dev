<?php
declare(strict_types=1);

require_once __DIR__ . '/../Complementos/util/Seguridad/verificar.php';
require_once __DIR__ . '/../Complementos/util/Seguridad/modulos.php';

$empresas = [
    ['id_empresa' => 4, 'nombre_empresa' => 'Empresa válida'],
    ['id_empresa' => 9, 'nombre_empresa' => 'Otra empresa válida'],
];
guardarEmpresasSesionValidada(12, $empresas);

$pdo = new class extends PDO {
    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('La lista validada no debe volver a consultar la base de datos.');
    }
};

if (empresasHabilitadasParaModulo($pdo, 12) !== $empresas) {
    throw new RuntimeException('El módulo debe reutilizar la lista habilitada validada en la solicitud.');
}
if (empresasSesionValidada(99) !== null) {
    throw new RuntimeException('El contexto validado no debe compartirse entre cuentas.');
}

limpiarEmpresasSesionValidada();
if (empresasSesionValidada(12) !== null) {
    throw new RuntimeException('El contexto de empresas debe poder limpiarse al validar otra sesión.');
}
try {
    empresasHabilitadasParaModulo($pdo, 12);
    throw new RuntimeException('Sin contexto validado se debe consultar la lista de empresas.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'La lista validada no debe volver a consultar la base de datos.') {
        throw $e;
    }
}

echo "Contexto de empresas: reutilización por solicitud y aislamiento correctos. Sin BD.\n";
