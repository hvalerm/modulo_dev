-- Instalacion unica sobre el esquema GESTALO existente. No crea ni altera tablas.
-- En instalaciones existentes, aplicar primero actualizar_almacenes_inmuebles.sql.
-- Requiere la base empresas en el mismo servidor y una cuenta instaladora
-- con SELECT sobre sus tablas modulos, empresas_modulos, cuentas y
-- empresas_cuentas.
-- Requiere las columnas inmuebles.horaEntrada y horaSalida.
-- Las vistas no sustituyen la autorizacion y el filtrado por empresa.
-- El DEFINER de la vista requiere SELECT; el del procedimiento requiere
-- SELECT, INSERT y UPDATE sobre configuracion_empresa.
-- Conceder EXECUTE en sp_gestalo_guardar_confirmaciones_empresa para modificar
-- la preferencia sin acceso directo a la tabla.
-- Para la vigencia, conceder SELECT en vw_gestalo_vigencia_enlace_personal y
-- EXECUTE en sp_gestalo_guardar_vigencia_enlace_personal.
-- Categorias: conceder SELECT, INSERT y UPDATE sobre vw_gestalo_categorias;
-- conceder solo SELECT sobre vw_gestalo_categoria_articulos.
-- Articulos: conceder SELECT, INSERT y UPDATE sobre vw_gestalo_articulos.
-- Almacenes: conceder SELECT, INSERT y UPDATE sobre vw_gestalo_almacenes.
-- Proveedores: conceder SELECT, INSERT y UPDATE sobre vw_gestalo_proveedores.
-- Situacion de inventario: conceder solo SELECT sobre vw_gestalo_situacion_inventario.
-- Ubicaciones canonicas: conceder solo SELECT sobre vw_gestalo_ubicaciones_inventario.
-- Compras y recepcion: conceder SELECT, INSERT y UPDATE sobre vw_gestalo_compras;
-- SELECT, INSERT, UPDATE y DELETE sobre vw_gestalo_compras_detalle;
-- SELECT, INSERT y UPDATE sobre
-- vw_gestalo_unidades_inventario; SELECT e INSERT sobre
-- vw_gestalo_movimientos_inventario para registrar y consultar historial.
-- Auditoria de compras: conceder SELECT sobre vw_gestalo_cuentas y
-- SELECT e INSERT sobre vw_gestalo_compras_eventos.
-- Credenciales del personal: conceder SELECT y UPDATE sobre vw_gestalo_personal_acceso.
-- Faltas: requiere personal_faltas y sus triggers (actualizar_faltas_personal.sql).
-- Conceder SELECT, INSERT y UPDATE sobre vw_gestalo_personal_faltas.
-- Solicitudes: conceder SELECT, INSERT y UPDATE sobre
-- vw_gestalo_solicitudes_inventario y vw_gestalo_solicitudes_inventario_detalle.
-- Instrucciones de tareas: despues de ejecutar actualizar_instrucciones_tareas_personal.sql,
-- conceder SELECT, INSERT y UPDATE (solo columna estado) sobre
-- vw_gestalo_personal_tarea_instrucciones.
-- Antes de desplegar devoluciones, ejecutar actualizar_devolucion_proveedor.sql
-- para agregar el tipo de movimiento a instalaciones existentes.
-- Reservas: instalar primero las tablas y auditoria de cargos extra mediante
-- actualizar_reservas_extras.sql; no repetir las vistas que crea ese script.
-- Conceder SELECT e INSERT sobre vw_gestalo_estancias_acompanantes y
-- SELECT, INSERT y DELETE sobre las dos vistas de cargos extra.
-- Reversion de anulaciones: conceder SELECT sobre
-- vw_gestalo_estancias_cambios_estado; su DEFINER requiere SELECT en logs_gestalo.
-- Cobros: requieren las tablas y triggers de actualizar_cobros_reservas.sql.
-- En instalaciones existentes esa migracion ya crea estas trece vistas: no
-- repetirlas mediante este archivo. Vease cobros_reservas.md en la referencia.
-- Gastos mensuales: la migracion puntual correspondiente crea sus vistas y
-- procedimientos, incluido sp_gestalo_crear_inmueble_con_gastos. No repetirlos
-- aqui; conceder EXECUTE en ese procedimiento para el alta con gastos.
-- Moneda preferida: la migracion puntual crea vw_gestalo_moneda_preferida_empresa
-- y sp_gestalo_guardar_moneda_preferida_empresa. Conceder SELECT y EXECUTE
-- respectivamente; no conceder DML sobre configuracion_empresa.
-- Conceder SELECT e INSERT en vw_gestalo_cobro_versiones,
-- vw_gestalo_cobro_noches, vw_gestalo_cobro_cargos,
-- vw_gestalo_cobro_cargos_noches, vw_gestalo_cobro_versiones_cerradas,
-- vw_gestalo_cobro_acumulados, vw_gestalo_cobro_resoluciones,
-- vw_gestalo_cobro_resoluciones_historial, vw_gestalo_cobro_liquidaciones,
-- vw_gestalo_cobro_liquidaciones_cerradas,
-- vw_gestalo_cobro_liquidacion_cargos, vw_gestalo_cobro_liquidacion_noches y
-- vw_gestalo_cobro_liquidacion_compromisos.
-- No conceder UPDATE ni DELETE.
-- La aplicacion debe aplicar el contrato transaccional y de autorizacion.

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_empresas AS
SELECT idEmpresa
FROM empresas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_configuracion_empresa AS
SELECT idEmpresa, confirmarAcciones
FROM configuracion_empresa;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_vigencia_enlace_personal AS
SELECT idEmpresa, vigenciaEnlacePersonal
FROM configuracion_empresa;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cuentas AS
SELECT ec.idEmpresa, c.idCuenta, c.nombreCuenta, c.correoCuenta
FROM empresas.empresas_cuentas AS ec
INNER JOIN empresas.cuentas AS c ON c.idCuenta = ec.idCuenta;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_modulos AS
SELECT em.idEmpresa, em.habilitado, em.licenciaExpira, m.nombreModulo
FROM empresas.empresas_modulos em
INNER JOIN empresas.modulos m ON m.idModulo = em.idModulo;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_inmuebles AS
SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria,
       horaEntrada, horaSalida, habilitado, esAlojamiento, eliminado, fechaEliminacion
