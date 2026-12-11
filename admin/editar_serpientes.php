<?php
// admin/editar_serpientes.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

/**
 * Sanitiza bajo normas OWASP el arreglo JSON de Nuestras Serpientes (XV o 7s).
 */
function procesar_listado_serpientes_post(string $raw_json): array {
    $raw_json = trim($raw_json);
    if ($raw_json === '' || $raw_json === '[]') {
        return [];
    }
    if (strlen($raw_json) > 524288) {
        throw new RuntimeException('El listado de Nuestras Serpientes excede el tamaño máximo permitido.');
    }

    $lista = json_decode($raw_json, true);
    if (!is_array($lista)) {
        throw new RuntimeException('El formato del listado de Nuestras Serpientes es inválido.');
    }

    $limpios = [];
    foreach (array_slice($lista, 0, 2500) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $numero = mb_substr(strip_tags(trim((string)($item['numero'] ?? ''))), 0, 25, 'UTF-8');
        $nombre = mb_substr(strip_tags(trim((string)($item['nombre'] ?? ''))), 0, 150, 'UTF-8');
        $ciudad = mb_substr(strip_tags(trim((string)($item['ciudad'] ?? ''))), 0, 120, 'UTF-8');
        $club   = mb_substr(strip_tags(trim((string)($item['club'] ?? ''))), 0, 120, 'UTF-8');

        // Neutralizar prefijos de fórmulas por defensa en profundidad
        $numero = ltrim($numero, "=+@\t\r ");
        $nombre = ltrim($nombre, "=+@\t\r ");
        $ciudad = ltrim($ciudad, "=+@\t\r ");
        $club   = ltrim($club, "=+@\t\r ");

        if ($nombre !== '') {
            $limpios[] = [
                'numero' => $numero !== '' ? $numero : '-',
                'nombre' => $nombre,
                'ciudad' => $ciudad !== '' ? $ciudad : '-',
                'club'   => $club !== '' ? $club : '-'
            ];
        }
    }

    return $limpios;
}

$custom_title = 'Gestión de Serpientes';

$nombres_pestanas = [
    'femenil' => 'Serpientes Femenil',
    'varonil' => 'Serpientes Varonil'
];
$pestanas_permitidas = array_keys($nombres_pestanas);
$tab_solicitada = $_POST['seccion_serpientes'] ?? ($_GET['tab'] ?? $pestanas_permitidas[0]);
$tab_activa = in_array($tab_solicitada, $pestanas_permitidas, true) ? $tab_solicitada : $pestanas_permitidas[0];

