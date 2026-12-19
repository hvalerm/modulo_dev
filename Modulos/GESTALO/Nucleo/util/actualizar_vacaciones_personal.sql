-- Ejecutar una vez en una base GESTALO existente para agregar vacaciones.
-- Este script crea la tabla, sus indices y la vista de interfaz.
-- Antes de ejecutar, crear respaldo y detener escrituras.

CREATE TABLE IF NOT EXISTS personal_vacaciones (
    idVacacion INT NOT NULL AUTO_INCREMENT,
    idEmpresa INT NOT NULL,
    idPersonal INT NOT NULL,
    fechaInicio DATE NOT NULL,
    fechaFin DATE NOT NULL,
    motivo VARCHAR(500) NULL,
    estado ENUM('pendiente', 'aprobada', 'rechazada', 'anulada', 'finalizada') NOT NULL DEFAULT 'pendiente',
    comentarioRevision VARCHAR(500) NULL,
    fechaRevision DATETIME(6) NULL,
    eliminado BOOLEAN NOT NULL DEFAULT 0,
    fechaEliminacion DATETIME(6) NULL,
    PRIMARY KEY (idVacacion),
    KEY idx_personal_vacaciones_personal_fecha (idEmpresa, idPersonal, fechaInicio, fechaFin),
    KEY idx_personal_vacaciones_purga (eliminado, fechaEliminacion),
    UNIQUE KEY uq_personal_vacaciones_empresa_id (idEmpresa, idVacacion),
    CONSTRAINT chk_personal_vacaciones_fechas CHECK (fechaFin >= fechaInicio),
    CONSTRAINT fk_personal_vacaciones_personal FOREIGN KEY (idEmpresa, idPersonal)
        REFERENCES personal (idEmpresa, idPersonal) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_vacaciones AS
SELECT idVacacion, idEmpresa, idPersonal, fechaInicio, fechaFin, motivo, estado,
       comentarioRevision, fechaRevision, eliminado, fechaEliminacion
FROM personal_vacaciones;

CREATE TRIGGER trg_personal_vacaciones_fecha_eliminacion_insert
BEFORE INSERT ON personal_vacaciones FOR EACH ROW
SET NEW.fechaEliminacion = IF(NEW.eliminado = 1, UTC_TIMESTAMP(6), NULL);

CREATE TRIGGER trg_personal_vacaciones_fecha_eliminacion_update
BEFORE UPDATE ON personal_vacaciones FOR EACH ROW
SET NEW.fechaEliminacion = CASE
    WHEN NEW.eliminado = 0 THEN NULL
    WHEN OLD.eliminado = 0 OR OLD.fechaEliminacion IS NULL THEN UTC_TIMESTAMP(6)
    ELSE OLD.fechaEliminacion
END;

CREATE TRIGGER trg_personal_vacaciones_insert
AFTER INSERT ON personal_vacaciones FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_vacaciones', 'INSERT', NULL, JSON_OBJECT('idVacacion', NEW.idVacacion, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal, 'fechaInicio', NEW.fechaInicio, 'fechaFin', NEW.fechaFin, 'motivo', NEW.motivo, 'estado', NEW.estado, 'comentarioRevision', NEW.comentarioRevision, 'fechaRevision', NEW.fechaRevision, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

CREATE TRIGGER trg_personal_vacaciones_update
AFTER UPDATE ON personal_vacaciones FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_vacaciones', 'UPDATE', JSON_OBJECT('idVacacion', OLD.idVacacion, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal, 'fechaInicio', OLD.fechaInicio, 'fechaFin', OLD.fechaFin, 'motivo', OLD.motivo, 'estado', OLD.estado, 'comentarioRevision', OLD.comentarioRevision, 'fechaRevision', OLD.fechaRevision, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), JSON_OBJECT('idVacacion', NEW.idVacacion, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal, 'fechaInicio', NEW.fechaInicio, 'fechaFin', NEW.fechaFin, 'motivo', NEW.motivo, 'estado', NEW.estado, 'comentarioRevision', NEW.comentarioRevision, 'fechaRevision', NEW.fechaRevision, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

CREATE TRIGGER trg_personal_vacaciones_delete
AFTER DELETE ON personal_vacaciones FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'personal_vacaciones', 'DELETE', JSON_OBJECT('idVacacion', OLD.idVacacion, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal, 'fechaInicio', OLD.fechaInicio, 'fechaFin', OLD.fechaFin, 'motivo', OLD.motivo, 'estado', OLD.estado, 'comentarioRevision', OLD.comentarioRevision, 'fechaRevision', OLD.fechaRevision, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), NULL);
