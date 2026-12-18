<?php

function paginasEmpresa(array $items, int $idEmpresa): array
{
    foreach ($items as &$item) {
        if (!is_array($item)) {
            continue;
        }
        if (!empty($item[1])) {
            $item[1] = paginasEmpresa($item[1], $idEmpresa);
        }
        if (!empty($item[2])) {
            $item[2] .= (str_contains($item[2], '?') ? '&' : '?') . 'empresa=' . $idEmpresa;
        }
    }
    return $items;
}

function menuSegunEmpresas(array $definicion, array $grupos, array $asignaciones, bool $multiempresa, string $nombreModulo): array
{
    if ($nombreModulo === 'GESTALO' && $multiempresa && count($asignaciones) === 1 && $asignaciones[0]['vigente']) {
        $definicion['principal'][2] = $grupos[0][1];
    } elseif ($multiempresa || !$asignaciones[0]['vigente']) {
        $definicion['principal'][2] = $grupos;
        $definicion['principal'][3] = null;
    } elseif ($definicion['configuracion'][1]) {
        $definicion['principal'][2][] = [
            'Configuración',
            paginasEmpresa($definicion['configuracion'][1], (int) $asignaciones[0]['idEmpresa']),
            $definicion['configuracion'][2] ?? null,
            $definicion['configuracion'][3] ?? 'configuracion',
            $definicion['configuracion'][4] ?? null,
        ];
    }
    if ($nombreModulo === 'GESTALO' && count($asignaciones) === 1 && $asignaciones[0]['vigente']) {
        array_unshift($definicion['principal'][2], ['tituloEmpresa' => $asignaciones[0]['nombreEmpresa']]);
    }
    return $definicion;
}
