-- Migracion puntual para instalaciones existentes de GESTALO.
-- No ejecutar sobre una base activa sin autorizacion explicita, respaldo y
-- ventana de mantenimiento. Detener las escrituras mientras se instala.
-- Revisar previamente las definiciones de tabla, vistas, triggers y evento.
-- Capturar SHOW CREATE EVENT y preservar su DEFINER, estado ENABLED/DISABLED,
-- frecuencia y fecha STARTS; ALTER EVENT modifica solo el cuerpo DO.
-- Ejecutar una sola vez; no usar este archivo como prueba de equivalencia.
-- La primera vinculacion NULL -> inmueble es explicita y puede asociar el
-- inventario, compras e historial existentes a ese inmueble. No se asignan
-- vinculos automaticamente ni se reescriben unidades o movimientos.
-- MySQL confirma implicitamente DDL: si falla, inventariar lo aplicado y
-- recuperar desde el respaldo; no volver a ejecutar a ciegas.
--
-- Requiere MySQL 8.4 y permisos ALTER, REFERENCES sobre inmuebles,
-- CREATE TRIGGER, EVENT/ALTER EVENT y CREATE/ALTER VIEW. Verificar el estado
-- de event_scheduler antes del despliegue. El DEFINER de los triggers necesita
-- SELECT sobre almacenes, inmuebles, unidades_inventario, compras y
-- movimientos_inventario, y UPDATE sobre almacenes. Las vistas deben conservar
-- el DEFINER aprobado y este necesita SELECT sobre las tablas subyacentes.
-- Conceder SELECT sobre vw_gestalo_ubicaciones_inventario.
-- Mantener las escrituras de almacenes/unidades/compras/movimientos solo por
-- sus vistas autorizadas; no conceder acceso directo a tablas.
--
-- Locking de la aplicacion: dentro de la misma transaccion bloquear empresa,
-- almacenes e inmuebles afectados en orden estable; revalidar eliminacion,
-- habilitacion propia del almacen y destino antes de cambiar unidades y
-- registrar un movimiento. Inmueble deshabilitado admite entradas y salidas.
-- Inmueble eliminado bloquea entradas y permite salidas. Traslados hacia o
-- desde almacenes deshabilitados son permitidos; recepcion de compra en un
-- almacen deshabilitado continua bloqueada.

ALTER TABLE almacenes
    ADD COLUMN idInmueble INT NULL AFTER idEmpresa,
    ADD UNIQUE KEY uq_almacenes_empresa_inmueble (idEmpresa, idInmueble),
    ADD CONSTRAINT fk_almacenes_inmueble FOREIGN KEY (idEmpresa, idInmueble)
        REFERENCES inmuebles (idEmpresa, idInmueble)
        ON DELETE RESTRICT ON UPDATE RESTRICT;

DELIMITER $$
CREATE TRIGGER trg_almacenes_vinculo_insert
BEFORE INSERT ON almacenes FOR EACH ROW
BEGIN
    IF NEW.idInmueble IS NOT NULL THEN
        SET NEW.nombreAlmacen = (
            SELECT i.nombreInmueble
            FROM inmuebles AS i
            WHERE i.idEmpresa = NEW.idEmpresa
              AND i.idInmueble = NEW.idInmueble
        );
    END IF;
END$$

CREATE TRIGGER trg_almacenes_vinculo_update
BEFORE UPDATE ON almacenes FOR EACH ROW
BEGIN
    DECLARE v_tieneReferencias BOOLEAN DEFAULT 0;

    IF NOT (OLD.idInmueble <=> NEW.idInmueble)
       AND NOT (OLD.idInmueble IS NULL AND NEW.idInmueble IS NOT NULL) THEN
        SELECT
            EXISTS (
                SELECT 1 FROM unidades_inventario AS u
                WHERE u.idEmpresa = OLD.idEmpresa AND u.idAlmacen = OLD.idAlmacen
            )
            OR EXISTS (
                SELECT 1 FROM compras AS c
                WHERE c.idEmpresa = OLD.idEmpresa AND c.idAlmacenDestino = OLD.idAlmacen
            )
            OR EXISTS (
                SELECT 1 FROM movimientos_inventario AS m
                WHERE m.idEmpresa = OLD.idEmpresa
                  AND (m.idAlmacenOrigen = OLD.idAlmacen
                       OR m.idAlmacenDestino = OLD.idAlmacen)
            )
        INTO v_tieneReferencias;

        IF v_tieneReferencias = 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se puede cambiar la asociacion del almacen porque tiene unidades, compras o historial.';
        END IF;
    END IF;

    IF NEW.idInmueble IS NOT NULL THEN
        SET NEW.nombreAlmacen = (
            SELECT i.nombreInmueble
            FROM inmuebles AS i
            WHERE i.idEmpresa = NEW.idEmpresa
              AND i.idInmueble = NEW.idInmueble
        );
    END IF;