$mensaje = $_SESSION['flash_mensaje'] ?? '';
$tipo_mensaje = $_SESSION['flash_tipo'] ?? '';
unset($_SESSION['flash_mensaje'], $_SESSION['flash_tipo']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validar_csrf()) {
        $_SESSION['flash_mensaje'] = 'Token de seguridad inválido. Intenta guardar nuevamente.';
        $_SESSION['flash_tipo'] = 'danger';
        header('Location: editar_serpientes.php?tab=' . urlencode($tab_activa));
        exit;
    }

    try {
        $settings_previos  = $db->getAllSettings();
        $archivos_a_borrar = [];

        $db->beginTransaction();

        if ($tab_activa === 'femenil') {
            $db->updateSetting('sptf_hero_badge', recibir_post('sptf_hero_badge'));
            $db->updateSetting('sptf_hero_titulo', recibir_post('sptf_hero_titulo'));
            $db->updateSetting('sptf_hero_sub', recibir_post('sptf_hero_sub'));
            $db->updateSetting('sptf_intro', recibir_post('sptf_intro', true));

            // 3. Nuestras Serpientes Femenil (XV y 7s)
            $sptf_xv_limpio = procesar_listado_serpientes_post((string)($_POST['sptf_serpientes_xv_json'] ?? '[]'));
            $sptf_7s_limpio = procesar_listado_serpientes_post((string)($_POST['sptf_serpientes_7s_json'] ?? '[]'));
            $db->updateSetting('sptf_serpientes_xv', json_encode($sptf_xv_limpio, JSON_UNESCAPED_UNICODE));
            $db->updateSetting('sptf_serpientes_7s', json_encode($sptf_7s_limpio, JSON_UNESCAPED_UNICODE));

            // 4. Staff Técnico Femenil
            $staff_nuevo   = [];
            $staff_roles   = is_array($_POST['sptf_staff_rol'] ?? null) ? $_POST['sptf_staff_rol'] : [];
            $staff_nombres = is_array($_POST['sptf_staff_nombre'] ?? null) ? $_POST['sptf_staff_nombre'] : [];
            $staff_iconos  = is_array($_POST['sptf_staff_icono'] ?? null) ? $_POST['sptf_staff_icono'] : [];
            for ($i = 0, $total = count($staff_nombres); $i < $total; $i++) {
                $nombre_limpio = strip_tags(trim((string)$staff_nombres[$i]));
                $rol_limpio    = strip_tags(trim((string)($staff_roles[$i] ?? '')));
                $icono_limpio  = preg_replace('/[^a-zA-Z0-9\-]/', '', trim((string)($staff_iconos[$i] ?? 'bi-person-badge-fill')));
                if ($nombre_limpio !== '') {
                    $staff_nuevo[] = [
                        'rol'    => $rol_limpio,
                        'nombre' => $nombre_limpio,
                        'icono'  => $icono_limpio ?: 'bi-person-badge-fill'
                    ];
                }
            }
            $db->updateSetting('sptf_staff', json_encode($staff_nuevo, JSON_UNESCAPED_UNICODE));

            // 5. Últimas Participaciones Femenil
            $participaciones_f = [];
            $pf_fecha  = is_array($_POST['sptf_part_fecha'] ?? null) ? $_POST['sptf_part_fecha'] : [];
            $pf_torneo = is_array($_POST['sptf_part_torneo'] ?? null) ? $_POST['sptf_part_torneo'] : [];
            $pf_sede   = is_array($_POST['sptf_part_sede'] ?? null) ? $_POST['sptf_part_sede'] : [];
            $pf_res    = is_array($_POST['sptf_part_resultado'] ?? null) ? $_POST['sptf_part_resultado'] : [];
            for ($i = 0, $total = count($pf_torneo); $i < $total; $i++) {
                $torneo_limpio = strip_tags(trim((string)$pf_torneo[$i]));
                $fecha_limpia  = strip_tags(trim((string)($pf_fecha[$i] ?? '')));
                if ($torneo_limpio !== '' || $fecha_limpia !== '') {
                    $participaciones_f[] = [
                        'fecha'     => $fecha_limpia !== '' ? $fecha_limpia : '-',
                        'torneo'    => $torneo_limpio !== '' ? $torneo_limpio : '-',
                        'sede'      => strip_tags(trim((string)($pf_sede[$i] ?? '-'))) ?: '-',
                        'resultado' => strip_tags(trim((string)($pf_res[$i] ?? '-'))) ?: '-'
                    ];
                }
            }
            $db->updateSetting('sptf_participaciones', json_encode($participaciones_f, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'sptf_hero_img_file', 'sptf_hero_img', 'assets/img/banner', 'sptf');
        }

        elseif ($tab_activa === 'varonil') {
            $db->updateSetting('sptv_hero_badge', recibir_post('sptv_hero_badge'));
            $db->updateSetting('sptv_hero_titulo', recibir_post('sptv_hero_titulo'));
            $db->updateSetting('sptv_hero_sub', recibir_post('sptv_hero_sub'));
            $db->updateSetting('sptv_intro', recibir_post('sptv_intro', true));

            // 3. Nuestras Serpientes Varonil (XV y 7s)
            $sptv_xv_limpio = procesar_listado_serpientes_post((string)($_POST['sptv_serpientes_xv_json'] ?? '[]'));
            $sptv_7s_limpio = procesar_listado_serpientes_post((string)($_POST['sptv_serpientes_7s_json'] ?? '[]'));
            $db->updateSetting('sptv_serpientes_xv', json_encode($sptv_xv_limpio, JSON_UNESCAPED_UNICODE));
            $db->updateSetting('sptv_serpientes_7s', json_encode($sptv_7s_limpio, JSON_UNESCAPED_UNICODE));

            // 4. Staff Técnico Varonil
            $staff_v_nuevo = [];
            $sv_roles   = is_array($_POST['sptv_staff_rol'] ?? null) ? $_POST['sptv_staff_rol'] : [];
            $sv_nombres = is_array($_POST['sptv_staff_nombre'] ?? null) ? $_POST['sptv_staff_nombre'] : [];
            $sv_iconos  = is_array($_POST['sptv_staff_icono'] ?? null) ? $_POST['sptv_staff_icono'] : [];
            for ($i = 0, $total = count($sv_nombres); $i < $total; $i++) {
                $nombre_limpio = strip_tags(trim((string)$sv_nombres[$i]));
                $rol_limpio    = strip_tags(trim((string)($sv_roles[$i] ?? '')));
                $icono_limpio  = preg_replace('/[^a-zA-Z0-9\-]/', '', trim((string)($sv_iconos[$i] ?? 'bi-person-badge-fill')));
                if ($nombre_limpio !== '') {
                    $staff_v_nuevo[] = [
                        'rol'    => $rol_limpio,
                        'nombre' => $nombre_limpio,
                        'icono'  => $icono_limpio ?: 'bi-person-badge-fill'
                    ];
                }
            }
            $db->updateSetting('sptv_staff', json_encode($staff_v_nuevo, JSON_UNESCAPED_UNICODE));

            // 5. Últimas Participaciones Varonil
            $participaciones_v = [];
            $pv_fecha  = is_array($_POST['sptv_part_fecha'] ?? null) ? $_POST['sptv_part_fecha'] : [];
            $pv_torneo = is_array($_POST['sptv_part_torneo'] ?? null) ? $_POST['sptv_part_torneo'] : [];
            $pv_sede   = is_array($_POST['sptv_part_sede'] ?? null) ? $_POST['sptv_part_sede'] : [];
            $pv_res    = is_array($_POST['sptv_part_resultado'] ?? null) ? $_POST['sptv_part_resultado'] : [];
            for ($i = 0, $total = count($pv_torneo); $i < $total; $i++) {
                $torneo_limpio = strip_tags(trim((string)$pv_torneo[$i]));
                $fecha_limpia  = strip_tags(trim((string)($pv_fecha[$i] ?? '')));
                if ($torneo_limpio !== '' || $fecha_limpia !== '') {
                    $participaciones_v[] = [
                        'fecha'     => $fecha_limpia !== '' ? $fecha_limpia : '-',
                        'torneo'    => $torneo_limpio !== '' ? $torneo_limpio : '-',
                        'sede'      => strip_tags(trim((string)($pv_sede[$i] ?? '-'))) ?: '-',
                        'resultado' => strip_tags(trim((string)($pv_res[$i] ?? '-'))) ?: '-'
                    ];
                }
            }
            $db->updateSetting('sptv_participaciones', json_encode($participaciones_v, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'sptv_hero_img_file', 'sptv_hero_img', 'assets/img/banner', 'sptv');
        }

        $db->commit();

        foreach (array_filter($archivos_a_borrar) as $ruta_antigua) {
            eliminar_archivo_imagen_seguro($ruta_antigua);
        }

        $nombre_seccion = $nombres_pestanas[$tab_activa] ?? 'Serpientes';
        $_SESSION['flash_mensaje'] = "Sección «{$nombre_seccion}» actualizada correctamente.";
        $_SESSION['flash_tipo'] = 'success';
    } catch (RuntimeException $e) {
        $db->rollBack();
        $_SESSION['flash_mensaje'] = $e->getMessage();
        $_SESSION['flash_tipo'] = 'danger';
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['flash_mensaje'] = 'Error al actualizar la configuración.';
        $_SESSION['flash_tipo'] = 'danger';
    }

    header('Location: editar_serpientes.php?tab=' . urlencode($tab_activa));
    exit;
}

try {
    $settings             = $db->getAllSettings();
    $serpientes_sptf_xv   = json_decode($settings['sptf_serpientes_xv'] ?? '[]', true) ?: [];
    $serpientes_sptf_7s   = json_decode($settings['sptf_serpientes_7s'] ?? '[]', true) ?: [];
    $staff_sptf           = json_decode($settings['sptf_staff'] ?? '[]', true) ?: [];
    $participaciones_sptf = json_decode($settings['sptf_participaciones'] ?? '[]', true) ?: [];

    $serpientes_sptv_xv   = json_decode($settings['sptv_serpientes_xv'] ?? '[]', true) ?: [];
    $serpientes_sptv_7s   = json_decode($settings['sptv_serpientes_7s'] ?? '[]', true) ?: [];
    $staff_sptv           = json_decode($settings['sptv_staff'] ?? '[]', true) ?: [];
    $participaciones_sptv = json_decode($settings['sptv_participaciones'] ?? '[]', true) ?: [];
} catch (Throwable $e) {
    die('Error al cargar datos.');
}

$iconos_staff = [
    'bi-person-badge-fill'    => 'Entrenador / Coach',
    'bi-heart-pulse-fill'     => 'Preparador Físico',
    'bi-bandaid-fill'         => 'Médico / Fisioterapeuta',
    'bi-clipboard-check-fill' => 'Manager / Coordinador',
    'bi-person-fill'          => 'Staff General'
];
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
    <style>
        .serpientes-scroll-box {
            max-height: 420px;
            overflow-y: auto;
        }
        .serpientes-scroll-box thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background-color: #f8f9fa;
            box-shadow: inset 0 -1px 0 #dee2e6;
        }
    </style>
