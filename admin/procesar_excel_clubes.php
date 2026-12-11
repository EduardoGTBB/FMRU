<?php
// admin/procesar_excel_clubes.php
ini_set('display_errors', '0');
ob_start();

require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

if (!function_exists('validar_url_sportsplus_opcional')) {
    function validar_url_sportsplus_opcional(string $url_raw, string $nombre_campo = 'SportsPlus'): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '') return '';
        if (preg_match('/^fmru\.playsports\.plus(\/|$)/i', $url) === 1) $url = 'https://' . $url;
        $partes = parse_url($url);
        $esquema = strtolower((string)($partes['scheme'] ?? ''));
        $host = strtolower((string)($partes['host'] ?? ''));
        if ($esquema !== 'https' || $host !== 'fmru.playsports.plus' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException("El campo «{$nombre_campo}» solo acepta enlaces de https://fmru.playsports.plus.");
        }
        return $url;
    }
}

$estados_mexico = [
    'Aguascalientes', 'Baja California', 'Baja California Sur', 'Campeche', 'Chiapas',
    'Chihuahua', 'Ciudad de México', 'Coahuila', 'Colima', 'Durango', 'Estado de México',
    'Guanajuato', 'Guerrero', 'Hidalgo', 'Jalisco', 'Michoacán', 'Morelos', 'Nayarit',
    'Nuevo León', 'Oaxaca', 'Puebla', 'Querétaro', 'Quintana Roo', 'San Luis Potosí',
    'Sinaloa', 'Sonora', 'Tabasco', 'Tamaulipas', 'Tlaxcala', 'Veracruz', 'Yucatán', 'Zacatecas'
];

$grupos_edad_catalogo = [
    'Mayor', 'Universitario', 'Juvenil', 'Infantil',
    'Infantil / Juvenil', 'Mayor / Juvenil', 'Todas las Edades'
];

$ramas_catalogo = [
    'Varonil / Femenil', 'Varonil', 'Femenil', 'Mixto'
];

$columnas_plantilla = [
    'Nombre del Club',
    'Siglas',
    'Grupo de Edad',
    'División / Rama',
    'Categoría Pública',
    'Estado',
    'Sede y Horarios',
    'Nombre Contacto',
    'Correo Electrónico',
    'Teléfono',
    'Facebook',
    'Instagram',
    'URL SportsPlus (Opcional)',
    'Latitud',
    'Longitud'
];

function responder_json_clubes(int $codigo_http, array $payload): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($codigo_http);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function indice_a_columna_excel(int $index): string {
    $letra = '';
    $n = $index;
    while ($n >= 0) {
        $letra = chr(($n % 26) + 65) . $letra;
        $n = intdiv($n, 26) - 1;
    }
    return $letra;
}

function col_excel_a_indice_club(string $ref): int {
    $letras = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? '';
    if ($letras === '') return -1;
    $indice = 0;
    for ($i = 0, $len = strlen($letras); $i < $len; $i++) {
        $indice = ($indice * 26) + (ord($letras[$i]) - 64);
    }
    return $indice - 1;
}

function sanitizar_celda_salida_excel(string $val): string {
    $v = trim($val);
    if ($v !== '' && preg_match('/^[=+@]/', $v)) {
        return "'" . $v;
    }
    if (preg_match('/^-[A-Za-z=(@]/', $v)) {
        return "'" . $v;
    }
    return $v;
}

function construir_zip_xlsx_clubes(array $entradas_xml): string {
    if (class_exists('ZipArchive')) {
        $tmpFile = tempnam(sys_get_temp_dir(), 'club_xlsx_');
        if ($tmpFile !== false) {
            $zip = new ZipArchive();
            if ($zip->open($tmpFile, ZipArchive::OVERWRITE) === true) {
                foreach ($entradas_xml as $ruta => $contenido) {
                    $zip->addFromString($ruta, $contenido);
                }
                $zip->close();
                $bin = (string)file_get_contents($tmpFile);
                @unlink($tmpFile);
                return $bin;
            }
            @unlink($tmpFile);
        }
    }

    $cuerpo = '';
    $dirCentral = '';
    $offset = 0;
    $total = count($entradas_xml);
    $dosDate = (46 << 9) | (12 << 5) | 10;

    foreach ($entradas_xml as $nombre => $datos) {
        $uncompLen = strlen($datos);
        $crc       = crc32($datos);
        $compDatos = (string)gzdeflate($datos, 6);
        $compLen   = strlen($compDatos);
        $nameLen   = strlen($nombre);

        $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, $dosDate, $crc, $compLen, $uncompLen, $nameLen, 0) . $nombre;
        $cuerpo .= $localHeader . $compDatos;

        $dirCentral .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, 0, $dosDate, $crc, $compLen, $uncompLen, $nameLen, 0, 0, 0, 0, 32, $offset) . $nombre;
        $offset += strlen($localHeader) + $compLen;
    }

    $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $total, $total, strlen($dirCentral), strlen($cuerpo), 0);
    return $cuerpo . $dirCentral . $eocd;
}