END$$

CREATE TRIGGER trg_inmuebles_nombre_almacen_update
AFTER UPDATE ON inmuebles FOR EACH ROW
BEGIN
    IF NOT (OLD.nombreInmueble <=> NEW.nombreInmueble) THEN
        UPDATE almacenes
        SET nombreAlmacen = NEW.nombreInmueble
        WHERE idEmpresa = NEW.idEmpresa
          AND idInmueble = NEW.idInmueble;
    END IF;
END$$

CREATE TRIGGER trg_unidades_inmueble_eliminado_insert
BEFORE INSERT ON unidades_inventario FOR EACH ROW
BEGIN
    DECLARE v_idInmueble INT DEFAULT NULL;
    DECLARE v_eliminado BOOLEAN DEFAULT NULL;
    DECLARE v_almacenHabilitado BOOLEAN DEFAULT NULL;

    IF NEW.idAlmacen IS NOT NULL THEN
        SELECT MAX(a.idInmueble) INTO v_idInmueble
        FROM almacenes AS a
        WHERE a.idEmpresa = NEW.idEmpresa AND a.idAlmacen = NEW.idAlmacen;
        IF NEW.idDetalleCompra IS NOT NULL THEN
            SELECT MAX(a.habilitado) INTO v_almacenHabilitado
            FROM almacenes AS a
            WHERE a.idEmpresa = NEW.idEmpresa AND a.idAlmacen = NEW.idAlmacen;
            IF v_almacenHabilitado = 0 THEN
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'No se pueden recibir compras en un almacen deshabilitado.';
            END IF;
        END IF;
    ELSE
        SET v_idInmueble = NEW.idInmueble;
    END IF;

    IF v_idInmueble IS NOT NULL THEN
        SELECT MAX(i.eliminado) INTO v_eliminado
        FROM inmuebles AS i
        WHERE i.idEmpresa = NEW.idEmpresa AND i.idInmueble = v_idInmueble;

        IF v_eliminado = 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se permiten entradas a una ubicacion cuyo inmueble esta eliminado.';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_unidades_inmueble_eliminado_update
BEFORE UPDATE ON unidades_inventario FOR EACH ROW
BEGIN
    DECLARE v_idInmuebleAnterior INT DEFAULT NULL;
    DECLARE v_idInmuebleNuevo INT DEFAULT NULL;
    DECLARE v_eliminado BOOLEAN DEFAULT NULL;

    IF OLD.idAlmacen IS NOT NULL THEN
        SELECT MAX(a.idInmueble) INTO v_idInmuebleAnterior
        FROM almacenes AS a
        WHERE a.idEmpresa = OLD.idEmpresa AND a.idAlmacen = OLD.idAlmacen;
    ELSE
        SET v_idInmuebleAnterior = OLD.idInmueble;
    END IF;

    IF NEW.idAlmacen IS NOT NULL THEN
        SELECT MAX(a.idInmueble) INTO v_idInmuebleNuevo
        FROM almacenes AS a
        WHERE a.idEmpresa = NEW.idEmpresa AND a.idAlmacen = NEW.idAlmacen;
    ELSE
        SET v_idInmuebleNuevo = NEW.idInmueble;
    END IF;

    IF v_idInmuebleNuevo IS NOT NULL THEN
        SELECT MAX(i.eliminado) INTO v_eliminado
        FROM inmuebles AS i
        WHERE i.idEmpresa = NEW.idEmpresa AND i.idInmueble = v_idInmuebleNuevo;

        IF v_eliminado = 1
           AND NOT (v_idInmuebleAnterior <=> v_idInmuebleNuevo) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se permiten entradas a una ubicacion cuyo inmueble esta eliminado.';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_movimientos_ubicacion_equivalente
