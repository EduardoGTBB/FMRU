<?php
// admin/procesar_excel_historico.php
declare(strict_types=1);

// Evitar que Warnings o Notices de entornos locales contaminen la salida JSON
ini_set('display_errors', '0');
ob_start();

require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

/**
 * Garantiza una respuesta JSON pura limpiando cualquier buffer previo.
 */
function responder_json(int $codigo_http, array $payload): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($codigo_http);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder_json(405, ['ok' => false, 'message' => 'Método HTTP no permitido.']);
}

if (!validar_csrf()) {
    responder_json(403, ['ok' => false, 'message' => 'Token de seguridad inválido. Recarga la página e intenta nuevamente.']);
}

$config_destinos = [
    'xvs_varonil' => [
        'key'    => 'xvsv_historico',
        'campos' => ['temporada', 'campeon', 'subcampeon', 'mvp'],
        'regex'  => '/temporada|campe[oó]n|subcampe[oó]n|mvp|destacad/u',
        'error'  => 'Verifica las columnas: Temporada, Campeón, Subcampeón y MVP.'
    ],
    'xvs_femenil' => [
        'key'    => 'xvsf_historico',
        'campos' => ['temporada', 'campeon', 'subcampeon', 'mvp'],
        'regex'  => '/temporada|campe[oó]n|subcampe[oó]n|mvp|destacad/u',
        'error'  => 'Verifica las columnas: Temporada, Campeón, Subcampeón y MVP.'
    ],
    'spt_femenil' => [
        'key'    => 'sptf_participaciones',
        'campos' => ['fecha', 'torneo', 'sede', 'resultado'],
        'regex'  => '/a[ñn]o|fecha|torneo|competencia|evento|sede|pa[ií]s|resultado|posici[oó]n/u',
        'error'  => 'Verifica las columnas: Año/Fecha, Torneo, Sede y Resultado.'
    ],
    'spt_varonil' => [
        'key'    => 'sptv_participaciones',
        'campos' => ['fecha', 'torneo', 'sede', 'resultado'],
        'regex'  => '/a[ñn]o|fecha|torneo|competencia|evento|sede|pa[ií]s|resultado|posici[oó]n/u',
        'error'  => 'Verifica las columnas: Año/Fecha, Torneo, Sede y Resultado.'
    ]
];

$seccion = (string)($_POST['seccion_destino'] ?? '');
if (!isset($config_destinos[$seccion])) {
    responder_json(422, ['ok' => false, 'message' => 'Sección de destino no válida.']);
}

$destino = $config_destinos[$seccion];
$modo = (($_POST['modo_importacion'] ?? 'reemplazar') === 'agregar') ? 'agregar' : 'reemplazar';
$guardar_directo = (($_POST['guardar_directo'] ?? '1') === '1');

if (!isset($_FILES['archivo_excel']) || $_FILES['archivo_excel']['error'] !== UPLOAD_ERR_OK) {
    $err = $_FILES['archivo_excel']['error'] ?? UPLOAD_ERR_NO_FILE;
    $msg = ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE)
        ? 'El archivo supera el límite máximo permitido de 2 MB.'
        : 'Selecciona un archivo Excel (.xlsx) o CSV (.csv) válido.';
    responder_json(422, ['ok' => false, 'message' => $msg]);
}

$tmp  = (string)$_FILES['archivo_excel']['tmp_name'];
$name = (string)$_FILES['archivo_excel']['name'];
$size = (int)$_FILES['archivo_excel']['size'];
$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

if ($size <= 0 || $size > 2 * 1024 * 1024) {
    responder_json(422, ['ok' => false, 'message' => 'El archivo está vacío o supera los 2 MB permitidos.']);
}

if (!in_array($ext, ['xlsx', 'csv'], true)) {
    responder_json(422, ['ok' => false, 'message' => 'Formato no soportado. Usa únicamente Excel (.xlsx) o CSV (.csv).']);
}

/**
 * Sanitiza cada celda contra XSS y Formula/CSV Injection (OWASP).
 */
function limpiar_celda_historico(string $val, int $maxLen = 140): string {
    $limpio = strip_tags(trim($val));
    $limpio = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $limpio) ?? '';
    $limpio = preg_replace('/\s+/u', ' ', trim($limpio)) ?? '';

    if ($limpio !== '' && preg_match('/^[=+@]/', $limpio)) {
        $limpio = ltrim($limpio, "=+@\t\r ");
    } elseif (preg_match('/^-[A-Za-z=(@]/', $limpio)) {
        $limpio = ltrim($limpio, '-');
    }

    return mb_substr($limpio, 0, $maxLen, 'UTF-8');
}

