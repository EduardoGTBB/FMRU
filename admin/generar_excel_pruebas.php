<?php
// admin/generar_excel_pruebas.php (Generador de libros .xlsx y .csv de prueba — eliminar antes de producción)
declare(strict_types=1);

require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';

$datasets = [
    'xvs_varonil' => [
        'titulo'   => 'Histórico Campeones — XVs Varonil',
        'destino'  => 'Competencias → Pestaña XVs Varonil',
        'archivo'  => 'prueba_historico_xvs_varonil',
        'columnas' => ['Temporada', 'Campeón (1er Lugar)', 'Subcampeón (2do Lugar)', 'Jugador Destacado (MVP)'],
        'filas'    => [
            ['2024 - 2025', 'Black Thunder RC', 'Wallabies RC', 'Mauricio Ríos'],
            ['2023 - 2024', 'Tazmania RC', 'Black Thunder RC', 'Alejandro Chávez'],
            ['2022 - 2023', 'Wallabies RC', 'Pumas UNAM', 'Sebastián Díaz'],
            ['2021 - 2022', 'Black Thunder RC', 'Cumiyais Monterrey', 'Roberto Calderón'],
            ['2019 - 2020', 'Tazmania RC', 'Lobos Occidente', 'Rodrigo Méndez'],
            ['2018 - 2019', 'Hammerheads Cancún', 'Templarios RC', 'Daniel Hernández'],
        ]
    ],
    'xvs_femenil' => [
        'titulo'   => 'Histórico Campeonas — XVs Femenil',
        'destino'  => 'Competencias → Pestaña XVs Femenil',
        'archivo'  => 'prueba_historico_xvs_femenil',
        'columnas' => ['Temporada', 'Campeón (1er Lugar)', 'Subcampeón (2do Lugar)', 'Jugadora Destacada (MVP)'],
        'filas'    => [
            ['2024 - 2025', 'Pumas UNAM', 'Black Thunder RC', 'Isabela González'],
            ['2023 - 2024', 'Lobos Occidente', 'Legión Cuervos', 'Tamara Raya Cano'],
            ['2022 - 2023', 'Pumas UNAM', 'Abejas Guanajuato', 'Verónica Estrada'],
            ['2021 - 2022', 'Black Thunder RC', 'Tiburones Cancún', 'Karina Landeros'],
            ['2019 - 2020', 'Pumas UNAM', 'Templarios RC', 'Cristina Uribe'],
            ['2018 - 2019', 'ITESO Rugby', 'Pumas UNAM', 'Mariana Gómez'],
        ]
    ],
    'serpientes_femenil' => [
        'titulo'   => 'Últimas Participaciones — Serpientes Femenil',
        'destino'  => 'Serpientes → Pestaña Serpientes Femenil',
        'archivo'  => 'prueba_participaciones_serpientes_femenil',
        'columnas' => ['Año / Fecha', 'Torneo / Competencia', 'Sede / País', 'Resultado / Posición'],
        'filas'    => [
            ['Noviembre 2025', 'RAN Rugby Championship Femenil', 'Ciudad de México, México', 'Campeonas (1° Lugar)'],
            ['Julio 2025', 'Americas Rugby Trophy', 'Kingston, Jamaica', 'Subcampeonas (2° Lugar)'],
            ['Octubre 2024', 'Test Match Internacional vs Trinidad y Tobago', 'Puerto España, Trinidad y Tobago', 'Victoria 34 - 12'],
            ['Junio 2024', 'Torneo Sudamericano Invitacional', 'Medellín, Colombia', '3° Lugar (Bronce)'],
            ['Noviembre 2023', 'Juegos Panamericanos Clasificatorio', 'Lima, Perú', 'Participación Oficial'],
        ]
    ],
    'serpientes_varonil' => [
        'titulo'   => 'Últimas Participaciones — Serpientes Varonil',
        'destino'  => 'Serpientes → Pestaña Serpientes Varonil',
        'archivo'  => 'prueba_participaciones_serpientes_varonil',
        'columnas' => ['Año / Fecha', 'Torneo / Competencia', 'Sede / País', 'Resultado / Posición'],
        'filas'    => [
            ['Noviembre 2025', 'RAN Rugby XVs Championship', 'Ciudad de México, México', 'Campeón (1° Lugar)'],
            ['Agosto 2025', 'Test Match Oficial vs Islas Caimán', 'George Town, Islas Caimán', 'Victoria 45 - 14'],
            ['Mayo 2025', 'Americas North Cup', 'Miami, Estados Unidos', 'Subcampeón (2° Lugar)'],
            ['Octubre 2024', 'Test Match Internacional vs Colombia', 'Medellín, Colombia', 'Participación Oficial'],
            ['Julio 2024', 'Torneo Tres Naciones RAN', 'Bridgetown, Barbados', '3° Lugar'],
        ]
    ],
    'auditoria_owasp' => [
        'titulo'   => 'Prueba de Seguridad OWASP (Fórmulas + XSS + Columna #)',
        'destino'  => 'Cualquier tabla (comprueba neutralización de código malicioso)',
        'archivo'  => 'prueba_seguridad_owasp',
        'columnas' => ['#', 'Temporada', 'Campeón (1er Lugar)', 'Subcampeón (2do Lugar)', 'Jugador Destacado (MVP)'],
        'filas'    => [
            ['1', '2025 - 2026', '=SUM(10,20) Black Thunder RC', '+cmd|\' /C calc\'!A0 Wallabies', '<script>alert(1)</script> Juan Pérez'],
            ['2', '2024 - 2025', '@IMPORTXML("http://evil.com") Pumas UNAM', '-riesgo Templarios RC', '<img src=x onerror=alert(1)> Carlos Ruiz'],
        ]
    ]
];