FROM inmuebles;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_alojamientos AS
SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, tipoMoneda,
       precio, disponible, habilitado, descripcion, eliminado, fechaEliminacion
FROM alojamientos;

-- Requiere la tabla estancias_noches; en instalaciones existentes aplicar la
-- migracion correspondiente, sin repetir esta vista.
-- COBROS: INICIO VISTAS
CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_versiones AS
SELECT idEmpresa, idEstancia, version, clase, estado, detalleCompleto, idAlojamiento, nombreAlojamiento, zonaHoraria,
       previstoCheckIn, previstoCheckOut, checkIn, checkOut, moneda,
       precioReservado, totalReservado, baseCobro, tarifaNochesNuevas,
       idCuenta, motivo, creadoEn
FROM estancias_cobro_versiones;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_noches AS
SELECT idEmpresa, idEstancia, version, numeroNoche, fecha, zonaHoraria, decisionZona,
       precioBase, cobrarBase, versionOrigen, numeroNocheOrigen
FROM estancias_cobro_noches;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_cargos AS
SELECT idEmpresa, idEstancia, version, numeroCargo, idCargoExtraOriginal, descripcion, importeNoche
FROM estancias_cobro_cargos;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_cargos_noches AS
SELECT idEmpresa, idEstancia, version, numeroCargo, numeroNoche, cobrar
FROM estancias_cobro_cargos_noches;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_versiones_cerradas AS
SELECT idEmpresa, idEstancia, version, cerradoEn FROM estancias_cobro_versiones_cerradas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_acumulados AS
SELECT idEmpresa, idEstancia, revision, importe, moneda, idCuenta, motivo, registradoEn
FROM estancias_cobro_acumulados;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_resoluciones AS
SELECT idResolucion, idEmpresa, idEstancia, tipo, moneda, revisionLiquidacion
FROM estancias_cobro_resoluciones;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_resoluciones_historial AS
SELECT idEmpresa, idEstancia, idResolucion, revision, importe, revisionCompromiso,
       numeroCompromiso, tipoVinculoCompromiso, idCuenta, motivo, registradoEn
FROM estancias_cobro_resoluciones_historial;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_liquidaciones AS
SELECT idEmpresa, idEstancia, revision, tipoEvento, revisionAnterior, versionBase,
       revisionAcumulado, moneda, cargoAplicable, cargoCubierto, donativoAcordado,
       devolucionAcordada, importeSinAsignar, distribucionCompleta, idCuenta, motivo, creadoEn
FROM estancias_cobro_liquidaciones;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_liquidaciones_cerradas AS
SELECT idEmpresa, idEstancia, revision, cerradoEn
FROM estancias_cobro_liquidaciones_cerradas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_liquidacion_cargos AS
SELECT idEmpresa, idEstancia, revision, numeroCargo, descripcion
FROM estancias_cobro_liquidacion_cargos;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_liquidacion_noches AS
SELECT idEmpresa, idEstancia, revision, numeroCargo, numeroLinea, fecha, zonaHoraria,
       versionOrigen, numeroNocheOrigen, tarifaFuente, precioReservado, importeNoche