BEFORE INSERT ON movimientos_inventario FOR EACH ROW
BEGIN
    DECLARE v_tipoOrigen VARCHAR(10) DEFAULT NULL;
    DECLARE v_tipoDestino VARCHAR(10) DEFAULT NULL;
    DECLARE v_idOrigen INT DEFAULT NULL;
    DECLARE v_idDestino INT DEFAULT NULL;
    DECLARE v_inmuebleAlmacen INT DEFAULT NULL;

    IF NEW.tipoMovimiento IN ('traslado', 'asignacion_inmueble') THEN
        IF NEW.idAlmacenOrigen IS NOT NULL THEN
            SELECT MAX(a.idInmueble) INTO v_inmuebleAlmacen
            FROM almacenes AS a
            WHERE a.idEmpresa = NEW.idEmpresa AND a.idAlmacen = NEW.idAlmacenOrigen;
            SET v_tipoOrigen = IF(v_inmuebleAlmacen IS NULL, 'almacen', 'inmueble');
            SET v_idOrigen = COALESCE(v_inmuebleAlmacen, NEW.idAlmacenOrigen);
        ELSEIF NEW.idInmuebleOrigen IS NOT NULL THEN
            SET v_tipoOrigen = 'inmueble';
            SET v_idOrigen = NEW.idInmuebleOrigen;
        END IF;

        SET v_inmuebleAlmacen = NULL;
        IF NEW.idAlmacenDestino IS NOT NULL THEN
            SELECT MAX(a.idInmueble) INTO v_inmuebleAlmacen
            FROM almacenes AS a
            WHERE a.idEmpresa = NEW.idEmpresa AND a.idAlmacen = NEW.idAlmacenDestino;
            SET v_tipoDestino = IF(v_inmuebleAlmacen IS NULL, 'almacen', 'inmueble');
            SET v_idDestino = COALESCE(v_inmuebleAlmacen, NEW.idAlmacenDestino);
        ELSEIF NEW.idInmuebleDestino IS NOT NULL THEN
            SET v_tipoDestino = 'inmueble';
            SET v_idDestino = NEW.idInmuebleDestino;
        END IF;

        IF v_tipoOrigen IS NOT NULL AND v_tipoDestino IS NOT NULL
           AND v_tipoOrigen = v_tipoDestino AND v_idOrigen = v_idDestino THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'El origen y el destino representan la misma ubicacion logica.';
        END IF;
    END IF;
END$$

ALTER EVENT ev_gestalo_purgar_logs
DO
BEGIN
    DELETE FROM personal_tarea
    WHERE eliminado = 1
      AND fechaEliminacion <= UTC_TIMESTAMP(6) - INTERVAL 6 MONTH;

    DELETE FROM personal AS p
    WHERE p.eliminado = 1
      AND p.fechaEliminacion <= UTC_TIMESTAMP(6) - INTERVAL 6 MONTH
      AND NOT EXISTS (
          SELECT 1 FROM personal_tarea AS pt
          WHERE pt.idEmpresa = p.idEmpresa AND pt.idPersonal = p.idPersonal
      )
      AND NOT EXISTS (
          SELECT 1 FROM personal_turnos AS turno
          WHERE turno.idEmpresa = p.idEmpresa AND turno.idPersonal = p.idPersonal
      )
      AND NOT EXISTS (
          SELECT 1 FROM personal_vacaciones AS vacacion
          WHERE vacacion.idEmpresa = p.idEmpresa AND vacacion.idPersonal = p.idPersonal
      )
      AND NOT EXISTS (
          SELECT 1 FROM solicitudes_inventario AS solicitud
          WHERE solicitud.idEmpresa = p.idEmpresa
            AND solicitud.correoSolicitante = p.correo
      );

    DELETE FROM alojamientos AS a
    WHERE a.eliminado = 1
      AND a.fechaEliminacion <= UTC_TIMESTAMP(6) - INTERVAL 6 MONTH
      AND NOT EXISTS (
          SELECT 1 FROM estancias AS e
          WHERE e.idEmpresa = a.idEmpresa AND e.idAlojamiento = a.idAlojamiento
      )
      AND NOT EXISTS (
          SELECT 1 FROM personal_turnos AS turno
          WHERE turno.idEmpresa = a.idEmpresa AND turno.idAlojamiento = a.idAlojamiento
      );

    DELETE FROM inmuebles AS i
    WHERE i.eliminado = 1
      AND i.fechaEliminacion <= UTC_TIMESTAMP(6) - INTERVAL 6 MONTH
      AND NOT EXISTS (
          SELECT 1 FROM almacenes AS almacen
          WHERE almacen.idEmpresa = i.idEmpresa
            AND almacen.idInmueble = i.idInmueble
      )
      AND NOT EXISTS (
          SELECT 1 FROM alojamientos AS a
          WHERE a.idEmpresa = i.idEmpresa AND a.idInmueble = i.idInmueble
      )
      AND NOT EXISTS (
          SELECT 1 FROM unidades_inventario AS unidad
          WHERE unidad.idEmpresa = i.idEmpresa
            AND unidad.idInmueble = i.idInmueble
      )
      AND NOT EXISTS (
          SELECT 1 FROM movimientos_inventario AS movimiento
          WHERE movimiento.idEmpresa = i.idEmpresa
            AND (movimiento.idInmuebleOrigen = i.idInmueble
                 OR movimiento.idInmuebleDestino = i.idInmueble)
      );

    DELETE FROM logs_gestalo
    WHERE fecha < UTC_TIMESTAMP(6) - INTERVAL 6 MONTH;
