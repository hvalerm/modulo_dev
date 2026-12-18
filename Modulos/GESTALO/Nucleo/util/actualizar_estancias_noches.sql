-- Ejecutar una sola vez en la base GESTALO, tras respaldo y revision.
-- Requiere estancias y su clave unica (idEmpresa, idEstancia), y la migracion
-- actualizar_reservas_importes.sql. Detener escrituras durante la migracion.
-- El DDL no es atomico. Revisar el DEFINER y conceder SELECT, INSERT y DELETE
-- sobre la vista a la cuenta de aplicacion, no sobre la tabla directamente.
CREATE TABLE estancias_noches (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    fecha DATE NOT NULL,
    precioNoche DECIMAL(13,2) NOT NULL,
    PRIMARY KEY (idEmpresa, idEstancia, fecha),
    CONSTRAINT fk_noches_estancias FOREIGN KEY (idEmpresa, idEstancia)
        REFERENCES estancias (idEmpresa, idEstancia) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_noches_precio CHECK (precioNoche >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_noches AS
SELECT idEmpresa, idEstancia, fecha, precioNoche
FROM estancias_noches;

CREATE TRIGGER trg_estancias_noches_insert
AFTER INSERT ON estancias_noches FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias_noches', 'INSERT', NULL, JSON_OBJECT('idEstancia', NEW.idEstancia, 'fecha', NEW.fecha, 'precioNoche', NEW.precioNoche));

CREATE TRIGGER trg_estancias_noches_update
AFTER UPDATE ON estancias_noches FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias_noches', 'UPDATE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'fecha', OLD.fecha, 'precioNoche', OLD.precioNoche), JSON_OBJECT('idEstancia', NEW.idEstancia, 'fecha', NEW.fecha, 'precioNoche', NEW.precioNoche));

CREATE TRIGGER trg_estancias_noches_delete
AFTER DELETE ON estancias_noches FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'estancias_noches', 'DELETE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'fecha', OLD.fecha, 'precioNoche', OLD.precioNoche), NULL);
