<?php
require_once __DIR__ . '/monedas.php';
require_once __DIR__ . '/../Propiedades/GastosFijos/gastos_fijos.php';
require_once __DIR__ . '/Personas/documentos.php';
require_once __DIR__ . '/Personas/nacionalidades.php';
require_once __DIR__ . '/../Reservas/reservas.php';
require_once __DIR__ . '/../Reservas/Consultas/reservas-consulta.php';

const GESTALO_ICONO_INMUEBLE = 'M2 11 12 3l10 8-1.3 1.6L20 12v9h-6v-6h-4v6H4v-9l-.7.6z';
const GESTALO_ICONO_CALENDARIO = 'M19 4h-1V2h-2v2H8V2H6v2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14zM7 11h3v3H7zm5 0h3v3h-3z';

require_once __DIR__ . '/consultas-base.php';
require_once __DIR__ . '/../Propiedades/Inmuebles/consultas-inmuebles.php';
require_once __DIR__ . '/../Propiedades/Alojamientos/consultas-alojamientos.php';
require_once __DIR__ . '/Menu/consultas-menu.php';
require_once __DIR__ . '/../Personal/Consultas/consultas-personal.php';
require_once __DIR__ . '/Personas/consultas-huespedes.php';
