<?php
function gestaloConfirmacionInventarioArticulos(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
        case 'articulo_crear_sugeridos':
            $seleccionArticulos = gestaloPrepararArticulosSugeridos(
                $pdo,
                $idEmpresa,
                $_POST['articulosSugeridos'] ?? null
            );
            $detallesArticulos = [['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa]];
            foreach ($seleccionArticulos['articulos'] as $articulo) {
                $detallesArticulos[] = [
                    'etiqueta' => $articulo['nombreCategoria'],
                    'nuevo' => $articulo['nombreArticulo'],
                ];
            }
            return [
                'datos' => ['articulosSugeridos' => $seleccionArticulos['claves']],
                'antes' => $seleccionArticulos['articulos'],
                'titulo' => 'Crear artículos sugeridos',
                'pregunta' => 'Se crearán solo los artículos seleccionados, sin existencias ni requisito de vencimiento. ¿Deseas continuar?',
                'sinCambios' => false,
                'detalles' => $detallesArticulos,
            ];
        case 'articulo_crear':
            $idCategoria = $entero('idCategoria');
            $datosArticulo = gestaloValidarDatosArticulo(
                $idEmpresa,
                $idCategoria,
                $texto('nombreArticulo'),
                $texto('descripcion'),
                $check('requiereVencimiento')
            );
            $categoria = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria);
            if ($categoria === null || $categoria['habilitado'] !== '1') {
                throw new DomainException('Selecciona una categoría habilitada de esta empresa.');
            }
            gestaloComprobarNombreArticulo($pdo, $idEmpresa, $idCategoria, $datosArticulo['nombreArticulo']);
            return [
                'datos' => $datosArticulo,
                'antes' => null,
                'titulo' => 'Crear artículo',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Artículo', 'nuevo' => $datosArticulo['nombreArticulo']],
                    ['etiqueta' => 'Categoría', 'nuevo' => $categoria['nombreCategoria']],
                    ['etiqueta' => 'Clasificación', 'nuevo' => gestaloEtiquetaTipoArticulo($categoria['tipoArticulo'])],
                    ['etiqueta' => 'Descripción', 'nuevo' => $datosArticulo['descripcion'] !== '' ? $datosArticulo['descripcion'] : 'Sin descripción'],
                    ['etiqueta' => 'Requiere fecha de vencimiento', 'nuevo' => $datosArticulo['requiereVencimiento'] === '1' ? 'Sí' : 'No'],
                ],
            ];
        case 'articulo_actualizar':
            $idArticulo = $entero('idArticulo');
            $idCategoria = $entero('idCategoria');
            $actual = gestaloBuscarArticulo($pdo, $idEmpresa, $idArticulo);
            if ($actual === null) {
                throw new DomainException('El artículo no existe o no pertenece a esta empresa.');
            }
            $datosArticulo = gestaloValidarDatosArticulo(
                $idEmpresa,
                $idCategoria,
                $texto('nombreArticulo'),
                $texto('descripcion'),
                $check('requiereVencimiento')
            );
            $categoria = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria);
            if ($categoria === null
                || ($categoria['habilitado'] !== '1' && (string) $idCategoria !== $actual['idCategoria'])) {
                throw new DomainException('Selecciona una categoría habilitada de esta empresa o conserva la categoría actual.');
            }
            if ((string) $idCategoria !== $actual['idCategoria'] || $datosArticulo['nombreArticulo'] !== $actual['nombreArticulo']) {
                gestaloComprobarNombreArticulo($pdo, $idEmpresa, $idCategoria, $datosArticulo['nombreArticulo'], $idArticulo);
            }
            return [
                'datos' => ['idArticulo' => (string) $idArticulo] + $datosArticulo,
                'antes' => $actual,
                'titulo' => 'Actualizar artículo',
                'sinCambios' => $actual['idCategoria'] === $datosArticulo['idCategoria']
                    && $actual['nombreArticulo'] === $datosArticulo['nombreArticulo']
                    && $actual['descripcion'] === $datosArticulo['descripcion']
                    && $actual['requiereVencimiento'] === $datosArticulo['requiereVencimiento'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreArticulo'], 'nuevo' => $datosArticulo['nombreArticulo']],
                    ['etiqueta' => 'Categoría', 'anterior' => $actual['nombreCategoria'], 'nuevo' => $categoria['nombreCategoria']],
                    ['etiqueta' => 'Clasificación', 'nuevo' => gestaloEtiquetaTipoArticulo($categoria['tipoArticulo'])],
                    ['etiqueta' => 'Descripción', 'anterior' => $actual['descripcion'] !== '' ? $actual['descripcion'] : 'Sin descripción',
                        'nuevo' => $datosArticulo['descripcion'] !== '' ? $datosArticulo['descripcion'] : 'Sin descripción'],
                    ['etiqueta' => 'Requiere fecha de vencimiento', 'anterior' => $actual['requiereVencimiento'] === '1' ? 'Sí' : 'No',
                        'nuevo' => $datosArticulo['requiereVencimiento'] === '1' ? 'Sí' : 'No'],
                ],
            ];
        case 'articulo_habilitar':
            $idArticulo = $entero('idArticulo');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado del artículo no es válido.');
            }
            $actual = gestaloBuscarArticulo($pdo, $idEmpresa, $idArticulo);
            if ($actual === null) {
                throw new DomainException('El artículo no existe o no pertenece a esta empresa.');
            }
            $detallesArticulo = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Artículo', 'nuevo' => $actual['nombreArticulo']],
                ['etiqueta' => 'Categoría', 'nuevo' => $actual['nombreCategoria']],
                ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado',
                    'nuevo' => $estado === '1' ? 'Habilitado' : 'Inhabilitado'],
                ['etiqueta' => 'Efecto', 'nuevo' => 'Solo cambia el estado del artículo; los datos e historial relacionados se conservan.'],
            ];
            return [
                'datos' => ['idArticulo' => (string) $idArticulo, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar artículo' : 'Inhabilitar artículo',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => $detallesArticulo,
            ];
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