</head>
<body class="admin-panel">

<div class="d-flex">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <div class="flex-grow-1">
        <?php include __DIR__ . '/partials/topbar.php'; ?>

        <div class="container-fluid p-4">

            <div id="alertaExcelSerpientes">
                <?php if ($mensaje !== ''): ?>
                    <?php $clase_alerta = in_array($tipo_mensaje, ['success', 'danger', 'warning', 'info'], true) ? $tipo_mensaje : 'info'; ?>
                    <div class="alert alert-<?= $clase_alerta ?> alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                        <i class="bi <?= $clase_alerta === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2 fs-5"></i>
                        <div><?= e($mensaje) ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                    </div>
                <?php endif; ?>
            </div>

            <h3 class="fw-bold mb-4" style="color: #bf2333;">Gestor de Selecciones (Serpientes)</h3>

            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4">
                    <ul class="nav nav-tabs nav-tabs-custom flex-nowrap overflow-x-auto overflow-y-hidden" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link <?= $tab_activa === 'femenil' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#spt_femenil" role="tab">Serpientes Femenil</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link <?= $tab_activa === 'varonil' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#spt_varonil" role="tab">Serpientes Varonil</button>
                        </li>
                    </ul>
                </div>

                <div class="card-body p-4 p-md-5 bg-light">
                    <div class="tab-content">

                        <!-- =========================================================
                             PESTAÑA 1: SERPIENTES FEMENIL
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'femenil' ? 'show active' : '' ?>" id="spt_femenil" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data" id="formSerpientesFemenil">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="seccion_serpientes" value="femenil">
                                <input type="hidden" name="sptf_serpientes_xv_json" id="json_sptf_xv" value="<?= e(json_encode($serpientes_sptf_xv, JSON_UNESCAPED_UNICODE)) ?>">
                                <input type="hidden" name="sptf_serpientes_7s_json" id="json_sptf_7s" value="<?= e(json_encode($serpientes_sptf_7s, JSON_UNESCAPED_UNICODE)) ?>">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="sptf_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['sptf_hero_badge'] ?? 'Serpientes') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="sptf_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['sptf_hero_titulo'] ?? 'Liga de Rugby Femenil') ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="sptf_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['sptf_hero_sub'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php if (!empty($settings['sptf_hero_img'])): ?>
                                            <div class="mb-2"><img src="../<?= e($settings['sptf_hero_img']) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner Serpientes Femenil"></div>
                                        <?php endif; ?>
                                        <input type="file" name="sptf_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción</h5>
                                <div class="mb-5">
                                    <label class="form-label fw-bold">Texto Principal</label>
                                    <textarea name="sptf_intro" class="form-control editor-texto" rows="4"><?= e($settings['sptf_intro'] ?? '') ?></textarea>
                                </div>

                                <!-- 3. NUESTRAS SERPIENTES FEMENIL (DOS TABLAS: XV Y 7S) -->
                                <div class="mb-5">
                                    <div class="border-bottom pb-2 mb-4">
                                        <h5 class="fw-bold text-dark mb-1"><i class="bi bi-award-fill text-success me-2"></i>3. Nuestras Serpientes (Histórico de Jugadoras)</h5>
                                        <p class="text-muted small mb-0">Gestiona el padrón histórico de jugadoras seleccionadas en modalidad XVs y modalidad 7s de forma manual o subiendo un archivo Excel.</p>
                                    </div>

                                    <!-- TABLA 3.1: NUESTRAS SERPIENTES XV (FEMENIL) -->
                                    <div class="bg-white p-3 p-md-4 rounded-3 border shadow-sm mb-4 border-top border-4 border-success">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <h6 class="fw-bold text-dark mb-0 text-uppercase">Nuestras Serpientes XV</h6>
                                                <span class="badge rounded-pill text-bg-light border text-secondary" id="badge_count_sptf_xv">0 registros</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaNuestrasSerpientes('femenil_xv')">
                                                    <i class="bi bi-download me-1"></i> Plantilla Excel
                                                </button>
                                                <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcelSerpientes('sptf_xv', 'Nuestras Serpientes XV — Femenil', 'serpientes')">
                                                    <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarFilaSerpiente('sptf_xv')">
                                                    <i class="bi bi-plus-lg me-1"></i> Añadir Jugadora
                                                </button>
                                            </div>
                                        </div>

                                        <div class="table-responsive serpientes-scroll-box border rounded">
                                            <table class="table table-bordered table-sm align-middle mb-0">
                                                <thead class="small text-uppercase">
                                                    <tr>
                                                        <th class="text-center" style="width: 110px;">Número</th>
                                                        <th style="min-width: 220px;">Nombre Completo</th>
                                                        <th style="min-width: 160px;">Ciudad</th>
                                                        <th style="min-width: 170px;">Club</th>
                                                        <th class="text-center" style="width: 60px;">Acción</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="tbody_sptf_xv" data-tabla-serpientes="sptf_xv"></tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- TABLA 3.2: NUESTRAS SERPIENTES 7S (FEMENIL) -->
                                    <div class="bg-white p-3 p-md-4 rounded-3 border shadow-sm border-top border-4 border-danger">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <h6 class="fw-bold text-dark mb-0 text-uppercase">Nuestras Serpientes 7s</h6>
                                                <span class="badge rounded-pill text-bg-light border text-secondary" id="badge_count_sptf_7s">0 registros</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaNuestrasSerpientes('femenil_7s')">
                                                    <i class="bi bi-download me-1"></i> Plantilla Excel
                                                </button>
                                                <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcelSerpientes('sptf_7s', 'Nuestras Serpientes 7s — Femenil', 'serpientes')">
                                                    <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarFilaSerpiente('sptf_7s')">
                                                    <i class="bi bi-plus-lg me-1"></i> Añadir Jugadora
                                                </button>
                                            </div>
                                        </div>

                                        <div class="table-responsive serpientes-scroll-box border rounded">
                                            <table class="table table-bordered table-sm align-middle mb-0">
                                                <thead class="small text-uppercase">
                                                    <tr>
                                                        <th class="text-center" style="width: 110px;">Número</th>
                                                        <th style="min-width: 220px;">Nombre Completo</th>
                                                        <th style="min-width: 160px;">Ciudad</th>
                                                        <th style="min-width: 170px;">Club</th>
                                                        <th class="text-center" style="width: 60px;">Acción</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="tbody_sptf_7s" data-tabla-serpientes="sptf_7s"></tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">4. Staff Técnico</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarStaffSptF()"><i class="bi bi-plus-lg me-1"></i> Añadir Staff</button>
                                </div>

                                <div class="row g-3 mb-5" id="staff-sptf-container">
                                    <?php foreach ($staff_sptf as $miembro): ?>
                                    <div class="col-lg-4 col-md-6 staff-sptf-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-danger">
                                            <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.staff-sptf-item').remove()" title="Eliminar miembro">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <div class="mb-2 pe-4">
                                                <label class="form-label small fw-bold text-muted mb-1">Rol / Cargo</label>
                                                <input type="text" name="sptf_staff_rol[]" class="form-control form-control-sm fw-bold text-uppercase" value="<?= e($miembro['rol']) ?>" required>
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label small fw-bold text-muted mb-1">Nombre Completo</label>
                                                <input type="text" name="sptf_staff_nombre[]" class="form-control form-control-sm" value="<?= e($miembro['nombre']) ?>" required>
                                            </div>
                                            <div>
                                                <label class="form-label small fw-bold text-muted mb-1">Ícono</label>
                                                <select name="sptf_staff_icono[]" class="form-select form-select-sm">
                                                    <?php foreach ($iconos_staff as $clase => $etiqueta): ?>
                                                        <option value="<?= e($clase) ?>" <?= ($miembro['icono'] ?? '') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- 5. ÚLTIMAS PARTICIPACIONES (FEMENIL) -->
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-globe-americas text-success me-2"></i>5. Últimas Participaciones</h5>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaParticipaciones('femenil')">
                                            <i class="bi bi-download me-1"></i> Plantilla Excel
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcelSerpientes('spt_femenil', 'Últimas Participaciones — Femenil', 'participaciones')">
                                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarParticipacionSptF()">
                                            <i class="bi bi-plus-lg me-1"></i> Añadir Participación
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive bg-white rounded border shadow-sm mb-5">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light small text-uppercase">
                                            <tr>
                                                <th style="min-width: 130px;">Año / Fecha</th>
                                                <th style="min-width: 230px;">Torneo / Competencia</th>
                                                <th style="min-width: 190px;">Sede / País</th>
                                                <th style="min-width: 190px;">Resultado / Posición</th>
                                                <th class="text-center" style="width: 60px;">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="participaciones-sptf-container">
                                            <?php foreach ($participaciones_sptf as $part): ?>
                                            <tr class="participacion-sptf-row">
                                                <td><input type="text" name="sptf_part_fecha[]" class="form-control form-control-sm fw-bold text-center" value="<?= e($part['fecha'] ?? '') ?>" placeholder="Ej. 2025" required></td>
                                                <td><input type="text" name="sptf_part_torneo[]" class="form-control form-control-sm fw-semibold" value="<?= e($part['torneo'] ?? '') ?>" placeholder="Ej. RAN Rugby Championship" required></td>
                                                <td><input type="text" name="sptf_part_sede[]" class="form-control form-control-sm" value="<?= e($part['sede'] ?? '') ?>" placeholder="Ej. Ciudad de México" required></td>
                                                <td><input type="text" name="sptf_part_resultado[]" class="form-control form-control-sm" value="<?= e($part['resultado'] ?? '') ?>" placeholder="Ej. Campeonas (1° Lugar)" required></td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="text-center mt-5 mb-3">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Serpientes Femenil
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- =========================================================
                             PESTAÑA 2: SERPIENTES VARONIL
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'varonil' ? 'show active' : '' ?>" id="spt_varonil" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data" id="formSerpientesVaronil">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="seccion_serpientes" value="varonil">
                                <input type="hidden" name="sptv_serpientes_xv_json" id="json_sptv_xv" value="<?= e(json_encode($serpientes_sptv_xv, JSON_UNESCAPED_UNICODE)) ?>">
                                <input type="hidden" name="sptv_serpientes_7s_json" id="json_sptv_7s" value="<?= e(json_encode($serpientes_sptv_7s, JSON_UNESCAPED_UNICODE)) ?>">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="sptv_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['sptv_hero_badge'] ?? 'Serpientes') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="sptv_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['sptv_hero_titulo'] ?? 'Liga de Rugby Varonil') ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="sptv_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['sptv_hero_sub'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php if (!empty($settings['sptv_hero_img'])): ?>
                                            <div class="mb-2"><img src="../<?= e($settings['sptv_hero_img']) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner Serpientes Varonil"></div>
                                        <?php endif; ?>
                                        <input type="file" name="sptv_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción</h5>
                                <div class="mb-5">
                                    <label class="form-label fw-bold">Texto Principal</label>
                                    <textarea name="sptv_intro" class="form-control editor-texto" rows="4"><?= e($settings['sptv_intro'] ?? '') ?></textarea>
                                </div>

                                <!-- 3. NUESTRAS SERPIENTES VARONIL (DOS TABLAS: XV Y 7S) -->
                                <div class="mb-5">
                                    <div class="border-bottom pb-2 mb-4">
                                        <h5 class="fw-bold text-dark mb-1"><i class="bi bi-award-fill text-success me-2"></i>3. Nuestras Serpientes (Histórico de Jugadores)</h5>
                                        <p class="text-muted small mb-0">Gestiona el padrón histórico de jugadores seleccionados en modalidad XVs y modalidad 7s de forma manual o subiendo un archivo Excel.</p>
                                    </div>

                                    <!-- TABLA 3.1: NUESTRAS SERPIENTES XV (VARONIL) -->
                                    <div class="bg-white p-3 p-md-4 rounded-3 border shadow-sm mb-4 border-top border-4 border-success">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <h6 class="fw-bold text-dark mb-0 text-uppercase">Nuestras Serpientes XV</h6>
                                                <span class="badge rounded-pill text-bg-light border text-secondary" id="badge_count_sptv_xv">0 registros</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaNuestrasSerpientes('varonil_xv')">
                                                    <i class="bi bi-download me-1"></i> Plantilla Excel
                                                </button>
                                                <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcelSerpientes('sptv_xv', 'Nuestras Serpientes XV — Varonil', 'serpientes')">
                                                    <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarFilaSerpiente('sptv_xv')">
                                                    <i class="bi bi-plus-lg me-1"></i> Añadir Jugador
                                                </button>
                                            </div>
                                        </div>

                                        <div class="table-responsive serpientes-scroll-box border rounded">
                                            <table class="table table-bordered table-sm align-middle mb-0">
                                                <thead class="small text-uppercase">
                                                    <tr>
                                                        <th class="text-center" style="width: 110px;">Número</th>
                                                        <th style="min-width: 220px;">Nombre Completo</th>
                                                        <th style="min-width: 160px;">Ciudad</th>
                                                        <th style="min-width: 170px;">Club</th>
                                                        <th class="text-center" style="width: 60px;">Acción</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="tbody_sptv_xv" data-tabla-serpientes="sptv_xv"></tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- TABLA 3.2: NUESTRAS SERPIENTES 7S (VARONIL) -->
                                    <div class="bg-white p-3 p-md-4 rounded-3 border shadow-sm border-top border-4 border-danger">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <h6 class="fw-bold text-dark mb-0 text-uppercase">Nuestras Serpientes 7s</h6>
                                                <span class="badge rounded-pill text-bg-light border text-secondary" id="badge_count_sptv_7s">0 registros</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaNuestrasSerpientes('varonil_7s')">
                                                    <i class="bi bi-download me-1"></i> Plantilla Excel
                                                </button>
                                                <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcelSerpientes('sptv_7s', 'Nuestras Serpientes 7s — Varonil', 'serpientes')">
                                                    <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarFilaSerpiente('sptv_7s')">
                                                    <i class="bi bi-plus-lg me-1"></i> Añadir Jugador
                                                </button>
                                            </div>
                                        </div>

                                        <div class="table-responsive serpientes-scroll-box border rounded">
                                            <table class="table table-bordered table-sm align-middle mb-0">
                                                <thead class="small text-uppercase">
                                                    <tr>
                                                        <th class="text-center" style="width: 110px;">Número</th>
                                                        <th style="min-width: 220px;">Nombre Completo</th>
                                                        <th style="min-width: 160px;">Ciudad</th>
                                                        <th style="min-width: 170px;">Club</th>
                                                        <th class="text-center" style="width: 60px;">Acción</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="tbody_sptv_7s" data-tabla-serpientes="sptv_7s"></tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">4. Staff Técnico</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarStaffSptV()"><i class="bi bi-plus-lg me-1"></i> Añadir Staff</button>
                                </div>

                                <div class="row g-3 mb-5" id="staff-sptv-container">
                                    <?php foreach ($staff_sptv as $miembro): ?>
                                    <div class="col-lg-4 col-md-6 staff-sptv-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-danger">
                                            <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.staff-sptv-item').remove()" title="Eliminar miembro">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <div class="mb-2 pe-4">
                                                <label class="form-label small fw-bold text-muted mb-1">Rol / Cargo</label>
                                                <input type="text" name="sptv_staff_rol[]" class="form-control form-control-sm fw-bold text-uppercase" value="<?= e($miembro['rol']) ?>" required>
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label small fw-bold text-muted mb-1">Nombre Completo</label>
                                                <input type="text" name="sptv_staff_nombre[]" class="form-control form-control-sm" value="<?= e($miembro['nombre']) ?>" required>
                                            </div>
                                            <div>
                                                <label class="form-label small fw-bold text-muted mb-1">Ícono</label>
                                                <select name="sptv_staff_icono[]" class="form-select form-select-sm">
                                                    <?php foreach ($iconos_staff as $clase => $etiqueta): ?>
                                                        <option value="<?= e($clase) ?>" <?= ($miembro['icono'] ?? '') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- 5. ÚLTIMAS PARTICIPACIONES (VARONIL) -->
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-globe-americas text-success me-2"></i>5. Últimas Participaciones</h5>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaParticipaciones('varonil')">
                                            <i class="bi bi-download me-1"></i> Plantilla Excel
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcelSerpientes('spt_varonil', 'Últimas Participaciones — Varonil', 'participaciones')">
                                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarParticipacionSptV()">
                                            <i class="bi bi-plus-lg me-1"></i> Añadir Participación
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive bg-white rounded border shadow-sm mb-5">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light small text-uppercase">
                                            <tr>
                                                <th style="min-width: 130px;">Año / Fecha</th>
                                                <th style="min-width: 230px;">Torneo / Competencia</th>
                                                <th style="min-width: 190px;">Sede / País</th>
                                                <th style="min-width: 190px;">Resultado / Posición</th>
                                                <th class="text-center" style="width: 60px;">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="participaciones-sptv-container">
                                            <?php foreach ($participaciones_sptv as $part): ?>
                                            <tr class="participacion-sptv-row">
                                                <td><input type="text" name="sptv_part_fecha[]" class="form-control form-control-sm fw-bold text-center" value="<?= e($part['fecha'] ?? '') ?>" placeholder="Ej. 2025" required></td>
                                                <td><input type="text" name="sptv_part_torneo[]" class="form-control form-control-sm fw-semibold" value="<?= e($part['torneo'] ?? '') ?>" placeholder="Ej. RAN Rugby XVs Championship" required></td>
                                                <td><input type="text" name="sptv_part_sede[]" class="form-control form-control-sm" value="<?= e($part['sede'] ?? '') ?>" placeholder="Ej. Ciudad de México" required></td>
                                                <td><input type="text" name="sptv_part_resultado[]" class="form-control form-control-sm" value="<?= e($part['resultado'] ?? '') ?>" placeholder="Ej. Victoria 45 - 14" required></td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="text-center mt-5 mb-3">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Serpientes Varonil
                                    </button>
                                </div>
                            </form>
                        </div>

                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- MODAL UNIFICADO BOOTSTRAP 5.3 PARA SUBIR EXCEL (NUESTRAS SERPIENTES Y PARTICIPACIONES) -->
