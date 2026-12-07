<?php
// admin/landing_form.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

/**
 * Valida enlaces opcionales de módulos (acepta https/http externos o rutas relativas internas seguras).
 */
if (!function_exists('validar_enlace_landing_opcional')) {
    function validar_enlace_landing_opcional(string $url_raw, string $referencia = ''): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '') {
            return '';
        }

        if (preg_match('/^www\.[a-z0-9\-]+\.[a-z]{2,}/i', $url) === 1) {
            $url = 'https://' . $url;
        }

        // Permitir rutas relativas internas seguras (ej. documentos.php o index.php#directorio-section)
        $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (
            $esquema === '' &&
            !str_starts_with($url, '//') &&
            !str_contains($url, '..') &&
            !str_contains($url, ':') &&
            preg_match('/^[a-zA-Z0-9_\-\/\.\?=&]+(#[a-zA-Z0-9_\-]+)?$/', $url) === 1
        ) {
            return mb_substr($url, 0, 500, 'UTF-8');
        }

        return validar_url_externa_opcional($url, $referencia);
    }
}

/**
 * Sanitiza y valida la estructura completa de módulos adicionales bajo normas OWASP.
 */
if (!function_exists('procesar_modulos_landing_post')) {
    function procesar_modulos_landing_post(string $raw_json): array {
        $raw_json = trim($raw_json);
        if ($raw_json === '' || $raw_json === '[]') {
            return [];
        }

        // OWASP API4: Limitar tamaño máximo del JSON de módulos (256 KB)
        if (strlen($raw_json) > 262144) {
            throw new RuntimeException('El contenido de los módulos adicionales excede el tamaño máximo permitido.');
        }

        $decodificado = json_decode($raw_json, true);
        if (!is_array($decodificado)) {
            throw new RuntimeException('El formato de los módulos adicionales no es válido.');
        }

        $modulos_limpios = [];
        $tipos_validos   = ['texto', 'listado', 'cards'];
        $ubicaciones     = ['despues_texto', 'final_pagina'];

        foreach (array_slice($decodificado, 0, 20) as $mod) {
            if (!is_array($mod)) {
                continue;
            }

            $tipo = (string)($mod['tipo'] ?? '');
            if (!in_array($tipo, $tipos_validos, true)) {
                continue;
            }

            $ubicacion = in_array($mod['ubicacion'] ?? '', $ubicaciones, true) ? $mod['ubicacion'] : 'final_pagina';
            $titulo    = mb_substr(strip_tags(trim((string)($mod['titulo'] ?? ''))), 0, 160, 'UTF-8');
            $subtitulo = mb_substr(strip_tags(trim((string)($mod['subtitulo'] ?? ''))), 0, 255, 'UTF-8');

            if ($tipo === 'texto') {
                $estilo      = (($mod['estilo'] ?? 'tarjeta') === 'limpio') ? 'limpio' : 'tarjeta';
                $contenido   = limpiar_html_seguro((string)($mod['contenido'] ?? ''));
                $boton_url   = validar_enlace_landing_opcional((string)($mod['boton_url'] ?? ''), $titulo ?: 'Bloque de Texto');
                $boton_texto = mb_substr(strip_tags(trim((string)($mod['boton_texto'] ?? ''))), 0, 45, 'UTF-8') ?: 'Ver más';

                if ($titulo !== '' || trim(strip_tags($contenido)) !== '' || $boton_url !== '') {
                    $modulos_limpios[] = [
                        'tipo'        => 'texto',
                        'ubicacion'   => $ubicacion,
                        'estilo'      => $estilo,
                        'titulo'      => $titulo,
                        'subtitulo'   => $subtitulo,
                        'contenido'   => $contenido,
                        'boton_texto' => $boton_texto,
                        'boton_url'   => $boton_url
                    ];
                }
            } elseif ($tipo === 'listado') {
                $estilo    = in_array($mod['estilo'] ?? '', ['checklist', 'numerada', 'acordeon'], true) ? $mod['estilo'] : 'checklist';
                $columnas  = ((int)($mod['columnas'] ?? 1) === 2) ? 2 : 1;
                $items_raw = is_array($mod['items'] ?? null) ? array_slice($mod['items'], 0, 40) : [];
                $items_ok  = [];

                foreach ($items_raw as $it) {
                    if (!is_array($it)) {
                        continue;
                    }
                    $enc = mb_substr(strip_tags(trim((string)($it['encabezado'] ?? ''))), 0, 180, 'UTF-8');
                    $det = mb_substr(strip_tags(trim((string)($it['detalle'] ?? ''))), 0, 800, 'UTF-8');
                    if ($enc !== '' || $det !== '') {
                        $items_ok[] = [
                            'encabezado' => $enc,
                            'detalle'    => $det
                        ];
                    }
                }

                if (!empty($items_ok)) {
                    $modulos_limpios[] = [
                        'tipo'      => 'listado',
                        'ubicacion' => $ubicacion,
                        'estilo'    => $estilo,
                        'columnas'  => $columnas,
                        'titulo'    => $titulo,
                        'subtitulo' => $subtitulo,
                        'items'     => $items_ok
                    ];
                }
            } elseif ($tipo === 'cards') {
                $cards_raw = is_array($mod['cards'] ?? null) ? array_slice($mod['cards'], 0, 24) : [];
                $cards_ok  = [];

                foreach ($cards_raw as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $c_titulo = mb_substr(strip_tags(trim((string)($c['titulo'] ?? ''))), 0, 140, 'UTF-8');
                    $c_icono  = preg_replace('/[^a-zA-Z0-9\-]/', '', trim((string)($c['icono'] ?? 'none'))) ?? 'none';
                    $c_texto  = limpiar_html_seguro((string)($c['texto'] ?? ''));
                    $c_enlace = validar_enlace_landing_opcional((string)($c['enlace'] ?? ''), $c_titulo ?: 'Card');
                    $c_btn    = mb_substr(strip_tags(trim((string)($c['texto_enlace'] ?? ''))), 0, 40, 'UTF-8') ?: 'Ver más';

                    if ($c_titulo !== '' || trim(strip_tags($c_texto)) !== '') {
                        $cards_ok[] = [
                            'titulo'       => $c_titulo,
                            'icono'        => $c_icono ?: 'none',
                            'texto'        => $c_texto,
                            'enlace'       => $c_enlace,
                            'texto_enlace' => $c_btn
                        ];
                    }
                }

                if (!empty($cards_ok)) {
                    $modulos_limpios[] = [
                        'tipo'      => 'cards',
                        'ubicacion' => $ubicacion,
                        'titulo'    => $titulo,
                        'subtitulo' => $subtitulo,
                        'cards'     => $cards_ok
                    ];
                }
            }
        }

        return $modulos_limpios;
    }
}