function generar_xlsx_clubes(array $columnas, array $filas): string {
    $todas = array_merge([$columnas], $filas);
    $sharedStrings = [];
    $mapaStrings   = [];
    $xmlFilas      = '';

    foreach ($todas as $rIdx => $fila) {
        $numFila = $rIdx + 1;
        $xmlFilas .= '<row r="' . $numFila . '">';
        foreach (array_values($fila) as $cIdx => $valor) {
            $texto = $rIdx === 0 ? (string)$valor : sanitizar_celda_salida_excel((string)$valor);
            if (!isset($mapaStrings[$texto])) {
                $mapaStrings[$texto] = count($sharedStrings);
                $sharedStrings[] = $texto;
            }
            $sId = $mapaStrings[$texto];
            $colRef = indice_a_columna_excel($cIdx) . $numFila;
            $xmlFilas .= '<c r="' . $colRef . '" t="s"><v>' . $sId . '</v></c>';
        }
        $xmlFilas .= '</row>';
    }

    $totalStrings = count($sharedStrings);
    $xmlSst = '';
    foreach ($sharedStrings as $str) {
        $xmlSst .= '<si><t xml:space="preserve">' . htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
    }

    $archivos = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Clubes_FMRU" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            . '</Relationships>',
        'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . $totalStrings . '" uniqueCount="' . $totalStrings . '">'
            . $xmlSst . '</sst>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $xmlFilas . '</sheetData>'
            . '</worksheet>'
    ];

    return construir_zip_xlsx_clubes($archivos);
}

// DESCARGA DE PLANTILLA O EXPORTACIÓN (GET)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['plantilla'])) {
    $modo_plantilla = ($_GET['plantilla'] === 'actuales') ? 'actuales' : 'vacia';
    $formato = (($_GET['fmt'] ?? 'xlsx') === 'csv') ? 'csv' : 'xlsx';
    $filas_exportar = [];

    if ($modo_plantilla === 'actuales') {
        foreach ($db->getClubesAdmin() as $c) {
            $filas_exportar[] = [
                (string)$c['nombre'],
                (string)($c['nombre_corto'] ?? ''),
                (string)$c['grupo_edad'],
                (string)$c['rama'],
                (string)$c['categoria'],
                (string)$c['estado'],
                (string)($c['entrenamiento'] ?? ''),
                (string)($c['contacto_nombre'] ?? ''),
                (string)($c['email'] ?? ''),
                (string)($c['telefono'] ?? ''),
                (string)($c['facebook'] ?? ''),
                (string)($c['instagram'] ?? ''),
                (string)($c['sitio_web'] ?? ''),
                $c['lat'] !== null ? (string)$c['lat'] : '',
                $c['lng'] !== null ? (string)$c['lng'] : ''
            ];
        }
        $nombre_archivo = 'clubes_fmru_actuales';
    } else {
        // Fila 1 con ejemplo de link SportsPlus y Fila 2 con la celda vacía para ilustrar que es opcional
        $filas_exportar = [
            [
                'Legión Cuervos', 'CUE', 'Mayor', 'Varonil / Femenil', 'Mayor Varonil / Femenil',
                'Ciudad de México', 'Mar y Jue: 21:00 hrs.', 'Marcos Amadeo',
                'cuervos@cdmx.com', '55 1234 5678', '', '',
                'https://fmru.playsports.plus/team/94345', '19.3400000', '-99.1500000'
            ],
            [
                'Lobos Occidente', 'LOB', 'Infantil / Juvenil', 'Mixto', 'Infantil / Juvenil',
                'Jalisco', 'Lun y Mié: 18:00 hrs. Parque Metropolitano', '',
                'info@lobosrugby.mx', '', '', '',
                '', '20.6720000', '-103.4357000'
            ]
        ];
        $nombre_archivo = 'plantilla_clubes_fmru';
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if ($formato === 'xlsx') {
        $bin = generar_xlsx_clubes($columnas_plantilla, $filas_exportar);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nombre_archivo . '.xlsx"');
        header('Content-Length: ' . strlen($bin));
        echo $bin;
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nombre_archivo . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $columnas_plantilla, ',', '"', '');
    foreach ($filas_exportar as $f) {
        fputcsv($out, array_map('sanitizar_celda_salida_excel', $f), ',', '"', '');
    }
    fclose($out);
    exit;
}

