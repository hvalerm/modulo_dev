<?php
function gestaloConfirmacionInventarioCategorias(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
        case 'categoria_crear':
            $datosCategoria = gestaloValidarDatosCategoria(
                $idEmpresa,
                $texto('nombreCategoria'),
                $texto('tipoArticulo')
            );
            return [
                'datos' => $datosCategoria,
                'antes' => null,
                'titulo' => 'Crear categoría',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Categoría', 'nuevo' => $datosCategoria['nombreCategoria']],
                    ['etiqueta' => 'Tipo de artículo', 'nuevo' => gestaloEtiquetaTipoArticulo($datosCategoria['tipoArticulo'])],
                ],
            ];
        case 'categoria_crear_sugeridas':
            $seleccionCategorias = gestaloPrepararCategoriasSugeridas(
                $pdo,
                $idEmpresa,
                $_POST['categoriasSugeridas'] ?? null
            );
            $detallesCategorias = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ];
            foreach ($seleccionCategorias['categorias'] as $categoria) {
                $detallesCategorias[] = [
                    'etiqueta' => 'Categoría sugerida',
                    'nuevo' => $categoria['nombreCategoria'] . ' — '
                        . gestaloEtiquetaTipoArticulo($categoria['tipoArticulo']),
                ];
            }
            return [
                'datos' => ['categoriasSugeridas' => $seleccionCategorias['claves']],
                'antes' => null,
                'titulo' => 'Crear categorías sugeridas',
                'pregunta' => 'Se crearán solo las categorías seleccionadas para esta empresa. No se crearán artículos ni existencias. ¿Deseas continuar?',
                'sinCambios' => false,
                'detalles' => $detallesCategorias,
            ];
        case 'categoria_actualizar':
            $id = $entero('idCategoria');
            $datosCategoria = gestaloValidarDatosCategoria(
                $idEmpresa,
                $texto('nombreCategoria'),
                $texto('tipoArticulo')
            );
            $actual = gestaloBuscarCategoria($pdo, $idEmpresa, $id);
            if ($actual === null) {
                throw new DomainException('La categoría no existe o no pertenece a esta empresa.');
            }
            if ($actual['tipoArticulo'] !== $datosCategoria['tipoArticulo'] && $actual['cantidadArticulos'] > 0) {
                throw new DomainException('No se puede cambiar el tipo mientras haya artículos asociados a esta categoría.');
            }
            gestaloComprobarNombreCategoria($pdo, $idEmpresa, $datosCategoria['nombreCategoria'], $id);
            return [
                'datos' => ['idCategoria' => (string) $id] + $datosCategoria,
                'antes' => $actual,
                'titulo' => 'Actualizar categoría',
                'sinCambios' => $actual['nombreCategoria'] === $datosCategoria['nombreCategoria']
                    && $actual['tipoArticulo'] === $datosCategoria['tipoArticulo'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreCategoria'], 'nuevo' => $datosCategoria['nombreCategoria']],
                    ['etiqueta' => 'Tipo de artículo', 'anterior' => gestaloEtiquetaTipoArticulo($actual['tipoArticulo']),
                        'nuevo' => gestaloEtiquetaTipoArticulo($datosCategoria['tipoArticulo'])],
                ],
            ];
        case 'categoria_habilitar':
            $id = $entero('idCategoria');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado de la categoría no es válido.');
            }
            $actual = gestaloBuscarCategoria($pdo, $idEmpresa, $id);
            if ($actual === null) {
                throw new DomainException('La categoría no existe o no pertenece a esta empresa.');
            }
            $detallesCategoria = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Categoría', 'nuevo' => $actual['nombreCategoria']],
                ['etiqueta' => 'Tipo de artículo', 'nuevo' => gestaloEtiquetaTipoArticulo($actual['tipoArticulo'])],
                ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitada' : 'Inhabilitada',
                    'nuevo' => $estado === '1' ? 'Habilitada' : 'Inhabilitada'],
            ];
            if ($estado === '0' && $actual['cantidadArticulos'] > 0) {
                $detallesCategoria[] = [
                    'etiqueta' => 'Artículos asociados',
                    'nuevo' => $actual['cantidadArticulos'] . ' artículo(s); conservarán esta categoría y no se eliminarán.',
                ];
            }
            return [
                'datos' => ['idCategoria' => (string) $id, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar categoría' : 'Inhabilitar categoría',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => $detallesCategoria,
            ];
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
