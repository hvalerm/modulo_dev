<?php
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones-filtros.php';
?>
<!doctype html>
<html lang="es">
<head><meta charset="UTF-8"><title>Prueba del filtro local</title></head>
<body>
<p id="resultado">Ejecutando pruebas...</p>
<div class="tabla-contenedor">
    <table><tbody>
        <tr><td>Casa <strong>Árbol</strong></td><td>Piura</td><td><a href="#">Enlace exclusivo</a></td></tr>
        <tr><td>Casa Mar</td><td>Lima</td><td><form><span>Formulario exclusivo</span></form></td></tr>
        <tr><td>Montaña</td><td>Trujillo</td><td><button>Botón exclusivo</button></td></tr>
    </tbody></table>
</div>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
<script>
    (() => {
        const comprobar = (condicion, mensaje) => { if (!condicion) throw new Error(mensaje); };
        try {
            const filtro = document.getElementById('gestalo-filtro-resultados-cargados');
            const estado = document.getElementById('gestalo-estado-resultados-cargados');
            const filas = Array.from(document.querySelectorAll('tbody tr'));
            const buscar = valor => {
                filtro.value = valor;
                filtro.dispatchEvent(new Event('input', { bubbles: true }));
                return filas.map(fila => !fila.hidden);
            };
            comprobar(estado.textContent.startsWith('3 de 3'), 'El conteo inicial es incorrecto.');
            comprobar(String(buscar('ARBOL')) === 'true,false,false', 'No se encontró el texto con acento.');
            comprobar(estado.textContent.startsWith('1 de 3'), 'El conteo filtrado es incorrecto.');
            comprobar(String(buscar('exclusivo')) === 'false,false,false', 'El texto de las acciones no debe buscarse.');
            comprobar(String(buscar('casa mar')) === 'false,true,false', 'No se encontró el texto del segundo registro.');
            comprobar(String(buscar('')) === 'true,true,true', 'Limpiar el filtro debe mostrar todos los registros.');
            document.getElementById('resultado').textContent = 'Pruebas correctas';
        } catch (error) {
            document.getElementById('resultado').textContent = 'Error: ' + error.message;
            throw error;
        }
    })();
</script>
</body>
</html>