// IMPORTACIÓN MASIVA DESDE EXCEL / CSV (POST)
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder_json_clubes(405, ['ok' => false, 'message' => 'Método HTTP no permitido.']);
}

if (!validar_csrf()) {
    responder_json_clubes(403, ['ok' => false, 'message' => 'Token de seguridad inválido. Recarga la página e intenta de nuevo.']);
}

if (!isset($_FILES['archivo_excel_clubes']) || $_FILES['archivo_excel_clubes']['error'] !== UPLOAD_ERR_OK) {
    $err = $_FILES['archivo_excel_clubes']['error'] ?? UPLOAD_ERR_NO_FILE;
    $msg = ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE)
        ? 'El archivo supera el límite máximo permitido de 2 MB.'
        : 'Selecciona un archivo Excel (.xlsx) o CSV (.csv) válido.';
    responder_json_clubes(422, ['ok' => false, 'message' => $msg]);
}

$tmp  = (string)$_FILES['archivo_excel_clubes']['tmp_name'];
$name = (string)$_FILES['archivo_excel_clubes']['name'];
$size = (int)$_FILES['archivo_excel_clubes']['size'];
$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$modo = (($_POST['modo_importacion'] ?? 'actualizar_insertar') === 'solo_nuevos') ? 'solo_nuevos' : 'actualizar_insertar';
$publicar_nuevos = (isset($_POST['publicar_nuevos']) && (string)$_POST['publicar_nuevos'] === '1') ? 1 : 0;

if (!is_uploaded_file($tmp) || $size <= 0 || $size > 2 * 1024 * 1024) {
    responder_json_clubes(422, ['ok' => false, 'message' => 'El archivo está vacío o supera los 2 MB permitidos.']);
}

if (!in_array($ext, ['xlsx', 'csv'], true)) {
    responder_json_clubes(422, ['ok' => false, 'message' => 'Formato no permitido. Sube únicamente archivos .xlsx o .csv.']);
}

function limpiar_celda_club(string $val, int $maxLen = 255, bool $permitirMarcador = false): string {
    $limpio = strip_tags(trim($val));
    $limpio = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $limpio) ?? '';
    $limpio = preg_replace('/\s+/u', ' ', trim($limpio)) ?? '';

    // OWASP: Neutralizar inyección de fórmulas (=, +, @) conservando longitudes GPS negativas (-99.13)
    if ($limpio !== '' && preg_match('/^[=+@\']/', $limpio)) {
        $limpio = ltrim($limpio, "=+@'\t\r ");
    } elseif (preg_match('/^-[A-Za-z=(@]/', $limpio)) {
        $limpio = ltrim($limpio, '-');
    }

    // Convertir textos de relleno comunes en Excel a vacío real (excepto en el nombre del club)
    if (!$permitirMarcador && $limpio !== '') {
        $comparar = quitar_acentos_club($limpio);
        $marcadores_vacios = [
            '-', '--', '---', 'n/a', 'na', 'n.a.', 's/n', 'sn', 's/d',
            'ninguno', 'ninguna', 'no tiene', 'no aplica', 'sin dato',
            'sin datos', 'sin red', 'sin redes', 'pendiente', 'null', '#'
        ];
        if (in_array($comparar, $marcadores_vacios, true)) {
            return '';
        }
    }

    return mb_substr($limpio, 0, $maxLen, 'UTF-8');
}

function quitar_acentos_club(string $texto): string {
    $texto = mb_strtolower(trim($texto), 'UTF-8');
    return strtr($texto, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u'
    ]);
}

