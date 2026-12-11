<?php
// admin/editar_institucional.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

if (!function_exists('validar_enlace_institucional_opcional')) {
    function validar_enlace_institucional_opcional(string $url_raw, string $referencia = 'el botón'): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '' || $url === '#') {
            return '';
        }

        if (preg_match('/^www\.[a-z0-9\-]+\.[a-z]{2,}/i', $url) === 1) {
            $url = 'https://' . $url;
        }

        // Permitir rutas internas del portal (ej. historia-presidencia.php, documentos.php o index.php#directorio-section)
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

$custom_title = 'Gestión Institucional (Federación)';

$nombres_pestanas = [
    'quienes_somos' => 'Quiénes Somos',
    'historia'      => 'Nuestra Historia',
    'directiva'     => 'Mesa Directiva'
];
$pestanas_permitidas = array_keys($nombres_pestanas);
$tab_solicitada = $_POST['tab_origen'] ?? ($_GET['tab'] ?? $pestanas_permitidas[0]);
$tab_activa = in_array($tab_solicitada, $pestanas_permitidas, true) ? $tab_solicitada : $pestanas_permitidas[0];

$mensaje = $_SESSION['flash_mensaje'] ?? '';
$tipo_mensaje = $_SESSION['flash_tipo'] ?? '';
unset($_SESSION['flash_mensaje'], $_SESSION['flash_tipo']);

// Respaldos iniciales si aún no se ha ejecutado el script SQL
$default_hitos = [
    ['ano' => '2021', 'titulo' => 'PARTICIPACIÓN DE LAS SERPIENTES EN REPECHAJE OLÍMPICO', 'desc' => 'Las selecciones varonil y femenil participan en el repechaje para los Juegos Olímpicos de Tokio 2020. NACIONALES CONADE Torreón, Coahuila.'],
    ['ano' => '2018', 'titulo' => 'DEBUT MUNDIAL DE RUGBY', 'desc' => 'Las Serpientes femenil debutó en un Mundial contra Nueva Zelanda y con tan solo 9 años de existir el rugby femenil en México.'],
    ['ano' => '2017', 'titulo' => 'GANADORAS DEL RAN 7S', 'desc' => 'La selección femenil de 7s ganó el RAN 7s que se jugó en el Campo Marte de la Ciudad de México y con ello consiguió su pase al Mundial de Rugby Sevens 2018 que se llevó a cabo en San Francisco.'],
    ['ano' => '2016', 'titulo' => 'JUEGOS OLÍMPICOS RÍO DE JANEIRO', 'desc' => 'Las selecciones mexicanas femenil y varonil de 7s consiguieron su pase al repechaje, último torneo en dar una plaza olímpica. La selección femenil compitió en Dublin y la selección varonil en Monaco, siendo España el ganador en ambas ramas de esa última plaza olímpica.'],
    ['ano' => '2011', 'titulo' => 'XVI JUEGOS PANAMERICANOS EN GUADALAJARA', 'desc' => 'El rugby debuta como deporte panamericano y México obtuvo el sexto lugar. Reforma Athletic Club.'],
    ['ano' => '2010', 'titulo' => 'JUEGOS CENTROAMERICANOS Y DEL CARIBE / OLIMPIADA NACIONAL', 'desc' => 'México participa por primera vez y gana la medalla de bronce. El rugby ingresa por primera vez a la Olimpiada Nacional. Reforma Athletic Club.'],
    ['ano' => '2004', 'titulo' => 'AFILIACIONES OFICIALES', 'desc' => 'FMRU se incorpora oficialmente a la CODEME, CONADE y se une al Comité Olímpico Mexicano (COM).'],
    ['ano' => '2003', 'titulo' => 'FEDERACIÓN MEXICANA DE RUGBY / INTERNATIONAL RUGBY BOARD', 'desc' => 'Formación de Federación Mexicana de Rugby (FMRU) y aceptación de la FMRU como miembro de la IRB.'],
    ['ano' => '1973', 'titulo' => 'UNIÓN MEXICANA DE RUGBY', 'desc' => 'Constitución de la Unión Mexicana de Rugby A.C. (UMR).'],
    ['ano' => '1971', 'titulo' => 'REFORMA ATHLETIC CLUB', 'desc' => 'Introducción del Rugby en México por el Mr. Walter Irvine que lo introduce en el Reforma Athletic Club.'],
    ['ano' => '1930', 'titulo' => 'COMPAÑÍAS DE PETRÓLEO', 'desc' => 'Se jugó por primera vez en México en las compañías inglesas de petróleo.'],
];

$default_presidentes = [
    ['periodo' => '2020-2025', 'nombre' => 'Ernesto Sainz'],
    ['periodo' => '2011-2020', 'nombre' => 'Francisco Echeguren'],
    ['periodo' => '2000-2011', 'nombre' => 'Miguel Carner'],
    ['periodo' => '1998-2000', 'nombre' => 'Ricardo Ganem'],
    ['periodo' => '1997-1998', 'nombre' => 'Carlos Gerhard'],
    ['periodo' => '1996-1997', 'nombre' => 'Pierre Gisquet'],
    ['periodo' => '1995-1996', 'nombre' => 'Armando Rosete'],
    ['periodo' => '1988-1995', 'nombre' => 'Pierre Gisquet'],
    ['periodo' => '1987-1988', 'nombre' => 'Raúl Monroy'],
    ['periodo' => '1984-1987', 'nombre' => 'Armando Rosete'],
    ['periodo' => '1978-1984', 'nombre' => 'Andrés Irvine'],
    ['periodo' => '1971-1978', 'nombre' => 'Walter B. Irvine'],
];