$id = isset($_GET['id']) ? max(0, (int)$_GET['id']) : 0;
$accion = $id ? 'Editar' : 'Crear';
$custom_title = "$accion Landing Page";

$mensaje = $_SESSION['flash_mensaje'] ?? '';
$tipo_mensaje = $_SESSION['flash_tipo'] ?? '';
unset($_SESSION['flash_mensaje'], $_SESSION['flash_tipo']);

$plantillas_permitidas = ['torneo', 'informativa'];
$slug = '';
$titulo = '';
$plantilla = 'torneo';
$activo = 1;

$config_default = [
    'imagen_hero'          => '',
    'historia'             => '',
    'imagenes_adicionales' => [],
    'precios'              => [],
    'link_iframe'          => '',
    'modulos'              => []
];
$config = $config_default;

if ($id > 0) {
    $row = $db->getLandingById($id);
    if ($row) {
        $slug      = $row['slug'];
        $titulo    = $row['titulo'];
        $plantilla = in_array($row['plantilla'], $plantillas_permitidas, true) ? $row['plantilla'] : 'torneo';
        $activo    = (int)$row['activo'];
        if (!empty($row['configuracion_json'])) {
            $dec = json_decode((string)$row['configuracion_json'], true);
            $config = array_merge($config_default, is_array($dec) ? $dec : []);
            $config['modulos'] = is_array($config['modulos']) ? $config['modulos'] : [];
        }
    } else {
        header('Location: gestor_contenidos.php?tab=landing');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    $titulo_post    = recibir_post('titulo');
    $slug_raw_post  = is_string($_POST['slug'] ?? '') ? (string)$_POST['slug'] : '';
    $slug_post      = trim(strtolower((string)preg_replace('/[^a-zA-Z0-9-]+/', '-', $slug_raw_post)), '-');
    $plantilla_raw  = recibir_post('plantilla');
    $plantilla_post = in_array($plantilla_raw, $plantillas_permitidas, true) ? $plantilla_raw : 'torneo';
    $activo_post    = (isset($_POST['activo']) && (string)$_POST['activo'] !== '0') ? 1 : 0;

    $config_actualizada = $config;
    $config_actualizada['historia'] = recibir_post('historia', true);

    $link_raw = is_string($_POST['link_iframe'] ?? '') ? trim((string)$_POST['link_iframe']) : '';
    if ($link_raw !== '') {
        $esquema = strtolower((string)parse_url($link_raw, PHP_URL_SCHEME));
        if (filter_var($link_raw, FILTER_VALIDATE_URL) !== false && in_array($esquema, ['https', 'http'], true)) {
            $config_actualizada['link_iframe'] = $link_raw;
        } else {
            $mensaje = 'El enlace externo de registro debe iniciar con https:// o http://.';
            $tipo_mensaje = 'danger';
        }
    } else {
        $config_actualizada['link_iframe'] = '';
    }

    $precios_nuevos = [];
    if ($plantilla_post === 'torneo') {
        $p_nombres = is_array($_POST['precio_nombre'] ?? null) ? $_POST['precio_nombre'] : [];
        $p_montos  = is_array($_POST['precio_monto'] ?? null) ? $_POST['precio_monto'] : [];
        $p_estados = is_array($_POST['precio_estado'] ?? null) ? $_POST['precio_estado'] : [];
        for ($i = 0, $totalP = count($p_nombres); $i < $totalP; $i++) {
            $nom_fase = strip_tags(trim((string)($p_nombres[$i] ?? '')));
            $est_fase = (($p_estados[$i] ?? 'normal') === 'activa') ? 'activa' : 'normal';
            if ($nom_fase !== '' && isset($p_montos[$i]) && is_numeric($p_montos[$i])) {
                $precios_nuevos[] = [
                    'nombre' => $nom_fase,
                    'monto'  => (float)$p_montos[$i],
                    'estado' => $est_fase
                ];
            }
        }
    }
    $config_actualizada['precios'] = $precios_nuevos;

    if (!validar_csrf()) {
        $mensaje = 'Token de seguridad inválido. Intenta guardar nuevamente.';
        $tipo_mensaje = 'danger';
    } elseif ($titulo_post === '' || $slug_post === '') {
        $mensaje = 'El título y el slug amigable son obligatorios.';
        $tipo_mensaje = 'danger';
    }

    if ($mensaje === '') {
        $hero_nuevo       = null;
        $hero_anterior    = (string)($config['imagen_hero'] ?? '');
        $galeria_anterior = is_array($config['imagenes_adicionales'] ?? null) ? $config['imagenes_adicionales'] : [];
        $limpiar_galeria  = (isset($_POST['limpiar_galeria']) && $_POST['limpiar_galeria'] === '1');

        try {
            $modulos_post_raw = is_string($_POST['modulos_json'] ?? '') ? (string)$_POST['modulos_json'] : '[]';
            $config_actualizada['modulos'] = procesar_modulos_landing_post($modulos_post_raw);

            if (!is_array($config_actualizada['imagenes_adicionales'] ?? null) || $limpiar_galeria) {
                $config_actualizada['imagenes_adicionales'] = [];
            }

            $hero_nuevo = procesar_imagen_segura('imagen_hero', 'assets/img/banner', 'landing');
            if ($hero_nuevo !== null) {
                $config_actualizada['imagen_hero'] = $hero_nuevo;
            }

            $galeria_nueva = procesar_galeria_segura('img_adicionales', 'assets/img/noticias');
            if (!empty($galeria_nueva)) {
                $config_actualizada['imagenes_adicionales'] = array_merge($config_actualizada['imagenes_adicionales'], $galeria_nueva);
            }

            $json_final = json_encode($config_actualizada, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json_final === false) {
                throw new RuntimeException('No se pudo codificar la configuración de la página.');
            }

            if ($id > 0) {
                $db->updateLanding($id, $slug_post, $titulo_post, $plantilla_post, $json_final, $activo_post);

                // Borrar archivo físico anterior solo después de confirmar actualización en MySQL
                if ($hero_nuevo !== null && $hero_anterior !== '' && $hero_anterior !== $hero_nuevo) {
                    eliminar_archivo_imagen_seguro($hero_anterior);
                }
                if ($limpiar_galeria && !empty($galeria_anterior)) {
                    foreach ($galeria_anterior as $img_vieja) {
                        if (is_string($img_vieja)) {
                            eliminar_archivo_imagen_seguro($img_vieja);
                        }
                    }
                }

                $mensaje   = 'Landing Page actualizada correctamente.';
                $slug      = $slug_post;
                $titulo    = $titulo_post;
                $plantilla = $plantilla_post;
                $activo    = $activo_post;
                $config    = $config_actualizada;
            } else {
                $db->insertLanding($slug_post, $titulo_post, $plantilla_post, $json_final, $activo_post);
                $mensaje   = 'Landing Page creada exitosamente.';
                $slug      = '';
                $titulo    = '';
                $plantilla = 'torneo';
                $activo    = 1;
                $config    = $config_default;
            }
            $tipo_mensaje = 'success';
        } catch (Throwable $e) {
            if ($hero_nuevo !== null) {
                eliminar_archivo_imagen_seguro($hero_nuevo);
            }
            $raw_mods = json_decode((string)($_POST['modulos_json'] ?? '[]'), true);
            if (is_array($raw_mods)) {
                $config_actualizada['modulos'] = $raw_mods;
            }
            error_log('Error landing_form.php: ' . $e->getMessage());
            $mensaje = ($e instanceof RuntimeException)
                ? $e->getMessage()
                : 'Error al guardar las imágenes: ' . $e->getMessage();
            $tipo_mensaje = 'danger';
        }
    }

    if ($es_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        if ($tipo_mensaje === 'danger') {
            http_response_code(422);
            echo json_encode(['status' => 'danger', 'ok' => false, 'message' => $mensaje], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'status'  => 'success',
                'ok'      => true,
                'message' => $mensaje,
                'hero'    => $config['imagen_hero'] ?? '',
                'galeria' => $config['imagenes_adicionales'] ?? []
            ], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($tipo_mensaje === 'danger') {
        $slug      = $slug_post;
        $titulo    = $titulo_post;
        $plantilla = $plantilla_post;
        $activo    = $activo_post;
        $config    = $config_actualizada;
    }
}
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
        .modulo-builder-card {
            background: #ffffff;
            border: 1px solid #dee2e6;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
            transition: border-color 0.2s ease;
        }
        .modulo-builder-card[data-tipo="texto"]   { border-left: 5px solid #116436; }
        .modulo-builder-card[data-tipo="listado"] { border-left: 5px solid #0d6efd; }
        .modulo-builder-card[data-tipo="cards"]   { border-left: 5px solid #bf2333; }
        .subcard-item {
            background-color: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 10px;
        }
    </style>
</head>
<body class="admin-panel">
<div class="d-flex">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
    <div class="flex-grow-1">
        <?php include __DIR__ . '/partials/topbar.php'; ?>

        <div class="container-fluid p-4">
            <div class="mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <a href="gestor_contenidos.php?tab=landing" class="btn btn-light border btn-sm shadow-sm">
                    <i class="bi bi-arrow-left"></i> Volver al listado
                </a>
                <?php if ($id > 0 && $slug !== '' && (int)$activo === 1): ?>
                    <a href="../evento.php?slug=<?= urlencode($slug) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm fw-bold">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Ver página pública
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($mensaje !== ''): ?>
                <?php $clase_alerta = in_array($tipo_mensaje, ['success', 'danger', 'warning', 'info'], true) ? $tipo_mensaje : 'info'; ?>
                <div class="alert alert-<?= $clase_alerta ?> alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                    <i class="bi <?= $clase_alerta === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2 fs-5"></i>
                    <div><?= e($mensaje) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endif; ?>

            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="form-card">
                        <form method="POST" action="" enctype="multipart/form-data" id="landingMainForm">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="modulos_json" id="modulosJsonInput" value="<?= e(json_encode($config['modulos'], JSON_UNESCAPED_UNICODE)) ?>">

                            <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">Datos Generales</h5>
                            <div class="row mb-4">
                                <div class="col-md-4 mb-3 mb-md-0">
                                    <label class="form-label fw-bold">Título de la Página</label>
                                    <input type="text" name="titulo" class="form-control" value="<?= e($titulo) ?>" required maxlength="255" placeholder="Ej. Programa Desarrollo 2026">
                                </div>
                                <div class="col-md-4 mb-3 mb-md-0">
                                    <label class="form-label fw-bold">URL Amigable (Slug)</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light">/</span>
                                        <input type="text" name="slug" class="form-control" value="<?= e($slug) ?>" required maxlength="100" placeholder="programa-2026">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Plantilla</label>
                                    <select name="plantilla" class="form-select" id="plantillaSelect">
                                        <option value="torneo" <?= $plantilla === 'torneo' ? 'selected' : '' ?>>Torneo</option>
                                        <option value="informativa" <?= $plantilla === 'informativa' ? 'selected' : '' ?>>Informativa</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-4">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" name="activo" id="activoSwitch" value="1" <?= ((int)$activo === 1) ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-bold text-dark" for="activoSwitch">Publicar</label>
                                </div>
                            </div>

                            <h5 class="fw-bold text-dark mb-4 border-bottom pb-2 mt-5">Contenido Base y Multimedia</h5>

                            <div class="mb-4">
                                <label class="form-label fw-bold text-muted">Texto Principal de la Página (Opcional si usas módulos)</label>
                                <textarea name="historia" class="form-control editor-texto bg-light" rows="8" placeholder="Escribe el texto informativo principal..."><?= e($config['historia']) ?></textarea>
                            </div>

                            <div class="row mb-4">
                                <div class="col-md-6 mb-4 mb-md-0">
                                    <label class="form-label fw-bold text-muted">1. Imagen de Portada (Banner Superior)</label>
                                    <div id="previewHeroLanding" class="mb-2 <?= empty($config['imagen_hero']) ? 'd-none' : '' ?>">
                                        <img src="<?= !empty($config['imagen_hero']) ? '../' . e($config['imagen_hero']) : '' ?>" class="img-thumbnail" style="height:80px;" alt="Hero">
                                    </div>
                                    <input class="form-control" type="file" name="imagen_hero" accept="image/jpeg, image/png, image/webp">
                                    <?= texto_ayuda_imagen('1920×1080 px') ?>
                                </div>

                                <div class="col-md-6 border-md-start">
                                    <label class="form-label fw-bold text-muted">2. Galería (Fotos adicionales al final)</label>
                                    <?php if (!empty($config['imagenes_adicionales'])): ?>
                                        <div class="d-flex flex-wrap gap-2 mb-2">
                                            <?php foreach ($config['imagenes_adicionales'] as $img): ?>
                                                <img src="../<?= e($img) ?>" class="img-thumbnail object-fit-cover" style="width: 50px; height: 50px;" alt="Galería">
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="form-check mb-3">
                                            <input class="form-check-input" type="checkbox" name="limpiar_galeria" value="1" id="limpiarGaleriaLanding">
                                            <label class="form-check-label text-danger small fw-bold" for="limpiarGaleriaLanding">Borrar galería actual al guardar</label>
                                        </div>
                                    <?php endif; ?>

                                    <input class="form-control" type="file" name="img_adicionales[]" multiple accept="image/jpeg, image/png, image/webp">
                                    <?= texto_ayuda_imagen('1200×800 px (puedes elegir varias con Ctrl/Cmd; se sumarán si no marcas borrar)', false, true) ?>
                                </div>
                            </div>

                            <!-- SECCIÓN EXCLUSIVA PLANTILLA TORNEO -->
                            <div id="configTorneo">
                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2 mt-5">Tarjetas de Precios y Registro</h5>
                                <div class="table-responsive mb-3">
                                    <table class="table table-bordered align-middle text-center">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Nombre de la Fase (Ej. Fase 1)</th>
                                                <th>Monto (MXN)</th>
                                                <th>Estado (Destacar)</th>
                                                <th>Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="preciosContainer"></tbody>
                                    </table>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-dark mb-4 fw-bold" onclick="agregarPrecio()">
                                    <i class="bi bi-plus-lg me-1"></i> Agregar Tarjeta de Precio
                                </button>

                                <div class="mb-4">
                                    <label class="form-label text-muted fw-bold">Link Externo de Registro (Forms / Iframe)</label>
                                    <input type="url" name="link_iframe" class="form-control" value="<?= e($config['link_iframe']) ?>" placeholder="https://forms.office.com/...">
                                    <div class="form-text">Si dejas esto en blanco, el formulario de registro se ocultará automáticamente.</div>
                                </div>
                            </div>

                            <!-- CONSTRUCTOR DE MÓDULOS DE CONTENIDO ADICIONALES -->
                            <div class="mt-5 pt-2">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 border-bottom pb-2">
                                    <div>
                                        <h5 class="fw-bold text-dark mb-1">
                                            <i class="bi bi-grid-1x2-fill text-success me-2"></i>Módulos de Contenido Adicionales
                                        </h5>
                                        <p class="text-muted small mb-0">Añade bloques extra de texto, listados/acordeones o tarjetas (cards) según lo requiera esta página.</p>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-success fw-bold" onclick="agregarModuloLanding('texto')">
                                            <i class="bi bi-card-text me-1"></i> + Bloque de Texto
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="agregarModuloLanding('listado')">
                                            <i class="bi bi-list-check me-1"></i> + Listado / Acordeón
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="agregarModuloLanding('cards')">
                                            <i class="bi bi-grid-3x3-gap-fill me-1"></i> + Sección de Cards
                                        </button>
                                    </div>
                                </div>

                                <div id="modulosEmptyState" class="text-center bg-light border rounded-3 p-4 text-muted small mb-4">
                                    <i class="bi bi-layers fs-4 d-block mb-1 text-secondary"></i>
                                    Esta página aún no tiene módulos adicionales. Usa los botones superiores para insertar texto extra, listados o cards.
                                </div>

                                <div id="modulosLandingContainer" class="d-flex flex-column gap-4 mb-4"></div>
                            </div>

                            <div class="d-grid gap-2 mt-5">
                                <button type="submit" class="btn btn-primary btn-lg shadow-sm" style="background-color: #116436; border-color: #116436;">
                                    <i class="bi bi-save me-2"></i> Guardar Landing Page
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const plantillaSelect = document.getElementById('plantillaSelect');
    const configTorneoEl  = document.getElementById('configTorneo');
    const preciosContainer = document.getElementById('preciosContainer');
    const esEdicionExistente = <?= $id > 0 ? 'true' : 'false' ?>;
    const preciosActuales = <?= json_encode($config['precios'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    function actualizarVisibilidadTorneo() {
        const esTorneo = (plantillaSelect.value === 'torneo');
        configTorneoEl.style.display = esTorneo ? 'block' : 'none';
        configTorneoEl.querySelectorAll('input, select, button').forEach(el => {
            el.disabled = !esTorneo;
        });
    }

    function agregarPrecio(nombre = '', monto = '', estado = 'normal') {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" name="precio_nombre[]" class="form-control text-center fw-bold inp-nombre" placeholder="Ej. Early Bird" required></td>
            <td>
                <div class="input-group">
                    <span class="input-group-text">$</span>
                    <input type="number" step="0.01" name="precio_monto[]" class="form-control text-center inp-monto" required>
                </div>
            </td>
            <td>
                <select name="precio_estado[]" class="form-select text-center sel-estado">
                    <option value="normal">Fase Inactiva / Pasada</option>
                    <option value="activa">Fase Activa (Destacada)</option>
                </select>
            </td>
            <td><button type="button" class="btn btn-outline-danger btn-sm" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
        `;
        tr.querySelector('.inp-nombre').value = nombre;
        tr.querySelector('.inp-monto').value  = monto;
        tr.querySelector('.sel-estado').value = (estado === 'activa') ? 'activa' : 'normal';
        preciosContainer.appendChild(tr);
        actualizarVisibilidadTorneo();
    }

    if (Array.isArray(preciosActuales) && preciosActuales.length > 0) {
        preciosActuales.forEach(p => agregarPrecio(p.nombre, p.monto, p.estado));
    } else if (!esEdicionExistente) {
        agregarPrecio('Fase 1', '10000', 'normal');
        agregarPrecio('Fase 2', '11500', 'activa');
        agregarPrecio('Fase 3', '13000', 'normal');
    }

    plantillaSelect.addEventListener('change', actualizarVisibilidadTorneo);
    actualizarVisibilidadTorneo();

    const modulosContainer  = document.getElementById('modulosLandingContainer');
    const modulosEmptyState = document.getElementById('modulosEmptyState');
    const modulosJsonInput  = document.getElementById('modulosJsonInput');
    const landingMainForm   = document.getElementById('landingMainForm');
    let contadorModulosUid  = 0;

    const ICONOS_CARDS_HTML = `
        <option value="none">Sin ícono superior</option>
        <option value="bi-trophy-fill">Trofeo / Torneo</option>
        <option value="bi-calendar-check-fill">Calendario / Fecha</option>
        <option value="bi-geo-alt-fill">Ubicación / Sede</option>
        <option value="bi-shield-fill-check">Escudo / Reglamento</option>
        <option value="bi-people-fill">Equipos / Categorías</option>
        <option value="bi-lightning-charge-fill">Rayo / Destacado</option>
        <option value="bi-award-fill">Medalla / Premio</option>
        <option value="bi-file-earmark-text-fill">Documento / Guía</option>
        <option value="bi-info-circle-fill">Información</option>
        <option value="bi-star-fill">Estrella</option>
    `;

    function actualizarEstadoVacioModulos() {
        const total = modulosContainer.querySelectorAll('.modulo-builder-card').length;
        modulosEmptyState.classList.toggle('d-none', total > 0);
    }

    function iniciarTinyEnElemento(contenedor) {
        if (typeof window.tinymce === 'undefined') return;
        contenedor.querySelectorAll('textarea.mod-tiny-editor').forEach(ta => {
            if (!ta.id) {
                ta.id = 'mod_tiny_' + (++contadorModulosUid) + '_' + Date.now();
            }
            if (window.tinymce.get(ta.id)) return;

            window.tinymce.init({
                target: ta,
                height: 210,
                menubar: false,
                entity_encoding: 'raw',
                plugins: 'lists link',
                toolbar: 'bold italic | alignleft aligncenter alignright | bullist numlist | link | removeformat',
                branding: false,
                promotion: false,
                language: 'es',
                language_url: 'https://cdn.jsdelivr.net/npm/tinymce-i18n@23.10.9/langs6/es.min.js',
                setup: function (editor) {
                    editor.on('input Change Undo Redo', function () {
                        editor.save();
                        sincronizarModulosJson(true);
                    });
                }
            });
        });
    }

    function destruirTinyEnElemento(contenedor) {
        if (typeof window.tinymce === 'undefined') return;
        contenedor.querySelectorAll('textarea.mod-tiny-editor').forEach(ta => {
            if (ta.id) {
                const ed = window.tinymce.get(ta.id);
                if (ed) {
                    ed.save();
                    ed.remove();
                }
            }
        });
    }

    function recolectarEstructuraModulos() {
        if (typeof window.tinymce !== 'undefined') {
            window.tinymce.triggerSave();
        }

        const resultado = [];
        modulosContainer.querySelectorAll('.modulo-builder-card').forEach(cardEl => {
            const tipo      = cardEl.dataset.tipo || 'texto';
            const ubicacion = cardEl.querySelector('.mod-ubicacion')?.value || 'final_pagina';
            const titulo    = cardEl.querySelector('.mod-titulo')?.value.trim() || '';
            const subtitulo = cardEl.querySelector('.mod-subtitulo')?.value.trim() || '';

            if (tipo === 'texto') {
                resultado.push({
                    tipo: 'texto',
                    ubicacion: ubicacion,
                    estilo: cardEl.querySelector('.mod-texto-estilo')?.value || 'tarjeta',
                    titulo: titulo,
                    subtitulo: subtitulo,
                    contenido: cardEl.querySelector('.mod-texto-contenido')?.value || '',
                    boton_texto: cardEl.querySelector('.mod-texto-btn')?.value.trim() || '',
                    boton_url: cardEl.querySelector('.mod-texto-url')?.value.trim() || ''
                });
            } else if (tipo === 'listado') {
                const items = [];
                cardEl.querySelectorAll('.mod-list-item-row').forEach(row => {
                    const enc = row.querySelector('.inp-list-enc')?.value.trim() || '';
                    const det = row.querySelector('.inp-list-det')?.value.trim() || '';
                    if (enc !== '' || det !== '') {
                        items.push({ encabezado: enc, detalle: det });
                    }
                });
                resultado.push({
                    tipo: 'listado',
                    ubicacion: ubicacion,
                    estilo: cardEl.querySelector('.mod-list-estilo')?.value || 'checklist',
                    columnas: Number(cardEl.querySelector('.mod-list-cols')?.value || 1),
                    titulo: titulo,
                    subtitulo: subtitulo,
                    items: items
                });
            } else if (tipo === 'cards') {
                const cards = [];
                cardEl.querySelectorAll('.subcard-item').forEach(sc => {
                    const cTit = sc.querySelector('.inp-card-titulo')?.value.trim() || '';
                    const cTxt = sc.querySelector('.inp-card-texto')?.value.trim() || '';
                    if (cTit !== '' || cTxt !== '') {
                        cards.push({
                            icono: sc.querySelector('.inp-card-icono')?.value || 'none',
                            titulo: cTit,
                            texto: cTxt,
                            enlace: sc.querySelector('.inp-card-enlace')?.value.trim() || '',
                            texto_enlace: sc.querySelector('.inp-card-btn')?.value.trim() || ''
                        });
                    }
                });
                resultado.push({
                    tipo: 'cards',
                    ubicacion: ubicacion,
                    titulo: titulo,
                    subtitulo: subtitulo,
                    cards: cards
                });
            }
        });

        return resultado;
    }

    let ignorarEventoChangeJson = false;
    function sincronizarModulosJson(notificarResiliencia = false) {
        const jsonStr = JSON.stringify(recolectarEstructuraModulos());
        modulosJsonInput.value = jsonStr;
        actualizarEstadoVacioModulos();

        if (notificarResiliencia) {
            ignorarEventoChangeJson = true;
            modulosJsonInput.dispatchEvent(new Event('input', { bubbles: true }));
            ignorarEventoChangeJson = false;
        }
    }

    function crearFilaItemListado(moduloEl, datos = {}) {
        const wrap = moduloEl.querySelector('.mod-list-items-container');
        const row  = document.createElement('div');
        row.className = 'row g-2 align-items-start mod-list-item-row bg-light p-2 rounded border';
        row.innerHTML = `
            <div class="col-md-5">
                <input type="text" data-no-draft="true" class="form-control form-control-sm fw-bold inp-list-enc" maxlength="180" placeholder="Título del punto o pregunta (Ej. Categoría Libre)">
            </div>
            <div class="col-md-6">
                <textarea data-no-draft="true" class="form-control form-control-sm inp-list-det" rows="1" maxlength="800" placeholder="Descripción o detalle adicional (opcional)"></textarea>
            </div>
            <div class="col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-danger w-100 btn-remove-subitem" title="Quitar elemento">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        `;
        row.querySelector('.inp-list-enc').value = datos.encabezado || '';
        row.querySelector('.inp-list-det').value = datos.detalle || '';
        row.querySelector('.btn-remove-subitem').addEventListener('click', () => {
            row.remove();
            sincronizarModulosJson(true);
        });
        wrap.appendChild(row);
    }

    function crearSubCardItem(moduloEl, datos = {}) {
        const wrap = moduloEl.querySelector('.mod-subcards-container');
        const col  = document.createElement('div');
        col.className = 'col-lg-6 subcard-col';
        col.innerHTML = `
            <div class="subcard-item p-3 h-100 position-relative">
                <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2 btn-remove-subcard" title="Eliminar Card">
                    <i class="bi bi-trash"></i>
                </button>
                <div class="row g-2 pe-4 mb-2">
                    <div class="col-sm-5">
                        <label class="form-label small fw-bold text-muted mb-1">Ícono</label>
                        <select data-no-draft="true" class="form-select form-select-sm inp-card-icono">${ICONOS_CARDS_HTML}</select>
                    </div>
                    <div class="col-sm-7">
                        <label class="form-label small fw-bold text-muted mb-1">Título de la Card</label>
                        <input type="text" data-no-draft="true" class="form-control form-control-sm fw-bold inp-card-titulo" maxlength="140" placeholder="Ej. Sede y Hospedaje">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold text-muted mb-1">Texto descriptivo</label>
                    <textarea data-no-draft="true" class="form-control form-control-sm inp-card-texto" rows="3" placeholder="Información de la tarjeta..."></textarea>
                </div>
                <div class="row g-2 pt-2 border-top">
                    <div class="col-sm-7">
                        <input type="text" data-no-draft="true" class="form-control form-control-sm inp-card-enlace" maxlength="500" placeholder="Link opcional (https://...)">
                    </div>
                    <div class="col-sm-5">
                        <input type="text" data-no-draft="true" class="form-control form-control-sm inp-card-btn" maxlength="40" placeholder="Botón (Ver más)">
                    </div>
                </div>
            </div>
        `;
        col.querySelector('.inp-card-icono').value  = datos.icono || 'bi-trophy-fill';
        col.querySelector('.inp-card-titulo').value = datos.titulo || '';
        col.querySelector('.inp-card-texto').value  = datos.texto || '';
        col.querySelector('.inp-card-enlace').value = datos.enlace || '';
        col.querySelector('.inp-card-btn').value    = datos.texto_enlace || '';
        col.querySelector('.btn-remove-subcard').addEventListener('click', () => {
            col.remove();
            sincronizarModulosJson(true);
        });
        wrap.appendChild(col);
    }

    function moverModuloLanding(moduloEl, direccion) {
        const parent = moduloEl.parentElement;
        if (!parent) return;
        const hermano = (direccion < 0) ? moduloEl.previousElementSibling : moduloEl.nextElementSibling;
        if (!hermano) return;

        destruirTinyEnElemento(moduloEl);
        destruirTinyEnElemento(hermano);

        if (direccion < 0) {
            parent.insertBefore(moduloEl, hermano);
        } else {
            parent.insertBefore(hermano, moduloEl);
        }

        iniciarTinyEnElemento(moduloEl);
        iniciarTinyEnElemento(hermano);
        sincronizarModulosJson(true);
    }

    function agregarModuloLanding(tipo, datos = null, silencioso = false) {
        const etiquetas = {
            texto:   { badge: 'BLOQUE DE TEXTO', clase: 'text-bg-success', icono: 'bi-card-text' },
            listado: { badge: 'LISTADO / ACORDEÓN', clase: 'text-bg-primary', icono: 'bi-list-check' },
            cards:   { badge: 'SECCIÓN DE CARDS', clase: 'text-bg-danger', icono: 'bi-grid-3x3-gap-fill' }
        };
        const meta = etiquetas[tipo] || etiquetas.texto;

        const card = document.createElement('div');
        card.className = 'modulo-builder-card p-3 p-md-4';
        card.dataset.tipo = tipo;

        let cuerpoEspecificoHtml = '';
        if (tipo === 'texto') {
            cuerpoEspecificoHtml = `
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Presentación Visual</label>
                    <select data-no-draft="true" class="form-select form-select-sm mod-texto-estilo" style="max-width: 340px;">
                        <option value="tarjeta">Tarjeta blanca destacada con borde superior</option>
                        <option value="limpio">Texto abierto centrado (sin recuadro)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Contenido del Bloque</label>
                    <textarea data-no-draft="true" class="form-control mod-tiny-editor mod-texto-contenido" rows="5"></textarea>
                </div>
                <div class="row g-2 bg-light p-2 rounded border">
                    <div class="col-md-5">
                        <label class="form-label small fw-bold text-muted mb-1">Texto del Botón (Opcional)</label>
                        <input type="text" data-no-draft="true" class="form-control form-control-sm mod-texto-btn" maxlength="45" placeholder="Ej. Descargar Convocatoria">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-bold text-muted mb-1">Enlace del Botón (Vacío = sin botón)</label>
                        <input type="text" data-no-draft="true" class="form-control form-control-sm mod-texto-url" maxlength="500" placeholder="https://... o documentos.php">
                    </div>
                </div>
            `;
        } else if (tipo === 'listado') {
            cuerpoEspecificoHtml = `
                <div class="row g-2 mb-3">
                    <div class="col-sm-7">
                        <label class="form-label small fw-bold text-muted mb-1">Estilo del Listado</label>
                        <select data-no-draft="true" class="form-select form-select-sm mod-list-estilo">
                            <option value="checklist">Checklist (Ícono de verificación verde)</option>
                            <option value="numerada">Lista Numerada (Pasos 1, 2, 3...)</option>
                            <option value="acordeon">Acordeón Desplegable (Preguntas / Reglas)</option>
                        </select>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small fw-bold text-muted mb-1">Distribución</label>
                        <select data-no-draft="true" class="form-select form-select-sm mod-list-cols">
                            <option value="1">1 Columna (Ancho completo)</option>
                            <option value="2">2 Columnas (En escritorio)</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex flex-column gap-2 mb-3 mod-list-items-container"></div>
                <button type="button" class="btn btn-sm btn-outline-primary fw-bold btn-add-list-item">
                    <i class="bi bi-plus-lg me-1"></i> Añadir Elemento a la Lista
                </button>
            `;
        } else if (tipo === 'cards') {
            cuerpoEspecificoHtml = `
                <div class="row g-3 mb-3 mod-subcards-container"></div>
                <button type="button" class="btn btn-sm btn-outline-danger fw-bold btn-add-subcard">
                    <i class="bi bi-plus-lg me-1"></i> Añadir Card a esta Sección
                </button>
            `;
        }

        card.innerHTML = `
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                <span class="badge ${meta.clase} px-3 py-2">
                    <i class="bi ${meta.icono} me-1"></i>${meta.badge}
                </span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <select data-no-draft="true" class="form-select form-select-sm mod-ubicacion fw-semibold" style="width: auto;" title="Ubicación en la página">
                        <option value="despues_texto">Ubicación: Debajo del texto principal</option>
                        <option value="final_pagina">Ubicación: En la parte inferior</option>
                    </select>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary btn-mod-up" title="Subir módulo"><i class="bi bi-arrow-up"></i></button>
                        <button type="button" class="btn btn-outline-secondary btn-mod-down" title="Bajar módulo"><i class="bi bi-arrow-down"></i></button>
                        <button type="button" class="btn btn-outline-danger btn-mod-del" title="Eliminar módulo completo"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-muted mb-1">Título de la Sección (Opcional)</label>
                    <input type="text" data-no-draft="true" class="form-control form-control-sm fw-bold mod-titulo" maxlength="160" placeholder="Ej. Requisitos de Participación">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-muted mb-1">Subtítulo Breve (Opcional)</label>
                    <input type="text" data-no-draft="true" class="form-control form-control-sm mod-subtitulo" maxlength="255" placeholder="Descripción corta debajo del título...">
                </div>
            </div>

            ${cuerpoEspecificoHtml}
        `;

        card.querySelector('.mod-ubicacion').value = datos?.ubicacion || 'final_pagina';
        card.querySelector('.mod-titulo').value    = datos?.titulo || '';
        card.querySelector('.mod-subtitulo').value = datos?.subtitulo || '';

        if (tipo === 'texto') {
            card.querySelector('.mod-texto-estilo').value    = datos?.estilo || 'tarjeta';
            card.querySelector('.mod-texto-contenido').value = datos?.contenido || '';
            card.querySelector('.mod-texto-btn').value       = datos?.boton_texto || '';
            card.querySelector('.mod-texto-url').value       = datos?.boton_url || '';
        } else if (tipo === 'listado') {
            card.querySelector('.mod-list-estilo').value = datos?.estilo || 'checklist';
            card.querySelector('.mod-list-cols').value   = String(datos?.columnas || 1);
            card.querySelector('.btn-add-list-item').addEventListener('click', () => {
                crearFilaItemListado(card);
                sincronizarModulosJson(true);
            });
            if (Array.isArray(datos?.items) && datos.items.length > 0) {
                datos.items.forEach(it => crearFilaItemListado(card, it));
            } else {
                crearFilaItemListado(card);
                crearFilaItemListado(card);
            }
        } else if (tipo === 'cards') {
            card.querySelector('.btn-add-subcard').addEventListener('click', () => {
                crearSubCardItem(card);
                sincronizarModulosJson(true);
            });
            if (Array.isArray(datos?.cards) && datos.cards.length > 0) {
                datos.cards.forEach(c => crearSubCardItem(card, c));
            } else {
                crearSubCardItem(card);
                crearSubCardItem(card);
            }
        }

        card.querySelector('.btn-mod-up').addEventListener('click', () => moverModuloLanding(card, -1));
        card.querySelector('.btn-mod-down').addEventListener('click', () => moverModuloLanding(card, 1));
        card.querySelector('.btn-mod-del').addEventListener('click', () => {
            destruirTinyEnElemento(card);
            card.remove();
            sincronizarModulosJson(true);
        });

        modulosContainer.appendChild(card);
        iniciarTinyEnElemento(card);

        if (!silencioso) {
            sincronizarModulosJson(true);
        } else {
            actualizarEstadoVacioModulos();
        }
    }

    function renderizarModulosDesdeJson(jsonRaw) {
        destruirTinyEnElemento(modulosContainer);
        modulosContainer.replaceChildren();
        try {
            const arr = JSON.parse(jsonRaw || '[]');
            if (Array.isArray(arr)) {
                arr.forEach(m => {
                    if (m && m.tipo) agregarModuloLanding(m.tipo, m, true);
                });
            }
        } catch (e) {}
        actualizarEstadoVacioModulos();
    }

    modulosContainer.addEventListener('input', () => sincronizarModulosJson(true));
    modulosContainer.addEventListener('change', () => sincronizarModulosJson(true));

    landingMainForm.addEventListener('submit', () => sincronizarModulosJson(false), true);

    modulosJsonInput.addEventListener('change', function () {
        if (ignorarEventoChangeJson) return;
        renderizarModulosDesdeJson(this.value);
    });

    landingMainForm.addEventListener('reset', function () {
        setTimeout(() => {
            modulosJsonInput.value = '[]';
            renderizarModulosDesdeJson('[]');
        }, 20);
    });

    document.addEventListener('DOMContentLoaded', function () {
        renderizarModulosDesdeJson(modulosJsonInput.value);
    });

    window.addEventListener('load', function () {
        iniciarTinyEnElemento(modulosContainer);
    });
</script>
</body>
</html>