function extraer_xml_xlsx_clubes(string $rutaTmp, array $objetivos): array {
    $maxUncomp = 8 * 1024 * 1024;
    $resultado = [];

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($rutaTmp) === true) {
            if ($zip->numFiles > 250) {
                $zip->close();
                throw new RuntimeException('Estructura de archivo Excel rechazada por límite de seguridad.');
            }
            foreach ($objetivos as $interno) {
                $stat = $zip->statName($interno);
                if ($stat !== false) {
                    if (($stat['size'] ?? 0) > $maxUncomp) {
                        $zip->close();
                        throw new RuntimeException('El contenido interno del Excel excede el límite seguro.');
                    }
                    $contenido = $zip->getFromName($interno);
                    if ($contenido !== false) {
                        $resultado[$interno] = $contenido;
                    }
                }
            }
            $zip->close();
            if (!empty($resultado)) {
                return $resultado;
            }
        }
    }

    $bin = (string)file_get_contents($rutaTmp);
    $eocdPos = strrpos($bin, "PK\x05\x06");
    if ($eocdPos === false) {
        throw new RuntimeException('El archivo no tiene una estructura válida de Libro de Excel (.xlsx).');
    }

    $eocd = unpack('vdisk/vstart/ventries_disk/ventries/Vcd_size/Vcd_offset', substr($bin, $eocdPos + 4, 16));
    if (!is_array($eocd) || ($eocd['entries'] ?? 0) > 250) {
        throw new RuntimeException('Archivo Excel inválido o demasiado extenso.');
    }

    $pos = (int)$eocd['cd_offset'];
    $totalEntries = (int)$eocd['entries'];
    $binLen = strlen($bin);

    for ($i = 0; $i < $totalEntries; $i++) {
        if ($pos + 46 > $binLen || substr($bin, $pos, 4) !== "PK\x01\x02") break;
        $hdr = unpack('vvm/vve/vflags/vmethod/vmt/vmd/Vcrc/Vcomp/Vuncomp/vnlen/velen/vclen/vds/via/Vea/Vloff', substr($bin, $pos + 4, 42));
        if (!is_array($hdr)) break;

        $entryName = ltrim(str_replace('\\', '/', substr($bin, $pos + 46, (int)$hdr['nlen'])), '/');
        $pos += 46 + (int)$hdr['nlen'] + (int)$hdr['elen'] + (int)$hdr['clen'];

        if (in_array($entryName, $objetivos, true)) {
            if ((int)$hdr['uncomp'] > $maxUncomp) {
                throw new RuntimeException('El archivo Excel excede el tamaño descomprimido permitido.');
            }
            $lOff = (int)$hdr['loff'];
            if ($lOff + 30 > $binLen || substr($bin, $lOff, 4) !== "PK\x03\x04") continue;
            $lHdr = unpack('vnlen/velen', substr($bin, $lOff + 26, 4));
            if (!is_array($lHdr)) continue;

            $dataOffset = $lOff + 30 + (int)$lHdr['nlen'] + (int)$lHdr['elen'];
            $compData   = substr($bin, $dataOffset, (int)$hdr['comp']);

            if ((int)$hdr['method'] === 0) {
                $resultado[$entryName] = $compData;
            } elseif ((int)$hdr['method'] === 8) {
                $inflado = @gzinflate($compData, $maxUncomp);
                if ($inflado !== false) $resultado[$entryName] = $inflado;
            }
        }
    }

    return $resultado;
}

function cargar_xml_seguro_clubes(string $xmlRaw): SimpleXMLElement {
    if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $xmlRaw)) {
        throw new RuntimeException('Archivo XML rechazado por políticas de seguridad (XXE).');
    }
    $xmlLimpio = preg_replace('/\sxmlns\s*=\s*"[^"]*"/', '', $xmlRaw, 1) ?? $xmlRaw;
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xmlLimpio, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if ($xml === false) {
        throw new RuntimeException('No fue posible leer la hoja de cálculo del archivo Excel.');
    }
    return $xml;
}

$mapa_estados = [];
foreach ($estados_mexico as $est) {
    $mapa_estados[quitar_acentos_club($est)] = $est;
}
$mapa_estados['cdmx'] = 'Ciudad de México';
$mapa_estados['df'] = 'Ciudad de México';
$mapa_estados['distrito federal'] = 'Ciudad de México';
$mapa_estados['edomex'] = 'Estado de México';
$mapa_estados['edo mex'] = 'Estado de México';
$mapa_estados['edo. mex.'] = 'Estado de México';
$mapa_estados['mexico'] = 'Estado de México';
$mapa_estados['nl'] = 'Nuevo León';
$mapa_estados['qro'] = 'Querétaro';
$mapa_estados['slp'] = 'San Luis Potosí';
$mapa_estados['bc'] = 'Baja California';
$mapa_estados['bcs'] = 'Baja California Sur';

$mapa_edades = [];
foreach ($grupos_edad_catalogo as $ge) {
    $mapa_edades[quitar_acentos_club($ge)] = $ge;
}
$mapa_edades['all ages'] = 'Todas las Edades';
$mapa_edades['todas'] = 'Todas las Edades';
$mapa_edades['infantil/juvenil'] = 'Infantil / Juvenil';
$mapa_edades['infantil y juvenil'] = 'Infantil / Juvenil';
$mapa_edades['mayor/juvenil'] = 'Mayor / Juvenil';