/**
 * Empaqueta archivos XML en un contenedor ZIP binario válido (.xlsx) con o sin ZipArchive.
 */
function construir_binario_xlsx(array $entradas_xml): string {
    if (class_exists('ZipArchive')) {
        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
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

    // Fallback nativo en PHP puro (formato ZIP PK\x03\x04 estándar)
    $cuerpo = '';
    $directorioCentral = '';
    $offset = 0;
    $total = count($entradas_xml);
    $dosDate = (46 << 9) | (12 << 5) | 2;

    foreach ($entradas_xml as $nombre => $datos) {
        $uncompLen = strlen($datos);
        $crc       = crc32($datos);
        $compDatos = (string)gzdeflate($datos, 6);
        $compLen   = strlen($compDatos);
        $nameLen   = strlen($nombre);

        $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, $dosDate, $crc, $compLen, $uncompLen, $nameLen, 0) . $nombre;
        $cuerpo .= $localHeader . $compDatos;

        $directorioCentral .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, 0, $dosDate, $crc, $compLen, $uncompLen, $nameLen, 0, 0, 0, 0, 32, $offset) . $nombre;
        $offset += strlen($localHeader) + $compLen;
    }

    $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $total, $total, strlen($directorioCentral), strlen($cuerpo), 0);
    return $cuerpo . $directorioCentral . $eocd;
}

/**
 * Construye un libro Microsoft Excel OpenXML (.xlsx) genuino con cadenas compartidas UTF-8.
 */
