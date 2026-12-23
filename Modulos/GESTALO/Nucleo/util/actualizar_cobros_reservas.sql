-- Migracion puntual, pendiente de revision y autorizacion de ejecucion.
-- Requiere MySQL 8.4 y las tablas de reservas, noches y cargos vigentes.
-- No ejecutar sobre una instalacion nueva ni volver a ejecutar tras un fallo:
-- vease la guia de recuperacion y comparense primero los objetos existentes.
-- Este script no crea datos ni inicializa importes para reservas existentes.
-- La cuenta instaladora necesita CREATE, ALTER, REFERENCES, TRIGGER, CREATE VIEW
-- y SELECT sobre las tablas referenciadas; revisar privilegios efectivos del DEFINER.
-- COBROS: INICIO TABLAS
CREATE TABLE estancias_cobro_versiones (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    version BIGINT UNSIGNED NOT NULL,
    clase ENUM('original', 'base_actual', 'edicion', 'seleccion') NOT NULL,
    estado ENUM('reservada', 'en curso', 'finalizada', 'cancelada', 'anulada') NOT NULL,
    detalleCompleto BOOLEAN NOT NULL,
    idAlojamiento INT NOT NULL,
    nombreAlojamiento VARCHAR(100) NOT NULL,
    zonaHoraria VARCHAR(64) NOT NULL,
    previstoCheckIn DATETIME NULL,
    previstoCheckOut DATETIME NULL,
    checkIn DATETIME NULL,
    checkOut DATETIME NULL,
    moneda CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NULL,
    precioReservado DECIMAL(13,2) NULL,
    totalReservado DECIMAL(15,2) NULL,
    baseCobro ENUM('previstas', 'confirmadas') NULL,
    tarifaNochesNuevas ENUM('reservada', 'actual', 'manual') NULL,
    originalUnico TINYINT GENERATED ALWAYS AS
        (CASE WHEN clase = 'original' THEN 1 ELSE NULL END) STORED,
    idCuenta INT NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    creadoEn DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (idEmpresa, idEstancia, version),
    UNIQUE KEY uq_cobro_version_original (idEmpresa, idEstancia, originalUnico),
    CONSTRAINT fk_cobro_version_estancia FOREIGN KEY (idEmpresa, idEstancia)
        REFERENCES estancias (idEmpresa, idEstancia) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_version_tipo CHECK (
        (clase = 'original' AND detalleCompleto = 1
            AND previstoCheckIn IS NOT NULL AND previstoCheckOut IS NOT NULL
            AND moneda IS NOT NULL AND precioReservado IS NOT NULL AND totalReservado IS NOT NULL
            AND baseCobro IS NULL AND tarifaNochesNuevas IS NULL)
        OR (version = 0 AND clase = 'base_actual' AND baseCobro IS NULL AND tarifaNochesNuevas IS NULL)
        OR (version > 0 AND clase = 'edicion' AND baseCobro IS NULL AND tarifaNochesNuevas IS NULL)
        OR (version > 0 AND clase = 'seleccion' AND detalleCompleto = 1 AND baseCobro IS NOT NULL
            AND previstoCheckIn IS NOT NULL AND previstoCheckOut IS NOT NULL AND moneda IS NOT NULL
            AND checkIn IS NOT NULL AND checkOut IS NOT NULL AND checkOut > checkIn)
    ),
    CONSTRAINT chk_cobro_version_datos CHECK (
        detalleCompleto IN (0, 1)
        AND (previstoCheckIn IS NULL OR previstoCheckOut IS NULL OR previstoCheckOut > previstoCheckIn)
        AND (moneda IS NULL OR (CHAR_LENGTH(moneda) = 3 AND moneda = UPPER(moneda)))
        AND (precioReservado IS NULL OR precioReservado >= 0)
        AND (totalReservado IS NULL OR totalReservado >= 0)
        AND idCuenta > 0 AND CHAR_LENGTH(TRIM(zonaHoraria)) > 0
        AND CHAR_LENGTH(TRIM(motivo)) > 0
        AND (checkOut IS NULL OR (checkIn IS NOT NULL AND checkOut > checkIn))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_noches (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    version BIGINT UNSIGNED NOT NULL,
    numeroNoche INT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    zonaHoraria VARCHAR(64) NOT NULL,
    decisionZona ENUM('base', 'sin_cambio', 'adaptada', 'conservada', 'nueva', 'desconocida') NOT NULL,
    precioBase DECIMAL(13,2) NULL,
    cobrarBase BOOLEAN NULL,
    versionOrigen BIGINT UNSIGNED NULL,
    numeroNocheOrigen INT UNSIGNED NULL,
    PRIMARY KEY (idEmpresa, idEstancia, version, numeroNoche),
    UNIQUE KEY uq_cobro_noche_origen (idEmpresa, idEstancia, version, versionOrigen, numeroNocheOrigen),
    CONSTRAINT fk_cobro_noche_version FOREIGN KEY (idEmpresa, idEstancia, version)
        REFERENCES estancias_cobro_versiones (idEmpresa, idEstancia, version) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_noche_origen FOREIGN KEY (idEmpresa, idEstancia, versionOrigen, numeroNocheOrigen)
        REFERENCES estancias_cobro_noches (idEmpresa, idEstancia, version, numeroNoche) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_noche_datos CHECK (
        numeroNoche > 0 AND CHAR_LENGTH(TRIM(zonaHoraria)) > 0
        AND (cobrarBase IS NULL OR cobrarBase IN (0, 1)) AND (precioBase IS NULL OR precioBase >= 0)
        AND (cobrarBase IS NULL OR cobrarBase = 0 OR precioBase IS NOT NULL)
        AND (
            (version = 0 AND decisionZona = 'base'
                AND versionOrigen IS NULL AND numeroNocheOrigen IS NULL)
            OR (version > 0 AND decisionZona IN ('sin_cambio', 'adaptada', 'conservada')
                AND versionOrigen IS NOT NULL AND numeroNocheOrigen IS NOT NULL
                AND versionOrigen < version)
            OR (version > 0 AND decisionZona = 'nueva'
                AND versionOrigen IS NULL AND numeroNocheOrigen IS NULL)
            OR (version > 0 AND decisionZona = 'desconocida'
                AND ((versionOrigen IS NULL AND numeroNocheOrigen IS NULL)
                    OR (versionOrigen IS NOT NULL AND numeroNocheOrigen IS NOT NULL AND versionOrigen < version)))
        )
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_cargos (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    version BIGINT UNSIGNED NOT NULL,
    numeroCargo INT UNSIGNED NOT NULL,
    idCargoExtraOriginal INT NULL,
    descripcion VARCHAR(255) NULL,
    importeNoche DECIMAL(13,2) NOT NULL,
    PRIMARY KEY (idEmpresa, idEstancia, version, numeroCargo),
    CONSTRAINT fk_cobro_cargo_version FOREIGN KEY (idEmpresa, idEstancia, version)
        REFERENCES estancias_cobro_versiones (idEmpresa, idEstancia, version) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_cargo_datos CHECK (
        numeroCargo > 0 AND importeNoche > 0
        AND (idCargoExtraOriginal IS NULL OR idCargoExtraOriginal > 0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_cargos_noches (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    version BIGINT UNSIGNED NOT NULL,
    numeroCargo INT UNSIGNED NOT NULL,
    numeroNoche INT UNSIGNED NOT NULL,
    cobrar BOOLEAN NULL,
    PRIMARY KEY (idEmpresa, idEstancia, version, numeroCargo, numeroNoche),
    CONSTRAINT fk_cobro_cargo_noche_cargo FOREIGN KEY (idEmpresa, idEstancia, version, numeroCargo)
        REFERENCES estancias_cobro_cargos (idEmpresa, idEstancia, version, numeroCargo) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_cargo_noche_noche FOREIGN KEY (idEmpresa, idEstancia, version, numeroNoche)
        REFERENCES estancias_cobro_noches (idEmpresa, idEstancia, version, numeroNoche) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_cargo_noche_cobrar CHECK (cobrar IS NULL OR cobrar IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_versiones_cerradas (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    version BIGINT UNSIGNED NOT NULL,
    cerradoEn DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (idEmpresa, idEstancia, version),
    CONSTRAINT fk_cobro_cierre_version FOREIGN KEY (idEmpresa, idEstancia, version)
        REFERENCES estancias_cobro_versiones (idEmpresa, idEstancia, version) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_acumulados (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    importe DECIMAL(15,2) NOT NULL,
    moneda CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    idCuenta INT NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    registradoEn DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (idEmpresa, idEstancia, revision),
    CONSTRAINT fk_cobro_acumulado_estancia FOREIGN KEY (idEmpresa, idEstancia)
        REFERENCES estancias (idEmpresa, idEstancia) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_acumulado CHECK (
        revision > 0 AND importe >= 0 AND CHAR_LENGTH(moneda) = 3 AND moneda = UPPER(moneda)
        AND idCuenta > 0 AND CHAR_LENGTH(TRIM(motivo)) > 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_liquidaciones (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    tipoEvento ENUM(
        'cancelacion', 'anulacion', 'ajuste_cancelacion',
        'ajuste_anulacion', 'reversion_anulacion'
    ) NOT NULL,
    revisionAnterior BIGINT UNSIGNED NULL,
    versionBase BIGINT UNSIGNED NULL,
    revisionAcumulado BIGINT UNSIGNED NULL,
    moneda CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    cargoAplicable DECIMAL(15,2) NULL,
    cargoCubierto DECIMAL(15,2) NULL,
    donativoAcordado DECIMAL(15,2) NULL,
    devolucionAcordada DECIMAL(15,2) NULL,
    importeSinAsignar DECIMAL(15,2) NULL,
    distribucionCompleta BOOLEAN NOT NULL DEFAULT 0,
    idCuenta INT NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    creadoEn DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (idEmpresa, idEstancia, revision),
    CONSTRAINT fk_cobro_liquidacion_estancia FOREIGN KEY (idEmpresa, idEstancia)
        REFERENCES estancias (idEmpresa, idEstancia) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_liquidacion_anterior FOREIGN KEY (idEmpresa, idEstancia, revisionAnterior)
        REFERENCES estancias_cobro_liquidaciones (idEmpresa, idEstancia, revision) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_liquidacion_version FOREIGN KEY (idEmpresa, idEstancia, versionBase)
        REFERENCES estancias_cobro_versiones (idEmpresa, idEstancia, version) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_liquidacion_acumulado FOREIGN KEY (idEmpresa, idEstancia, revisionAcumulado)
        REFERENCES estancias_cobro_acumulados (idEmpresa, idEstancia, revision) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_liquidacion_importes CHECK (
        revision > 0 AND (revisionAnterior IS NULL OR revisionAnterior < revision)
        AND CHAR_LENGTH(moneda) = 3 AND moneda = UPPER(moneda)
        AND (cargoAplicable IS NULL OR cargoAplicable >= 0)
        AND (cargoCubierto IS NULL OR cargoCubierto >= 0)
        AND (donativoAcordado IS NULL OR donativoAcordado >= 0)
        AND (devolucionAcordada IS NULL OR devolucionAcordada >= 0)
        AND (importeSinAsignar IS NULL OR importeSinAsignar >= 0)
        AND distribucionCompleta IN (0, 1)
        AND (cargoAplicable IS NULL OR cargoCubierto IS NULL OR cargoCubierto <= cargoAplicable)
        AND (distribucionCompleta = 0 OR (
            revisionAcumulado IS NOT NULL AND cargoAplicable IS NOT NULL
            AND cargoCubierto IS NOT NULL AND donativoAcordado IS NOT NULL
            AND devolucionAcordada IS NOT NULL AND importeSinAsignar IS NOT NULL
        ))
        AND (tipoEvento <> 'reversion_anulacion' OR revisionAnterior IS NOT NULL)
        AND idCuenta > 0 AND CHAR_LENGTH(TRIM(motivo)) > 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_liquidaciones_cerradas (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    cerradoEn DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (idEmpresa, idEstancia, revision),
    CONSTRAINT fk_cobro_liquidacion_cierre FOREIGN KEY (idEmpresa, idEstancia, revision)
        REFERENCES estancias_cobro_liquidaciones (idEmpresa, idEstancia, revision) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_liquidacion_cargos (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    numeroCargo INT UNSIGNED NOT NULL,
    descripcion VARCHAR(255) NULL,
    PRIMARY KEY (idEmpresa, idEstancia, revision, numeroCargo),
    CONSTRAINT fk_cobro_liquidacion_cargo FOREIGN KEY (idEmpresa, idEstancia, revision)
        REFERENCES estancias_cobro_liquidaciones (idEmpresa, idEstancia, revision) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_liquidacion_cargo_numero CHECK (numeroCargo > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_liquidacion_noches (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    numeroCargo INT UNSIGNED NOT NULL,
    numeroLinea INT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    zonaHoraria VARCHAR(64) NOT NULL,
    versionOrigen BIGINT UNSIGNED NULL,
    numeroNocheOrigen INT UNSIGNED NULL,
    tarifaFuente ENUM('reservada', 'manual') NOT NULL,
    precioReservado DECIMAL(13,2) NULL,
    importeNoche DECIMAL(13,2) NOT NULL,
    PRIMARY KEY (idEmpresa, idEstancia, revision, numeroCargo, numeroLinea),
    UNIQUE KEY uq_liquidacion_noche_origen
        (idEmpresa, idEstancia, revision, numeroCargo, versionOrigen, numeroNocheOrigen),
    CONSTRAINT fk_cobro_liquidacion_noche_cargo
        FOREIGN KEY (idEmpresa, idEstancia, revision, numeroCargo)
        REFERENCES estancias_cobro_liquidacion_cargos (idEmpresa, idEstancia, revision, numeroCargo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_liquidacion_noche_origen
        FOREIGN KEY (idEmpresa, idEstancia, versionOrigen, numeroNocheOrigen)
        REFERENCES estancias_cobro_noches (idEmpresa, idEstancia, version, numeroNoche)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_liquidacion_noche CHECK (
        numeroLinea > 0 AND CHAR_LENGTH(TRIM(zonaHoraria)) > 0
        AND importeNoche >= 0
        AND (precioReservado IS NULL OR precioReservado >= 0)
        AND ((versionOrigen IS NULL AND numeroNocheOrigen IS NULL)
            OR (versionOrigen IS NOT NULL AND numeroNocheOrigen IS NOT NULL))
        AND (tarifaFuente <> 'reservada' OR
            (precioReservado IS NOT NULL AND importeNoche = precioReservado))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_liquidacion_compromisos (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    numeroCompromiso INT UNSIGNED NOT NULL,
    tipoCompromiso ENUM('cargo', 'donativo', 'devolucion') NOT NULL,
    revisionCargo BIGINT UNSIGNED NULL,
    numeroCargo INT UNSIGNED NULL,
    revisionCompromisoOrigen BIGINT UNSIGNED NULL,
    numeroCompromisoOrigen INT UNSIGNED NULL,
    importeAcordado DECIMAL(15,2) NOT NULL,
    decisionReversion ENUM('cancelar', 'mantener', 'sumar_estancia', 'solo_historial') NULL,
    PRIMARY KEY (idEmpresa, idEstancia, revision, numeroCompromiso),
    CONSTRAINT fk_cobro_compromiso_liquidacion
        FOREIGN KEY (idEmpresa, idEstancia, revision)
        REFERENCES estancias_cobro_liquidaciones (idEmpresa, idEstancia, revision)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_compromiso_cargo
        FOREIGN KEY (idEmpresa, idEstancia, revisionCargo, numeroCargo)
        REFERENCES estancias_cobro_liquidacion_cargos (idEmpresa, idEstancia, revision, numeroCargo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_compromiso_origen
        FOREIGN KEY (idEmpresa, idEstancia, revisionCompromisoOrigen, numeroCompromisoOrigen)
        REFERENCES estancias_cobro_liquidacion_compromisos (idEmpresa, idEstancia, revision, numeroCompromiso)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_compromiso_datos CHECK (
        numeroCompromiso > 0 AND importeAcordado > 0
        AND ((tipoCompromiso = 'cargo' AND revisionCargo IS NOT NULL AND numeroCargo IS NOT NULL)
            OR (tipoCompromiso <> 'cargo' AND revisionCargo IS NULL AND numeroCargo IS NULL))
        AND ((revisionCompromisoOrigen IS NULL AND numeroCompromisoOrigen IS NULL
                AND decisionReversion IS NULL)
            OR (revisionCompromisoOrigen < revision AND numeroCompromisoOrigen IS NOT NULL
                AND decisionReversion IS NOT NULL))
        AND (decisionReversion IS NULL
            OR (tipoCompromiso = 'cargo'
                AND decisionReversion IN ('cancelar', 'sumar_estancia', 'solo_historial'))
            OR (tipoCompromiso IN ('donativo', 'devolucion')
                AND decisionReversion IN ('cancelar', 'mantener')))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_resoluciones (
    idResolucion BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    tipo ENUM('donativo', 'devolucion') NOT NULL,
    moneda CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revisionLiquidacion BIGINT UNSIGNED NULL,
    PRIMARY KEY (idResolucion),
    UNIQUE KEY uq_cobro_resolucion_empresa (idEmpresa, idEstancia, idResolucion),
    CONSTRAINT fk_cobro_resolucion_estancia FOREIGN KEY (idEmpresa, idEstancia)
        REFERENCES estancias (idEmpresa, idEstancia) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_resolucion_liquidacion FOREIGN KEY (idEmpresa, idEstancia, revisionLiquidacion)
        REFERENCES estancias_cobro_liquidaciones (idEmpresa, idEstancia, revision) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_resolucion_moneda CHECK (CHAR_LENGTH(moneda) = 3 AND moneda = UPPER(moneda))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE estancias_cobro_resoluciones_historial (
    idEmpresa INT NOT NULL,
    idEstancia INT NOT NULL,
    idResolucion BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    importe DECIMAL(15,2) NOT NULL,
    revisionCompromiso BIGINT UNSIGNED NULL,
    numeroCompromiso INT UNSIGNED NULL,
    tipoVinculoCompromiso ENUM('origen_verificado', 'imputacion_autorizada') NULL,
    idCuenta INT NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    registradoEn DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (idEmpresa, idEstancia, idResolucion, revision),
    CONSTRAINT fk_cobro_resolucion_historial FOREIGN KEY (idEmpresa, idEstancia, idResolucion)
        REFERENCES estancias_cobro_resoluciones (idEmpresa, idEstancia, idResolucion) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cobro_resolucion_historial_compromiso
        FOREIGN KEY (idEmpresa, idEstancia, revisionCompromiso, numeroCompromiso)
        REFERENCES estancias_cobro_liquidacion_compromisos (idEmpresa, idEstancia, revision, numeroCompromiso)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_cobro_resolucion_historial CHECK (
        revision > 0 AND importe >= 0 AND (revision > 1 OR importe > 0)
        AND ((revisionCompromiso IS NULL AND numeroCompromiso IS NULL
                AND tipoVinculoCompromiso IS NULL)
            OR (revisionCompromiso IS NOT NULL AND numeroCompromiso IS NOT NULL
                AND tipoVinculoCompromiso IS NOT NULL))
        AND idCuenta > 0 AND CHAR_LENGTH(TRIM(motivo)) > 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- COBROS: FIN TABLAS

-- COBROS: INICIO TRIGGERS
DELIMITER $$
CREATE TRIGGER trg_cobro_version_alojamiento BEFORE INSERT ON estancias_cobro_versiones
FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM alojamientos
                   WHERE idEmpresa = NEW.idEmpresa AND idAlojamiento = NEW.idAlojamiento) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El alojamiento no pertenece a la empresa.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_noches_cierre BEFORE INSERT ON estancias_cobro_noches
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM estancias_cobro_versiones_cerradas
               WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia AND version = NEW.version) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La version de cobro esta cerrada.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_cargos_cierre BEFORE INSERT ON estancias_cobro_cargos
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM estancias_cobro_versiones_cerradas
               WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia AND version = NEW.version) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La version de cobro esta cerrada.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_cargos_noches_cierre BEFORE INSERT ON estancias_cobro_cargos_noches
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM estancias_cobro_versiones_cerradas
               WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia AND version = NEW.version) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La version de cobro esta cerrada.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_liquidacion_cargos_cierre BEFORE INSERT ON estancias_cobro_liquidacion_cargos
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM estancias_cobro_liquidaciones_cerradas
               WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia AND revision = NEW.revision) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La liquidacion esta cerrada.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_liquidacion_noches_cierre BEFORE INSERT ON estancias_cobro_liquidacion_noches
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM estancias_cobro_liquidaciones_cerradas
               WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia AND revision = NEW.revision) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La liquidacion esta cerrada.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_compromiso_cierre BEFORE INSERT ON estancias_cobro_liquidacion_compromisos
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM estancias_cobro_liquidaciones_cerradas
               WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia
                 AND revision = NEW.revision) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La liquidacion esta cerrada.';
    END IF;
    IF NEW.revisionCompromisoOrigen IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM estancias_cobro_liquidaciones
        WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia
          AND revision = NEW.revision AND tipoEvento = 'reversion_anulacion'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La decision de compromiso requiere una reversion.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_resolucion_liquidacion_cierre BEFORE INSERT ON estancias_cobro_resoluciones
FOR EACH ROW
BEGIN
    IF NEW.revisionLiquidacion IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM estancias_cobro_liquidaciones_cerradas
        WHERE idEmpresa = NEW.idEmpresa AND idEstancia = NEW.idEstancia
          AND revision = NEW.revisionLiquidacion
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La liquidacion no existe o no esta cerrada.';
    END IF;
END$$
CREATE TRIGGER trg_cobro_resolucion_historial_compromiso BEFORE INSERT ON estancias_cobro_resoluciones_historial
FOR EACH ROW
BEGIN
    IF NEW.revisionCompromiso IS NOT NULL AND NOT EXISTS (
        SELECT 1
        FROM estancias_cobro_liquidacion_compromisos AS c
        INNER JOIN estancias_cobro_liquidaciones_cerradas AS lc
            ON lc.idEmpresa = c.idEmpresa AND lc.idEstancia = c.idEstancia
           AND lc.revision = c.revision
        INNER JOIN estancias_cobro_resoluciones AS r
            ON r.idEmpresa = NEW.idEmpresa AND r.idEstancia = NEW.idEstancia
           AND r.idResolucion = NEW.idResolucion
        WHERE c.idEmpresa = NEW.idEmpresa AND c.idEstancia = NEW.idEstancia
          AND c.revision = NEW.revisionCompromiso
          AND c.numeroCompromiso = NEW.numeroCompromiso
          AND c.tipoCompromiso = r.tipo
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El compromiso no esta cerrado o no coincide con la resolucion.';
    END IF;
END$$
DELIMITER ;
-- COBROS: FIN TRIGGERS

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

-- Una cancelacion por noches admite cargos superiores al total reservado.
-- Los importes legados de otras modalidades conservan su validacion.
ALTER TABLE estancias
    DROP CHECK chk_estancias_cancelacion,
    MODIFY COLUMN modalidadCancelacion
        ENUM('gratuita','total','monto','porcentaje','por_noches') NULL,
    ADD CONSTRAINT chk_estancias_cancelacion CHECK (
        (modalidadCancelacion IS NULL AND valorCancelacion IS NULL AND montoCancelacion IS NULL AND estadoCobroCancelacion IS NULL)
        OR (modalidadCancelacion IS NOT NULL AND estado = 'cancelada' AND (
        (modalidadCancelacion = 'gratuita'
            AND valorCancelacion IS NULL AND montoCancelacion IS NOT NULL AND montoCancelacion = 0 AND estadoCobroCancelacion IS NULL)
        OR (modalidadCancelacion = 'total' AND totalReserva IS NOT NULL AND totalReserva > 0
            AND valorCancelacion IS NULL AND montoCancelacion IS NOT NULL AND montoCancelacion = totalReserva AND estadoCobroCancelacion IS NOT NULL)
        OR (modalidadCancelacion = 'monto' AND totalReserva IS NOT NULL
            AND valorCancelacion IS NOT NULL AND valorCancelacion > 0 AND valorCancelacion <= totalReserva
            AND montoCancelacion IS NOT NULL AND montoCancelacion = valorCancelacion AND estadoCobroCancelacion IS NOT NULL)
        OR (modalidadCancelacion = 'porcentaje' AND totalReserva IS NOT NULL
            AND valorCancelacion IS NOT NULL AND valorCancelacion > 0 AND valorCancelacion <= 100
            AND montoCancelacion IS NOT NULL AND montoCancelacion > 0
            AND montoCancelacion = ROUND(totalReserva * valorCancelacion / 100, 2) AND estadoCobroCancelacion IS NOT NULL)
        OR (modalidadCancelacion = 'por_noches'
            AND valorCancelacion IS NULL AND montoCancelacion IS NOT NULL AND montoCancelacion >= 0
            AND estadoCobroCancelacion IS NULL)))
    );
