# Instrucciones para agentes

## Al iniciar la sesion

- Preguntar al usuario que submenu se va a desarrollar y en que archivo de
  Desarrollo/ se guardara el resumen de la sesion. Actualizar ese resumen
  tras cada accion completada, no solo al final, para que otro agente pueda
  continuar sin leer el chat. Ver Desarrollo/README.txt.
- Leer los README del area que se va a tocar antes de modificar codigo:
  son el contrato de comportamiento del sistema y deben mantenerse
  actualizados junto con el codigo.
  - Modulos/GESTALO/README.txt: contrato del modulo desplegable.
  - Modulos/GESTALO/Configuracion/README.txt: comportamiento de las paginas
    (popup, avisos, confirmaciones, filtros, eliminacion logica).
  - Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/README.txt:
    comportamiento de la copia de vista previa.
  - Complementos/README.txt y Complementos/ElementosVistaBasica/README.txt:
    plataforma anfitriona y entorno de vista previa.

## Experiencia y comunicacion

- Disenar GESTALO para que sea didactico y facilite que las personas
  comprendan sus opciones y tareas, con nombres claros y ayuda contextual.
- Aplicar principios de marketing social para atraer y mantener clientes:
  comunicar beneficios relevantes con claridad, fomentar la confianza y
  facilitar decisiones informadas, sin mensajes enganosos ni presion indebida.

## Organizacion de archivosE

- Configuracion/ sigue la jerarquia de submenus. Cada acceso del menu es una
  carpeta PascalCase (Crear, Habilitar, Actualizar, Eliminar) con su pagina
  principal del mismo nombre en minusculas y los archivos que solo usa ese
  acceso (por ejemplo detalle.php). No crear paginas sueltas ni carpetas
  vacias para submenus sin implementar.
- Las paginas existen en dos copias que deben mantenerse identicas:
  Modulos/GESTALO (modulo desplegable real) y
  Complementos/ElementosVistaBasica/Modulos/GESTALO (vista previa con datos
  ficticios). Al crear o mover paginas, actualizar ambos menuLateral.php,
  la lista exacta de rutas de Complementos/ElementosVistaBasica/router.php,
  las pruebas y los README correspondientes.

## Acceso a datos de GESTALO

- Todo CRUD implementado de GESTALO, incluidos inmuebles y alojamientos,
  debe usar vistas o procedimientos almacenados, sin acceso directo a
  tablas. La autenticacion y las tablas propias del anfitrion quedan fuera
  de este alcance.
- En el SQL de referencia de GESTALO, no modificar la estructura de tablas:
  otro agente la gestiona. Solo se permite agregar, modificar o quitar. Todo se cumple a menos que se indique lo contrario para cada orden en una sesion
  vistas y procedimientos almacenados. Cada vista o procedimiento nuevo o
  modificado que se desarrolle para GESTALO debe reflejarse en el mismo cambio
  en el SQL de referencia oficial
  (Estructura de base de datos/.../NuevasBD/Produccion/gestalo_prod.sql) y,
  cuando corresponda para instalaciones existentes, en
  Modulos/GESTALO/Nucleo/util/interfaces.sql. No cambiar tablas, columnas,
  indices, claves ni otros objetos del esquema de referencia. Volver a leer la
  estructura cuando el usuario lo indique.
- Mantener el evento existente de purga. Puede acceder directamente a
  tablas porque no es una accion CRUD del modulo y el usuario lo acepto.