/**
 * Convierte referencia de celda Excel ("A1", "C5") a índice numérico base 0.
 */
function col_excel_a_indice(string $ref): int {
    $letras = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? '';
    if ($letras === '') {
        return -1;
    }
    $indice = 0;
    for ($i = 0, $len = strlen($letras); $i < $len; $i++) {
        $indice = ($indice * 26) + (ord($letras[$i]) - 64);
    }
    return $indice - 1;
}

/**
 * Extrae entradas XML de un contenedor .xlsx usando ZipArchive o descompresión nativa pura en PHP 8+.
 */
function extraer_xml_xlsx(string $rutaTmp, array $objetivos): array {
    $maxUncomp = 5 * 1024 * 1024; // Límite OWASP contra Zip Bombs (5 MB)
    $resultado = [];

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($rutaTmp) === true) {
            if ($zip->numFiles > 200) {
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

    // Lector binario ZIP nativo (funciona en Windows/MAMP/XAMPP aunque extension=zip esté desactivada)
    $bin = (string)file_get_contents($rutaTmp);
    $eocdPos = strrpos($bin, "PK\x05\x06");
    if ($eocdPos === false) {
        throw new RuntimeException('El archivo no tiene una estructura válida de Libro de Excel (.xlsx).');
    }

    $eocd = unpack('vdisk/vstart/ventries_disk/ventries/Vcd_size/Vcd_offset', substr($bin, $eocdPos + 4, 16));
    if (!is_array($eocd) || ($eocd['entries'] ?? 0) > 200) {
        throw new RuntimeException('Archivo Excel inválido o demasiado extenso.');
    }

    $pos = (int)$eocd['cd_offset'];
    $totalEntries = (int)$eocd['entries'];
    $binLen = strlen($bin);

    for ($i = 0; $i < $totalEntries; $i++) {
        if ($pos + 46 > $binLen || substr($bin, $pos, 4) !== "PK\x01\x02") {
            break;
        }

        // En PHP unpack(), las llaves del arreglo omiten la letra inicial del tipo (v / V)
        $hdr = unpack(
            'vvm/vve/vflags/vmethod/vmt/vmd/Vcrc/Vcomp/Vuncomp/vnlen/velen/vclen/vds/via/Vea/Vloff',
            substr($bin, $pos + 4, 42)
        );
        if (!is_array($hdr)) {
            break;
        }

        $nlen   = (int)$hdr['nlen'];
        $elen   = (int)$hdr['elen'];
        $clen   = (int)$hdr['clen'];
        $comp   = (int)$hdr['comp'];
        $uncomp = (int)$hdr['uncomp'];
        $method = (int)$hdr['method'];
        $lOff   = (int)$hdr['loff'];

        $rawEntryName = substr($bin, $pos + 46, $nlen);
        $entryName    = ltrim(str_replace('\\', '/', $rawEntryName), '/');
        $pos += 46 + $nlen + $elen + $clen;

        if (in_array($entryName, $objetivos, true)) {
            if ($uncomp > $maxUncomp) {
                throw new RuntimeException('El archivo Excel excede el tamaño descomprimido permitido.');
            }
            if ($lOff + 30 > $binLen || substr($bin, $lOff, 4) !== "PK\x03\x04") {
                continue;
            }

            $lHdr = unpack('vnlen/velen', substr($bin, $lOff + 26, 4));
            if (!is_array($lHdr)) {
                continue;
            }

            $dataOffset = $lOff + 30 + (int)$lHdr['nlen'] + (int)$lHdr['elen'];
            $compData   = substr($bin, $dataOffset, $comp);

            if ($method === 0) {
                $resultado[$entryName] = $compData;
            } elseif ($method === 8) {
                $inflado = @gzinflate($compData, $maxUncomp);
                if ($inflado !== false) {
                    $resultado[$entryName] = $inflado;
                }
            }
        }
    }

    return $resultado;
}

/**
 * Parsea XML bloqueando entidades externas XXE (OWASP A05).
 */
function cargar_xml_seguro(string $xmlRaw): SimpleXMLElement {
    if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $xmlRaw)) {
        throw new RuntimeException('Archivo XML rechazado por políticas de seguridad (XXE).');
    }
    if (!function_exists('simplexml_load_string')) {
        throw new RuntimeException('La extensión SimpleXML no está habilitada en PHP.');
    }

    // Remover únicamente el namespace raíz por defecto para acceso limpio a nodos hijos
    $xmlLimpio = preg_replace('/\sxmlns\s*=\s*"[^"]*"/', '', $xmlRaw, 1) ?? $xmlRaw;
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xmlLimpio, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    if ($xml === false) {
        throw new RuntimeException('No fue posible interpretar la hoja de cálculo del archivo Excel.');
    }
    return $xml;
}

