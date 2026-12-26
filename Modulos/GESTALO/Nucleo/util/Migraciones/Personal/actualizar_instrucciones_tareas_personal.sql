-- Migracion puntual para instalaciones existentes de GESTALO.
-- Requiere MySQL 8.4 e InnoDB. No modifica ni reconstruye tareas existentes.
-- No ejecutar hasta contar con autorizacion, respaldo y revision del esquema.
-- DDL no atomico: comparar los objetos tras cualquier fallo antes de reparar.
-- Ejecutar despues de actualizar_tareas_personal.sql y, si aplica,
-- actualizar_titulo_tareas_personal.sql. No repetir estos objetos desde
-- interfaces.sql una vez creados por esta migracion.
-- Requiere ALTER, CREATE, REFERENCES y CREATE VIEW; el DEFINER necesita
-- SELECT en personal_tarea y personal_tarea_instrucciones.

ALTER TABLE personal_tarea
    ADD UNIQUE KEY uq_personal_tarea_empresa_tarea (idEmpresa, idTarea);

CREATE TABLE personal_tarea_instrucciones (
    idInstruccion INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idEmpresa INT NOT NULL,
    idTarea INT NOT NULL,
    orden INT UNSIGNED NOT NULL,
    descripcion VARCHAR(500) NOT NULL,
    estado BOOLEAN NOT NULL DEFAULT 0,
    PRIMARY KEY (idInstruccion),
    UNIQUE KEY uq_personal_tarea_instruccion_orden (idEmpresa, idTarea, orden),
    CONSTRAINT fk_personal_tarea_instrucciones_tarea
        FOREIGN KEY (idEmpresa, idTarea)
        REFERENCES personal_tarea (idEmpresa, idTarea)
        ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT chk_personal_tarea_instruccion_datos CHECK (
        orden > 0 AND CHAR_LENGTH(TRIM(descripcion)) > 0 AND estado IN (0, 1)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea_instrucciones AS
SELECT idInstruccion, idEmpresa, idTarea, orden, descripcion, estado
FROM personal_tarea_instrucciones;