<div class="modal fade" id="modalExcelSerpientes" tabindex="-1" aria-labelledby="modalExcelSptLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-dark" id="modalExcelSptLabel">
                    <i class="bi bi-file-earmark-excel-fill text-success me-2"></i>Importar Excel (<span id="lblSeccionSptExcel">Serpientes</span>)
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formExcelSerpientes" data-no-resilience="true">
                <?= csrf_campo() ?>
                <input type="hidden" name="seccion_destino" id="inputSeccionSptExcel" value="sptf_xv">

                <div class="modal-body">
                    <div class="alert alert-light border small text-muted mb-3">
                        <strong class="text-dark d-block mb-1"><i class="bi bi-info-circle me-1"></i>Columnas esperadas en la Hoja 1:</strong>
                        <span id="columnasEsperadasSpt"><code>Número</code> | <code>Nombre Completo</code> | <code>Ciudad</code> | <code>Club</code></span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark" for="archivoExcelSptInput">Selecciona tu archivo (.xlsx o .csv)</label>
                        <input type="file" class="form-control" name="archivo_excel" id="archivoExcelSptInput" accept=".xlsx,.csv" required>
                        <div class="form-text">Tamaño máximo permitido: 2 MB.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark d-block">Modo de carga</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="modo_importacion" id="modoReemplazarSpt" value="reemplazar" checked>
                            <label class="form-check-label small" for="modoReemplazarSpt">
                                <strong>Reemplazar tabla actual</strong> con los datos del Excel
                            </label>
                        </div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="radio" name="modo_importacion" id="modoAgregarSpt" value="agregar">
                            <label class="form-check-label small" for="modoAgregarSpt">
                                <strong>Añadir al final</strong> conservando los registros existentes
                            </label>
                        </div>
                    </div>

                    <div class="form-check form-switch bg-light p-2 ps-5 rounded border">
                        <input class="form-check-input" type="checkbox" name="guardar_directo" id="switchGuardarDirectoSpt" value="1" checked>
                        <label class="form-check-label small fw-semibold text-dark" for="switchGuardarDirectoSpt">
                            Guardar cambios inmediatamente en el portal público
                        </label>
                    </div>

                    <div id="errorModalExcelSpt" class="alert alert-danger small py-2 mt-3 mb-0 d-none"></div>
                </div>

                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success fw-bold" id="btnProcesarExcelSpt" style="background-color: #116436; border-color: #116436;">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i> Procesar Excel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const opcionesIconosStaff = `
        <option value="bi-person-badge-fill">Entrenador / Coach</option>
        <option value="bi-heart-pulse-fill">Preparador Físico</option>
        <option value="bi-bandaid-fill">Médico / Fisioterapeuta</option>
        <option value="bi-clipboard-check-fill">Manager / Coordinador</option>
        <option value="bi-person-fill">Staff General</option>
    `;

    const TABLAS_SERPIENTES = ['sptf_xv', 'sptf_7s', 'sptv_xv', 'sptv_7s'];
    let ignorarSyncExterno = false;

    // =========================================================
    // 1. GESTIÓN SEGURA DE TABLAS "NUESTRAS SERPIENTES" (XV Y 7S)
    // =========================================================
    function crearFilaSerpienteDOM(claveTabla, datos = {}) {
        const tr = document.createElement('tr');
        tr.className = 'fila-serpiente-item';
        tr.innerHTML = `
            <td><input type="text" data-no-draft="true" class="form-control form-control-sm fw-bold text-center inp-spt-num" maxlength="25" placeholder="Ej. 1"></td>
            <td><input type="text" data-no-draft="true" class="form-control form-control-sm fw-semibold inp-spt-nom" maxlength="150" placeholder="Nombre completo" required></td>
            <td><input type="text" data-no-draft="true" class="form-control form-control-sm inp-spt-ciu" maxlength="120" placeholder="Ciudad / Estado"></td>
            <td><input type="text" data-no-draft="true" class="form-control form-control-sm inp-spt-clu" maxlength="120" placeholder="Club de origen"></td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeFilaSerpiente(this, '${claveTabla}')" title="Eliminar fila">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
        tr.querySelector('.inp-spt-num').value = datos.numero || '';
        tr.querySelector('.inp-spt-nom').value = datos.nombre || '';
        tr.querySelector('.inp-spt-ciu').value = datos.ciudad || '';
        tr.querySelector('.inp-spt-clu').value = datos.club || '';
        return tr;
    }

    function actualizarBadgeContador(claveTabla, total) {
        const badge = document.getElementById(`badge_count_${claveTabla}`);
        if (badge) {
            badge.textContent = `${total} ${total === 1 ? 'registro' : 'registros'}`;
        }
    }

    function sincronizarTablaSerpientesAJson(claveTabla, notificarDraft = false) {
        const tbody = document.getElementById(`tbody_${claveTabla}`);
        const inputJson = document.getElementById(`json_${claveTabla}`);
        if (!tbody || !inputJson) return;

        const registros = [];
        tbody.querySelectorAll('tr.fila-serpiente-item').forEach(tr => {
            const numero = tr.querySelector('.inp-spt-num')?.value.trim() || '';
            const nombre = tr.querySelector('.inp-spt-nom')?.value.trim() || '';
            const ciudad = tr.querySelector('.inp-spt-ciu')?.value.trim() || '';
            const club   = tr.querySelector('.inp-spt-clu')?.value.trim() || '';

            if (nombre !== '' || numero !== '') {
                registros.push({
                    numero: numero || '-',
                    nombre: nombre,
                    ciudad: ciudad || '-',
                    club:   club || '-'
                });
            }
        });

        inputJson.value = JSON.stringify(registros);
        actualizarBadgeContador(claveTabla, registros.length);

        if (notificarDraft) {
            ignorarSyncExterno = true;
            inputJson.dispatchEvent(new Event('input', { bubbles: true }));
            ignorarSyncExterno = false;
        }
    }

    function renderizarTablaSerpientesDesdeJson(claveTabla, rawJson) {
        const tbody = document.getElementById(`tbody_${claveTabla}`);
        if (!tbody) return;
        tbody.replaceChildren();

        let lista = [];
        try {
            lista = JSON.parse(rawJson || '[]');
        } catch (e) {
            lista = [];
        }

        if (Array.isArray(lista)) {
            const fragment = document.createDocumentFragment();
            lista.forEach(item => {
                if (item && typeof item === 'object') {
                    fragment.appendChild(crearFilaSerpienteDOM(claveTabla, item));
                }
            });
            tbody.appendChild(fragment);
            actualizarBadgeContador(claveTabla, lista.length);
        } else {
            actualizarBadgeContador(claveTabla, 0);
        }
    }

    function agregarFilaSerpiente(claveTabla) {
        const tbody = document.getElementById(`tbody_${claveTabla}`);
        if (!tbody) return;
        const siguienteNum = String(tbody.querySelectorAll('tr.fila-serpiente-item').length + 1);
        const nuevaFila = crearFilaSerpienteDOM(claveTabla, { numero: siguienteNum });
        tbody.appendChild(nuevaFila);
        sincronizarTablaSerpientesAJson(claveTabla, true);
        nuevaFila.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        nuevaFila.querySelector('.inp-spt-nom')?.focus();
    }

    function removeFilaSerpiente(btn, claveTabla) {
        btn.closest('tr')?.remove();
        sincronizarTablaSerpientesAJson(claveTabla, true);
    }

    // Inicializar las 4 tablas al cargar el DOM y conectar con admin-resiliencia.js
    document.addEventListener('DOMContentLoaded', function () {
        TABLAS_SERPIENTES.forEach(clave => {
            const tbody = document.getElementById(`tbody_${clave}`);
            const inputJson = document.getElementById(`json_${clave}`);
            if (!tbody || !inputJson) return;

            renderizarTablaSerpientesDesdeJson(clave, inputJson.value);

            tbody.addEventListener('input', () => sincronizarTablaSerpientesAJson(clave, false));
            tbody.addEventListener('change', () => sincronizarTablaSerpientesAJson(clave, false));

            // Si admin-resiliencia.js restaura un borrador, repintar la tabla automáticamente
            inputJson.addEventListener('change', function () {
                if (ignorarSyncExterno) return;
                renderizarTablaSerpientesDesdeJson(clave, this.value);
            });
        });

        ['formSerpientesFemenil', 'formSerpientesVaronil'].forEach(formId => {
            const f = document.getElementById(formId);
            if (f) {
                f.addEventListener('submit', () => {
                    TABLAS_SERPIENTES.forEach(c => sincronizarTablaSerpientesAJson(c, false));
                }, true);
            }
        });
    });

    // =========================================================
    // 2. PLANTILLAS EXCEL (.CSV UTF-8) Y MODAL DE IMPORTACIÓN
    // =========================================================
    function descargarCsvBlob(contenido, nombreArchivo) {
        const blob = new Blob([contenido], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = nombreArchivo;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    }

    function descargarPlantillaNuestrasSerpientes(variante) {
        const esFemenil = variante.startsWith('femenil');
        const ejNom1 = esFemenil ? 'Isabela González' : 'Mauricio Ríos';
        const ejClu1 = esFemenil ? 'Pumas UNAM' : 'Black Thunder RC';
        const ejNom2 = esFemenil ? 'Tamara Raya Cano' : 'Roberto Calderón';
        const ejCiu2 = esFemenil ? 'Guadalajara' : 'Monterrey';
        const ejClu2 = esFemenil ? 'Lobos Occidente' : 'Cumiyais Monterrey';

        const csv = `\uFEFFNúmero,Nombre Completo,Ciudad,Club\r\n1,${ejNom1},Ciudad de México,${ejClu1}\r\n2,${ejNom2},${ejCiu2},${ejClu2}\r\n`;
        descargarCsvBlob(csv, `plantilla_nuestras_serpientes_${variante}.csv`);
    }

    function descargarPlantillaParticipaciones(rama) {
        const ejTorneo = (rama === 'femenil') ? 'RAN Rugby Championship Femenil' : 'RAN Rugby XVs Championship';
        const ejRes    = (rama === 'femenil') ? 'Campeonas (1° Lugar)' : 'Victoria 45 - 14';
        const csv = `\uFEFFAño / Fecha,Torneo / Competencia,Sede / País,Resultado / Posición\r\n2025,${ejTorneo},"Ciudad de México, México",${ejRes}\r\n2024,Test Match Internacional,"Kingston, Jamaica",Subcampeón (2° Lugar)\r\n`;
        descargarCsvBlob(csv, `plantilla_participaciones_serpientes_${rama}.csv`);
    }

    function abrirModalExcelSerpientes(seccionDestino, etiqueta, tipoEstructura) {
        document.getElementById('inputSeccionSptExcel').value = seccionDestino;
        document.getElementById('lblSeccionSptExcel').textContent = etiqueta;
        document.getElementById('archivoExcelSptInput').value = '';

        const colHint = document.getElementById('columnasEsperadasSpt');
        if (tipoEstructura === 'serpientes') {
            colHint.innerHTML = '<code>Número</code> | <code>Nombre Completo</code> | <code>Ciudad</code> | <code>Club</code>';
        } else {
            colHint.innerHTML = '<code>Año / Fecha</code> | <code>Torneo</code> | <code>Sede</code> | <code>Resultado</code>';
        }

        const errBox = document.getElementById('errorModalExcelSpt');
        errBox.classList.add('d-none');
        errBox.textContent = '';

        const modalEl = document.getElementById('modalExcelSerpientes');
        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }

    // =========================================================
    // 3. ÚLTIMAS PARTICIPACIONES Y STAFF TÉCNICO
    // =========================================================
    function crearFilaParticipacionDOM(prefijo, datos = {}) {
        const tr = document.createElement('tr');
        tr.className = `participacion-${prefijo}-row`;
        tr.innerHTML = `
            <td><input type="text" name="${prefijo}_part_fecha[]" class="form-control form-control-sm fw-bold text-center inp-fecha" placeholder="Ej. 2025" required></td>
            <td><input type="text" name="${prefijo}_part_torneo[]" class="form-control form-control-sm fw-semibold inp-torneo" placeholder="Torneo o Test Match" required></td>
            <td><input type="text" name="${prefijo}_part_sede[]" class="form-control form-control-sm inp-sede" placeholder="Ciudad, País" required></td>
            <td><input type="text" name="${prefijo}_part_resultado[]" class="form-control form-control-sm inp-res" placeholder="Ej. Campeón / Victoria 32-10" required></td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
            </td>
        `;
        tr.querySelector('.inp-fecha').value  = datos.fecha || '';
        tr.querySelector('.inp-torneo').value = datos.torneo || '';
        tr.querySelector('.inp-sede').value   = datos.sede || '';
        tr.querySelector('.inp-res').value    = datos.resultado || '';
        return tr;
    }

    function agregarParticipacionSptF(datos = {}) {
        document.getElementById('participaciones-sptf-container').appendChild(crearFilaParticipacionDOM('sptf', datos));
    }

    function agregarParticipacionSptV(datos = {}) {
        document.getElementById('participaciones-sptv-container').appendChild(crearFilaParticipacionDOM('sptv', datos));
    }

    document.getElementById('formExcelSerpientes').addEventListener('submit', async function (e) {
        e.preventDefault();
        const fileInput = document.getElementById('archivoExcelSptInput');
        const errBox = document.getElementById('errorModalExcelSpt');
        const btnSubmit = document.getElementById('btnProcesarExcelSpt');
        errBox.classList.add('d-none');

        if (!fileInput.files || fileInput.files.length === 0) return;
        if (fileInput.files[0].size > 2 * 1024 * 1024) {
            errBox.textContent = 'El archivo supera los 2 MB permitidos.';
            errBox.classList.remove('d-none');
            return;
        }

        const htmlOriginal = btnSubmit.innerHTML;
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Procesando...';

        try {
            const formData = new FormData(this);
            if (!document.getElementById('switchGuardarDirectoSpt').checked) {
                formData.set('guardar_directo', '0');
            }

            const resp = await fetch('procesar_excel_historico.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData,
                credentials: 'same-origin'
            });

            const rawText = await resp.text();
            let data = null;
            try {
                data = JSON.parse(rawText);
            } catch (parseErr) {
                errBox.textContent = 'El servidor devolvió una respuesta inesperada al procesar el Excel.';
                errBox.classList.remove('d-none');
                return;
            }

            if (!resp.ok || !data.ok) {
                errBox.textContent = data.message || 'No se pudo procesar el archivo Excel.';
                errBox.classList.remove('d-none');
                return;
            }

            const seccion = document.getElementById('inputSeccionSptExcel').value;

            if (TABLAS_SERPIENTES.includes(seccion)) {
                const jsonStr = JSON.stringify(data.registros);
                const inputJson = document.getElementById(`json_${seccion}`);
                if (inputJson) inputJson.value = jsonStr;
                renderizarTablaSerpientesDesdeJson(seccion, jsonStr);
            } else {
                const prefijo = (seccion === 'spt_femenil') ? 'sptf' : 'sptv';
                const tbody = document.getElementById(`participaciones-${prefijo}-container`);
                tbody.replaceChildren();
                data.registros.forEach(reg => {
                    tbody.appendChild(crearFilaParticipacionDOM(prefijo, reg));
                });
            }

            const modalEl = document.getElementById('modalExcelSerpientes');
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getInstance(modalEl)?.hide();
            }

            const alertaWrap = document.getElementById('alertaExcelSerpientes');
            alertaWrap.innerHTML = `
                <div class="alert alert-success alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                    <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                    <div class="msg-spt-ok"></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            `;
            alertaWrap.querySelector('.msg-spt-ok').textContent = data.message;

        } catch (err) {
            errBox.textContent = 'No fue posible conectar con el servidor. Intenta nuevamente.';
            errBox.classList.remove('d-none');
        } finally {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = htmlOriginal;
        }
    });

    function agregarStaffSptF() {
        const container = document.getElementById('staff-sptf-container');
        const html = `
            <div class="col-lg-4 col-md-6 staff-sptf-item">
                <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-info">
                    <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.staff-sptf-item').remove()" title="Eliminar miembro">
                        <i class="bi bi-trash"></i>
                    </button>
                    <div class="mb-2 pe-4">
                        <label class="form-label small fw-bold text-info mb-1">Rol / Cargo</label>
                        <input type="text" name="sptf_staff_rol[]" class="form-control form-control-sm fw-bold text-uppercase" placeholder="Ej. Entrenador" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold text-info mb-1">Nombre Completo</label>
                        <input type="text" name="sptf_staff_nombre[]" class="form-control form-control-sm" placeholder="Ej. Alessandro Cordone" required>
                    </div>
                    <div>
                        <label class="form-label small fw-bold text-info mb-1">Ícono</label>
                        <select name="sptf_staff_icono[]" class="form-select form-select-sm">${opcionesIconosStaff}</select>
                    </div>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', html);
    }

    function agregarStaffSptV() {
        const container = document.getElementById('staff-sptv-container');
        const html = `
            <div class="col-lg-4 col-md-6 staff-sptv-item">
                <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-info">
                    <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.staff-sptv-item').remove()" title="Eliminar miembro">
                        <i class="bi bi-trash"></i>
                    </button>
                    <div class="mb-2 pe-4">
                        <label class="form-label small fw-bold text-info mb-1">Rol / Cargo</label>
                        <input type="text" name="sptv_staff_rol[]" class="form-control form-control-sm fw-bold text-uppercase" placeholder="Ej. Entrenador" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold text-info mb-1">Nombre Completo</label>
                        <input type="text" name="sptv_staff_nombre[]" class="form-control form-control-sm" placeholder="Ej. Pablo Guerrero" required>
                    </div>
                    <div>
                        <label class="form-label small fw-bold text-info mb-1">Ícono</label>
                        <select name="sptv_staff_icono[]" class="form-select form-select-sm">${opcionesIconosStaff}</select>
                    </div>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', html);
    }
</script>
</body>
</html>