function generar_libro_xlsx(array $columnas, array $filas): string {
    $todasLasFilas = array_merge([$columnas], $filas);
    $sharedStrings = [];
    $mapaStrings   = [];
    $xmlFilas      = '';

    foreach ($todasLasFilas as $rIdx => $fila) {
        $numFila = $rIdx + 1;
        $xmlFilas .= '<row r="' . $numFila . '">';
        foreach (array_values($fila) as $cIdx => $valor) {
            $texto = (string)$valor;
            if (!isset($mapaStrings[$texto])) {
                $mapaStrings[$texto] = count($sharedStrings);
                $sharedStrings[] = $texto;
            }
            $sId = $mapaStrings[$texto];
            $letraCol = chr(65 + $cIdx);
            $xmlFilas .= '<c r="' . $letraCol . $numFila . '" t="s"><v>' . $sId . '</v></c>';
        }
        $xmlFilas .= '</row>';
    }

    $totalStrings = count($sharedStrings);
    $xmlItemsSst = '';
    foreach ($sharedStrings as $str) {
        $escapado = htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xmlItemsSst .= '<si><t xml:space="preserve">' . $escapado . '</t></si>';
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
            . '<sheets><sheet name="Hoja1" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            . '</Relationships>',
        'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . $totalStrings . '" uniqueCount="' . $totalStrings . '">'
            . $xmlItemsSst . '</sst>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $xmlFilas . '</sheetData>'
            . '</worksheet>'
    ];

    return construir_binario_xlsx($archivos);
}

// Procesar descarga directa si se solicita por GET
$tipoSolicitado = (string)($_GET['descargar'] ?? '');
$formato        = (($_GET['fmt'] ?? 'xlsx') === 'csv') ? 'csv' : 'xlsx';

if (isset($datasets[$tipoSolicitado])) {
    $ds = $datasets[$tipoSolicitado];

    if ($formato === 'xlsx') {
        $binario = generar_libro_xlsx($ds['columnas'], $ds['filas']);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $ds['archivo'] . '.xlsx"');
        header('Content-Length: ' . strlen($binario));
        echo $binario;
        exit;
    }

    // Formato CSV con BOM UTF-8 para Excel en español
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $ds['archivo'] . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $ds['columnas']);
    foreach ($ds['filas'] as $fila) {
        fputcsv($out, $fila);
    }
    fclose($out);
    exit;
}

$custom_title = 'Archivos Excel de Prueba';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($custom_title) ?> | Admin FMRU</title>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="css/admin.css" rel="stylesheet">
</head>
<body class="admin-panel">
<div class="d-flex">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
    <div class="flex-grow-1">
        <?php include __DIR__ . '/partials/topbar.php'; ?>

        <div class="container-fluid p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h3 class="fw-bold mb-1" style="color: #bf2333;">Generador de Archivos Excel de Prueba</h3>
                    <p class="text-muted small mb-0">Descarga archivos <strong>.xlsx</strong> nativos de Excel o <strong>.csv</strong> con datos reales para validar tus importadores.</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="editar_competencias.php" class="btn btn-outline-dark btn-sm fw-bold">Ir a Competencias</a>
                    <a href="editar_serpientes.php" class="btn btn-outline-dark btn-sm fw-bold">Ir a Serpientes</a>
                </div>
            </div>

            <div class="row g-4">
                <?php foreach ($datasets as $clave => $info): ?>
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <span class="badge bg-light text-secondary border align-self-start mb-2"><?= e($info['destino']) ?></span>
                            <h5 class="fw-bold text-dark mb-2"><?= e($info['titulo']) ?></h5>
                            <p class="text-muted small mb-3">
                                Incluye <strong><?= count($info['filas']) ?> registros</strong> con acentos en español (<code><?= e(implode(' | ', $info['columnas'])) ?></code>).
                            </p>
                            <div class="mt-auto d-flex flex-wrap gap-2">
                                <a href="?descargar=<?= urlencode($clave) ?>&fmt=xlsx" class="btn btn-success btn-sm fw-bold" style="background-color: #116436; border-color: #116436;">
                                    <i class="bi bi-file-earmark-excel-fill me-1"></i> Descargar Excel (.xlsx)
                                </a>
                                <a href="?descargar=<?= urlencode($clave) ?>&fmt=csv" class="btn btn-outline-secondary btn-sm fw-semibold">
                                    <i class="bi bi-filetype-csv me-1"></i> Descargar CSV (.csv)
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>