FROM estancias_cobro_liquidacion_noches;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_cobro_liquidacion_compromisos AS
SELECT idEmpresa, idEstancia, revision, numeroCompromiso, tipoCompromiso,
       revisionCargo, numeroCargo, revisionCompromisoOrigen, numeroCompromisoOrigen,
       importeAcordado, decisionReversion
FROM estancias_cobro_liquidacion_compromisos;
-- COBROS: FIN VISTAS

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_noches AS
SELECT idEmpresa, idEstancia, fecha, precioNoche
FROM estancias_noches;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_acompanantes AS
SELECT idEmpresa, idEstancia, idHuesped
FROM estancias_acompanantes;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_cargos_extra AS
SELECT idCargoExtra, idEmpresa, idEstancia, importeNoche, descripcion
FROM estancias_cargos_extra;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_cargos_extra_noches AS
SELECT idEmpresa, idEstancia, idCargoExtra, fecha
FROM estancias_cargos_extra_noches;

-- Para una vista antigua usar actualizar_reservas_importes.sql, no el script
-- antiguo actualizar_vw_gestalo_estancias.sql.
CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias AS
SELECT idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn,
       previstoCheckOut, checkIn, checkOut, precioNoche, monedaReserva, totalReserva,
       modalidadCancelacion, valorCancelacion, montoCancelacion, estadoCobroCancelacion, estado
FROM estancias;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_cambios_estado AS
SELECT idLog, idEmpresa,
       CAST(JSON_UNQUOTE(JSON_EXTRACT(datosNuevos, '$.idEstancia')) AS UNSIGNED) AS idEstancia,
       JSON_UNQUOTE(JSON_EXTRACT(datosAnteriores, '$.estado')) AS estadoAnterior,
       JSON_UNQUOTE(JSON_EXTRACT(datosNuevos, '$.estado')) AS estadoNuevo
FROM logs_gestalo
WHERE entidad = 'estancias' AND operacion = 'UPDATE'
  AND JSON_UNQUOTE(JSON_EXTRACT(datosAnteriores, '$.estado'))
      <> JSON_UNQUOTE(JSON_EXTRACT(datosNuevos, '$.estado'));

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_plataformas AS
SELECT idPlataforma, nombrePlataforma
FROM plataformas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_empresas_plataformas AS
SELECT idEmpresa, idPlataforma, habilitado
FROM empresas_plataformas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_empresas_plataformas_configuracion AS
SELECT idConfiguracion, idEmpresa, idPlataforma, modalidadCobro, porcentaje,
       monto, moneda, frecuenciaCobro, metodoPagoCargo, referenciaPagoExterna,
       vigenteDesde, vigenteHasta, condiciones
FROM empresas_plataformas_configuracion;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_huespedes AS
SELECT idHuesped, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
       fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado
FROM huespedes;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal AS
SELECT idPersonal, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
       fechaNacimiento, nacionalidad, telefono, correo, direccion, habilitado, eliminado, fechaEliminacion
FROM personal;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_acceso AS
SELECT idPersonal, idEmpresa, correo, pwd, debeCambiarPwd, habilitado, eliminado
FROM personal;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea AS
SELECT idTarea, idEmpresa, idPersonal, idEstancia, fechaYHora, titulo, descripcion, prioridad,
       tipoDestino, idDestino, estado, eliminado, fechaEliminacion
FROM personal_tarea;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea_instrucciones AS
SELECT idInstruccion, idEmpresa, idTarea, orden, descripcion, estado
FROM personal_tarea_instrucciones;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_vacaciones AS
SELECT idVacacion, idEmpresa, idPersonal, fechaInicio, fechaFin, motivo, estado,
       comentarioRevision, fechaRevision, eliminado, fechaEliminacion
FROM personal_vacaciones;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_faltas AS
SELECT idFalta, idEmpresa, idPersonal, fechaInicio, fechaFin, motivo, eliminado, fechaEliminacion
FROM personal_faltas;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_turnos AS
SELECT idTurno, idEmpresa, idPersonal, idAlojamiento, inicio, fin, descripcion,
       estado, eliminado, fechaEliminacion
FROM personal_turnos;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_categorias AS
SELECT idCategoria, idEmpresa, nombreCategoria, tipoArticulo, habilitado
FROM categorias_articulo;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_articulos AS
SELECT idArticulo, idEmpresa, idCategoria, nombreArticulo, descripcion,
       requiereVencimiento, habilitado
FROM articulos;

CREATE ALGORITHM = TEMPTABLE SQL SECURITY DEFINER VIEW vw_gestalo_categoria_articulos AS
SELECT idEmpresa, idCategoria, COUNT(*) AS cantidadArticulos
FROM articulos
GROUP BY idEmpresa, idCategoria;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_almacenes AS
SELECT idAlmacen, idEmpresa, idInmueble, nombreAlmacen, direccion, habilitado
FROM almacenes;

