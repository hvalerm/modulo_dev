<?php
function gestaloDatosConfirmacion(PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual = null): array
{
    $stmt = $pdo->prepare('SELECT idEmpresa FROM vw_gestalo_empresas WHERE idEmpresa = ?');
    $stmt->execute([$idEmpresa]);
    if ($stmt->fetchColumn() === false) {
        throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
    }
    $entero = static function (string $campo): int {
        $valor = filter_var($_POST[$campo] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($valor === false) {
            throw new InvalidArgumentException('El identificador indicado no es válido.');
        }
        return $valor;
    };
    $texto = static function (string $campo): string {
        if (!is_string($_POST[$campo] ?? null)) {
            throw new InvalidArgumentException('Completa los datos de la acción.');
        }
        return trim($_POST[$campo]);
    };
    $check = static function (string $campo): string {
        if (array_key_exists($campo, $_POST) && $_POST[$campo] !== '1') {
            throw new InvalidArgumentException('Las opciones de la acción no son válidas.');
        }
        return isset($_POST[$campo]) ? '1' : '0';
    };
    $datos = [];
    $antes = null;
    $despues = [];
    $etiquetas = [];
    $identificacion = [];
    $estadoInmueble = null;
    $loteGastos = null;
    switch ($accion) {
        case 'gasto_mensual':
            return gestaloPrepararGestionGasto($pdo, $idEmpresa, (int) ($_SESSION['usuario_id'] ?? 0), $nombreEmpresa);
        case 'reserva_crear':
        case 'reservas_cancelar':
        case 'reservas_validar_estancia':
        case 'reservas_revertir_anulacion':
        case 'reservas_checkout':
        case 'reservas_modificar':
        case 'reservas_confirmar':
        case 'reservas_anular':
            return gestaloDatosConfirmacionReservas($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'plataforma_configurar':
        case 'plataformas_recargar':
        case 'plataformas_elegir':
            return gestaloDatosConfirmacionPlataformas($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'personal_restaurar':
        case 'personal_eliminar':
        case 'personal_falta_crear':
        case 'personal_falta_anular':
        case 'personal_tarea_crear':
        case 'personal_tarea_asignar':
        case 'personal_tarea_anular':
        case 'personal_vacaciones_crear':
        case 'personal_vacaciones_revisar':
        case 'personal_vacaciones_anular':
        case 'personal_turno_crear':
        case 'personal_turno_actualizar':
        case 'personal_turno_anular':
        case 'personal_habilitar':
            return gestaloDatosConfirmacionPersonal($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'categoria_crear':
        case 'categoria_crear_sugeridas':
        case 'categoria_actualizar':
        case 'categoria_habilitar':
        case 'articulo_crear_sugeridos':
        case 'articulo_crear':
        case 'articulo_actualizar':
        case 'articulo_habilitar':
        case 'almacen_crear':
        case 'almacen_actualizar':
        case 'almacen_habilitar':
        case 'proveedor_crear':
        case 'proveedor_actualizar':
        case 'proveedor_habilitar':
        case 'inventario_movimiento':
        case 'inventario_compra':
        case 'inventario_solicitud_resolver':
            return gestaloDatosConfirmacionInventario($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'personal_crear':
        case 'personal_actualizar':
        case 'huesped_crear':
        case 'huesped_actualizar':
        case 'huesped_vetar':
            if (in_array($accion, ['personal_crear', 'personal_actualizar'], true)) {
                foreach (['fechaNacimiento', 'nacionalidad', 'telefono', 'correo', 'direccion'] as $campo) {
                    if (isset($_POST[$campo]) && !is_string($_POST[$campo])) {
                        throw new InvalidArgumentException('Los datos del personal no son válidos.');
                    }
                }
            }
            if ($accion === 'huesped_vetar') {
                $id = $entero('idHuesped');
                $estado = $_POST['vetado'] ?? null;
                if (!in_array($estado, ['0', '1'], true)) {
                    throw new InvalidArgumentException('La acción de vetar o permitir no es válida.');
                }
                $actual = gestaloBuscarHuesped($pdo, $idEmpresa, $id);
                if ($actual === null) {
                    throw new DomainException('El huésped no existe o no pertenece a esta empresa.');
                }
                $datos = ['idHuesped' => (string) $id, 'vetado' => $estado];
                $antes = ['vetado' => (string) $actual['vetado']];
                $despues = ['vetado' => $estado];
                $identificacion = ['Huésped' => trim($actual['nombres'] . ' ' . $actual['apellidos'])];
                $etiquetas = ['vetado' => 'Estado'];
                break;
            }
            $tipoAnterior = null;
            $nacionalidadAnterior = null;
            if (in_array($accion, ['huesped_actualizar', 'personal_actualizar'], true)) {
                $esPersonal = $accion === 'personal_actualizar';
                $id = $entero($esPersonal ? 'idPersonal' : 'idHuesped');
                $actual = $esPersonal ? gestaloBuscarDatosPersonal($pdo, $idEmpresa, $id)
                    : gestaloBuscarHuesped($pdo, $idEmpresa, $id);
                if ($actual === null) {
                    throw new DomainException($esPersonal
                        ? 'El personal no existe, fue eliminado o no pertenece a esta empresa.'
                        : 'El huésped no existe o no pertenece a esta empresa.');
                }
                $tipoAnterior = $actual['tipoDocumento'];
                $nacionalidadAnterior = $actual['nacionalidad'];
            }
            $datosHuesped = gestaloValidarDatosHuesped(
                $idEmpresa,
                $texto('nombres'),
                $texto('apellidos'),
                $texto('tipoDocumento'),
                $texto('numeroDocumento'),
                array_key_exists('fechaNacimiento', $_POST) ? (is_string($_POST['fechaNacimiento']) ? $_POST['fechaNacimiento'] : null) : null,
                array_key_exists('nacionalidad', $_POST) ? (is_string($_POST['nacionalidad']) ? $_POST['nacionalidad'] : null) : null,
                array_key_exists('telefono', $_POST) ? (is_string($_POST['telefono']) ? $_POST['telefono'] : null) : null,
                array_key_exists('correo', $_POST) ? (is_string($_POST['correo']) ? $_POST['correo'] : null) : null,
                array_key_exists('direccion', $_POST) ? (is_string($_POST['direccion']) ? $_POST['direccion'] : null) : null,
                $tipoAnterior,
                $nacionalidadAnterior,
                in_array($accion, ['personal_crear', 'personal_actualizar'], true) ? 'personal' : 'huésped'
            );
            $datos = $datosHuesped;
            $etiquetas = [
                'nombres' => 'Nombres',
                'apellidos' => 'Apellidos',
                'tipoDocumento' => 'Tipo de documento',
                'numeroDocumento' => 'Número de documento',
                'fechaNacimiento' => 'Fecha de nacimiento',
                'nacionalidad' => 'Nacionalidad',
                'telefono' => 'Teléfono',
                'correo' => 'Correo',
                'direccion' => 'Dirección',
            ];
            if (in_array($accion, ['huesped_actualizar', 'personal_actualizar'], true)) {
                $esPersonal = $accion === 'personal_actualizar';
                $datos[$esPersonal ? 'idPersonal' : 'idHuesped'] = (string) $id;
                $antes = array_intersect_key($actual, $etiquetas);
                $identificacion = [$esPersonal ? 'Personal (ID)' : 'Huésped (ID)' => (string) $id];
                $despues = $datosHuesped;
            } else {
                $antes = null;
                $despues = $datosHuesped;
            }
            break;
        case 'alojamiento_eliminar':
            if (($_POST['tipo'] ?? null) !== 'alojamiento') {
                throw new InvalidArgumentException('La solicitud debe corresponder a la eliminación de un alojamiento.');
            }
            return gestaloDatosConfirmacionEliminacion($pdo, $idEmpresa, $nombreEmpresa);
        case 'alojamiento_restaurar':
        case 'alojamiento_trasladar_eliminado':
            throw new DomainException('Los alojamientos eliminados no se pueden restaurar ni trasladar.');
        case 'inmueble_restaurar':
            throw new DomainException('Los inmuebles eliminados no se pueden restaurar.');
        case 'inmueble_eliminar':
            return gestaloDatosConfirmacionEliminacion($pdo, $idEmpresa, $nombreEmpresa);
        case 'inmueble_crear':
        case 'inmueble_actualizar':
            [$nombre, $direccion, $zona] = gestaloValidarDatosInmueble(
                $idEmpresa, $texto('nombreInmueble'), $texto('direccionInmueble'), $texto('zonaHoraria')
            );
            $entrada = gestaloValidarHoraInmueble($texto('horaEntrada'), 'entrada');
            $salida = gestaloValidarHoraInmueble($texto('horaSalida'), 'salida');
            $datos = ['nombreInmueble' => $nombre, 'direccionInmueble' => $direccion, 'zonaHoraria' => $zona,
                'horaEntrada' => $entrada, 'horaSalida' => $salida];
            $etiquetas = ['nombreInmueble' => 'Nombre', 'direccionInmueble' => 'Dirección', 'zonaHoraria' => 'Zona horaria',
                'horaEntrada' => 'Hora de entrada', 'horaSalida' => 'Hora de salida'];
            if ($accion === 'inmueble_actualizar') {
                $id = $entero('idInmueble');
                if (array_key_exists('esAlojamiento', $_POST)) {
                    throw new InvalidArgumentException('El tipo del inmueble se define al crear y no se puede cambiar.');
                }
                $estadoInmueble = gestaloDatosEdicionInmueble($pdo, $idEmpresa, $id);
                $registro = $estadoInmueble['inmueble'];
                $datos['idInmueble'] = (string) $id;
                if (array_key_exists('gastosLote', $_POST)) {
                    if (!is_string($_POST['gastosLote'])) {
                        throw new InvalidArgumentException('Los gastos pendientes no son válidos.');
                    }
                    try {
                        if (!is_array(json_decode($_POST['gastosLote'], false, 64, JSON_THROW_ON_ERROR))) {
                            throw new InvalidArgumentException('Los gastos pendientes deben formar una lista.');
                        }
                        $formularios = json_decode($_POST['gastosLote'], true, 64, JSON_THROW_ON_ERROR);
                    } catch (JsonException $e) {
                        throw new InvalidArgumentException('No se pudieron leer los gastos pendientes.', 0, $e);
                    }
                    $loteGastos = gestaloPrepararLoteGastos(
                        $pdo, $idEmpresa, (int) ($_SESSION['usuario_id'] ?? 0), $id, $nombreEmpresa, $formularios
                    );
                    foreach ($loteGastos as $gastoPreparado) {
                        if ($gastoPreparado['antes']['cargo'] !== null
                            || isset($gastoPreparado['datos']['decisionCargo'])) {
                            $mesDestino = (new DateTimeImmutable('now', new DateTimeZone($zona)))->format('Y-n');
                            if ($mesDestino !== $gastoPreparado['antes']['anio'] . '-' . $gastoPreparado['antes']['mes']) {
                                throw new DomainException('La nueva zona cambia el mes del cargo. Guarda primero la zona y vuelve a elegir qué hacer con el cargo.');
                            }
                        }
                    }
                    $datos['gastosLote'] = $_POST['gastosLote'];
                    $estadoInmueble['gastosLote'] = $loteGastos;
                }
                $antes = array_intersect_key($registro, $etiquetas);
                $identificacion['Inmueble (ID)'] = (string) $id;
                gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre, $id);
                $etiquetas['esAlojamiento'] = 'Es también un alojamiento (tipo fijo)';
                $antes['esAlojamiento'] = (string) $registro['esAlojamiento'];
                if ($estadoInmueble['alojamiento'] !== null) {
                    $unico = $estadoInmueble['alojamiento'];
                    $datos['nombreAlojamiento'] = $nombre;
                    $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento($texto('descripcionAlojamiento'));
                    $datos['tipoMonedaAlojamiento'] = gestaloValidarTipoMoneda($texto('tipoMonedaAlojamiento'));
                    $datos['precioAlojamiento'] = gestaloValidarPrecio($texto('precioAlojamiento'));
                    $etiquetas += ['nombreAlojamiento' => 'Nombre del alojamiento',
                        'descripcionAlojamiento' => 'Descripción del alojamiento',
                        'tipoMonedaAlojamiento' => 'Tipo de moneda', 'precioAlojamiento' => 'Precio',
                        'disponibleAlojamiento' => 'Disponible', 'habilitadoAlojamiento' => 'Habilitado del alojamiento'];
                    $antes += ['nombreAlojamiento' => $unico['nombreAlojamiento'],
                        'descripcionAlojamiento' => $unico['descripcion'],
                        'tipoMonedaAlojamiento' => $unico['tipoMoneda'], 'precioAlojamiento' => $unico['precio'],
                        'disponibleAlojamiento' => (string) $unico['disponible'],
                        'habilitadoAlojamiento' => (string) $unico['habilitado']];
                    foreach (['disponibleAlojamiento', 'habilitadoAlojamiento'] as $campo) {
                        if ($check($campo) === '1') {
                            $datos[$campo] = '1';
                        }
                    }
                }
            } else {
                gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre);
                if ((array_key_exists('gastosFijos', $_POST) || array_key_exists('gastosPersonalizados', $_POST))
                    && ($_POST['gastosCompletos'] ?? null) !== '1') {
                    throw new InvalidArgumentException('No se recibieron todos los datos de gastos. Revisa la cantidad e inténtalo de nuevo.');
                }
                if (array_key_exists('gastosCompletos', $_POST)) {
                    if ($_POST['gastosCompletos'] !== '1') {
                        throw new InvalidArgumentException('Los datos de gastos no son válidos.');
                    }
                    $datos['gastosCompletos'] = '1';
                    $datos['gastosFijos'] = $_POST['gastosFijos'] ?? [];
                    $datos['gastosPersonalizados'] = $_POST['gastosPersonalizados'] ?? [];
                }
                $gastosConfirmados = gestaloGastosFijosDesdeFormulario(
                    $datos['gastosFijos'] ?? [], $datos['gastosPersonalizados'] ?? []
                );
                if ($check('habilitado') === '1') {
                    $datos['habilitado'] = '1';
                }
                $etiquetas['habilitado'] = 'Habilitado';
                $etiquetas['esAlojamiento'] = 'Es también un alojamiento';
                if ($check('esAlojamiento') === '1') {
                    $datos['esAlojamiento'] = '1';
                    $datos['nombreAlojamiento'] = $nombre;
                    $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento($texto('descripcionAlojamiento'));
                    $datos['tipoMonedaAlojamiento'] = gestaloValidarTipoMoneda($texto('tipoMonedaAlojamiento'));
                    $datos['precioAlojamiento'] = gestaloValidarPrecio($texto('precioAlojamiento'));
                    $etiquetas += ['nombreAlojamiento' => 'Nombre del alojamiento',
                        'descripcionAlojamiento' => 'Descripción del alojamiento',
                        'tipoMonedaAlojamiento' => 'Tipo de moneda', 'precioAlojamiento' => 'Precio',
                        'disponibleAlojamiento' => 'Disponible', 'habilitadoAlojamiento' => 'Habilitado del alojamiento'];
                    foreach (['disponibleAlojamiento', 'habilitadoAlojamiento'] as $campo) {
                        if ($check($campo) === '1') {
                            $datos[$campo] = '1';
                        }
                    }
                }
            }
            $despues = array_intersect_key($datos, $etiquetas);
            if ($accion === 'inmueble_actualizar') {
                $despues['esAlojamiento'] = $antes['esAlojamiento'];
                if ($estadoInmueble['alojamiento'] !== null) {
                    $despues['disponibleAlojamiento'] = $datos['disponibleAlojamiento'] ?? '0';
                    $despues['habilitadoAlojamiento'] = $datos['habilitadoAlojamiento'] ?? '0';
                }
                $ordenados = [];
                foreach (array_keys($etiquetas) as $campo) {
                    $ordenados[$campo] = $despues[$campo];
                }
                $despues = $ordenados;
            }
            if ($accion === 'inmueble_crear') {
                $despues['habilitado'] = $datos['habilitado'] ?? '0';
                $despues['esAlojamiento'] = $datos['esAlojamiento'] ?? '0';
                if (isset($datos['esAlojamiento'])) {
                    $despues['disponibleAlojamiento'] = $datos['disponibleAlojamiento'] ?? '0';
                    $despues['habilitadoAlojamiento'] = $datos['habilitadoAlojamiento'] ?? '0';
                }
            }
            break;
        case 'alojamiento_crear':
        case 'alojamiento_actualizar':
            $idInmueble = $entero('idInmueble');
            $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $texto('nombreAlojamiento'));
            $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
            if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
                throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
            }
            $datos = ['nombreAlojamiento' => $nombre, 'idInmueble' => (string) $idInmueble];
            foreach (['disponible', 'habilitado'] as $campo) {
                if ($check($campo) === '1') {
                    $datos[$campo] = '1';
                }
            }
            $etiquetas = ['nombreAlojamiento' => 'Nombre', 'idInmueble' => 'Inmueble', 'disponible' => 'Disponible', 'habilitado' => 'Habilitado'];
            if ($accion === 'alojamiento_crear') {
                $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento(
                    array_key_exists('descripcionAlojamiento', $_POST) ? $texto('descripcionAlojamiento') : ''
                );
                $etiquetas['descripcionAlojamiento'] = 'Descripción del alojamiento';
                $datos['tipoMoneda'] = gestaloValidarTipoMoneda($texto('tipoMoneda'));
                $datos['precio'] = gestaloValidarPrecio($texto('precio'));
                $etiquetas += ['tipoMoneda' => 'Tipo de moneda', 'precio' => 'Precio'];
            }
            if ($accion === 'alojamiento_actualizar') {
                $id = $entero('idAlojamiento');
                $registro = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $id);
                if ($registro === null || (int) $registro['eliminado'] !== 0) {
                    throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
                }
                $datos['idAlojamiento'] = (string) $id;
                $antes = [
                    'nombreAlojamiento' => $registro['nombreAlojamiento'],
                    'idInmueble' => (string) $registro['idInmueble'],
                    'disponible' => (string) $registro['disponible'],
                    'habilitado' => (string) $registro['habilitado'],
                    'descripcionAlojamiento' => $registro['descripcion'],
                    'tipoMoneda' => $registro['tipoMoneda'], 'precio' => $registro['precio'],
                ];
                $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento(
                    array_key_exists('descripcionAlojamiento', $_POST) ? $texto('descripcionAlojamiento') : $registro['descripcion']
                );
                $etiquetas['descripcionAlojamiento'] = 'Descripción del alojamiento';
                $datos['tipoMoneda'] = gestaloValidarTipoMoneda($texto('tipoMoneda'));
                $datos['precio'] = gestaloValidarPrecio($texto('precio'));
                $etiquetas += ['tipoMoneda' => 'Tipo de moneda', 'precio' => 'Precio'];
                $identificacion['Alojamiento (ID)'] = (string) $id;
            }
            gestaloComprobarAsignacionAlojamiento($pdo, $idEmpresa, $idInmueble,
                $accion === 'alojamiento_actualizar' ? $id : null);
            if ($accion === 'alojamiento_actualizar') {
                gestaloComprobarNombreAlojamientoUnico($registro, $nombre);
            }
            $despues = [
                'nombreAlojamiento' => $nombre, 'idInmueble' => (string) $idInmueble,
                'disponible' => $datos['disponible'] ?? '0', 'habilitado' => $datos['habilitado'] ?? '0',
            ];
            $despues['descripcionAlojamiento'] = $datos['descripcionAlojamiento'];
            $despues['tipoMoneda'] = $datos['tipoMoneda'];
            $despues['precio'] = $datos['precio'];
            break;
        case 'inmueble_habilitar':
        case 'alojamiento_habilitar':
            $esInmueble = $accion === 'inmueble_habilitar';
            $campoId = $esInmueble ? 'idInmueble' : 'idAlojamiento';
            $id = $entero($campoId);
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado indicado no es válido.');
            }
            $registro = $esInmueble
                ? gestaloBuscarInmueble($pdo, $idEmpresa, $id)
                : gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $id);
            if ($registro === null || (int) $registro['eliminado'] !== 0) {
                throw new DomainException('El registro no existe, fue eliminado o no pertenece a esta empresa.');
            }
            $datos = [$campoId => (string) $id, 'habilitado' => $estado];
            $antes = ['habilitado' => (string) $registro['habilitado']];
            $despues = ['habilitado' => $estado];
            $etiquetas = ['habilitado' => 'Habilitado'];
            $identificacion[($esInmueble ? 'Inmueble' : 'Alojamiento') . ' (ID ' . $id . ')']
                = $registro[$esInmueble ? 'nombreInmueble' : 'nombreAlojamiento'];
            break;
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
    $detalles = [['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa]];
    foreach ($identificacion as $etiqueta => $valor) {
        $detalles[] = ['etiqueta' => $etiqueta, 'nuevo' => $valor];
    }
    foreach ($etiquetas as $campo => $etiqueta) {
        $formatear = static function ($valor) use ($campo, $pdo, $idEmpresa): string {
            if (in_array($campo, ['habilitado', 'disponible', 'vetado', 'esAlojamiento', 'disponibleAlojamiento', 'habilitadoAlojamiento'], true)) {
                if ($campo === 'vetado') {
                    return (string) $valor === '1' ? 'Vetado' : 'Permitido';
                }
                return (string) $valor === '1' ? 'Sí' : 'No';
            }
            if ($campo === 'idInmueble') {
                $registro = gestaloBuscarInmueble($pdo, $idEmpresa, (int) $valor);
                if ($registro === null) {
                    throw new DomainException('El inmueble de la confirmación ya no está disponible.');
                }
                return $registro['nombreInmueble'] . ' (ID ' . $valor . ')';
            }
            return (string) $valor;
        };
        $detalle = ['etiqueta' => $etiqueta, 'nuevo' => $formatear($despues[$campo])];
        if ($antes !== null) {
            $detalle['anterior'] = $formatear($antes[$campo]);
        }
        $detalles[] = $detalle;
    }
    if ($accion === 'inmueble_crear') {
        $nombresGastos = ['alquiler' => 'Alquiler', 'mantenimiento' => 'Mantenimiento',
            'administracion' => 'Administración'];
        foreach ($gastosConfirmados as $gasto) {
            $detalles[] = [
                'etiqueta' => $gasto['nombre'] ?? $nombresGastos[$gasto['tipo']],
                'nuevo' => $gasto['importe'] . ' ' . $gasto['moneda'] . ' al mes; día de pago ' . $gasto['diaCobro'],
            ];
        }
    }
    if ($accion === 'inmueble_actualizar') {
        $gastosGuardados = array_filter(
            gestaloListarGastosMensuales($pdo, $idEmpresa, (int) ($_SESSION['usuario_id'] ?? 0), (int) $datos['idInmueble']),
            static fn(array $gasto): bool => (int) $gasto['configurado'] === 1
        );
        if ($gastosGuardados === []) {
            $detalles[] = ['etiqueta' => 'Gastos fijos guardados', 'nuevo' => 'No hay gastos fijos configurados.'];
        }
        foreach ($gastosGuardados as $gasto) {
            $detalles[] = [
                'etiqueta' => 'Gasto fijo guardado — ' . $gasto['nombreGasto'],
                'nuevo' => $gasto['importe'] . ' ' . $gasto['moneda'] . ' al mes; día de pago '
                    . $gasto['diaCobro'] . '; ' . ((int) $gasto['habilitado'] === 1 ? 'activo' : 'deshabilitado'),
            ];
        }
        foreach ($loteGastos ?? [] as $gastoPreparado) {
            if ($gastoPreparado['sinCambios']) continue;
            foreach (array_slice($gastoPreparado['detalles'], 2) as $detalle) {
                $detalle['etiqueta'] = 'Cambio pendiente — ' . $detalle['etiqueta'];
                $detalles[] = $detalle;
            }
        }
    }
    $titulos = [
        'inmueble_crear' => 'Crear inmueble', 'alojamiento_crear' => 'Crear alojamiento',
        'inmueble_actualizar' => 'Guardar datos del inmueble', 'alojamiento_actualizar' => 'Guardar datos del alojamiento',
        'inmueble_habilitar' => 'Cambiar estado del inmueble', 'alojamiento_habilitar' => 'Cambiar estado del alojamiento',
        'personal_crear' => 'Crear personal', 'personal_actualizar' => 'Guardar datos del personal',
        'huesped_crear' => 'Crear huésped', 'huesped_actualizar' => 'Guardar datos del huésped',
        'huesped_vetar' => 'Cambiar estado del huésped',
        'reservas_modificar' => 'Modificar reserva', 'reservas_confirmar' => 'Confirmar reserva',
        'reservas_cancelar' => 'Cancelar reserva', 'reservas_anular' => 'Anular reserva',
    ];
    return [
        'datos' => $datos, 'antes' => $estadoInmueble ?? $antes, 'detalles' => $detalles,
        'titulo' => $titulos[$accion],
        'sinCambios' => $antes !== null && $antes === $despues
            && ($loteGastos === null || !array_filter($loteGastos, static fn(array $gasto): bool => !$gasto['sinCambios'])),
        'confirmacionObligatoria' => $loteGastos !== null
            && (bool) array_filter($loteGastos, static fn(array $gasto): bool => $gasto['confirmacionObligatoria']),
    ];
}