$mapa_ramas = [];
foreach ($ramas_catalogo as $rm) {
    $mapa_ramas[quitar_acentos_club($rm)] = $rm;
}
$mapa_ramas['varonil/femenil'] = 'Varonil / Femenil';
$mapa_ramas['varonil y femenil'] = 'Varonil / Femenil';
$mapa_ramas['ambas'] = 'Varonil / Femenil';
$mapa_ramas['femenino'] = 'Femenil';
$mapa_ramas['masculino'] = 'Varonil';

try {
    $filas_crudas = [];
    $maxFilas = 1000;

    if ($ext === 'xlsx') {
        if ((string)file_get_contents($tmp, false, null, 0, 4) !== "PK\x03\x04") {
            throw new RuntimeException('El archivo seleccionado no es un Libro de Excel (.xlsx) válido.');
        }

        $objetivos = ['xl/sharedStrings.xml', 'xl/worksheets/sheet1.xml', 'xl/_rels/workbook.xml.rels'];
        $xmls = extraer_xml_xlsx_clubes($tmp, $objetivos);
        $rutaHoja = 'xl/worksheets/sheet1.xml';

        if (!isset($xmls[$rutaHoja]) && isset($xmls['xl/_rels/workbook.xml.rels'])) {
            $rels = cargar_xml_seguro_clubes($xmls['xl/_rels/workbook.xml.rels']);
            foreach ($rels->Relationship as $rel) {
                $target = ltrim((string)($rel['Target'] ?? ''), '/');
                if (str_contains((string)($rel['Type'] ?? ''), '/worksheet') && $target !== '') {
                    $cand = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                    $extra = extraer_xml_xlsx_clubes($tmp, [$cand]);
                    if (isset($extra[$cand])) {
                        $xmls[$cand] = $extra[$cand];
                        $rutaHoja = $cand;
                        break;
                    }
                }
            }
        }

        if (!isset($xmls[$rutaHoja])) {
            throw new RuntimeException('No se encontró la primera hoja de datos en el archivo .xlsx.');
        }

        $sharedStrings = [];
        if (isset($xmls['xl/sharedStrings.xml'])) {
            $sst = cargar_xml_seguro_clubes($xmls['xl/sharedStrings.xml']);
            foreach ($sst->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string)$si->t;
                } elseif (isset($si->r)) {
                    $partes = [];
                    foreach ($si->r as $run) $partes[] = (string)($run->t ?? '');
                    $sharedStrings[] = implode('', $partes);
                } else {
                    $sharedStrings[] = '';
                }
            }
        }

        $sheet = cargar_xml_seguro_clubes($xmls[$rutaHoja]);
        if (isset($sheet->sheetData->row)) {
            foreach ($sheet->sheetData->row as $row) {
                $fila = [];
                $autoCol = 0;
                foreach ($row->c as $c) {
                    $ref = (string)($c['r'] ?? '');
                    $colIdx = $ref !== '' ? col_excel_a_indice_club($ref) : $autoCol;
                    if ($colIdx < 0) $colIdx = $autoCol;
                    $autoCol = $colIdx + 1;

                    $t = (string)($c['t'] ?? '');
                    if ($t === 's') {
                        $val = $sharedStrings[(int)($c->v ?? -1)] ?? '';
                    } elseif ($t === 'inlineStr') {
                        if (isset($c->is->t)) {
                            $val = (string)$c->is->t;
                        } elseif (isset($c->is->r)) {
                            $runs = [];
                            foreach ($c->is->r as $r) $runs[] = (string)($r->t ?? '');
                            $val = implode('', $runs);
                        } else {
                            $val = '';
                        }
                    } else {
                        $val = (string)($c->v ?? '');
                    }
                    $fila[$colIdx] = $val;
                }

                if (!empty($fila)) {
                    ksort($fila);
                    $maxKey = max(array_keys($fila));
                    $norm = [];
                    for ($k = 0; $k <= min($maxKey, 25); $k++) {
                        $norm[$k] = $fila[$k] ?? '';
                    }
                    $filas_crudas[] = $norm;
                }
                if (count($filas_crudas) > $maxFilas) break;
            }
        }
    } else {
        $contenido = (string)file_get_contents($tmp);
        if (str_contains(substr($contenido, 0, 1024), "\x00")) {
            throw new RuntimeException('El archivo CSV contiene caracteres binarios inválidos.');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $lineas = preg_split('/\r\n|\r|\n/', trim($contenido)) ?: [];
        $delim = (substr_count($lineas[0] ?? '', ';') > substr_count($lineas[0] ?? '', ',')) ? ';' : ',';

        foreach ($lineas as $linea) {
            if (trim($linea) === '') continue;
            $filas_crudas[] = str_getcsv($linea, $delim);
            if (count($filas_crudas) > $maxFilas) break;
        }
    }

    if (empty($filas_crudas)) {
        throw new RuntimeException('El archivo está vacío o no contiene filas legibles.');
    }

    $pos = [
        'nombre' => 0, 'nombre_corto' => 1, 'grupo_edad' => 2, 'rama' => 3,
        'categoria' => 4, 'estado' => 5, 'entrenamiento' => 6, 'contacto_nombre' => 7,
        'email' => 8, 'telefono' => 9, 'facebook' => 10, 'instagram' => 11,
        'sitio_web' => 12, 'lat' => 13, 'lng' => 14
    ];

    $inicioFila = 0;
    $encabezados = array_map(static fn($v) => quitar_acentos_club((string)$v), $filas_crudas[0]);
    $textoHeader = implode(' | ', $encabezados);

    if (preg_match('/\b(nombre|club|equipo|estado|siglas)\b/', $textoHeader)) {
        $inicioFila = 1;
        $detectadas = [];
        foreach ($encabezados as $idx => $h) {
            // Limpiar asteriscos o "(opcional)" del encabezado antes de comparar
            $h_clean = trim(preg_replace('/(\*|\(opcional\))/', '', $h) ?? $h);

            if (preg_match('/(logo|escudo|foto|imagen|ruta)/', $h_clean)) continue;

            if (!isset($detectadas['nombre']) && preg_match('/^(nombre(\s*del)?(\s*club|\s*equipo)?|club|equipo|team\s*name|club\s*name)$/', $h_clean)) $detectadas['nombre'] = $idx;
            elseif (!isset($detectadas['nombre_corto']) && preg_match('/^(siglas|nombre\s*corto|short\s*name|abreviatura)$/', $h_clean)) $detectadas['nombre_corto'] = $idx;
            elseif (!isset($detectadas['grupo_edad']) && preg_match('/^(grupo(\s*de)?\s*edad|edad|age\s*group)$/', $h_clean)) $detectadas['grupo_edad'] = $idx;
            elseif (!isset($detectadas['rama']) && preg_match('/^(division(\s*\/?\s*rama)?|rama)$/', $h_clean)) $detectadas['rama'] = $idx;
            elseif (!isset($detectadas['categoria']) && preg_match('/^categoria(\s*publica)?$/', $h_clean)) $detectadas['categoria'] = $idx;
            elseif (!isset($detectadas['estado']) && preg_match('/^(estado|entidad)$/', $h_clean)) $detectadas['estado'] = $idx;
            elseif (!isset($detectadas['entrenamiento']) && preg_match('/^(sede|horarios|entrenamiento)/', $h_clean)) $detectadas['entrenamiento'] = $idx;
            elseif (!isset($detectadas['contacto_nombre']) && preg_match('/^(nombre(\s*de)?\s*contacto|contacto|responsable|contact\s*name)$/', $h_clean)) $detectadas['contacto_nombre'] = $idx;
            elseif (!isset($detectadas['email']) && preg_match('/^(correo|email|e-mail)/', $h_clean)) $detectadas['email'] = $idx;
            elseif (!isset($detectadas['telefono']) && preg_match('/^(telefono|whatsapp|celular|tel|phone)/', $h_clean)) $detectadas['telefono'] = $idx;
            elseif (!isset($detectadas['facebook']) && str_contains($h_clean, 'facebook')) $detectadas['facebook'] = $idx;
            elseif (!isset($detectadas['instagram']) && str_contains($h_clean, 'instagram')) $detectadas['instagram'] = $idx;
            elseif (!isset($detectadas['sitio_web']) && preg_match('/(sports\s*plus|sport\s*plus|playsports|sitio\s*web|pagina\s*web|website|^web$|^url$)/', $h_clean)) $detectadas['sitio_web'] = $idx;
            elseif (!isset($detectadas['lat']) && preg_match('/^(latitud|lat)/', $h_clean)) $detectadas['lat'] = $idx;
            elseif (!isset($detectadas['lng']) && preg_match('/^(longitud|lng|lon)/', $h_clean)) $detectadas['lng'] = $idx;
        }

        if (isset($detectadas['nombre'], $detectadas['estado'])) {
            $pos = array_fill_keys(array_keys($pos), -1);
            foreach ($detectadas as $k => $v) {
                $pos[$k] = $v;
            }
        }
    }

    $existentes_por_nombre = [];
    foreach ($db->getClubesAdmin() as $actual) {
        $clave = mb_strtolower(trim((string)$actual['nombre']), 'UTF-8');
        if ($clave !== '') {
            $existentes_por_nombre[$clave] = $actual;
        }
    }

    $operaciones = [];
    $omitidos = 0;

    $leer = static function (array $f, int $idx, int $max = 255, bool $esNombre = false): string {
        return ($idx >= 0 && isset($f[$idx])) ? limpiar_celda_club((string)$f[$idx], $max, $esNombre) : '';
    };

    for ($i = $inicioFila, $total = count($filas_crudas); $i < $total; $i++) {
        $numFilaExcel = $i + 1;
        $f = $filas_crudas[$i];

        $nombre     = $leer($f, $pos['nombre'], 140);
        $estado_raw = $leer($f, $pos['estado'], 80);

        if ($nombre === '' && $estado_raw === '') {
            continue;
        }
        if ($nombre === '') {
            throw new RuntimeException("Fila {$numFilaExcel}: Falta el «Nombre del Club».");
        }
        if ($estado_raw === '') {
            throw new RuntimeException("Fila {$numFilaExcel} («{$nombre}»): El campo «Estado» es obligatorio.");
        }

        $estado_norm = $mapa_estados[quitar_acentos_club($estado_raw)] ?? null;
        if ($estado_norm === null) {
            throw new RuntimeException("Fila {$numFilaExcel} («{$nombre}»): El estado «{$estado_raw}» no coincide con un estado válido de México.");
        }

        $clave_nombre = mb_strtolower($nombre, 'UTF-8');
        $club_previo  = $existentes_por_nombre[$clave_nombre] ?? null;

        if ($club_previo !== null && $modo === 'solo_nuevos') {
            $omitidos++;
            continue;
        }

        $siglas_raw = mb_strtoupper($leer($f, $pos['nombre_corto'], 12), 'UTF-8');
        $edad_raw   = $leer($f, $pos['grupo_edad'], 60);
        $rama_raw   = $leer($f, $pos['rama'], 40);
        $cat_raw    = $leer($f, $pos['categoria'], 120);

        $grupo_edad = $edad_raw !== '' ? ($mapa_edades[quitar_acentos_club($edad_raw)] ?? 'Mayor') : ($club_previo['grupo_edad'] ?? 'Mayor');
        $rama       = $rama_raw !== '' ? ($mapa_ramas[quitar_acentos_club($rama_raw)] ?? 'Varonil / Femenil') : ($club_previo['rama'] ?? 'Varonil / Femenil');

        if ($cat_raw !== '') {
            $categoria = $cat_raw;
        } else {
            $categoria = ($rama === 'Mixto' || $grupo_edad === 'Todas las Edades') ? $grupo_edad : "{$grupo_edad} {$rama}";
        }

        $email_raw = $leer($f, $pos['email'], 120);
        $email_ok  = '';
        if ($email_raw !== '') {
            $val_email = filter_var($email_raw, FILTER_VALIDATE_EMAIL);
            if ($val_email === false) {
                throw new RuntimeException("Fila {$numFilaExcel} («{$nombre}»): El correo «{$email_raw}» no es válido.");
            }
            $email_ok = $val_email;
        }

        $tel_raw = preg_replace('/[^0-9+\-\s()ext\.]/i', '', $leer($f, $pos['telefono'], 40)) ?? '';

        $fb_raw  = $leer($f, $pos['facebook'], 500);
        $ig_raw  = $leer($f, $pos['instagram'], 500);
        $web_raw = $leer($f, $pos['sitio_web'], 500);

        $fb_ok = ($fb_raw !== '')
            ? validar_url_externa_opcional($fb_raw, "Facebook en fila {$numFilaExcel}")
            : (string)($club_previo['facebook'] ?? '');

        $ig_ok = ($ig_raw !== '')
            ? validar_url_externa_opcional($ig_raw, "Instagram en fila {$numFilaExcel}")
            : (string)($club_previo['instagram'] ?? '');

        // URL SportsPlus 100% opcional: si está vacía conserva el enlace previo (si existía), si trae dato valida lista blanca OWASP
        $web_ok = '';
        if ($web_raw !== '' && $web_raw !== '#') {
            $candidato_sp = preg_match('/^\d{3,10}$/', $web_raw) === 1
                ? 'https://fmru.playsports.plus/team/' . $web_raw
                : $web_raw;
            $web_ok = validar_url_sportsplus_opcional($candidato_sp, "URL SportsPlus en fila {$numFilaExcel} («{$nombre}»)");
        } elseif ($club_previo !== null && !empty($club_previo['sitio_web'])) {
            $web_ok = (string)$club_previo['sitio_web'];
        }

        $lat_raw = str_replace(',', '.', $leer($f, $pos['lat'], 30));
        $lng_raw = str_replace(',', '.', $leer($f, $pos['lng'], 30));
        $lat_val = null;
        $lng_val = null;

        if ($lat_raw !== '' || $lng_raw !== '') {
            if (!is_numeric($lat_raw) || !is_numeric($lng_raw)) {
                throw new RuntimeException("Fila {$numFilaExcel} («{$nombre}»): Latitud y Longitud deben ser valores numéricos.");
            }
            $lat_f = (float)$lat_raw;
            $lng_f = (float)$lng_raw;
            if ($lat_f < -90 || $lat_f > 90 || $lng_f < -180 || $lng_f > 180) {
                throw new RuntimeException("Fila {$numFilaExcel} («{$nombre}»): Coordenadas GPS fuera de rango geográfico.");
            }
            $lat_val = number_format($lat_f, 7, '.', '');
            $lng_val = number_format($lng_f, 7, '.', '');
        } elseif ($club_previo !== null) {
            $lat_val = $club_previo['lat'];
            $lng_val = $club_previo['lng'];
        }

        $payload = [
            'codigo_externo'  => $club_previo['codigo_externo'] ?? null,
            'nombre'          => $nombre,
            'nombre_corto'    => $siglas_raw !== '' ? $siglas_raw : ($club_previo['nombre_corto'] ?? null),
            'logo_url'        => $club_previo['logo_url'] ?? null,
            'foto_equipo_url' => $club_previo['foto_equipo_url'] ?? null,
            'grupo_edad'      => $grupo_edad,
            'rama'            => $rama,
            'categoria'       => $categoria,
            'estado'          => $estado_norm,
            'entrenamiento'   => $leer($f, $pos['entrenamiento'], 255),
            'contacto_nombre' => $leer($f, $pos['contacto_nombre'], 120),
            'email'           => $email_ok,
            'telefono'        => $tel_raw,
            'facebook'        => $fb_ok,
            'instagram'       => $ig_ok,
            'sitio_web'       => $web_ok,
            'lat'             => $lat_val,
            'lng'             => $lng_val,
            'activo'          => isset($club_previo['activo']) ? (int)$club_previo['activo'] : $publicar_nuevos
            
        ];

        $operaciones[] = [
            'id_actualizar' => $club_previo !== null ? (int)$club_previo['id'] : 0,
            'payload'       => $payload
        ];
    }

    if (empty($operaciones) && $omitidos === 0) {
        throw new RuntimeException('No se encontraron filas de clubes válidas en el archivo.');
    }

    $insertados = 0;
    $actualizados = 0;

    $db->beginTransaction();
    foreach ($operaciones as $op) {
        if ($op['id_actualizar'] > 0) {
            $db->updateClub($op['id_actualizar'], $op['payload']);
            $actualizados++;
        } else {
            $db->insertClub($op['payload']);
            $insertados++;
        }
    }
    $db->commit();

    $partes_msg = [];
    if ($insertados > 0) $partes_msg[] = "{$insertados} nuevos registrados";
    if ($actualizados > 0) $partes_msg[] = "{$actualizados} actualizados (conservando imágenes)";
    if ($omitidos > 0) $partes_msg[] = "{$omitidos} omitidos";

    $resumen_msg = 'Importación completada: ' . implode(', ', $partes_msg) . '.';
    $_SESSION['flash_mensaje'] = $resumen_msg;
    $_SESSION['flash_tipo']    = 'success';

    responder_json_clubes(200, [
        'ok'           => true,
        'insertados'   => $insertados,
        'actualizados' => $actualizados,
        'omitidos'     => $omitidos,
        'message'      => $resumen_msg
    ]);

} catch (RuntimeException $e) {
    if (isset($db)) $db->rollBack();
    responder_json_clubes(422, ['ok' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    if (isset($db)) $db->rollBack();
    error_log('Error importando Excel de clubes: ' . $e->getMessage());
    responder_json_clubes(500, ['ok' => false, 'message' => 'Error interno al procesar el archivo Excel de clubes.']);
}