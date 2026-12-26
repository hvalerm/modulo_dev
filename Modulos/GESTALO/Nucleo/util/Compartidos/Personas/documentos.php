<?php

function gestaloTiposDocumento(): array
{
    static $tipos = null;
    if ($tipos !== null) {
        return $tipos;
    }
    $paises = [
        'Afganistán', 'Albania', 'Alemania', 'Andorra', 'Angola', 'Antigua y Barbuda',
        'Arabia Saudita', 'Argelia', 'Argentina', 'Armenia', 'Australia', 'Austria',
        'Azerbaiyán', 'Bahamas', 'Bangladés', 'Barbados', 'Baréin', 'Bélgica', 'Belice',
        'Benín', 'Bielorrusia', 'Birmania', 'Bolivia', 'Bosnia y Herzegovina',
        'Botsuana', 'Brasil', 'Brunéi', 'Bulgaria', 'Burkina Faso', 'Burundi', 'Bután',
        'Cabo Verde', 'Camboya', 'Camerún', 'Canadá', 'Catar', 'Chad', 'Chile', 'China',
        'Chipre', 'Colombia', 'Comoras', 'Congo', 'Corea del Norte', 'Corea del Sur',
        'Costa de Marfil', 'Costa Rica', 'Croacia', 'Cuba', 'Dinamarca', 'Dominica',
        'Ecuador', 'Egipto', 'El Salvador', 'Emiratos Árabes Unidos', 'Eritrea',
        'Eslovaquia', 'Eslovenia', 'España', 'Estados Unidos', 'Estonia', 'Esuatini',
        'Etiopía', 'Filipinas', 'Finlandia', 'Fiyi', 'Francia', 'Gabón', 'Gambia',
        'Georgia', 'Ghana', 'Granada', 'Grecia', 'Guatemala', 'Guinea',
        'Guinea-Bisáu', 'Guinea Ecuatorial', 'Guyana', 'Haití', 'Honduras', 'Hungría',
        'India', 'Indonesia', 'Irak', 'Irán', 'Irlanda', 'Islandia', 'Islas Marshall',
        'Islas Salomón', 'Israel', 'Italia', 'Jamaica', 'Japón', 'Jordania',
        'Kazajistán', 'Kenia', 'Kirguistán', 'Kiribati', 'Kuwait', 'Laos', 'Lesoto',
        'Letonia', 'Líbano', 'Liberia', 'Libia', 'Liechtenstein', 'Lituania',
        'Luxemburgo', 'Macedonia del Norte', 'Madagascar', 'Malasia', 'Malaui',
        'Maldivas', 'Malí', 'Malta', 'Marruecos', 'Mauricio', 'Mauritania', 'México',
        'Micronesia', 'Moldavia', 'Mónaco', 'Mongolia', 'Montenegro', 'Mozambique',
        'Namibia', 'Nauru', 'Nepal', 'Nicaragua', 'Níger', 'Nigeria', 'Noruega',
        'Nueva Zelanda', 'Omán', 'Países Bajos', 'Pakistán', 'Palaos', 'Palestina',
        'Panamá', 'Papúa Nueva Guinea', 'Paraguay', 'Perú', 'Polonia', 'Portugal',
        'Reino Unido', 'República Centroafricana', 'República Checa',
        'República Democrática del Congo', 'República Dominicana', 'Ruanda',
        'Rumanía', 'Rusia', 'Samoa', 'San Cristóbal y Nieves', 'San Marino',
        'San Vicente y las Granadinas', 'Santa Lucía', 'Santa Sede',
        'Santo Tomé y Príncipe', 'Senegal', 'Serbia', 'Seychelles', 'Sierra Leona',
        'Singapur', 'Siria', 'Somalia', 'Sri Lanka', 'Sudáfrica', 'Sudán',
        'Sudán del Sur', 'Suecia', 'Suiza', 'Surinam', 'Tailandia', 'Tanzania',
        'Tayikistán', 'Timor Oriental', 'Togo', 'Tonga', 'Trinidad y Tobago',
        'Túnez', 'Turkmenistán', 'Turquía', 'Tuvalu', 'Ucrania', 'Uganda', 'Uruguay',
        'Uzbekistán', 'Vanuatu', 'Venezuela', 'Vietnam', 'Yemen', 'Yibuti',
        'Zambia', 'Zimbabue',
        'Hong Kong', 'Macao', 'Taiwán', 'Kosovo',
    ];
    $tipos = [];
    foreach ($paises as $pais) {
        $tipos['PAS - ' . $pais] = 'Pasaporte';
    }
    foreach ([
        'Argentina' => ['DNI' => 'Documento Nacional de Identidad'],
        'Bolivia' => ['CI' => 'Cédula de Identidad', 'CE' => 'Cédula de Identidad de Extranjero'],
        'Brasil' => ['CIN' => 'Carteira de Identidade Nacional', 'RG' => 'Registro Geral'],
        'Colombia' => ['CC' => 'Cédula de Ciudadanía', 'CE' => 'Cédula de Extranjería'],
        'Costa Rica' => ['CI' => 'Cédula de Identidad', 'DIMEX' => 'Documento de Identificación de Migrantes Extranjeros'],
        'Ecuador' => ['CI' => 'Cédula de Identidad', 'CE' => 'Cédula de Extranjería'],
        'El Salvador' => ['DUI' => 'Documento Único de Identidad'],
        'España' => ['DNI' => 'Documento Nacional de Identidad'],
        'Francia' => ['CNI' => 'Carte nationale d’identité'],
        'Guatemala' => ['DPI' => 'Documento Personal de Identificación'],
        'México' => ['INE' => 'Credencial para votar del Instituto Nacional Electoral'],
        'Pakistán' => ['CNIC' => 'Computerised National Identity Card', 'NICOP' => 'National Identity Card for Overseas Pakistanis'],
        'Paraguay' => ['CI' => 'Cédula de Identidad'],
        'Perú' => ['DNI' => 'Documento Nacional de Identidad', 'CE' => 'Carné de Extranjería'],
        'Singapur' => ['NRIC' => 'National Registration Identity Card'],
        'Uruguay' => ['CI' => 'Cédula de Identidad'],
    ] as $pais => $documentos) {
        foreach ($documentos as $sigla => $nombre) {
            $tipos[$sigla . ' - ' . $pais] = $nombre;
        }
    }
    ksort($tipos, SORT_STRING);
    return $tipos;
}

function gestaloValidarTipoDocumento(string $tipo, ?string $anterior = null): string
{
    $tipo = trim($tipo);
    if ($tipo === '' || mb_strlen($tipo, 'UTF-8') > 60
        || (!isset(gestaloTiposDocumento()[$tipo]) && $tipo !== $anterior)) {
        throw new InvalidArgumentException('Selecciona un tipo de documento válido del catálogo.');
    }
    return $tipo;
}
