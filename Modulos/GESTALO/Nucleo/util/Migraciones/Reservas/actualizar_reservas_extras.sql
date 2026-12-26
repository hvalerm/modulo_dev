-- Instalacion unica para bases existentes, despues de actualizar_estancias_noches.sql.
-- Revisar y respaldar tablas, vistas, disparadores, permisos y DEFINER antes
-- de ejecutar; detener escrituras. El DDL de MySQL no es atomico.
-- No ejecutar sobre una instalacion nueva creada con gestalo_prod.sql.

CREATE TABLE estancias_cargos_extra (
    idCargoExtra INT NOT NULL AUTO_INCREMENT,
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    importeNoche DECIMAL(13,2) NOT NULL,
    descripcion VARCHAR(255) NULL,
    PRIMARY KEY (idCargoExtra),
    UNIQUE KEY uq_cargos_extra_reserva (idEmpresa, idEstancia, idCargoExtra),
    CONSTRAINT fk_cargos_extra_estancias FOREIGN KEY (idEmpresa, idEstancia)
        REFERENCES estancias (idEmpresa, idEstancia) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cargos_extra_importe CHECK (importeNoche > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cargos_extra_noches (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    idCargoExtra INT NOT NULL,
    fecha DATE NOT NULL,
    PRIMARY KEY (idEmpresa, idEstancia, idCargoExtra, fecha),
    CONSTRAINT fk_cargos_noches_cargo FOREIGN KEY (idEmpresa, idEstancia, idCargoExtra)
        REFERENCES estancias_cargos_extra (idEmpresa, idEstancia, idCargoExtra) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cargos_noches_noches FOREIGN KEY (idEmpresa, idEstancia, fecha)
        REFERENCES estancias_noches (idEmpresa, idEstancia, fecha) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TRIGGER trg_estancias_cargos_extra_insert
AFTER INSERT ON estancias_cargos_extra FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias_cargos_extra', 'INSERT', NULL, JSON_OBJECT('idEstancia', NEW.idEstancia, 'idCargoExtra', NEW.idCargoExtra, 'importeNoche', NEW.importeNoche, 'descripcion', NEW.descripcion));

CREATE TRIGGER trg_estancias_cargos_extra_update
AFTER UPDATE ON estancias_cargos_extra FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias_cargos_extra', 'UPDATE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'idCargoExtra', OLD.idCargoExtra, 'importeNoche', OLD.importeNoche, 'descripcion', OLD.descripcion), JSON_OBJECT('idEstancia', NEW.idEstancia, 'idCargoExtra', NEW.idCargoExtra, 'importeNoche', NEW.importeNoche, 'descripcion', NEW.descripcion));

CREATE TRIGGER trg_estancias_cargos_extra_delete
AFTER DELETE ON estancias_cargos_extra FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'estancias_cargos_extra', 'DELETE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'idCargoExtra', OLD.idCargoExtra, 'importeNoche', OLD.importeNoche, 'descripcion', OLD.descripcion), NULL);

CREATE TRIGGER trg_estancias_cargos_extra_noches_insert
AFTER INSERT ON estancias_cargos_extra_noches FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias_cargos_extra_noches', 'INSERT', NULL, JSON_OBJECT('idEstancia', NEW.idEstancia, 'idCargoExtra', NEW.idCargoExtra, 'fecha', NEW.fecha));

CREATE TRIGGER trg_estancias_cargos_extra_noches_update
AFTER UPDATE ON estancias_cargos_extra_noches FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias_cargos_extra_noches', 'UPDATE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'idCargoExtra', OLD.idCargoExtra, 'fecha', OLD.fecha), JSON_OBJECT('idEstancia', NEW.idEstancia, 'idCargoExtra', NEW.idCargoExtra, 'fecha', NEW.fecha));

CREATE TRIGGER trg_estancias_cargos_extra_noches_delete
AFTER DELETE ON estancias_cargos_extra_noches FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'estancias_cargos_extra_noches', 'DELETE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'idCargoExtra', OLD.idCargoExtra, 'fecha', OLD.fecha), NULL);

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_acompanantes AS
SELECT idEmpresa, idEstancia, idHuesped FROM estancias_acompanantes;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_cargos_extra AS
SELECT idCargoExtra, idEmpresa, idEstancia, importeNoche, descripcion FROM estancias_cargos_extra;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_cargos_extra_noches AS
SELECT idEmpresa, idEstancia, idCargoExtra, fecha FROM estancias_cargos_extra_noches;
