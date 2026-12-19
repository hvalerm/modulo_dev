-- Migracion aditiva para instalaciones GESTALO existentes.
-- Ejecutar una sola vez, con respaldo y las escrituras detenidas.
-- Verificar previamente tablas, vistas, permisos y DEFINER; el DDL no es atomico.
SET time_zone = '+00:00';

CREATE TABLE compras_eventos (
    idEvento BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idEmpresa INT NOT NULL,
    idCompra BIGINT UNSIGNED NOT NULL,
    idCuentaActor INT NOT NULL,
    tipoEvento ENUM('creada', 'editada', 'ordenada', 'recepcion', 'cancelada') NOT NULL,
    fechaEvento DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (idEvento),
    KEY idx_compras_eventos_compra_fecha (idEmpresa, idCompra, fechaEvento),
    CONSTRAINT fk_compras_eventos_compra FOREIGN KEY (idEmpresa, idCompra)
        REFERENCES compras (idEmpresa, idCompra)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_compras_eventos_actor FOREIGN KEY (idEmpresa, idCuentaActor)
        REFERENCES empresas.empresas_cuentas (idEmpresa, idCuenta)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cuentas AS
SELECT ec.idEmpresa, c.idCuenta, c.nombreCuenta, c.correoCuenta
FROM empresas.empresas_cuentas AS ec
INNER JOIN empresas.cuentas AS c ON c.idCuenta = ec.idCuenta;

CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_compras_eventos AS
SELECT idEvento, idEmpresa, idCompra, idCuentaActor, tipoEvento, fechaEvento
FROM compras_eventos;