END$$
DELIMITER ;

-- Antes de ejecutar estas sentencias, incluir el DEFINER aprobado en cada
-- ALTER/CREATE VIEW si debe diferir de la cuenta instaladora; verificar luego
-- SQL SECURITY, permisos y definers con SHOW CREATE VIEW.
ALTER ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_almacenes AS
SELECT idAlmacen, idEmpresa, idInmueble, nombreAlmacen, direccion, habilitado
FROM almacenes;

CREATE OR REPLACE ALGORITHM = TEMPTABLE SQL SECURITY DEFINER VIEW vw_gestalo_ubicaciones_inventario AS
SELECT idEmpresa, 'almacen' AS tipoUbicacion, idAlmacen AS idUbicacion,
       idAlmacen, NULL AS idInmueble, nombreAlmacen AS nombreUbicacion,
       CONCAT(nombreAlmacen, ' (Independiente)') AS etiquetaUbicacion,
       habilitado AS almacenHabilitado, NULL AS inmuebleHabilitado,
       NULL AS inmuebleEliminado, habilitado AS admiteRecepcionCompra,
       1 AS admiteTrasladoEntrada, 1 AS admiteTrasladoSalida
FROM almacenes
WHERE idInmueble IS NULL
UNION ALL
SELECT a.idEmpresa, 'inmueble' AS tipoUbicacion, i.idInmueble AS idUbicacion,
       a.idAlmacen, i.idInmueble, i.nombreInmueble AS nombreUbicacion,
       CONCAT(i.nombreInmueble, ' (Inmueble)') AS etiquetaUbicacion,
       a.habilitado AS almacenHabilitado, i.habilitado AS inmuebleHabilitado,
       i.eliminado AS inmuebleEliminado,
       (a.habilitado = 1 AND i.eliminado = 0) AS admiteRecepcionCompra,
       (i.eliminado = 0) AS admiteTrasladoEntrada, 1 AS admiteTrasladoSalida
FROM almacenes AS a
INNER JOIN inmuebles AS i
  ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
UNION ALL
SELECT i.idEmpresa, 'inmueble' AS tipoUbicacion, i.idInmueble AS idUbicacion,
       NULL AS idAlmacen, i.idInmueble, i.nombreInmueble AS nombreUbicacion,
       CONCAT(i.nombreInmueble, ' (Inmueble)') AS etiquetaUbicacion,
       NULL AS almacenHabilitado, i.habilitado AS inmuebleHabilitado,
       i.eliminado AS inmuebleEliminado, 0 AS admiteRecepcionCompra,
       (i.eliminado = 0) AS admiteTrasladoEntrada, 1 AS admiteTrasladoSalida
FROM inmuebles AS i
WHERE NOT EXISTS (
    SELECT 1
    FROM almacenes AS a
    WHERE a.idEmpresa = i.idEmpresa AND a.idInmueble = i.idInmueble
);