try {
    $filas_crudas = [];

    if ($ext === 'xlsx') {
        $firma_zip = (string)file_get_contents($tmp, false, null, 0, 4);
        if ($firma_zip !== "PK\x03\x04") {
            throw new RuntimeException('El archivo subido no es un Libro de Excel (.xlsx) válido (si es .xls antiguo, guárdalo como .xlsx o .csv).');
        }

        $archivos_objetivo = [
            'xl/sharedStrings.xml',
            'xl/worksheets/sheet1.xml',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels'
        ];
        $xmls = extraer_xml_xlsx($tmp, $archivos_objetivo);

        // Si la primera hoja tiene otro nombre interno en workbook.xml.rels, localizarla dinámicamente
        $rutaHoja = 'xl/worksheets/sheet1.xml';
        if (!isset($xmls[$rutaHoja]) && isset($xmls['xl/_rels/workbook.xml.rels'])) {
            $rels = cargar_xml_seguro($xmls['xl/_rels/workbook.xml.rels']);
            foreach ($rels->Relationship as $rel) {
                $tipoRel = (string)($rel['Type'] ?? '');
                $target  = ltrim((string)($rel['Target'] ?? ''), '/');
                if (str_contains($tipoRel, '/worksheet') && $target !== '') {
                    $candidata = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                    $extra = extraer_xml_xlsx($tmp, [$candidata]);
                    if (isset($extra[$candidata])) {
                        $xmls[$candidata] = $extra[$candidata];
                        $rutaHoja = $candidata;
                        break;
                    }
                }
            }
        }

        if (!isset($xmls[$rutaHoja])) {
            throw new RuntimeException('No se encontró la primera hoja de cálculo dentro del archivo .xlsx.');
        }

        $sharedStrings = [];
        if (isset($xmls['xl/sharedStrings.xml'])) {
            $sst = cargar_xml_seguro($xmls['xl/sharedStrings.xml']);
            foreach ($sst->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string)$si->t;
                } elseif (isset($si->r)) {
                    $partes = [];
                    foreach ($si->r as $run) {
                        $partes[] = (string)($run->t ?? '');
                    }
                    $sharedStrings[] = implode('', $partes);
                } else {
                    $sharedStrings[] = '';
                }
            }
        }

        $sheet = cargar_xml_seguro($xmls[$rutaHoja]);
        if (isset($sheet->sheetData->row)) {
            foreach ($sheet->sheetData->row as $row) {
                $fila = [];
                $autoCol = 0;
                foreach ($row->c as $c) {
                    $ref = (string)($c['r'] ?? '');
                    $colIdx = $ref !== '' ? col_excel_a_indice($ref) : $autoCol;
                    if ($colIdx < 0) {
                        $colIdx = $autoCol;
                    }
                    $autoCol = $colIdx + 1;

                    $tipoCelda = (string)($c['t'] ?? '');
                    if ($tipoCelda === 's') {
                        $val = $sharedStrings[(int)($c->v ?? -1)] ?? '';
                    } elseif ($tipoCelda === 'inlineStr') {
                        if (isset($c->is->t)) {
                            $val = (string)$c->is->t;
                        } elseif (isset($c->is->r)) {
                            $runs = [];
                            foreach ($c->is->r as $r) {
                                $runs[] = (string)($r->t ?? '');
                            }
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
                    $filaNormalizada = [];
                    for ($k = 0; $k <= min($maxKey, 8); $k++) {
                        $filaNormalizada[$k] = $fila[$k] ?? '';
                    }
                    $filas_crudas[] = $filaNormalizada;
                }
                if (count($filas_crudas) > 300) {
                    break;
                }
            }
        }
    } else {
        // Lectura segura de CSV (UTF-8 con/sin BOM o Windows-1252 de Excel en español)
        $contenido = (string)file_get_contents($tmp);
        if (str_contains(substr($contenido, 0, 512), "\x00")) {
            throw new RuntimeException('El archivo CSV contiene datos binarios no válidos.');
        }

        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }

        $lineas = preg_split('/\r\n|\r|\n/', trim($contenido)) ?: [];
        $primeraLinea = $lineas[0] ?? '';
        $delimitador = (substr_count($primeraLinea, ';') > substr_count($primeraLinea, ',')) ? ';' : ',';

        foreach ($lineas as $linea) {
            if (trim($linea) === '') {
                continue;
            }
            $filas_crudas[] = str_getcsv($linea, $delimitador);
            if (count($filas_crudas) > 300) {
                break;
            }
        }
    }

    if (empty($filas_crudas)) {
        throw new RuntimeException('El archivo está vacío o no contiene filas legibles.');
    }

    $offsetCol  = 0;
    $inicioFila = 0;
    $primera    = array_map(static fn($v) => mb_strtolower(trim((string)$v), 'UTF-8'), $filas_crudas[0]);
    $textoPrimera = implode(' ', $primera);

    if (preg_match($destino['regex'], $textoPrimera)) {
        $inicioFila = 1;
        if (preg_match('/^(#|no\.?|n[uú]m.*|pos.*)$/u', $primera[0] ?? '')) {
            $offsetCol = 1;
        }
    } elseif (isset($primera[0], $primera[1]) && preg_match('/^\d{1,3}$/', $primera[0]) && preg_match('/\d{4}/', $primera[1])) {
        $offsetCol = 1;
    }

    [$k0, $k1, $k2, $k3] = $destino['campos'];
    $registros_limpios = [];

    for ($i = $inicioFila, $total = count($filas_crudas); $i < $total; $i++) {
        $f  = $filas_crudas[$i];
        $c0 = limpiar_celda_historico((string)($f[$offsetCol] ?? ''), 50);
        $c1 = limpiar_celda_historico((string)($f[$offsetCol + 1] ?? ''), 150);
        $c2 = limpiar_celda_historico((string)($f[$offsetCol + 2] ?? ''), 120);
        $c3 = limpiar_celda_historico((string)($f[$offsetCol + 3] ?? ''), 120);

        if ($c0 === '' && $c1 === '') {
            continue;
        }

        $registros_limpios[] = [
            $k0 => $c0 !== '' ? $c0 : '-',
            $k1 => $c1 !== '' ? $c1 : '-',
            $k2 => $c2 !== '' ? $c2 : '-',
            $k3 => $c3 !== '' ? $c3 : '-'
        ];
    }

    if (empty($registros_limpios)) {
        throw new RuntimeException('No se encontraron registros válidos. ' . $destino['error']);
    }

    $setting_key = $destino['key'];
    $resultado_final = $registros_limpios;

    if ($modo === 'agregar') {
        $settings_actuales = $db->getAllSettings();
        $existentes = json_decode($settings_actuales[$setting_key] ?? '[]', true) ?: [];
        $resultado_final = array_merge($existentes, $registros_limpios);
    }

    if ($guardar_directo) {
        $db->beginTransaction();
        $db->updateSetting($setting_key, json_encode($resultado_final, JSON_UNESCAPED_UNICODE));
        $db->commit();
    }

    $cnt = count($registros_limpios);
    responder_json(200, [
        'ok'               => true,
        'registros'        => $resultado_final,
        'total_importados' => $cnt,
        'guardado_bd'      => $guardar_directo,
        'message'          => $guardar_directo
            ? "Se importaron {$cnt} registros desde Excel y se guardaron correctamente."
            : "Se cargaron {$cnt} registros en la tabla. Revisa los datos y presiona Guardar."
    ]);

} catch (RuntimeException $e) {
    if (isset($db)) {
        $db->rollBack();
    }
    responder_json(422, ['ok' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    if (isset($db)) {
        $db->rollBack();
    }
    error_log('Error Importador Excel FMRU: ' . $e->getMessage());
    responder_json(500, ['ok' => false, 'message' => 'Error al leer el archivo: verifica que sea un .xlsx o .csv válido.']);
}