<?php
require_once __DIR__ . '/Nucleo/util/db.php';
require_once __DIR__ . '/Nucleo/util/consultas.php';

return static function (array $modulo, string $nombreWeb): array {
    $icono = 'M2 4h2v9h7V8h7a4 4 0 0 1 4 4v8h-2v-3H4v3H2zM5 10a2.5 2.5 0 1 1 5 0 2.5 2.5 0 0 1-5 0z';
    $iconoConfiguracion = 'M19.14 12.94c.04-.31.06-.62.06-.94s-.02-.63-.07-.94l2.03-1.58a.5.5 0 0 0 .12-.64l-1.92-3.32a.5.5 0 0 0-.61-.22l-2.39.96a7.28 7.28 0 0 0-1.63-.94L14.37 2.8a.5.5 0 0 0-.5-.42h-3.84a.5.5 0 0 0-.5.42l-.36 2.52c-.59.23-1.14.55-1.63.94l-2.39-.96a.5.5 0 0 0-.61.22L2.62 8.84a.5.5 0 0 0 .12.64l2.03 1.58c-.05.31-.07.63-.07.94s.02.63.07.94l-2.03 1.58a.5.5 0 0 0-.12.64l1.92 3.32a.5.5 0 0 0 .61.22l2.39-.96c.49.39 1.04.71 1.63.94l.36 2.52a.5.5 0 0 0 .5.42h3.84a.5.5 0 0 0 .5-.42l.36-2.52c.59-.23 1.14-.55 1.63-.94l2.39.96a.5.5 0 0 0 .61-.22l1.92-3.32a.5.5 0 0 0-.12-.64l-2.03-1.58zM12 15.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z';
    $iconoGeneral = 'M3 3h8v8H3zm10 0h8v5h-8zm0 7h8v11h-8zM3 13h8v8H3z';
    $iconoPersona = 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-4.42 0-8 2.24-8 5v2h16v-2c0-2.76-3.58-5-8-5z';
    $iconoPropiedades = GESTALO_ICONO_INMUEBLE;
    $iconoPersonal = 'M9 3a4 4 0 1 1 0 8 4 4 0 0 1 0-8zm7 2a3 3 0 1 1 0 6 3 3 0 0 1 0-6zM2 19c0-3.3 3.1-6 7-6s7 2.7 7 6v2H2zm14-6c3.3 0 6 2.2 6 5v3h-4v-2c0-2.3-.9-4.4-2.4-6z';
    $iconoInventario = 'M3 4h18v5H3zm1 7h16v10H4zm6 2v2h4v-2z';
    $iconoLista = 'M4 4h16v16H4zm4 3v2h2V7zm4 0v2h5V7zm-4 4v2h2v-2zm4 0v2h5v-2zm-4 4v2h2v-2zm4 0v2h5v-2z';
    $iconoAsignar = 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-8 8c0-2.76 3.58-5 8-5 1.27 0 2.47.18 3.53.51A5.5 5.5 0 0 0 17 19v1H4zm15-7v3h3v2h-3v3h-2v-3h-3v-2h3v-3z';
    $iconoAnular = 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm5 11H7v-2h10z';
    $iconoVacaciones = GESTALO_ICONO_CALENDARIO;
    $iconoEntrada = 'M3 4h18v16H3zm8 0v6H7l5 6 5-6h-4V4z';
    $iconoSalida = 'M3 4h18v16H3zm8 13v-6H7l5-6 5 6h-4v6z';
    $iconoEstado = 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm-1 14-4-4 1.4-1.4L11 14.2l5.6-5.6L18 10z';
    $iconoCrear = 'M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zm-6 12v4h-2v-4H7v-2h4V9h2v4h4v2z';
    $iconoHabilitar = 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm-1 14-4-4 1.4-1.4L11 14.2l5.6-5.6L18 10z';
    $iconoActualizar = 'M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.04a1 1 0 0 0 0-1.41l-2.5-2.5a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75z';
    $iconoEliminar = 'M6 19a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V7H6zm13-15h-3.5l-1-1h-5l-1 1H5v2h14z';
    $iconoHuesped = 'M12 3a4 4 0 1 1 0 8 4 4 0 0 1 0-8zM4 20c0-4 3.6-7 8-7s8 3 8 7v1H4z';
    $iconoEstancias = GESTALO_ICONO_CALENDARIO;
    $iconoConfirmar = $iconoHabilitar;
    $iconoCancelar = 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm5.6 13.6L16.2 17 12 12.8 7.8 17l-1.4-1.4 4.2-4.2-4.2-4.2L7.8 5.8 12 10l4.2-4.2 1.4 1.4-4.2 4.2z';
    $iconoElegir = 'M4 4h16v16H4zm3 7 3 3 7-7 1.4 1.4L10 17l-4.4-4.6z';
    $iconoPreferencias = 'M4 4h16v2H4zm0 7h16v2H4zm0 7h16v2H4zM7 2v6H5V2zm8 7v6h-2V9zm-6 7v6H7v-6z';
    $iconoCategoriaCrear = 'M3 5h11l7 7-9 9-9-9zm4 3a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm9 3v2h2v2h2v-2h-2v-2z';
    $iconoCategoriaEditar = 'M3 5h11l7 7-9 9-9-9zm4 3a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm8 7 4-4 2 2-4 4-2 .5z';
    $iconoMover = 'M7 7V4L2 9l5 5v-3h10v3l5-5-5-5v3zm10 10v3l5-5-5-5v3H7v-3l-5 5 5 5v-3z';
    $listas = ['disponibles' => [], 'ocupados' => []];
    $inmueblesMenu = [];
    $idEmpresa = 0;
    $mensajeDisponibles = 'No hay alojamientos disponibles.';
    $mensajeOcupados = 'No hay alojamientos ocupados.';
    try {
        $idEmpresa = filter_var($modulo['idEmpresa'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idEmpresa === false) {
            throw new UnexpectedValueException('Falta la empresa del modulo.');
        }
        $listas = gestaloListasMenu(
            gestaloListarAlojamientos(getGestaloPDO(), $idEmpresa),
            empty($modulo['multiempresa']) ? $idEmpresa : null
        );
        $inmueblesMenu = gestaloInmueblesMenu(
            gestaloListarInmueblesNoEliminados(getGestaloPDO(), $idEmpresa, true),
            empty($modulo['multiempresa']) ? $idEmpresa : null
        );
    } catch (PDOException | RuntimeException | UnexpectedValueException $e) {
        error_log('GESTALO: no se pudo cargar el menu de alojamientos: ' . $e->getMessage());
        $mensajeDisponibles = 'No se pudieron cargar los alojamientos. Contacta al administrador.';
        $mensajeOcupados = $mensajeDisponibles;
    }

    return [
        'principal' => [$modulo['nombreModulo'], $icono, [
            ['Dashboard', [
                ['General', null, null, 'general', $iconoGeneral],
                ['Personal', null, null, 'personal', $iconoPersona],
                ['Alojamiento', null, null, 'inmueble-alojamiento', $icono],
                ['Inventario', null, null, 'inventario', $iconoInventario],
            ], null, 'dashboard', 'M3 3h8v8H3zm10 0h8v5h-8zM13 10h8v11h-8zM3 13h8v8H3z'],
            ['Mis propiedades', array_merge([
                ['Listar', null, '../Modulos/GESTALO/Nucleo/listar.php'
                    . (empty($modulo['multiempresa']) ? '?empresa=' . $idEmpresa : ''), 'listar', $iconoLista],
                ['Disponibles', $listas['disponibles'], null, 'disponibles', 'M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zm-1 14 6-6-1.4-1.4-4.6 4.6-2.6-2.6L7 12z', $mensajeDisponibles, 'gestalo-disponibles'],
                ['Ocupados', $listas['ocupados'], null, 'ocupados', 'M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zM7 11v2h10v-2z', $mensajeOcupados, 'gestalo-ocupados'],
            ], $inmueblesMenu), null, 'alojamiento', $iconoPropiedades, 'No hay propiedades.', 'gestalo-propiedades-' . $idEmpresa],
            ['Mi personal', [
                ['Tareas', [
                    ['Asignar', null, null, 'asignar', $iconoAsignar],
                    ['Anular', null, null, 'anular', $iconoAnular],
                ], null, 'tareas', 'M5 3h14v18H5zm3 4v2h2V7zm4 0v2h4V7zm-4 4v2h2v-2zm4 0v2h4v-2zm-4 4v2h2v-2zm4 0v2h4v-2z'],
                ['Vacaciones', [
                    ['Asignar', null, null, 'asignar', $iconoAsignar],
                    ['Anular', null, null, 'anular', $iconoAnular],
                ], null, 'vacaciones', $iconoVacaciones],
            ], null, 'personal-limpieza', $iconoPersonal],
            ['Inventario', [
                ['Entrada', null, null, 'entrada', $iconoEntrada],
                ['Salida', null, null, 'salida', $iconoSalida],
                ['Situación', null, null, 'actual', $iconoLista],
            ], null, 'kardex', $iconoInventario],
        ], null, 'modulo-' . (int) $modulo['idModulo']],
        'script' => '../Modulos/GESTALO/menuLateral.js',
        'configuracion' => [$modulo['nombreModulo'], [
            ['Mis propiedades', [
                ['Inmuebles', [
                    ['Crear', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Crear/crear.php', 'crear', $iconoCrear],
                    ['Habilitar/Deshabilitar', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Habilitar/habilitar.php', 'habilitar', $iconoHabilitar],
                    ['Actualizar datos', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/actualizar.php', 'actualizar', $iconoActualizar],
                    ['Eliminar', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Eliminar/eliminar.php', 'eliminar', $iconoEliminar],
                ], null, 'inmuebles', $iconoPropiedades],
                ['Alojamientos', [
                    ['Crear', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Crear/crear.php', 'crear', $iconoCrear],
                    ['Habilitar/Deshabilitar', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Habilitar/habilitar.php', 'habilitar', $iconoHabilitar],
                    ['Actualizar datos', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Actualizar/actualizar.php', 'actualizar', $iconoActualizar],
                    ['Eliminar', null, '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Eliminar/eliminar.php', 'eliminar', $iconoEliminar],
                ], null, 'alojamientos', $icono],
            ], null, 'mis-propiedades', $iconoPropiedades],
            ['Mi Personal', [
                ['Crear', null, '../Modulos/GESTALO/Configuracion/MiPersonal/Crear/crear.php', 'crear', $iconoCrear],
                ['Habilitar/Inhabilitar', null, '../Modulos/GESTALO/Configuracion/MiPersonal/Habilitar/habilitar.php', 'habilitar', $iconoHabilitar],
                ['Actualizar datos', null, '../Modulos/GESTALO/Configuracion/MiPersonal/Actualizar/actualizar.php', 'actualizar', $iconoActualizar],
                ['Eliminar', null, '../Modulos/GESTALO/Configuracion/MiPersonal/Eliminar/eliminar.php', 'eliminar', $iconoEliminar],
            ], null, 'personal', $iconoPersonal],
            ['Mis huéspedes', [
                ['Crear', null, '../Modulos/GESTALO/Configuracion/MisHuespedes/Crear/crear.php', 'crear', $iconoCrear],
                ['Actualizar datos', null, '../Modulos/GESTALO/Configuracion/MisHuespedes/Actualizar/actualizar.php', 'actualizar', $iconoActualizar],
                ['Vetar/Permitir', null, '../Modulos/GESTALO/Configuracion/MisHuespedes/Vetar/vetar.php', 'vetar', $iconoEstado],
            ], null, 'huesped', $iconoHuesped],
            ['Mis estancias', [
                ['Modificar', null, '../Modulos/GESTALO/Configuracion/Estancias/Modificar/modificar.php', 'modificar', $iconoActualizar],
                ['Confirmar', null, '../Modulos/GESTALO/Configuracion/Estancias/Confirmar/confirmar.php', 'confirmar', $iconoConfirmar],
                ['Cancelar', null, '../Modulos/GESTALO/Configuracion/Estancias/Cancelar/cancelar.php', 'cancelar', $iconoCancelar],
                ['Anular', null, '../Modulos/GESTALO/Configuracion/Estancias/Anular/anular.php', 'anular', $iconoAnular],
            ], null, 'estancias', $iconoEstancias],
            ['Mis plataformas', [
                ['Elegir', null, '../Modulos/GESTALO/Configuracion/Plataformas/Elegir/elegir.php', 'elegir', $iconoElegir],
                ['Configurar', null, '../Modulos/GESTALO/Configuracion/Plataformas/Configurar/configurar.php', 'configurar', $iconoConfiguracion],
            ], null, 'plataformas', 'M3 4h18v13H3zm2 2v9h14V6zm3 13h8v2H8z'],
            ['Preferencias', [
                ['Confirmaciones', null, '../Modulos/GESTALO/Configuracion/Preferencias/Confirmaciones/confirmaciones.php', 'confirmaciones', $iconoPreferencias],
            ], null, 'preferencias', $iconoPreferencias],
            ['Inventario', [
                ['Crear categoría', null, null, 'crear-categoria', $iconoCategoriaCrear],
                ['Editar categoría', null, null, 'eliminar-categoria', $iconoCategoriaEditar],
                ['Mover entre categorías', null, null, 'mover-inventario', $iconoMover],
            ], null, 'kardex', $iconoInventario],
            ['Exportar datos', null, null, 'exportar-datos', 'M11 3h2v9l3-3 1.4 1.4L12 16l-5.4-5.6L8 9l3 3zM4 15h2v4h12v-4h2v6H4z'],
        ], null, 'config-gestalo', $iconoConfiguracion],
    ];
};
