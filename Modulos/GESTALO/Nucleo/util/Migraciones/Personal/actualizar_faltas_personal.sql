-- Preparacion autorizada: NO ejecutada.
-- Aplicar una sola vez, antes de desplegar Personal > Faltas.
-- Cuenta de aplicacion: conceder SELECT, INSERT y UPDATE sobre la vista nueva.
USE gestalo_prod;

CREATE TABLE personal_faltas (
    idFalta INT NOT NULL AUTO_INCREMENT,
    idEmpresa INT NOT NULL,
    idPersonal INT NOT NULL,
    fechaInicio DATE NOT NULL,
    fechaFin DATE NOT NULL,
    motivo VARCHAR(500) NOT NULL DEFAULT '',
    eliminado BOOLEAN NOT NULL DEFAULT 0,
    fechaEliminacion DATETIME(6) DEFAULT NULL,
    PRIMARY KEY (idFalta),
    KEY idx_personal_faltas_periodo (idEmpresa, idPersonal, eliminado, fechaInicio, fechaFin),
    CONSTRAINT chk_personal_faltas_periodo CHECK (fechaFin >= fechaInicio),
    CONSTRAINT fk_personal_faltas_personal FOREIGN KEY (idEmpresa, idPersonal)
        REFERENCES personal (idEmpresa, idPersonal) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_faltas AS
SELECT idFalta, idEmpresa, idPersonal, fechaInicio, fechaFin, motivo, eliminado, fechaEliminacion
FROM personal_faltas;

CREATE TRIGGER trg_personal_faltas_fecha_eliminacion_insert
BEFORE INSERT ON personal_faltas FOR EACH ROW
SET NEW.fechaEliminacion = IF(NEW.eliminado = 1, UTC_TIMESTAMP(6), NULL);

CREATE TRIGGER trg_personal_faltas_fecha_eliminacion_update
BEFORE UPDATE ON personal_faltas FOR EACH ROW
SET NEW.fechaEliminacion = CASE
    WHEN NEW.eliminado = 0 THEN NULL
    WHEN OLD.eliminado = 0 OR OLD.fechaEliminacion IS NULL THEN UTC_TIMESTAMP(6)
    ELSE OLD.fechaEliminacion
END;

CREATE TRIGGER trg_personal_faltas_insert
AFTER INSERT ON personal_faltas FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_faltas', 'INSERT', NULL, JSON_OBJECT('idFalta', NEW.idFalta, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal, 'fechaInicio', NEW.fechaInicio, 'fechaFin', NEW.fechaFin, 'motivo', NEW.motivo, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

CREATE TRIGGER trg_personal_faltas_update
AFTER UPDATE ON personal_faltas FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_faltas', 'UPDATE', JSON_OBJECT('idFalta', OLD.idFalta, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal, 'fechaInicio', OLD.fechaInicio, 'fechaFin', OLD.fechaFin, 'motivo', OLD.motivo, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), JSON_OBJECT('idFalta', NEW.idFalta, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal, 'fechaInicio', NEW.fechaInicio, 'fechaFin', NEW.fechaFin, 'motivo', NEW.motivo, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

CREATE TRIGGER trg_personal_faltas_delete
AFTER DELETE ON personal_faltas FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'personal_faltas', 'DELETE', JSON_OBJECT('idFalta', OLD.idFalta, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal, 'fechaInicio', OLD.fechaInicio, 'fechaFin', OLD.fechaFin, 'motivo', OLD.motivo, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), NULL);
