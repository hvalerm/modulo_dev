Desarrollo - resumenes de sesion

Esta carpeta guarda un resumen por sesion de trabajo. Su proposito es que
otro agente pueda entender los cambios realizados y continuar el proceso
sin cargar todo el chat de la sesion anterior.

Contenido esperado de cada resumen
----------------------------------
- Submenu u objetivo en desarrollo y fecha de la sesion.
- Cambios realizados: archivos creados/modificados/movidos y por que.
- Decisiones tomadas con el usuario (y alternativas descartadas).
- Validaciones ejecutadas (pruebas, navegador) y su resultado.
- Estado actual y pasos pendientes para que otro agente continue.

Notas
-----
- Esta carpeta es documentacion interna del repositorio: no se copia al
  anfitrion con el modulo desplegable Modulos/GESTALO.
- Mantener los resumenes concisos y actualizados; un archivo por sesion,
  con el nombre que indique el usuario.

Resumen de sesion - mejora - filtros - 2026-12-17
-------------------------------------------------
- Objetivo: aplicar borde punteado a todos los campos de filtro del sistema.
- Cambios: Modulos/GESTALO/Configuracion/util/interacciones.php usa
  border-style: dotted !important para todos los input[type="search"], evitando
  que reglas locales solidas reemplazen el estilo requerido.
- Decisiones: se uso la regla CSS global compartida, sin cambiar campos que
  no son filtros ni modificar el HTML de las paginas.
- Validacion: php -l superado sin errores y regla CSS verificada en el archivo
  compartido. Comprobacion visual en navegador pendiente.
- Estado: cambio aplicado en el modulo desplegable; pendiente actualizar la
  copia de vista previa si existe una copia distinta en el entorno.

Resumen de sesion - mejora global de filtros - 2026-12-20
----------------------------------------------------------
- Objetivo: en cada filtro asociado a un combo, seleccionar su unica alternativa
  coincidente sin contar la opcion generica.
- Cambios: Configuracion/util/interacciones.php centraliza la regla y dispara
  change al cambiar la seleccion. Se actualizaron los filtros de monedas,
  combos de catalogo, personal de vacaciones, inmuebles, alojamientos,
  destinos de eliminacion y reservas para confirmar/modificar.
- Documentacion: actualizados los README del modulo y de Configuracion.
- Decisiones: si hay varias coincidencias se conserva la seleccion actual solo
  cuando sigue coincidiendo; si ninguna coincide, se deja sin seleccion.
- Validaciones: php -l en los ocho PHP modificados, tests/vacaciones_registro.php,
  tests/inmueble_actualizar.php y git diff --check correctos. Prueba aislada en
  navegador con Playwright verifico coincidencia unica, exclusion de la opcion
  generica, conservacion entre varias coincidencias y limpieza sin resultados.
  Sin acciones sobre la base de datos.
- Estado: implementado y validado; no se comprobo en la aplicacion desplegada.

Continuacion - resaltado de filtros - 2026-12-20
-------------------------------------------------
- Solicitud: mostrar una linea discontinua negra al enfocar un filtro.
- Cambio: Configuracion/util/interacciones.php agrega un contorno dashed negro
  al foco de los input de busqueda, sin modificar los demas controles.
- Documentacion: Configuracion/README.txt actualizado.
- Validaciones: php -l y git diff --check correctos. Prueba aislada con
  Playwright confirma foco dashed negro en busqueda y conserva el contorno
  solido azul en otro campo.
- Estado: implementado y validado; no se verifico en el sitio desplegado.

Continuacion - diagnostico de filtros - 2026-12-20
----------------------------------------------------
- Objetivo: localizar filtros que no aplican la busqueda en GESTALO.
- Hallazgos: el filtro de huespedes del calendario conserva siempre la opcion
  seleccionada aunque no coincida; el filtro local de Mi Personal usa hidden,
  pero una regla responsive display:block puede impedir que oculte filas.
- Cambios: el filtro del calendario ahora usa el helper compartido y filtra
  tambien la opcion seleccionada; el filtro local agrega una clase y una regla
  especifica para que hidden oculte filas en vista responsive.
- Documentacion: README de GESTALO describe el filtro del titular; README de
  Configuracion aclara el comportamiento responsive del filtro local.
- Validaciones: php -l para interacciones.php y calendario.php; Playwright
  verifico seleccion filtrada y ocultamiento a 390px. reserva.js se cargo en
  navegador para validar sintaxis. Tests monedas.php, documentos.php y
  nacionalidades.php pasaron sin BD; git diff --check correcto.
- Estado: causas corregidas y filtros interactivos revisados; sin acciones de BD.

Continuacion - resaltado del menu - 2026-12-22
------------------------------------------------
- Objetivo: destacar en negrita menus y submenus desplegados o seleccionados.
- Cambio: el CSS del anfitrion resalta los grupos abiertos y enlaces activos
  en todos los niveles, incluidos los elementos dinamicos de GESTALO.
- Documentacion: Complementos/README.txt actualizado. La vista previa fue
  retirada; se modifica el anfitrion real.
- Validaciones: php -l y git diff --check correctos. Prueba aislada con
  Playwright reproduce el CSS: grupos abiertos y enlaces activos en 700;
  grupos cerrados y enlaces inactivos en 400, tambien al cerrar un grupo.
- Estado: implementado; sin comprobacion en el sitio desplegado ni uso de BD.

Continuacion - error 403 en menuLateral.js - 2026-12-22
--------------------------------------------------------
- Hallazgo: el allowlist de HTTPS local permitia archivos JavaScript solo
  dentro de Nucleo, Configuracion, Inventario y Personal; no incluia
  Modulos/GESTALO/menuLateral.js en la raiz del modulo.
- Cambio: se permitio unicamente esa ruta exacta en iniciar-https.ps1.
- Documentacion: Complementos/README.txt actualizado.
- Validacion: sintaxis PowerShell correcta, comprobacion de la ruta exacta y
  exclusion de menuLateral.php correctas; git diff --check sin errores.
- Para aplicar: reiniciar el servidor HTTPS local para regenerar su configuracion.

Continuacion - instrucciones de inicio - 2026-12-22
---------------------------------------------------
- Solicitud: quitar las instrucciones de preguntar por el submenu y el archivo
  del resumen al iniciar, y de actualizarlo tras cada accion.
- Cambio: retiradas de AGENTS.md y de Desarrollo/README.txt.

Continuacion - subrayado del menu - 2026-12-22
------------------------------------------------
- Objetivo: subrayar tambien los menus desplegados y accesos seleccionados.
- Cambio: el CSS del anfitrion subraya sus etiquetas conservando la negrita.
- Documentacion: Complementos/README.txt actualizado.
- Validaciones: php -l y git diff --check correctos; prueba aislada con
  Playwright confirma negrita y subrayado en abiertos y activos, y su ausencia
  en cerrados e inactivos, incluso despues de cerrar un grupo.
- Estado: implementado; sin comprobacion en el sitio desplegado ni uso de BD.