-- Usar tipoUbicacion + idUbicacion como identidad del selector. El almacén
-- vinculado aparece como inmueble una sola vez; idAlmacen sirve para compras.
-- Los indicadores separan recepción de compras de traslados entre ubicaciones.
CREATE ALGORITHM = TEMPTABLE SQL SECURITY DEFINER VIEW vw_gestalo_ubicaciones_inventario AS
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

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_proveedores AS
SELECT idProveedor, idEmpresa, nombreProveedor, identificacionFiscal, correo,
       telefono, habilitado
FROM proveedores;

CREATE ALGORITHM = TEMPTABLE SQL SECURITY DEFINER VIEW vw_gestalo_situacion_inventario AS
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

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_compras AS
SELECT idCompra, idEmpresa, idProveedor, idAlmacenDestino, fechaCompra,
       moneda, estado, observaciones
FROM compras;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_compras_eventos AS
SELECT idEvento, idEmpresa, idCompra, idCuentaActor, tipoEvento, fechaEvento
FROM compras_eventos;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_compras_detalle AS
SELECT idDetalleCompra, idEmpresa, idCompra, idArticulo, cantidadSolicitada,
       costoUnitario, fechaVencimiento
FROM compras_detalle;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_unidades_inventario AS
SELECT idUnidad, idEmpresa, idArticulo, idDetalleCompra, estado, idAlmacen,
       idInmueble, fechaRegistro
FROM unidades_inventario;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_movimientos_inventario AS
SELECT idMovimiento, idEmpresa, idUnidad, idDetalleSolicitud, idDetalleCompra,
       idCuentaConfirmadora, fechaConfirmacion, tipoMovimiento, estadoAnterior,
       estadoNuevo, idAlmacenOrigen, idInmuebleOrigen, idAlmacenDestino,
       idInmuebleDestino, fechaMovimiento, motivo
FROM movimientos_inventario;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_solicitudes_inventario AS
SELECT idSolicitud, idEmpresa, idCuentaSolicitante, correoSolicitante,
       idCuentaResolutora, estado, motivo, respuestaAnfitrion, fechaSolicitud,
       fechaDecision
FROM solicitudes_inventario;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_solicitudes_inventario_detalle AS
SELECT idDetalleSolicitud, idEmpresa, idSolicitud, idUnidad, idArticulo,
       idDetalleCompra, tipoAccion, datosPropuestos
FROM solicitudes_inventario_detalle;

-- Ejecutar dentro de una transaccion activa antes de validar y escribir.
DELIMITER $$
CREATE PROCEDURE sp_gestalo_bloquear_plataformas()
SQL SECURITY DEFINER
BEGIN
    SELECT idPlataforma, nombrePlataforma
    FROM plataformas
    ORDER BY idPlataforma
    FOR UPDATE;
END$$

CREATE PROCEDURE sp_gestalo_bloquear_empresa(IN p_idEmpresa INT)
SQL SECURITY DEFINER
BEGIN
    SELECT idEmpresa
    FROM empresas
    WHERE idEmpresa = p_idEmpresa
    FOR UPDATE;
END$$

CREATE PROCEDURE sp_gestalo_guardar_confirmaciones_empresa(
    IN p_idEmpresa INT,
    IN p_confirmarAcciones BOOLEAN
)
SQL SECURITY DEFINER
BEGIN
    IF p_idEmpresa IS NULL OR p_idEmpresa < 1
        OR p_confirmarAcciones IS NULL OR p_confirmarAcciones NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La configuracion de confirmaciones no es valida.';
    END IF;

    INSERT INTO configuracion_empresa (idEmpresa, confirmarAcciones)
    VALUES (p_idEmpresa, p_confirmarAcciones)
    ON DUPLICATE KEY UPDATE confirmarAcciones = p_confirmarAcciones;
END$$

CREATE PROCEDURE sp_gestalo_guardar_vigencia_enlace_personal(
    IN p_idEmpresa INT,
    IN p_vigenciaEnlacePersonal SMALLINT UNSIGNED
)
SQL SECURITY DEFINER
BEGIN
    IF p_idEmpresa IS NULL OR p_idEmpresa < 1
        OR p_vigenciaEnlacePersonal IS NULL
        OR p_vigenciaEnlacePersonal NOT IN (24, 48, 72, 168) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La vigencia del enlace no es valida.';
    END IF;

    INSERT INTO configuracion_empresa (idEmpresa, vigenciaEnlacePersonal)
    VALUES (p_idEmpresa, p_vigenciaEnlacePersonal)
    ON DUPLICATE KEY UPDATE vigenciaEnlacePersonal = p_vigenciaEnlacePersonal;
END$$
DELIMITER ;