ALTER ALGORITHM = TEMPTABLE SQL SECURITY DEFINER VIEW vw_gestalo_situacion_inventario AS
SELECT u.idEmpresa, a.idArticulo, a.nombreArticulo, a.idCategoria,
       c.nombreCategoria, c.tipoArticulo,
       a.habilitado AS articuloHabilitado, c.habilitado AS categoriaHabilitada,
       a.requiereVencimiento, u.estado,
       CASE
           WHEN u.idAlmacen IS NOT NULL AND al.idInmueble IS NULL THEN 'almacen'
           WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL THEN 'inmueble'
           ELSE NULL
       END AS tipoUbicacion,
       CASE
           WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
               THEN COALESCE(u.idInmueble, al.idInmueble)
           ELSE u.idAlmacen
       END AS idUbicacion,
       CASE
           WHEN COALESCE(u.idInmueble, al.idInmueble) IS NULL THEN u.idAlmacen
           ELSE NULL
       END AS idAlmacen,
       CASE
           WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
               THEN COALESCE(u.idInmueble, al.idInmueble)
           ELSE NULL
       END AS idInmueble,
       CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NULL
            THEN al.nombreAlmacen ELSE NULL END AS nombreAlmacen,
       CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
            THEN i.nombreInmueble ELSE NULL END AS nombreInmueble,
       CONCAT(
           CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
                THEN i.nombreInmueble ELSE al.nombreAlmacen END,
           CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
                THEN ' (Inmueble)' ELSE ' (Independiente)' END
       ) AS etiquetaUbicacion,
       MAX(COALESCE(al.habilitado, almacenInmueble.habilitado)) AS almacenHabilitado,
       i.habilitado AS inmuebleHabilitado,
       i.eliminado AS inmuebleEliminado, cd.fechaVencimiento,
       COUNT(*) AS cantidad
FROM unidades_inventario AS u
INNER JOIN articulos AS a
  ON a.idEmpresa = u.idEmpresa AND a.idArticulo = u.idArticulo
INNER JOIN categorias_articulo AS c
  ON c.idEmpresa = a.idEmpresa AND c.idCategoria = a.idCategoria
LEFT JOIN almacenes AS al
  ON al.idEmpresa = u.idEmpresa AND al.idAlmacen = u.idAlmacen
LEFT JOIN inmuebles AS i
  ON i.idEmpresa = u.idEmpresa
 AND i.idInmueble = COALESCE(u.idInmueble, al.idInmueble)
LEFT JOIN almacenes AS almacenInmueble
  ON almacenInmueble.idEmpresa = u.idEmpresa
 AND almacenInmueble.idInmueble = COALESCE(u.idInmueble, al.idInmueble)
LEFT JOIN compras_detalle AS cd
  ON cd.idEmpresa = u.idEmpresa AND cd.idDetalleCompra = u.idDetalleCompra
GROUP BY u.idEmpresa, a.idArticulo, a.nombreArticulo, a.idCategoria,
         c.nombreCategoria, c.tipoArticulo, a.habilitado, c.habilitado,
         a.requiereVencimiento, u.estado,
         CASE
             WHEN u.idAlmacen IS NOT NULL AND al.idInmueble IS NULL THEN 'almacen'
             WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL THEN 'inmueble'
             ELSE NULL
         END,
         CASE
             WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
                 THEN COALESCE(u.idInmueble, al.idInmueble)
             ELSE u.idAlmacen
         END,
         CASE
             WHEN COALESCE(u.idInmueble, al.idInmueble) IS NULL THEN u.idAlmacen
             ELSE NULL
         END,
         CASE
             WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
                 THEN COALESCE(u.idInmueble, al.idInmueble)
             ELSE NULL
         END,
         CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NULL
              THEN al.nombreAlmacen ELSE NULL END,
         CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
              THEN i.nombreInmueble ELSE NULL END,
         CONCAT(
             CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
                  THEN i.nombreInmueble ELSE al.nombreAlmacen END,
             CASE WHEN COALESCE(u.idInmueble, al.idInmueble) IS NOT NULL
                  THEN ' (Inmueble)' ELSE ' (Independiente)' END
         ),
         i.habilitado, i.eliminado, cd.fechaVencimiento;
