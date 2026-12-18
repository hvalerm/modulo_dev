<?php
$puerto = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
if ($puerto === false) {
    throw new InvalidArgumentException('Indica el puerto de un Apache aislado en localhost.');
}
$contexto = stream_context_create(['http' => [
    'method' => 'GET',
    'header' => "Host: ejemplo.test\r\nX-Forwarded-Proto: https\r\n",
    'follow_location' => 0,
    'ignore_errors' => true,
    'timeout' => 5,
]]);
foreach (['' => '/Complementos/login.php', '?origen=prueba' => '/Complementos/login.php?origen=prueba'] as $consulta => $destino) {
    $respuesta = file_get_contents('http://127.0.0.1:' . $puerto . '/' . $consulta, false, $contexto);
    if ($respuesta === false || !isset($http_response_header)) {
        throw new RuntimeException('No se pudo consultar el Apache aislado.');
    }
    $ubicaciones = array_values(array_filter($http_response_header,
        static fn(string $cabecera): bool => strncasecmp($cabecera, 'Location:', 9) === 0));
    if (!preg_match('/^HTTP\/\S+ 302\b/', $http_response_header[0] ?? '')
        || count($ubicaciones) !== 1 || trim(substr($ubicaciones[0], 9)) !== $destino) {
        throw new RuntimeException('La redirección no conserva el origen público: ' . implode(' | ', $http_response_header));
    }
}
foreach (['ejemplo.test' => 'https://ejemplo.test/Complementos/',
          'ejemplo.test:8443' => 'https://ejemplo.test:8443/Complementos/'] as $host => $destino) {
    $contexto = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "Host: $host\r\nX-Forwarded-Proto: https\r\n",
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 5,
    ]]);
    $respuesta = file_get_contents('http://127.0.0.1:' . $puerto . '/Complementos', false, $contexto);
    if ($respuesta === false || !isset($http_response_header)) {
        throw new RuntimeException('No se pudo consultar la carpeta en el Apache aislado.');
    }
    $ubicaciones = array_values(array_filter($http_response_header,
        static fn(string $cabecera): bool => strncasecmp($cabecera, 'Location:', 9) === 0));
    if (!preg_match('/^HTTP\/\S+ 301\b/', $http_response_header[0] ?? '')
        || count($ubicaciones) !== 1 || trim(substr($ubicaciones[0], 9)) !== $destino) {
        throw new RuntimeException('La redirección de carpeta no conserva el origen público: ' . implode(' | ', $http_response_header));
    }
}
echo "Redirección de inicio: correcta, sin puerto interno.\n";