$default_directiva = [
    ['cargo' => 'Presidente', 'persona' => 'Pablo J. Septien'],
    ['cargo' => 'Vicepresidente administrativo', 'persona' => 'Ernesto Sainz'],
    ['cargo' => 'Vicepresidente deportivo', 'persona' => 'Camilon Falcón'],
    ['cargo' => 'Tesorero', 'persona' => 'Rafael Díaz'],
    ['cargo' => 'Secretario', 'persona' => 'Francisco Echeguren'],
    ['cargo' => 'ProSecretario', 'persona' => 'Jeffrey Clarke'],
    ['cargo' => 'Vocal 1', 'persona' => 'Cristina Flores'],
    ['cargo' => 'Vocal 2', 'persona' => 'Gabriela Garcia'],
    ['cargo' => 'Vocal 3', 'persona' => 'Michelle Farah'],
    ['cargo' => 'Vocal Atleta', 'persona' => 'Zoé Tuvu'],
    ['cargo' => 'Vocal Atleta', 'persona' => 'Erik Castillo'],
];

$default_asamblea = [
    ['nombre' => 'Jaguares'],
    ['nombre' => 'Cumiyais'],
    ['nombre' => 'Coyotes'],
    ['nombre' => 'Pumas UNAM'],
    ['nombre' => 'Rugby Querétaro'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validar_csrf()) {
        $_SESSION['flash_mensaje'] = 'Token de seguridad inválido. Intenta guardar nuevamente.';
        $_SESSION['flash_tipo'] = 'danger';
        header('Location: editar_institucional.php?tab=' . urlencode($tab_activa));
        exit;
    }

    try {
        $settings_previos  = $db->getAllSettings();
        $archivos_a_borrar = [];

        $db->beginTransaction();

        // 1. PESTAÑA: QUIÉNES SOMOS (MISIÓN Y VISIÓN)
        if ($tab_activa === 'quienes_somos') {
            $db->updateSetting('quienes_somos_intro', recibir_post('quienes_somos_intro', true));
            $db->updateSetting('mision_titulo', recibir_post('mision_titulo'));
            $db->updateSetting('mision_texto', recibir_post('mision_texto', true));
            $db->updateSetting('vision_titulo', recibir_post('vision_titulo'));
            $db->updateSetting('vision_texto', recibir_post('vision_texto', true));

            $btn_texto = mb_substr(recibir_post('quienes_somos_btn_texto'), 0, 60, 'UTF-8');
            $btn_url   = validar_enlace_institucional_opcional((string)($_POST['quienes_somos_btn_url'] ?? ''), 'Quiénes Somos');

            $db->updateSetting('quienes_somos_btn_texto', $btn_texto !== '' ? $btn_texto : 'Conoce la FMRU');
            $db->updateSetting('quienes_somos_btn_url', $btn_url);
        }

        // 2. PESTAÑA: NUESTRA HISTORIA
        elseif ($tab_activa === 'historia') {
            $db->updateSetting('hist_hero_badge', recibir_post('hist_hero_badge'));
            $db->updateSetting('hist_hero_titulo', recibir_post('hist_hero_titulo'));
            $db->updateSetting('hist_hero_sub', recibir_post('hist_hero_sub'));
            $db->updateSetting('hist_intro_titulo', recibir_post('hist_intro_titulo'));
            $db->updateSetting('hist_intro', recibir_post('hist_intro', true));

            $hitos_nuevos = [];
            $h_anos    = $_POST['hist_hito_ano'] ?? [];
            $h_titulos = $_POST['hist_hito_titulo'] ?? [];
            $h_descs   = $_POST['hist_hito_desc'] ?? [];
            for ($i = 0, $total = count($h_titulos); $i < $total; $i++) {
                $ano_limpio    = mb_substr(strip_tags(trim((string)($h_anos[$i] ?? ''))), 0, 30, 'UTF-8');
                $titulo_limpio = mb_substr(strip_tags(trim((string)$h_titulos[$i])), 0, 180, 'UTF-8');
                $desc_limpia   = mb_substr(strip_tags(trim((string)($h_descs[$i] ?? ''))), 0, 1000, 'UTF-8');
                if ($titulo_limpio !== '' || $ano_limpio !== '') {
                    $hitos_nuevos[] = [
                        'ano'    => $ano_limpio !== '' ? $ano_limpio : '-',
                        'titulo' => $titulo_limpio,
                        'desc'   => $desc_limpia
                    ];
                }
            }
            $db->updateSetting('hist_hitos', json_encode($hitos_nuevos, JSON_UNESCAPED_UNICODE));

            $db->updateSetting('hist_pres_titulo', recibir_post('hist_pres_titulo'));
            $db->updateSetting('hist_pres_sub', recibir_post('hist_pres_sub'));

            $presidentes_nuevos = [];
            $p_periodos = $_POST['hist_pres_periodo'] ?? [];
            $p_nombres  = $_POST['hist_pres_nombre'] ?? [];
            for ($i = 0, $total = count($p_nombres); $i < $total; $i++) {
                $periodo_limpio = mb_substr(strip_tags(trim((string)($p_periodos[$i] ?? ''))), 0, 40, 'UTF-8');
                $nombre_limpio  = mb_substr(strip_tags(trim((string)$p_nombres[$i])), 0, 120, 'UTF-8');
                if ($nombre_limpio !== '') {
                    $presidentes_nuevos[] = [
                        'periodo' => $periodo_limpio !== '' ? $periodo_limpio : '-',
                        'nombre'  => $nombre_limpio
                    ];
                }
            }
            $db->updateSetting('hist_presidentes', json_encode($presidentes_nuevos, JSON_UNESCAPED_UNICODE));

           $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'hist_hero_img_file', 'hist_hero_img', 'assets/img/banner', 'historia');
        }

        // 3. PESTAÑA: MESA DIRECTIVA
        elseif ($tab_activa === 'directiva') {
            $db->updateSetting('dir_hero_badge', recibir_post('dir_hero_badge'));
            $db->updateSetting('dir_hero_titulo', recibir_post('dir_hero_titulo'));
            $db->updateSetting('dir_hero_sub', recibir_post('dir_hero_sub'));

            $db->updateSetting('dir_proposito_titulo', recibir_post('dir_proposito_titulo'));
            $db->updateSetting('dir_proposito_texto', recibir_post('dir_proposito_texto', true));

            $db->updateSetting('dir_mision_titulo', recibir_post('dir_mision_titulo'));
            $db->updateSetting('dir_mision_texto', html_entity_decode(recibir_post('dir_mision_texto'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $db->updateSetting('dir_vision_titulo', recibir_post('dir_vision_titulo'));
            $db->updateSetting('dir_vision_texto', html_entity_decode(recibir_post('dir_vision_texto'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            $db->updateSetting('dir_constitucion_titulo', recibir_post('dir_constitucion_titulo'));
            $db->updateSetting('dir_constitucion_texto', recibir_post('dir_constitucion_texto', true));
            $db->updateSetting('dir_miembros_titulo', recibir_post('dir_miembros_titulo'));
            $db->updateSetting('dir_miembros_texto', recibir_post('dir_miembros_texto', true));

            $db->updateSetting('dir_periodo_titulo', recibir_post('dir_periodo_titulo'));

            $integrantes_nuevos = [];
            $d_cargos   = $_POST['dir_miembro_cargo'] ?? [];
            $d_personas = $_POST['dir_miembro_persona'] ?? [];
            for ($i = 0, $total = count($d_personas); $i < $total; $i++) {
                $cargo_limpio   = mb_substr(strip_tags(trim((string)($d_cargos[$i] ?? ''))), 0, 100, 'UTF-8');
                $persona_limpia = mb_substr(strip_tags(trim((string)$d_personas[$i])), 0, 120, 'UTF-8');
                if ($persona_limpia !== '' || $cargo_limpio !== '') {
                    $integrantes_nuevos[] = [
                        'cargo'   => $cargo_limpio !== '' ? $cargo_limpio : 'Vocal',
                        'persona' => $persona_limpia !== '' ? $persona_limpia : '-'
                    ];
                }
            }
            $db->updateSetting('dir_integrantes', json_encode($integrantes_nuevos, JSON_UNESCAPED_UNICODE));

            $db->updateSetting('dir_asamblea_titulo', recibir_post('dir_asamblea_titulo'));
            $db->updateSetting('dir_asamblea_texto', html_entity_decode(recibir_post('dir_asamblea_texto'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            $asamblea_nueva = [];
            $a_nombres = $_POST['dir_asamblea_nombre'] ?? [];
            for ($i = 0, $total = count($a_nombres); $i < $total; $i++) {
                $entidad_limpia = mb_substr(strip_tags(trim((string)$a_nombres[$i])), 0, 100, 'UTF-8');
                if ($entidad_limpia !== '') {
                    $asamblea_nueva[] = ['nombre' => $entidad_limpia];
                }
            }
            $db->updateSetting('dir_asamblea_items', json_encode($asamblea_nueva, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'dir_hero_img_file', 'dir_hero_img', 'assets/img/banner', 'directiva');
        }

        $db->commit();

        foreach (array_filter($archivos_a_borrar) as $ruta_antigua) {
            eliminar_archivo_imagen_seguro($ruta_antigua);
        }
        
        $nombre_seccion = $nombres_pestanas[$tab_activa] ?? 'Institucional';
        $_SESSION['flash_mensaje'] = "Sección «{$nombre_seccion}» actualizada correctamente.";
        $_SESSION['flash_tipo'] = 'success';
    } catch (RuntimeException $e) {
        $db->rollBack();
        $_SESSION['flash_mensaje'] = $e->getMessage();
        $_SESSION['flash_tipo'] = 'danger';
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['flash_mensaje'] = 'Error al actualizar la información institucional.';
        $_SESSION['flash_tipo'] = 'danger';
    }

    header('Location: editar_institucional.php?tab=' . urlencode($tab_activa));
    exit;
}

try {
    $settings = $db->getAllSettings();

    $hitos_actuales = array_key_exists('hist_hitos', $settings)
        ? (json_decode($settings['hist_hitos'], true) ?: [])
        : $default_hitos;

    $presidentes_actuales = array_key_exists('hist_presidentes', $settings)
        ? (json_decode($settings['hist_presidentes'], true) ?: [])
        : $default_presidentes;

    $integrantes_actuales = array_key_exists('dir_integrantes', $settings)
        ? (json_decode($settings['dir_integrantes'], true) ?: [])
        : $default_directiva;

    $asamblea_actual = array_key_exists('dir_asamblea_items', $settings)
        ? (json_decode($settings['dir_asamblea_items'], true) ?: [])
        : $default_asamblea;
} catch (Throwable $e) {
    die('Error al cargar datos institucionales.');
}

$hist_intro_default = '<p>La Federación es la autoridad máxima del Rugby en la República Mexicana y está reconocida por la World Rugby (WR), la Confederación Deportiva Mexicana, A.C. (CODEME), y el Comité Olímpico Mexicano, A.C. (COM). Esta FMRU es un equipo de entusiastas voluntarios comprometidos en asegurar que nuestro deporte sea jugado por todos, a todos los niveles y por toda la República Mexicana.</p>';

$dir_proposito_default = '<p>Como Mesa Directiva nosotros, Dirigimos, Planificamos, Promovemos, Administramos, Gestionamos y construimos a nuestro deporte, desde lo más básico hasta las selecciones nacionales y por toda la República Mexicana.</p><p>La Mesa Directiva es la encargada del marco estratégico y de establecer el rumbo y políticas a seguir dentro del Rugby en México. Somos también, los responsables de las decisiones y acciones que se tomen por la dirección y equipo de apoyo de la Federación. Como Directivos, nuestra principal conducta y responsabilidad gira entorno al liderazgo y la meritocracia.</p>';

$dir_constitucion_default = '<p>La Mesa Directiva está constituida por: Presidente, Vicepresidente Administrativo, Vicepresidente Deportivo, Secretario, Tesorero y Vocales.</p><p>Todos ellos voluntarios y electos a través de votación por los miembros que estén vigentes al momento. La Mesa Directiva se vota cada cuatro años y se puede reelegir solamente una sola vez, es decir, que el periodo máximo de cada presidente puede ser de ocho años.</p>';

$dir_miembros_default = '<p>Se consideran Miembros a todos los Asociados de la Federación; a todos aquellos Clubes y Organismos afines que satisfagan los requisitos establecidos por los Estatutos para su afiliación.</p><p>La Federación considera como Clubes a las Asociaciones Civiles de las Entidades Federativas y considera como Organismo Afín a la Asociación Civil que realizan actividades cuyo fin no implique la competencia deportiva, pero que tenga por objeto realizar actividades vinculadas y en favor del Rugby. Las Asociaciones Estatales de Rugby pueden ser Asociados de la Federación, pero serán consideradas como Organismos Afines.</p>';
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

            <?php if ($mensaje !== ''): ?>
                <?php $clase_alerta = in_array($tipo_mensaje, ['success', 'danger', 'warning', 'info'], true) ? $tipo_mensaje : 'info'; ?>
                <div class="alert alert-<?= $clase_alerta ?> alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                    <i class="bi <?= $clase_alerta === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2 fs-5"></i>
                    <div><?= e($mensaje) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endif; ?>

            <h3 class="fw-bold mb-4" style="color: #bf2333;">Gestor Institucional (Federación)</h3>

            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4">
                    <ul class="nav nav-tabs nav-tabs-custom flex-nowrap overflow-x-auto overflow-y-hidden" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link <?= $tab_activa === 'quienes_somos' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#pane_quienes" role="tab">
                                <i class="bi bi-bank me-1"></i> Quiénes Somos
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link <?= $tab_activa === 'historia' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#pane_historia" role="tab">
                                <i class="bi bi-clock-history me-1"></i> Nuestra Historia
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link <?= $tab_activa === 'directiva' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#pane_directiva" role="tab">
                                <i class="bi bi-people-fill me-1"></i> Mesa Directiva
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="card-body p-4 p-md-5 bg-light">
                    <div class="tab-content">

                        <!-- =========================================================
                             PESTAÑA 1: QUIÉNES SOMOS (MISIÓN Y VISIÓN)
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'quienes_somos' ? 'show active' : '' ?>" id="pane_quienes" role="tabpanel">
                            <form method="POST" action="">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="tab_origen" value="quienes_somos">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Presentación General</h5>
                                <div class="mb-5 bg-white p-4 rounded border shadow-sm">
                                    <label class="form-label fw-bold text-dark">
                                        <i class="bi bi-info-circle me-1 text-primary"></i> Texto Introductorio (Quiénes Somos)
                                    </label>
                                    <textarea name="quienes_somos_intro" class="form-control editor-texto" rows="5" required><?= e($settings['quienes_somos_intro'] ?? '') ?></textarea>
                                </div>

                                <div class="pt-3 border-top">
                                        <label class="form-label fw-bold text-dark mb-2">
                                            <i class="bi bi-link-45deg me-1 text-success"></i> Botón de Acción (Enlace Principal)
                                        </label>
                                        <div class="row g-3">
                                            <div class="col-md-5">
                                                <label class="form-label small fw-bold text-muted mb-1" for="qsBtnTexto">Texto del Botón</label>
                                                <input type="text"
                                                       id="qsBtnTexto"
                                                       name="quienes_somos_btn_texto"
                                                       class="form-control"
                                                       maxlength="60"
                                                       value="<?= e($settings['quienes_somos_btn_texto'] ?? 'Conoce la FMRU') ?>"
                                                       placeholder="Ej. Conoce la FMRU">
                                            </div>
                                            <div class="col-md-7">
                                                <label class="form-label small fw-bold text-muted mb-1" for="qsBtnUrl">Enlace de Destino (URL interna o externa)</label>
                                                <input type="text"
                                                       id="qsBtnUrl"
                                                       name="quienes_somos_btn_url"
                                                       class="form-control"
                                                       maxlength="500"
                                                       value="<?= e($settings['quienes_somos_btn_url'] ?? 'historia-presidencia.php') ?>"
                                                       placeholder="Ej. historia-presidencia.php o https://www.world.rugby/">
                                                <div class="form-text">
                                                    Acepta páginas internas (<code>historia-presidencia.php</code>, <code>mesa-directiva.php</code>) o enlaces externos (<code>https://...</code>). Si lo dejas vacío, el botón se ocultará.
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Pilares Institucionales</h5>
                                <div class="row g-4 mb-4">
                                    <div class="col-lg-6">
                                        <div class="bg-white p-4 rounded border shadow-sm h-100 border-top border-4 border-success">
                                            <label class="form-label fw-bold text-dark">
                                                <i class="bi bi-bullseye me-1 text-success"></i> Título Bloque 1
                                            </label>
                                            <input type="text" name="mision_titulo" class="form-control mb-3 fw-bold" maxlength="100" value="<?= e($settings['mision_titulo'] ?? 'Misión') ?>" required>
                                            <label class="form-label small fw-bold text-muted">Descripción</label>
                                            <textarea name="mision_texto" class="form-control editor-texto" rows="5" required><?= e($settings['mision_texto'] ?? '') ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-lg-6">
                                        <div class="bg-white p-4 rounded border shadow-sm h-100 border-top border-4 border-danger">
                                            <label class="form-label fw-bold text-dark">
                                                <i class="bi bi-eye me-1 text-danger"></i> Título Bloque 2
                                            </label>
                                            <input type="text" name="vision_titulo" class="form-control mb-3 fw-bold" maxlength="100" value="<?= e($settings['vision_titulo'] ?? 'Visión') ?>" required>
                                            <label class="form-label small fw-bold text-muted">Descripción</label>
                                            <textarea name="vision_texto" class="form-control editor-texto" rows="5" required><?= e($settings['vision_texto'] ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-center mt-5 mb-2">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Quiénes Somos
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- =========================================================
                             PESTAÑA 2: NUESTRA HISTORIA Y PRESIDENCIA
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'historia' ? 'show active' : '' ?>" id="pane_historia" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="tab_origen" value="historia">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="hist_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['hist_hero_badge'] ?? 'Rugby') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="hist_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['hist_hero_titulo'] ?? 'Nuestra Historia') ?>" required>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="hist_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['hist_hero_sub'] ?? 'El legado del Rugby en México.') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php $img_hist_actual = $settings['hist_hero_img'] ?? 'assets/img/banner/03_historia_federacion.jpg'; ?>
                                        <?php if ($img_hist_actual !== ''): ?>
                                            <div class="mb-2"><img src="../<?= e($img_hist_actual) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner Historia"></div>
                                        <?php endif; ?>
                                        <input type="file" name="hist_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción Histórica</h5>
                                <div class="bg-white p-4 rounded border shadow-sm mb-5">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Título de la Sección</label>
                                        <input type="text" name="hist_intro_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['hist_intro_titulo'] ?? 'Historia de la FMRU') ?>" required>
                                    </div>
                                    <div>
                                        <label class="form-label fw-bold">Texto Introductorio</label>
                                        <textarea name="hist_intro" class="form-control editor-texto" rows="4"><?= e($settings['hist_intro'] ?? $hist_intro_default) ?></textarea>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-Milestone text-success me-1"></i>3. Línea del Tiempo (Hitos Históricos)</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarHitoHistoria()">
                                        <i class="bi bi-plus-lg me-1"></i> Añadir Hito
                                    </button>
                                </div>

                                <div id="hitos-historia-container" class="d-flex flex-column gap-3 mb-5">
                                    <?php foreach ($hitos_actuales as $hito): ?>
                                    <div class="bg-white p-3 border rounded shadow-sm hito-historia-item border-start border-4 border-success">
                                        <div class="row g-2 align-items-start">
                                            <div class="col-sm-3 col-md-2">
                                                <label class="form-label small fw-bold text-muted mb-1">Año</label>
                                                <input type="text" name="hist_hito_ano[]" class="form-control form-control-sm fw-bold text-center" maxlength="30" value="<?= e($hito['ano'] ?? '') ?>" placeholder="Ej. 2026" required>
                                            </div>
                                            <div class="col-sm-9 col-md-8">
                                                <label class="form-label small fw-bold text-muted mb-1">Título del Acontecimiento</label>
                                                <input type="text" name="hist_hito_titulo[]" class="form-control form-control-sm fw-bold text-uppercase" maxlength="180" value="<?= e($hito['titulo'] ?? '') ?>" placeholder="Título del hito" required>
                                            </div>
                                            <div class="col-12 col-md-2 text-end pt-md-4">
                                                <div class="btn-group btn-group-sm" role="group" aria-label="Ordenar o eliminar hito">
                                                    <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.hito-historia-item', -1)" title="Subir"><i class="bi bi-arrow-up"></i></button>
                                                    <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.hito-historia-item', 1)" title="Bajar"><i class="bi bi-arrow-down"></i></button>
                                                    <button type="button" class="btn btn-outline-danger" onclick="this.closest('.hito-historia-item').remove()" title="Eliminar hito"><i class="bi bi-trash"></i></button>
                                                </div>
                                            </div>
                                            <div class="col-12 mt-2">
                                                <label class="form-label small fw-bold text-muted mb-1">Descripción</label>
                                                <textarea name="hist_hito_desc[]" class="form-control form-control-sm" rows="2" maxlength="1000" required><?= e($hito['desc'] ?? '') ?></textarea>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">4. Histórico de Presidencia</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarPresidenteHistoria()">
                                        <i class="bi bi-plus-lg me-1"></i> Añadir Presidente
                                    </button>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-5 mb-3 mb-md-0">
                                        <label class="form-label fw-bold small text-muted">Título de Sección</label>
                                        <input type="text" name="hist_pres_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['hist_pres_titulo'] ?? 'Presidencia') ?>" required>
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label fw-bold small text-muted">Texto Descriptivo</label>
                                        <input type="text" name="hist_pres_sub" class="form-control" maxlength="255" value="<?= e($settings['hist_pres_sub'] ?? 'Es un honor para nosotros presentarles a los presidentes que han liderado el Rugby en México.') ?>">
                                    </div>
                                </div>

                                <div class="row g-3 mb-5" id="presidentes-historia-container">
                                    <?php foreach ($presidentes_actuales as $pres): ?>
                                    <div class="col-xl-3 col-lg-4 col-md-6 presidente-historia-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-danger">
                                            <div class="btn-group btn-group-sm position-absolute top-0 end-0 m-2">
                                                <button type="button" class="btn btn-outline-secondary py-0 px-1" onclick="moverElementoagregar(this, '.presidente-historia-item', -1)" title="Mover antes"><i class="bi bi-chevron-left"></i></button>
                                                <button type="button" class="btn btn-outline-secondary py-0 px-1" onclick="moverElementoagregar(this, '.presidente-historia-item', 1)" title="Mover después"><i class="bi bi-chevron-right"></i></button>
                                                <button type="button" class="btn btn-outline-danger py-0 px-2" onclick="this.closest('.presidente-historia-item').remove()" title="Eliminar"><i class="bi bi-trash"></i></button>
                                            </div>
                                            <div class="mb-2 pe-5">
                                                <label class="form-label small fw-bold text-muted mb-1">Periodo</label>
                                                <input type="text" name="hist_pres_periodo[]" class="form-control form-control-sm fw-bold" maxlength="40" value="<?= e($pres['periodo'] ?? '') ?>" placeholder="Ej. 2025-2029" required>
                                            </div>
                                            <div>
                                                <label class="form-label small fw-bold text-muted mb-1">Nombre del Presidente</label>
                                                <input type="text" name="hist_pres_nombre[]" class="form-control form-control-sm" maxlength="120" value="<?= e($pres['nombre'] ?? '') ?>" placeholder="Nombre completo" required>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="text-center mt-5 mb-2">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Nuestra Historia
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- =========================================================
                             PESTAÑA 3: MESA DIRECTIVA
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'directiva' ? 'show active' : '' ?>" id="pane_directiva" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="tab_origen" value="directiva">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="dir_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['dir_hero_badge'] ?? 'Organización') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="dir_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['dir_hero_titulo'] ?? 'Mesa Directiva') ?>" required>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="dir_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['dir_hero_sub'] ?? 'Dirigimos, planificamos y construimos nuestro deporte.') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php $img_dir_actual = $settings['dir_hero_img'] ?? 'assets/img/banner/04_mesa_directiva.jpg'; ?>
                                        <?php if ($img_dir_actual !== ''): ?>
                                            <div class="mb-2"><img src="../<?= e($img_dir_actual) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner Mesa Directiva"></div>
                                        <?php endif; ?>
                                        <input type="file" name="dir_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Propósito, Misión y Visión Directiva</h5>
                                <div class="bg-white p-4 rounded border shadow-sm mb-4">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Título de Propósito</label>
                                        <input type="text" name="dir_proposito_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['dir_proposito_titulo'] ?? 'Nuestro Propósito') ?>" required>
                                    </div>
                                    <div>
                                        <label class="form-label fw-bold">Texto de Propósito</label>
                                        <textarea name="dir_proposito_texto" class="form-control editor-texto" rows="5"><?= e($settings['dir_proposito_texto'] ?? $dir_proposito_default) ?></textarea>
                                    </div>
                                </div>

                                <div class="row g-4 mb-5">
                                    <div class="col-md-6">
                                        <div class="bg-white p-4 rounded border shadow-sm h-100 border-top border-4 border-success">
                                            <label class="form-label fw-bold">Título Tarjeta Izquierda</label>
                                            <input type="text" name="dir_mision_titulo" class="form-control fw-bold mb-2" maxlength="100" value="<?= e($settings['dir_mision_titulo'] ?? 'Nuestra Misión') ?>" required>
                                            <label class="form-label small fw-bold text-muted">Texto</label>
                                            <textarea name="dir_mision_texto" class="form-control" rows="3" required><?= e($settings['dir_mision_texto'] ?? 'Unir, Consolidar, Desarrollar y hacer Trascender al Rugby en la República Mexicana.') ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="bg-white p-4 rounded border shadow-sm h-100 border-top border-4 border-danger">
                                            <label class="form-label fw-bold">Título Tarjeta Derecha</label>
                                            <input type="text" name="dir_vision_titulo" class="form-control fw-bold mb-2" maxlength="100" value="<?= e($settings['dir_vision_titulo'] ?? 'Nuestra Visión') ?>" required>
                                            <label class="form-label small fw-bold text-muted">Texto</label>
                                            <textarea name="dir_vision_texto" class="form-control" rows="3" required><?= e($settings['dir_vision_texto'] ?? 'Transformar el funcionamiento de nuestra organización a una estructura sólida de servicios que generará un constante crecimiento de asociados y aumentará el nivel de competencia.') ?></textarea>
                                        </div>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">3. Constitución y Nuestros Miembros</h5>
                                <div class="row g-4 mb-5">
                                    <div class="col-lg-6">
                                        <div class="bg-white p-4 rounded border shadow-sm h-100">
                                            <label class="form-label fw-bold">Título Bloque Constitución</label>
                                            <input type="text" name="dir_constitucion_titulo" class="form-control fw-bold mb-3" maxlength="120" value="<?= e($settings['dir_constitucion_titulo'] ?? 'Constitución') ?>" required>
                                            <textarea name="dir_constitucion_texto" class="form-control editor-texto" rows="5"><?= e($settings['dir_constitucion_texto'] ?? $dir_constitucion_default) ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-lg-6">
                                        <div class="bg-white p-4 rounded border shadow-sm h-100">
                                            <label class="form-label fw-bold">Título Bloque Miembros</label>
                                            <input type="text" name="dir_miembros_titulo" class="form-control fw-bold mb-3" maxlength="120" value="<?= e($settings['dir_miembros_titulo'] ?? 'Nuestros Miembros') ?>" required>
                                            <textarea name="dir_miembros_texto" class="form-control editor-texto" rows="5"><?= e($settings['dir_miembros_texto'] ?? $dir_miembros_default) ?></textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">4. Integrantes de la Mesa Directiva</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarMiembroDirectiva()">
                                        <i class="bi bi-plus-lg me-1"></i> Añadir Integrante
                                    </button>
                                </div>

                                <div class="mb-3" style="max-width: 360px;">
                                    <label class="form-label small fw-bold text-muted mb-1">Encabezado del Periodo</label>
                                    <input type="text" name="dir_periodo_titulo" class="form-control fw-bold" maxlength="100" value="<?= e($settings['dir_periodo_titulo'] ?? 'Periodo 2025 - 2029') ?>" required>
                                </div>

                                <div class="table-responsive bg-white rounded border shadow-sm mb-5">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light small text-uppercase">
                                            <tr>
                                                <th style="min-width: 220px;">Cargo Directivo</th>
                                                <th style="min-width: 240px;">Nombre de la Persona</th>
                                                <th class="text-center" style="width: 130px;">Orden / Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="integrantes-directiva-container">
                                            <?php foreach ($integrantes_actuales as $miembro): ?>
                                            <tr class="miembro-directiva-row">
                                                <td><input type="text" name="dir_miembro_cargo[]" class="form-control form-control-sm fw-bold" maxlength="100" value="<?= e($miembro['cargo'] ?? '') ?>" placeholder="Ej. Presidente" required></td>
                                                <td><input type="text" name="dir_miembro_persona[]" class="form-control form-control-sm" maxlength="120" value="<?= e($miembro['persona'] ?? '') ?>" placeholder="Nombre completo" required></td>
                                                <td class="text-center">
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.miembro-directiva-row', -1)" title="Subir"><i class="bi bi-arrow-up"></i></button>
                                                        <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.miembro-directiva-row', 1)" title="Bajar"><i class="bi bi-arrow-down"></i></button>
                                                        <button type="button" class="btn btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">5. Asamblea de Clubes y Asociaciones</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarAsambleaDirectiva()">
                                        <i class="bi bi-plus-lg me-1"></i> Añadir Club / Asociación
                                    </button>
                                </div>

                                <div class="bg-white p-4 rounded border shadow-sm mb-5">
                                    <div class="row mb-3">
                                        <div class="col-md-5 mb-3 mb-md-0">
                                            <label class="form-label small fw-bold text-muted">Título de Sección (Vacío = ocultar bloque)</label>
                                            <input type="text" name="dir_asamblea_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['dir_asamblea_titulo'] ?? 'Asamblea de Clubes y Asociaciones') ?>">
                                        </div>
                                        <div class="col-md-7">
                                            <label class="form-label small fw-bold text-muted">Descripción</label>
                                            <input type="text" name="dir_asamblea_texto" class="form-control" maxlength="500" value="<?= e($settings['dir_asamblea_texto'] ?? 'La asamblea de clubes está constituida por entidades deportivas a nivel nacional y la Federación reconoce diversas asociaciones estatales.') ?>">
                                        </div>
                                    </div>

                                    <label class="form-label small fw-bold text-muted d-block mb-2">Clubes y Asociaciones Destacadas</label>
                                    <div class="row g-2" id="asamblea-directiva-container">
                                        <?php foreach ($asamblea_actual as $entidad): ?>
                                        <div class="col-xl-3 col-md-4 col-sm-6 asamblea-directiva-item">
                                            <div class="input-group input-group-sm">
                                                <input type="text" name="dir_asamblea_nombre[]" class="form-control fw-semibold" maxlength="100" value="<?= e($entidad['nombre'] ?? '') ?>" placeholder="Nombre de entidad" required>
                                                <button type="button" class="btn btn-outline-danger" onclick="this.closest('.asamblea-directiva-item').remove()" title="Quitar">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="text-center mt-5 mb-2">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Mesa Directiva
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

<script>
    // Reordena cualquier fila o tarjeta hacia arriba (-1) o abajo (+1) de forma segura en el DOM
    function moverElementoagregar(btn, selectorItem, direccion) {
        const item = btn.closest(selectorItem);
        if (!item || !item.parentElement) return;
        if (direccion < 0 && item.previousElementSibling) {
            item.parentElement.insertBefore(item, item.previousElementSibling);
        } else if (direccion > 0 && item.nextElementSibling) {
            item.parentElement.insertBefore(item.nextElementSibling, item);
        }
    }

    function agregarHitoHistoria() {
        const container = document.getElementById('hitos-historia-container');
        const div = document.createElement('div');
        div.className = 'bg-white p-3 border rounded shadow-sm hito-historia-item border-start border-4 border-info';
        div.innerHTML = `
            <div class="row g-2 align-items-start">
                <div class="col-sm-3 col-md-2">
                    <label class="form-label small fw-bold text-info mb-1">Año</label>
                    <input type="text" name="hist_hito_ano[]" class="form-control form-control-sm fw-bold text-center" maxlength="30" placeholder="Ej. 2026" required>
                </div>
                <div class="col-sm-9 col-md-8">
                    <label class="form-label small fw-bold text-info mb-1">Título del Acontecimiento</label>
                    <input type="text" name="hist_hito_titulo[]" class="form-control form-control-sm fw-bold text-uppercase" maxlength="180" placeholder="Nuevo hito histórico" required>
                </div>
                <div class="col-12 col-md-2 text-end pt-md-4">
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.hito-historia-item', -1)" title="Subir"><i class="bi bi-arrow-up"></i></button>
                        <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.hito-historia-item', 1)" title="Bajar"><i class="bi bi-arrow-down"></i></button>
                        <button type="button" class="btn btn-outline-danger" onclick="this.closest('.hito-historia-item').remove()" title="Eliminar hito"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <div class="col-12 mt-2">
                    <label class="form-label small fw-bold text-info mb-1">Descripción</label>
                    <textarea name="hist_hito_desc[]" class="form-control form-control-sm" rows="2" maxlength="1000" placeholder="Describe brevemente el logro o suceso..." required></textarea>
                </div>
            </div>
        `;
        container.prepend(div);
    }

    function agregarPresidenteHistoria() {
        const container = document.getElementById('presidentes-historia-container');
        const div = document.createElement('div');
        div.className = 'col-xl-3 col-lg-4 col-md-6 presidente-historia-item';
        div.innerHTML = `
            <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-info">
                <div class="btn-group btn-group-sm position-absolute top-0 end-0 m-2">
                    <button type="button" class="btn btn-outline-secondary py-0 px-1" onclick="moverElementoagregar(this, '.presidente-historia-item', -1)" title="Mover antes"><i class="bi bi-chevron-left"></i></button>
                    <button type="button" class="btn btn-outline-secondary py-0 px-1" onclick="moverElementoagregar(this, '.presidente-historia-item', 1)" title="Mover después"><i class="bi bi-chevron-right"></i></button>
                    <button type="button" class="btn btn-outline-danger py-0 px-2" onclick="this.closest('.presidente-historia-item').remove()" title="Eliminar"><i class="bi bi-trash"></i></button>
                </div>
                <div class="mb-2 pe-5">
                    <label class="form-label small fw-bold text-info mb-1">Periodo</label>
                    <input type="text" name="hist_pres_periodo[]" class="form-control form-control-sm fw-bold" maxlength="40" placeholder="Ej. 2025-2029" required>
                </div>
                <div>
                    <label class="form-label small fw-bold text-info mb-1">Nombre del Presidente</label>
                    <input type="text" name="hist_pres_nombre[]" class="form-control form-control-sm" maxlength="120" placeholder="Nombre completo" required>
                </div>
            </div>
        `;
        container.prepend(div);
    }

    function agregarMiembroDirectiva() {
        const tbody = document.getElementById('integrantes-directiva-container');
        const tr = document.createElement('tr');
        tr.className = 'miembro-directiva-row';
        tr.innerHTML = `
            <td><input type="text" name="dir_miembro_cargo[]" class="form-control form-control-sm fw-bold" maxlength="100" placeholder="Ej. Vocal" required></td>
            <td><input type="text" name="dir_miembro_persona[]" class="form-control form-control-sm" maxlength="120" placeholder="Nombre completo" required></td>
            <td class="text-center">
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.miembro-directiva-row', -1)" title="Subir"><i class="bi bi-arrow-up"></i></button>
                    <button type="button" class="btn btn-outline-secondary" onclick="moverElementoagregar(this, '.miembro-directiva-row', 1)" title="Bajar"><i class="bi bi-arrow-down"></i></button>
                    <button type="button" class="btn btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                </div>
            </td>
        `;
        tbody.appendChild(tr);
    }

    function agregarAsambleaDirectiva() {
        const container = document.getElementById('asamblea-directiva-container');
        const div = document.createElement('div');
        div.className = 'col-xl-3 col-md-4 col-sm-6 asamblea-directiva-item';
        div.innerHTML = `
            <div class="input-group input-group-sm">
                <input type="text" name="dir_asamblea_nombre[]" class="form-control fw-semibold" maxlength="100" placeholder="Club o Asociación" required>
                <button type="button" class="btn btn-outline-danger" onclick="this.closest('.asamblea-directiva-item').remove()" title="Quitar">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        `;
        container.appendChild(div);
    }
</script>
</body>
</html>