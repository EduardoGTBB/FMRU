<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - HOME PAGE
 * Arquitectura Segura - OWASP Compliance & Bootstrap 5.3
 */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

//Prueba 
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
//P

require_once __DIR__ . '/admin/config/db.php';
global $db;

if (!function_exists('e')) {
    function e($string): string {
        return htmlspecialchars((string)$string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

/**
 * Decodifica entidades de TinyMCE (ó -> ó), remueve etiquetas HTML y recorta de forma segura.
 */
function limpiar_extracto_portada(?string $html, int $max_caracteres = 210): string {
    $sin_etiquetas = strip_tags((string)$html);
    $utf8_real     = html_entity_decode($sin_etiquetas, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $compacto      = preg_replace('/\s+/u', ' ', trim($utf8_real)) ?? '';
    if ($compacto === '') {
        return '';
    }
    return mb_strimwidth($compacto, 0, $max_caracteres, '...', 'UTF-8');
}

/**
 * Valida que un enlace externo use exclusivamente esquema HTTP o HTTPS (previene XSS javascript:).
 */
function es_url_externa_segura(?string $url): bool {
    $url = trim((string)$url);
    if ($url === '' || $url === '#') {
        return false;
    }
    $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return filter_var($url, FILTER_VALIDATE_URL) !== false && in_array($esquema, ['https', 'http'], true);
}

/**
 * Resuelve de forma segura (OWASP) enlaces internos o externos para el Banner Hero.
 */
function resolver_enlace_banner_seguro(?string $url): array {
    $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim((string)$url)) ?? '';
    if ($url === '' || $url === '#') {
        return ['url' => '', 'externo' => false];
    }

    if (preg_match('/^www\.[a-z0-9\-]+\.[a-z]{2,}/i', $url) === 1) {
        $url = 'https://' . $url;
    }

    $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    if (in_array($esquema, ['https', 'http'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
        $host_link  = strtolower((string)parse_url($url, PHP_URL_HOST));
        $host_local = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        $es_externo = ($host_link !== '' && $host_link !== $host_local);
        return ['url' => $url, 'externo' => $es_externo];
    }

    if (
        $esquema === '' &&
        !str_starts_with($url, '//') &&
        !str_contains($url, '..') &&
        !str_contains($url, ':') &&
        !str_contains($url, '\\') &&
        preg_match('/^(?:[a-zA-Z0-9_\-\/\.\?=&]+)?(?:#[a-zA-Z0-9_\-]+)?$/', $url) === 1
    ) {
        return ['url' => $url, 'externo' => false];
    }

    return ['url' => '', 'externo' => false];
}


/**
 * Lista blanca estricta OWASP.
 */
if (!function_exists('validar_url_sportsplus_iframe')) {
    function validar_url_sportsplus_iframe(?string $url_raw): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim((string)$url_raw)) ?? '';
        if ($url === '') {
            return '';
        }

        if (preg_match('/^fmru\.playsports\.plus(\/|$)/i', $url) === 1) {
            $url = 'https://' . $url;
        }

        $url = str_replace(' ', '%20', $url);
        if (strlen($url) > 500) {
            return '';
        }

        $partes = parse_url($url);
        if (!is_array($partes) || isset($partes['user']) || isset($partes['pass'])) {
            return '';
        }

        $esquema = strtolower((string)($partes['scheme'] ?? ''));
        $host    = strtolower((string)($partes['host'] ?? ''));
        $path    = (string)($partes['path'] ?? '/');
        $query   = (string)($partes['query'] ?? '');
        $frag    = (string)($partes['fragment'] ?? '');

        if (
            $esquema !== 'https' ||
            $host !== 'fmru.playsports.plus' ||
            filter_var($url, FILTER_VALIDATE_URL) === false ||
            str_contains($path, '..') ||
            preg_match('#^/[a-zA-Z0-9_\-\/\.]*$#', $path) !== 1 ||
            ($query !== '' && preg_match('/^[a-zA-Z0-9_\-&=%\.\+,:\/]+$/', $query) !== 1) ||
            ($frag !== '' && preg_match('/^[a-zA-Z0-9_\-\/=%\.]+$/', $frag) !== 1)
        ) {
            return '';
        }

        return $url;
    }
}

// Funciones auxiliares para fechas en español
function fechaEsp(?string $fecha): string {
    $timestamp = strtotime((string)$fecha);
    if (!$timestamp) {
        return '';
    }
    $meses = [
        '01' => 'enero', '02' => 'febrero', '03' => 'marzo', '04' => 'abril',
        '05' => 'mayo', '06' => 'junio', '07' => 'julio', '08' => 'agosto',
        '09' => 'septiembre', '10' => 'octubre', '11' => 'noviembre', '12' => 'diciembre'
    ];
    return ltrim(date('d', $timestamp), '0') . ' ' . $meses[date('m', $timestamp)] . ', ' . date('Y', $timestamp);
}

function fechaEspCorta(?string $fecha): string {
    $timestamp = strtotime((string)$fecha);
    if (!$timestamp) {
        return '';
    }
    $meses = [
        '01' => 'ene', '02' => 'feb', '03' => 'mar', '04' => 'abr',
        '05' => 'may', '06' => 'jun', '07' => 'jul', '08' => 'ago',
        '09' => 'sep', '10' => 'oct', '11' => 'nov', '12' => 'dic'
    ];
    return ltrim(date('d', $timestamp), '0') . ' ' . $meses[date('m', $timestamp)] . ', ' . date('y', $timestamp);
}

try {
    $todas_noticias  = $db->getNoticiasRecientes(4);
    $comunicados     = $db->getComunicadosRecientes(4);
    $banners_activos = $db->getBannersActivos();
    $todos_sponsors  = $db->getSponsorsActivos();

    $settings_home = $db->getAllSettings();

    $tab_cal_titulo = trim((string)($settings_home['home_sp_tab_calendario'] ?? '')) ?: 'Calendario de Torneos';
    $tab_res_titulo = trim((string)($settings_home['home_sp_tab_resultados'] ?? '')) ?: 'Resultados por Temporada';

    $raw_url_cal = array_key_exists('home_sp_calendario_url', $settings_home)
        ? $settings_home['home_sp_calendario_url']
        : 'https://fmru.playsports.plus/calendar';

    $raw_url_res = array_key_exists('home_sp_resultados_url', $settings_home)
        ? $settings_home['home_sp_resultados_url']
        : 'https://fmru.playsports.plus/standings';

    $url_sp_programacion = validar_url_sportsplus_iframe($raw_url_cal);
    $url_sp_resultados   = validar_url_sportsplus_iframe($raw_url_res);
    $modos_recorte_sp = ['crop-both', 'crop-none', 'crop-nav'];
    $recorte_home_bd  = (string)($settings_home['home_sp_recorte'] ?? 'crop-both');
    $clase_recorte_sp = in_array($recorte_home_bd, $modos_recorte_sp, true) ? $recorte_home_bd : 'crop-both';

    $clubes_activos = $db->getClubesActivos();
    $estados_directorio = array_values(array_unique(array_filter(array_column($clubes_activos, 'estado'))));
    sort($estados_directorio);

    $noticia_principal    = !empty($todas_noticias) ? array_shift($todas_noticias) : null;
    $noticias_secundarias = $todas_noticias;

    $sponsors_principales = [];
    $sponsors_tecnicos    = [];
    $sponsors_proveedores = [];

    foreach ($todos_sponsors as $sp) {
        if ($sp['nivel'] === 'Patrocinador Principal') {
            $sponsors_principales[] = $sp;
        } elseif ($sp['nivel'] === 'Socio Técnico') {
            $sponsors_tecnicos[] = $sp;
        } else {
            $sponsors_proveedores[] = $sp;
        }
    }
} catch (Throwable $e) {
    error_log('Error cargando el Home: ' . $e->getMessage());
    http_response_code(503);
    exit('Plataforma temporalmente en mantenimiento.');
}

// Datos de próximos eventos
/*$proximos_eventos = [
    [
        "torneo" => "Torneo Nacional Mayor - Jornada 3",
        "equipo_local" => "Black Thunder RC",
        "escudo_local" => "assets/img/clubes/black_thunder.png",
        "equipo_visitante" => "Pumas UNAM",
        "escudo_visitante" => "assets/img/clubes/pumas.png",
        "fecha" => "24 Octubre, 2026",
        "hora" => "11:30 hrs",
        "sede" => "Deportivo Xochimilco"
    ],
    [
        "torneo" => "Liga de Occidente Femenil - Semifinal",
        "equipo_local" => "Lobos Occidente",
        "escudo_local" => "assets/img/clubes/lobos.png",
        "equipo_visitante" => "Rhinos RC",
        "escudo_visitante" => "assets/img/clubes/rhinos.png",
        "fecha" => "24 Octubre, 2026",
        "hora" => "14:00 hrs",
        "sede" => "Parque Metropolitano, GDL"
    ]
];
*/

$page_title = "Inicio";

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

    <!-- P1 - BANNER ROTATIVO (DINÁMICO) 
    <php if (!empty($banners_activos)): ?>
    <div id="heroCarousel" class="carousel slide carousel-fade" data-bs-ride="carousel">

        <php if (count($banners_activos) > 1): ?>
        <div class="carousel-indicators">
            <php foreach ($banners_activos as $index => $banner): ?>
                <button type="button" data-bs-target="#heroCarousel" data-bs-slide-to="<= $index ?>" class="<= $index === 0 ? 'active' : '' ?>" <= $index === 0 ? 'aria-current="true"' : '' ?> aria-label="Banner <= $index + 1 ?>"></button>
            <php endforeach; ?>
        </div>
        <php endif; ?>

        <div class="carousel-inner">
            <php foreach ($banners_activos as $index => $banner): ?>
                <div class="carousel-item <= $index === 0 ? 'active' : '' ?>" data-bs-interval="4000">
                    <img src="<= e($banner['imagen_url']) ?>" class="d-block w-100 object-fit-cover" alt="<= e($banner['titulo']) ?>" style="height: 65vh; min-height: 450px;">
                    <div class="carousel-caption d-flex flex-column h-100 align-items-center justify-content-center px-3" style="background: rgba(0,0,0,0.5); inset: 0;">
                        <h1 class="display-3 text-uppercase text-white" style="font-weight: 800 !important;"><= e($banner['titulo']) ?></h1>
                        <php if (!empty($banner['subtitulo'])): ?>
                            <p class="lead fw-normal text-white"><= e($banner['subtitulo']) ?></p>
                        <php endif; ?>
                    </div>
                </div>
            <php endforeach; ?>
        </div>

        <php if (count($banners_activos) > 1): ?>
        <button class="carousel-control-prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev">
            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
            <span class="visually-hidden">Anterior</span>
        </button>
        <button class="carousel-control-next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next">
            <span class="carousel-control-next-icon" aria-hidden="true"></span>
            <span class="visually-hidden">Siguiente</span>
        </button>
        <php endif; ?>
    </div>
    <php endif; ?>-->

    <!-- P1 - BANNER ROTATIVO -->
    <?php if (!empty($banners_activos)): ?>
    <div id="heroCarousel" class="carousel slide carousel-fade" data-bs-ride="carousel">

        <?php if (count($banners_activos) > 1): ?>
        <div class="carousel-indicators">
            <?php foreach ($banners_activos as $index => $banner): ?>
                <button type="button"
                        data-bs-target="#heroCarousel"
                        data-bs-slide-to="<?= $index ?>"
                        class="<?= $index === 0 ? 'active' : '' ?>"
                        <?= $index === 0 ? 'aria-current="true"' : '' ?>
                        aria-label="Banner <?= $index + 1 ?>"></button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="carousel-inner">
            <?php foreach ($banners_activos as $index => $banner): ?>
                <?php
                $link_banner    = resolver_enlace_banner_seguro($banner['enlace'] ?? '');
                $tiene_enlace   = ($link_banner['url'] !== '');
                $mostrar_btn    = $tiene_enlace && !empty($banner['mostrar_boton']);
                $texto_btn      = trim((string)($banner['boton_texto'] ?? '')) ?: 'Conoce más';
                $attrs_externos = $link_banner['externo'] ? 'target="_blank" rel="noopener noreferrer"' : '';
                $aria_banner    = $mostrar_btn ? ($texto_btn . ' — ' . $banner['titulo']) : ('Ir a ' . $banner['titulo']);
                ?>
                <div class="carousel-item <?= $index === 0 ? 'active' : '' ?>" data-bs-interval="4500">
                    <?php if ($tiene_enlace): ?>
                    <a href="<?= e($link_banner['url']) ?>"
                       <?= $attrs_externos ?>
                       class="banner-slide-link d-block w-100 h-100 position-relative text-decoration-none text-white"
                       aria-label="<?= e($aria_banner) ?>">
                    <?php else: ?>
                    <div class="banner-slide-link w-100 h-100 position-relative text-white">
                    <?php endif; ?>

                        <img src="<?= e($banner['imagen_url']) ?>"
                             class="d-block w-100 h-100 object-fit-cover banner-hero-img"
                             alt="<?= e($banner['titulo']) ?>">

                        <div class="carousel-caption banner-hero-caption top-0 bottom-0 start-0 end-0 d-flex flex-column align-items-center justify-content-center px-4 px-md-5 pb-5">
                            <h1 class="display-3 text-uppercase text-white mb-2 banner-hero-title"><?= e($banner['titulo']) ?></h1>

                            <?php if (!empty($banner['subtitulo'])): ?>
                                <p class="lead fw-normal text-white mb-0 banner-hero-subtitle"><?= e($banner['subtitulo']) ?></p>
                            <?php endif; ?>

                            <?php if ($mostrar_btn): ?>
                                <div class="mt-4">
                                    <span class="btn btn-rojo btn-banner-cta rounded-pill px-4 py-2 fw-bold shadow d-inline-flex align-items-center">
                                        <span><?= e($texto_btn) ?></span>
                                        <i class="bi <?= $link_banner['externo'] ? 'bi-box-arrow-up-right' : 'bi-arrow-right' ?> ms-2" aria-hidden="true"></i>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                    <?php if ($tiene_enlace): ?>
                    </a>
                    <?php else: ?>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (count($banners_activos) > 1): ?>
        <button class="carousel-control-prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev">
            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
            <span class="visually-hidden">Anterior</span>
        </button>
        <button class="carousel-control-next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next">
            <span class="carousel-control-next-icon" aria-hidden="true"></span>
            <span class="visually-hidden">Siguiente</span>
        </button>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- P2 - PRÓXIMOS EVENTOS 
    <section class="container my-5">
        <h2 class="section-title-main">Calendario FMRU</h2>
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="events-container">
                    <ul class="nav nav-fill events-nav-tabs" id="eventTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active w-100" id="programacion-tab" data-bs-toggle="tab" data-bs-target="#programacion" type="button" role="tab">
                                <i class="bi bi-calendar-event me-2" aria-hidden="true"></i> Programación
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link w-100" id="resultados-tab" data-bs-toggle="tab" data-bs-target="#resultados" type="button" role="tab">
                                <i class="bi bi-trophy me-2" aria-hidden="true"></i> Resultados
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="eventTabContent">
                        !-- Tab: Programación --
                        <div class="tab-pane fade show active" id="programacion" role="tabpanel">
                            <php foreach ($proximos_eventos as $evento): ?>
                                <php
                                $ini_local  = mb_strtoupper(mb_substr(trim($evento['equipo_local']), 0, 1, 'UTF-8'), 'UTF-8');
                                $ini_visita = mb_strtoupper(mb_substr(trim($evento['equipo_visitante']), 0, 1, 'UTF-8'), 'UTF-8');
                                ?>
                                <div class="event-row p-4 text-center">
                                    <div class="event-tournament mb-3 text-white-50 small fw-bold text-uppercase"><= e($evento['torneo']) ?></div>

                                    <div class="d-flex justify-content-center align-items-center mb-3">
                                        !-- Local --
                                        <div class="text-end d-flex align-items-center justify-content-end" style="width: 45%;">
                                            <h5 class="text-white fw-bold mb-0 me-3 d-none d-md-block"><= e($evento['equipo_local']) ?></h5>
                                            <img src="<= e($evento['escudo_local']) ?>"
                                                 alt="<= e($evento['equipo_local']) ?>"
                                                 class="equipo-escudo"
                                                 data-shield-initial="<= e($ini_local) ?>">
                                        </div>

                                        <div class="px-3 text-white-50 fw-bold small">VS</div>

                                        !-- Visitante --
                                        <div class="text-start d-flex align-items-center justify-content-start" style="width: 45%;">
                                            <img src="<= e($evento['escudo_visitante']) ?>"
                                                 alt="<= e($evento['equipo_visitante']) ?>"
                                                 class="equipo-escudo"
                                                 data-shield-initial="<= e($ini_visita) ?>">
                                            <h5 class="text-white fw-bold mb-0 ms-3 d-none d-md-block"><= e($evento['equipo_visitante']) ?></h5>
                                        </div>
                                    </div>

                                    !-- Nombres visibles en pantallas móviles --
                                    <div class="d-md-none text-white fw-bold small mb-2">
                                        <= e($evento['equipo_local']) ?> <span class="text-danger mx-1">vs</span> <= e($evento['equipo_visitante']) ?>
                                    </div>

                                    <div class="event-details text-white-50 small">
                                        <span><i class="bi bi-clock me-1" aria-hidden="true"></i> <= e($evento['fecha']) ?> <= e($evento['hora']) ?></span>
                                        <span class="mx-2 opacity-50">|</span>
                                        <span><i class="bi bi-geo-alt-fill me-1 text-danger" aria-hidden="true"></i> <= e($evento['sede']) ?></span>
                                    </div>
                                </div>
                            <php endforeach; ?>

                            <a href="jornadas.php" class="btn btn-view-all-events d-block py-3 w-100 text-decoration-none">
                                VER TODAS LAS JORNADAS <i class="bi bi-arrow-right-circle ms-2 mt-1" aria-hidden="true"></i>
                            </a>
                        </div>

                        <div class="tab-pane fade p-5 text-center" id="resultados" role="tabpanel">
                            <i class="bi bi-clipboard-data display-3 text-secondary mb-3 d-block" aria-hidden="true"></i>
                            <h5 class="text-white">Aún no hay resultados publicados</h5>
                            <p class="text-white-50 mb-0">Los marcadores se actualizarán aquí tras finalizar los encuentros.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>-->

    <!-- P2 - CALENDARIO FMRU (CALENDARIO GLOBAL Y STANDINGS SPORTSPLUS) -->
    <section class="container my-5" id="calendario-section">
        <h2 class="section-title-main">Calendario FMRU</h2>
        <div class="row justify-content-center">
            <div class="col-12">
                <div class="events-container">
                    <ul class="nav nav-fill events-nav-tabs" id="eventTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active w-100"
                                    id="programacion-tab"
                                    data-bs-toggle="tab"
                                    data-bs-target="#programacion"
                                    data-full-url="<?= e($url_sp_programacion) ?>"
                                    data-btn-label="VER CALENDARIO EN PANTALLA COMPLETA"
                                    type="button"
                                    role="tab"
                                    aria-controls="programacion"
                                    aria-selected="true">
                                <i class="bi bi-calendar-event me-2" aria-hidden="true"></i> <?= e($tab_cal_titulo) ?>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link w-100"
                                    id="resultados-tab"
                                    data-bs-toggle="tab"
                                    data-bs-target="#resultados"
                                    data-full-url="<?= e($url_sp_resultados) ?>"
                                    data-btn-label="VER RESULTADOS Y STANDINGS EN PANTALLA COMPLETA"
                                    type="button"
                                    role="tab"
                                    aria-controls="resultados"
                                    aria-selected="false">
                                <i class="bi bi-trophy me-2" aria-hidden="true"></i> <?= e($tab_res_titulo) ?>
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="eventTabContent">
                        <!-- PESTAÑA 1: CALENDARIO GENERAL (https://fmru.playsports.plus/calendar) -->
                        <div class="tab-pane fade show active" id="programacion" role="tabpanel" aria-labelledby="programacion-tab">
                            <?php if ($url_sp_programacion !== ''): ?>
                                <div class="sp-iframe-viewport <?= e($clase_recorte_sp) ?> js-sp-viewport">
                                    <div class="sp-iframe-loader js-sp-loader">
                                        <div class="spinner-border text-danger mb-2" role="status" aria-hidden="true"></div>
                                        <div class="small fw-bold text-secondary">Cargando calendario oficial FMRU...</div>
                                    </div>
                                    <iframe src="<?= e($url_sp_programacion) ?>"
                                            title="<?= e($tab_cal_titulo) ?> — FMRU"
                                            class="sp-iframe-element js-sp-iframe"
                                            sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox"
                                            referrerpolicy="strict-origin-when-cross-origin">
                                    </iframe>
                                </div>
                            <?php else: ?>
                                <div class="p-5 text-center">
                                    <i class="bi bi-calendar2-week display-3 text-secondary mb-3 d-block" aria-hidden="true"></i>
                                    <h5 class="text-white">Calendario de torneos en preparación</h5>
                                    <p class="text-white-50 mb-0">Próximamente se publicarán las fechas oficiales de competencia.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- PESTAÑA 2: STANDINGS / RESULTADOS POR TEMPORADA (https://fmru.playsports.plus/standings) -->
                        <div class="tab-pane fade" id="resultados" role="tabpanel" aria-labelledby="resultados-tab">
                            <?php if ($url_sp_resultados !== ''): ?>
                                <div class="sp-iframe-viewport <?= e($clase_recorte_sp) ?> js-sp-viewport">
                                    <div class="sp-iframe-loader js-sp-loader">
                                        <div class="spinner-border text-danger mb-2" role="status" aria-hidden="true"></div>
                                        <div class="small fw-bold text-secondary">Cargando standings y resultados de temporada...</div>
                                    </div>
                                    <iframe data-src="<?= e($url_sp_resultados) ?>"
                                            src="about:blank"
                                            title="<?= e($tab_res_titulo) ?> — FMRU"
                                            class="sp-iframe-element js-sp-iframe"
                                            sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox"
                                            referrerpolicy="strict-origin-when-cross-origin">
                                    </iframe>
                                </div>
                            <?php else: ?>
                                <div class="p-5 text-center">
                                    <i class="bi bi-clipboard-data display-3 text-secondary mb-3 d-block" aria-hidden="true"></i>
                                    <h5 class="text-white">Aún no hay resultados publicados</h5>
                                    <p class="text-white-50 mb-0">Las tablas de posiciones se actualizarán tras iniciar la temporada.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($url_sp_programacion !== '' || $url_sp_resultados !== ''): ?>
                    <div class="bg-dark px-3 py-2 border-top border-secondary d-flex justify-content-end">
                        <button type="button" id="btnToggleAltoSp" class="btn btn-sm btn-outline-light rounded-pill px-3 py-1 small">
                            <i class="bi bi-arrows-angle-expand me-1" aria-hidden="true"></i>
                            <span>Ampliar altura del visor</span>
                        </button>
                    </div>

                    <a href="<?= e($url_sp_programacion !== '' ? $url_sp_programacion : $url_sp_resultados) ?>"
                       id="btnVerCompletoSp"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn btn-view-all-events d-block py-3 w-100 text-decoration-none text-center">
                        <span id="lblVerCompletoSp">VER CALENDARIO EN PANTALLA COMPLETA</span>
                        <i class="bi bi-box-arrow-up-right ms-2" aria-hidden="true"></i>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- P3 - NOTICIAS -->
    <section class="container my-5">
        <div class="row g-5">
            <div class="col-lg-8">
                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2" style="border-color: var(--verde-claro) !important;">
                    <h2 class="section-title-mag border-0 pb-0 mb-0">Últimas Noticias</h2>
                    <a href="noticias.php" class="btn btn-view-all btn-sm px-4 py-2 text-decoration-none">Ver Todo</a>
                </div>

                <!-- NOTICIA PRINCIPAL -->
                <?php if ($noticia_principal): ?>
                    <?php $extracto_limpio = limpiar_extracto_portada($noticia_principal['extracto'] ?? ''); ?>
                    <div class="card main-article mb-4 overflow-hidden">
                        <div class="row g-0 flex-column-reverse flex-md-row">
                            <div class="col-md-5 p-4 d-flex flex-column justify-content-center">
                                <span class="text-categoria mb-2"><?= e($noticia_principal['categoria']) ?></span>
                                <h3 class="mb-3">
                                    <a href="articulo.php?id=<?= (int)$noticia_principal['id'] ?>" class="text-decoration-none" style="color: var(--rojo-institucional);">
                                        <?= e($noticia_principal['titulo']) ?>
                                    </a>
                                </h3>
                                <?php if ($extracto_limpio !== ''): ?>
                                    <p class="text-muted small mb-4"><?= e($extracto_limpio) ?></p>
                                <?php endif; ?>
                                <span class="text-fecha mt-auto">
                                    <?= e(fechaEsp($noticia_principal['fecha_publicacion'])) ?>
                                    <?= !empty($noticia_principal['tiempo_lectura']) ? ' · Lectura: ' . e($noticia_principal['tiempo_lectura']) : '' ?>
                                </span>
                            </div>
                            <div class="col-md-7 overflow-hidden">
                                <a href="articulo.php?id=<?= (int)$noticia_principal['id'] ?>">
                                    <img src="<?= e($noticia_principal['imagen_url']) ?>" class="img-fluid h-100 object-fit-cover w-100 transition-scale" alt="<?= e($noticia_principal['titulo']) ?>" style="min-height: 250px;">
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- NOTICIAS SECUNDARIAS -->
                <?php if (!empty($noticias_secundarias)): ?>
                <div class="row g-4 mt-2">
                    <?php foreach ($noticias_secundarias as $secundaria): ?>
                    <div class="col-md-4 small-article">
                        <div class="overflow-hidden rounded mb-3">
                            <a href="articulo.php?id=<?= (int)$secundaria['id'] ?>">
                                <img src="<?= e($secundaria['imagen_url']) ?>" class="img-fluid w-100 transition-scale" alt="<?= e($secundaria['titulo']) ?>" loading="lazy">
                            </a>
                        </div>
                        <span class="text-categoria d-block mb-1"><?= e($secundaria['categoria']) ?></span>
                        <h6>
                            <a href="articulo.php?id=<?= (int)$secundaria['id'] ?>" class="text-decoration-none" style="color: var(--rojo-institucional);">
                                <?= e($secundaria['titulo']) ?>
                            </a>
                        </h6>
                        <span class="text-fecha mt-2 d-block"><?= e(fechaEsp($secundaria['fecha_publicacion'])) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- NOTAS DE PRENSA -->
            <div class="col-lg-4">
                <h2 class="section-title-mag mb-4">Notas de Prensa</h2>

                <?php if (!empty($comunicados)): ?>
                <ul class="list-group list-group-flush press-list">
                    <?php foreach ($comunicados as $index => $comunicado): ?>
                    <li class="list-group-item d-flex align-items-start <?= ($index === count($comunicados) - 1) ? 'border-bottom-0' : '' ?>">
                        <div class="press-number me-3 flex-shrink-0"><?= $index + 1 ?></div>
                        <div class="w-100">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-categoria"><?= e($comunicado['categoria']) ?></span>
                                <span class="text-fecha fw-bold"><?= e(fechaEspCorta($comunicado['fecha_publicacion'])) ?></span>
                            </div>
                            <h6 class="mb-0">
                                <a href="comunicado.php?id=<?= (int)$comunicado['id'] ?>" class="text-decoration-none text-dark custom-hover-link">
                                    <?= e($comunicado['titulo']) ?>
                                </a>
                            </h6>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                    <p class="text-muted small mt-3">No hay notas de prensa recientes.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- P4 - DIRECTORIO DE CLUBES (TABLA + MAPA) 
    <section class="container my-5" id="directorio-section">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 border-bottom pb-3" style="border-color: var(--verde-claro) !important;">
            <div class="mb-3 mb-lg-0">
                <h2 class="section-title border-0 pb-0 mb-1">ENCUENTRA TU CLUB</h2>
                <p class="text-muted mb-0">Directorio oficial de equipos afiliados a la FMRU.</p>
            </div>

            <div class="d-flex flex-column flex-sm-row gap-2">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted" aria-hidden="true"></i></span>
                    <input type="text" id="searchInput" class="form-control border-start-0 ps-0" placeholder="Buscar equipo..." aria-label="Buscar equipo">
                </div>
                <select id="stateFilter" class="form-select" aria-label="Filtrar por estado">
                    <option value="all" selected>Todos los Estados</option>
                    <option value="Aguascalientes">Aguascalientes</option>
                    <option value="Baja California">Baja California</option>
                    <option value="Ciudad de México">Ciudad de México</option>
                    <option value="Coahuila">Coahuila</option>
                    <option value="Colima">Colima</option>
                    <option value="Estado de México">Estado de México</option>
                    <option value="Guanajuato">Guanajuato</option>
                    <option value="Jalisco">Jalisco</option>
                    <option value="Nuevo León">Nuevo León</option>
                    <option value="Puebla">Puebla</option>
                    <option value="Querétaro">Querétaro</option>
                    <option value="Quintana Roo">Quintana Roo</option>
                    <option value="Yucatán">Yucatán</option>
                </select>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-12 mb-2">
                <div id="map" class="shadow-sm"></div>
            </div>

            <div class="col-lg-12">
                <div class="table-responsive shadow-sm border rounded bg-white">
                    <table class="table table-hover align-middle mb-0 directorio-table" id="clubsTable">
                        <thead>
                            <tr>
                                <th scope="col" class="py-3 px-4">Equipo</th>
                                <th scope="col" class="py-3">Categoría</th>
                                <th scope="col" class="py-3">Estado</th>
                                <th scope="col" class="py-3">Sede y Entrenamientos</th>
                                <th scope="col" class="py-3 text-center">Contacto</th>
                            </tr>
                        </thead>
                        <tbody id="clubsTableBody">
                            <php foreach ($clubes_muestra as $index => $club): ?>
                                <php
                                $inicial_club = mb_strtoupper(mb_substr(trim($club['nombre']), 0, 1, 'UTF-8'), 'UTF-8');
                                $es_correo    = filter_var($club['contacto'], FILTER_VALIDATE_EMAIL) !== false;
                                $href_contacto = $es_correo
                                    ? 'mailto:' . $club['contacto']
                                    : 'tel:' . preg_replace('/[^0-9+]/', '', $club['contacto']);
                                ?>
                                <tr class="club-row bg-white border-bottom <= $index >= 4 ? 'd-none' : '' ?>"
                                    data-estado="<= e(mb_strtolower($club['estado'], 'UTF-8')) ?>"
                                    data-nombre="<= e(mb_strtolower($club['nombre'], 'UTF-8')) ?>"
                                    data-titulo="<= e($club['nombre']) ?>"
                                    data-lat="<= e((string)$club['lat']) ?>"
                                    data-lng="<= e((string)$club['lng']) ?>">
                                    <td class="px-4 py-3 border-0">
                                        <div class="d-flex align-items-center">
                                            <div class="club-logo-placeholder me-3 bg-white flex-shrink-0">
                                                <= e($inicial_club) ?>
                                            </div>
                                            <span class="fw-bold text-dark club-name-text"><= e($club['nombre']) ?></span>
                                        </div>
                                    </td>
                                    <td class="border-0"><span class="badge bg-secondary rounded-pill px-3 py-2 fw-normal text-light"><= e($club['categoria']) ?></span></td>
                                    <td class="border-0"><span class="fw-semibold text-dark"><= e($club['estado']) ?></span></td>
                                    <td class="border-0">
                                        <small class="text-muted">
                                            <i class="bi bi-geo-alt-fill text-danger me-1" aria-hidden="true"></i>
                                            <= e($club['entrenamiento']) ?>
                                        </small>
                                    </td>
                                    <td class="text-center border-0">
                                        <div class="d-flex justify-content-center gap-2">
                                            <a href="<= e($href_contacto) ?>" class="text-secondary text-decoration-none" title="<= e($club['contacto']) ?>" aria-label="Contactar a <= e($club['nombre']) ?>">
                                                <i class="bi <= $es_correo ? 'bi-envelope-fill' : 'bi-telephone-fill' ?> fs-5" aria-hidden="true"></i>
                                            </a>
                                            <php if (!empty($club['redes']['facebook'])): ?>
                                                <php $fb_ext = es_url_externa_segura($club['redes']['facebook']); ?>
                                                <a href="<= $fb_ext ? e($club['redes']['facebook']) : '#directorio-section' ?>"
                                                   <= $fb_ext ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                                                   class="text-primary text-decoration-none"
                                                   aria-label="Facebook de <= e($club['nombre']) ?>">
                                                    <i class="bi bi-facebook fs-5" aria-hidden="true"></i>
                                                </a>
                                            <php endif; ?>
                                            <php if (!empty($club['redes']['instagram'])): ?>
                                                <php $ig_ext = es_url_externa_segura($club['redes']['instagram']); ?>
                                                <a href="<= $ig_ext ? e($club['redes']['instagram']) : '#directorio-section' ?>"
                                                   <= $ig_ext ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                                                   class="text-danger text-decoration-none"
                                                   aria-label="Instagram de <= e($club['nombre']) ?>">
                                                    <i class="bi bi-instagram fs-5" aria-hidden="true"></i>
                                                </a>
                                            <php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <php endforeach; ?>
                        </tbody>
                    </table>

                    <div id="noResultsMsg" class="text-center py-5 d-none bg-white">
                        <i class="bi bi-search text-muted display-4" aria-hidden="true"></i>
                        <p class="text-muted mt-3 fw-bold">No se encontraron equipos con esos criterios.</p>
                        <button type="button" id="btnResetFilters" class="btn btn-outline-secondary btn-sm mt-2">Limpiar filtros</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-center mt-4" id="loadMoreContainer">
            <button type="button" id="btnLoadMore" class="btn btn-outline-dark px-4 py-2 rounded-pill shadow-sm bg-white text-dark fw-semibold" style="border-color: #dee2e6;">
                Cargar más equipos <i class="bi bi-arrow-down-short" aria-hidden="true"></i>
            </button>
        </div>
    </section>-->

    <!-- P4 - DIRECTORIO DE CLUBES (MAPA INTERACTIVO + LISTADO LIMPIO HACIA equipo.php) -->
    <section class="container my-5" id="directorio-section">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 border-bottom pb-3" style="border-color: var(--verde-claro) !important;">
            <div class="mb-3 mb-lg-0">
                <h2 class="section-title border-0 pb-0 mb-1">ENCUENTRA TU CLUB</h2>
                <p class="text-muted mb-0">Directorio oficial de equipos afiliados a la FMRU.</p>
            </div>

            <div class="d-flex flex-column flex-sm-row gap-2">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted" aria-hidden="true"></i></span>
                    <input type="text" id="searchInput" class="form-control border-start-0 ps-0" placeholder="Buscar equipo, siglas o categoría..." aria-label="Buscar equipo">
                </div>
                <select id="stateFilter" class="form-select" aria-label="Filtrar por estado">
                    <option value="all" selected>Todos los Estados</option>
                    <?php foreach ($estados_directorio as $est_nombre): ?>
                        <option value="<?= e($est_nombre) ?>"><?= e($est_nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-12 mb-2">
                <div id="map" class="shadow-sm"></div>
            </div>

            <div class="col-lg-12">
                <div class="table-responsive shadow-sm border rounded bg-white">
                    <table class="table table-hover align-middle mb-0 directorio-table" id="clubsTable">
                        <thead>
                            <tr>
                                <th scope="col" class="py-3 px-4">Equipo</th>
                                <th scope="col" class="py-3">Categoría</th>
                                <th scope="col" class="py-3">Estado</th>
                                <th scope="col" class="py-3 text-center">Detalle</th>
                            </tr>
                        </thead>
                        <tbody id="clubsTableBody">
                            <?php foreach ($clubes_activos as $index => $club): ?>
                                <?php
                                $id_club_row  = (int)$club['id'];
                                $url_perfil   = 'equipo.php?id=' . $id_club_row;
                                $siglas_raw   = trim((string)($club['nombre_corto'] ?? ''));
                                $texto_avatar = $siglas_raw !== ''
                                    ? mb_strtoupper(mb_substr($siglas_raw, 0, 4, 'UTF-8'), 'UTF-8')
                                    : mb_strtoupper(mb_substr(trim((string)$club['nombre']), 0, 1, 'UTF-8'), 'UTF-8');

                                $email_club = filter_var((string)($club['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '';
                                $tel_club   = trim((string)($club['telefono'] ?? ''));
                                $tel_href   = preg_replace('/[^0-9+]/', '', $tel_club) ?? '';

                                $fb_ok = es_url_externa_segura($club['facebook'] ?? '');
                                $ig_ok = es_url_externa_segura($club['instagram'] ?? '');

                                $raw_web      = trim((string)($club['sitio_web'] ?? ''));
                                $es_sp_equipo = (validar_url_sportsplus_iframe($raw_web) !== '');
                                $web_ext_ok   = (!$es_sp_equipo && es_url_externa_segura($raw_web));

                                $logo_club     = trim((string)($club['logo_url'] ?? ''));
                                $foto_club     = trim((string)($club['foto_equipo_url'] ?? ''));
                                $contacto_club = trim((string)($club['contacto_nombre'] ?? ''));

                                $search_tokens = mb_strtolower(
                                    $club['nombre'] . ' ' . $siglas_raw . ' ' . $club['categoria'] . ' ' . $club['estado'] . ' ' . ($club['entrenamiento'] ?? ''),
                                    'UTF-8'
                                );
                                ?>
                                <tr class="club-row bg-white border-bottom <?= $index >= 4 ? 'd-none' : '' ?>"
                                    data-club-idx="<?= (int)$index ?>"
                                    data-club-id="<?= $id_club_row ?>"
                                    data-estado="<?= e(mb_strtolower((string)$club['estado'], 'UTF-8')) ?>"
                                    data-nombre="<?= e($search_tokens) ?>"
                                    data-titulo="<?= e($club['nombre']) ?>"
                                    data-siglas="<?= e($texto_avatar) ?>"
                                    data-categoria="<?= e($club['categoria']) ?>"
                                    data-estado-label="<?= e($club['estado']) ?>"
                                    data-entrena="<?= e((string)($club['entrenamiento'] ?? '')) ?>"
                                    data-contacto="<?= e($contacto_club) ?>"
                                    data-logo="<?= e($logo_club) ?>"
                                    data-foto="<?= e($foto_club) ?>"
                                    data-email="<?= e($email_club) ?>"
                                    data-tel="<?= e($tel_club) ?>"
                                    data-tel-href="<?= e($tel_href) ?>"
                                    data-fb="<?= $fb_ok ? e($club['facebook']) : '' ?>"
                                    data-ig="<?= $ig_ok ? e($club['instagram']) : '' ?>"
                                    data-web="<?= $web_ext_ok ? e($raw_web) : '' ?>"
                                    data-lat="<?= e((string)($club['lat'] ?? '')) ?>"
                                    data-lng="<?= e((string)($club['lng'] ?? '')) ?>">
                                    <td class="px-4 py-3 border-0">
                                        <a href="<?= e($url_perfil) ?>" class="d-inline-flex align-items-center text-decoration-none club-row-main-link">
                                            <?php if ($logo_club !== ''): ?>
                                                <img src="<?= e($logo_club) ?>"
                                                     alt="<?= e($club['nombre']) ?>"
                                                     class="club-logo-img me-3 flex-shrink-0 js-club-logo-fallback"
                                                     data-siglas="<?= e($texto_avatar) ?>"
                                                     loading="lazy">
                                            <?php else: ?>
                                                <div class="club-logo-placeholder <?= mb_strlen($texto_avatar, 'UTF-8') > 2 ? 'is-siglas' : '' ?> me-3 bg-white flex-shrink-0">
                                                    <?= e($texto_avatar) ?>
                                                </div>
                                            <?php endif; ?>

                                            <div>
                                                <span class="fw-bold text-dark club-name-btn"><?= e($club['nombre']) ?></span>
                                                <?php if ($foto_club !== ''): ?>
                                                    <span class="badge bg-light text-success border ms-1 small" title="Incluye fotografía del plantel">
                                                        <i class="bi bi-camera-fill" aria-hidden="true"></i>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </a>
                                    </td>
                                    <td class="border-0">
                                        <span class="badge bg-secondary rounded-pill px-3 py-2 fw-normal text-light"><?= e($club['categoria']) ?></span>
                                    </td>
                                    <td class="border-0">
                                        <span class="fw-semibold text-dark"><?= e($club['estado']) ?></span>
                                    </td>
                                    <td class="text-center border-0">
                                        <a href="<?= e($url_perfil) ?>"
                                           class="btn btn-sm btn-outline-dark rounded-pill px-3 py-1 fw-semibold small"
                                           title="Ver página completa de <?= e($club['nombre']) ?>">
                                            <i class="bi bi-shield-shaded me-1" aria-hidden="true"></i>Ver equipo
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div id="noResultsMsg" class="text-center py-5 d-none bg-white">
                        <i class="bi bi-search text-muted display-4" aria-hidden="true"></i>
                        <p class="text-muted mt-3 fw-bold">No se encontraron equipos con esos criterios.</p>
                        <button type="button" id="btnResetFilters" class="btn btn-outline-secondary btn-sm mt-2">Limpiar filtros</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-center mt-4" id="loadMoreContainer">
            <button type="button" id="btnLoadMore" class="btn btn-outline-dark px-4 py-2 rounded-pill shadow-sm bg-white text-dark fw-semibold" style="border-color: #dee2e6;">
                Cargar más equipos <i class="bi bi-arrow-down-short" aria-hidden="true"></i>
            </button>
        </div>
    </section>

    <!-- MODAL BOOTSTRAP 5.3: FICHA Y FOTOGRAFÍA DEL EQUIPO 
    <div class="modal fade" id="modalFichaClub" tabindex="-1" aria-labelledby="fichaClubTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg overflow-hidden rounded-4">
                <div id="fichaClubFotoWrap" class="position-relative bg-dark d-none" style="height: 220px;">
                    <img id="fichaClubFotoImg" src="" alt="" class="w-100 h-100 object-fit-cover">
                    <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3 bg-dark p-2 rounded-circle bg-opacity-50" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div id="fichaClubHeaderSimple" class="modal-header border-0 pb-0">
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4 pt-3 text-center">
                    <div id="fichaClubAvatarWrap" class="d-flex justify-content-center mb-3"></div>
                    <span id="fichaClubCat" class="badge bg-success mb-2 px-3 py-1"></span>
                    <h4 id="fichaClubTitulo" class="fw-bold text-dark mb-1"></h4>
                    <div id="fichaClubEstado" class="text-muted fw-semibold small mb-3"></div>
                    <div id="fichaClubEntrena" class="bg-light rounded-3 p-3 small text-secondary border mb-3"></div>
                    <div id="fichaClubContactos" class="d-flex justify-content-center flex-wrap gap-2"></div>
                </div>
            </div>
        </div>
    </div>-->

    <!-- P5 - PATROCINADORES -->
    <section class="seccion-sponsors text-center">
        <!-- 1. NIVEL 1: PATROCINADORES PRINCIPALES (Fijos) -->
        <?php if (!empty($sponsors_principales)): ?>
        <div class="container mb-5">
            <div class="row justify-content-center align-items-center g-4">
                <?php foreach ($sponsors_principales as $sponsor): ?>
                    <?php $tiene_link = es_url_externa_segura($sponsor['enlace'] ?? ''); ?>
                    <div class="col-6 col-md-4 col-lg-3 text-center transition-scale">
                        <?php if ($tiene_link): ?><a href="<?= e($sponsor['enlace']) ?>" target="_blank" rel="noopener noreferrer" class="text-decoration-none"><?php endif; ?>
                        <img src="<?= e($sponsor['imagen_url']) ?>" alt="<?= e($sponsor['nombre']) ?>" title="<?= e($sponsor['nombre']) ?>" class="img-fluid mb-2" style="max-height: 90px; object-fit: contain;" loading="lazy">
                        <?php if ($tiene_link): ?></a><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="container"><hr class="border-secondary mb-5 opacity-25"></div>
        <?php endif; ?>

        <!-- 2. NIVEL 2: SOCIOS TÉCNICOS -->
        <?php if (!empty($sponsors_tecnicos)): ?>
        <div class="marquee-contenedor mb-5">
            <div class="marquee-contenido">
                <?php
                $repeticiones_tecnicos = (count($sponsors_tecnicos) < 5) ? 6 : 2;
                for ($i = 0; $i < $repeticiones_tecnicos; $i++):
                    foreach ($sponsors_tecnicos as $sponsor):
                        $tiene_link = es_url_externa_segura($sponsor['enlace'] ?? '');
                ?>
                        <?php if ($tiene_link): ?><a href="<?= e($sponsor['enlace']) ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?>
                        <img src="<?= e($sponsor['imagen_url']) ?>" alt="<?= e($sponsor['nombre']) ?>" class="img-fluid marquee-item" style="max-height: 65px;" loading="lazy">
                        <?php if ($tiene_link): ?></a><?php endif; ?>
                <?php
                    endforeach;
                endfor;
                ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- 3. NIVEL 3: PROVEEDORES OFICIALES -->
        <?php if (!empty($sponsors_proveedores)): ?>
        <div class="marquee-contenedor">
            <div class="marquee-contenido-reverse">
                <?php
                $repeticiones_proveedores = (count($sponsors_proveedores) < 5) ? 6 : 2;
                for ($i = 0; $i < $repeticiones_proveedores; $i++):
                    foreach ($sponsors_proveedores as $sponsor):
                        $tiene_link = es_url_externa_segura($sponsor['enlace'] ?? '');
                ?>
                        <?php if ($tiene_link): ?><a href="<?= e($sponsor['enlace']) ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?>
                        <img src="<?= e($sponsor['imagen_url']) ?>" alt="<?= e($sponsor['nombre']) ?>" class="img-fluid marquee-item" style="max-height: 55px;" loading="lazy">
                        <?php if ($tiene_link): ?></a><?php endif; ?>
                <?php
                    endforeach;
                endfor;
                ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="contenedor-boton mt-5 pt-3">
            <a href="mailto:comunicacion@mexrugby.com" class="btn-quiero-sponsor text-decoration-none">
                QUIERO SER SPONSOR <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
    </section>

    <?php include __DIR__ . '/includes/footer.php'; ?>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>

   <script>
        document.addEventListener('DOMContentLoaded', function () {
            const currentYearEl = document.getElementById('currentYear');
            if (currentYearEl) {
                currentYearEl.textContent = new Date().getFullYear();
            }

            // Respaldo automático a siglas sin inline onerror si un escudo no carga (OWASP CSP Safe)
            document.querySelectorAll('img.js-club-logo-fallback').forEach(function (img) {
                const usarSiglas = function () {
                    const siglas = img.getAttribute('data-siglas') || 'R';
                    const div = document.createElement('div');
                    div.className = 'club-logo-placeholder me-3 bg-white flex-shrink-0' + (siglas.length > 2 ? ' is-siglas' : '');
                    div.textContent = siglas;
                    img.replaceWith(div);
                };
                if (img.complete && img.naturalWidth === 0) usarSiglas();
                else img.addEventListener('error', usarSiglas, { once: true });
            });

            // Validador defensivo de URLs externas en cliente (Anti-XSS javascript:)
            function esUrlSeguraCliente(url) {
                if (!url) return false;
                try {
                    const parsed = new URL(url, window.location.origin);
                    return parsed.protocol === 'https:' || parsed.protocol === 'http:';
                } catch (err) {
                    return false;
                }
            }

            // Gestión segura de Iframes SportsPlus (Calendario y Standings) — CSP & OWASP Safe
            const viewportsSp   = document.querySelectorAll('.js-sp-viewport');
            const btnToggleAlto = document.getElementById('btnToggleAltoSp');
            const btnVerFull    = document.getElementById('btnVerCompletoSp');
            const lblVerFull    = document.getElementById('lblVerCompletoSp');

            function ocultarLoaderIframe(frame) {
                const loader = frame.closest('.js-sp-viewport')?.querySelector('.js-sp-loader');
                if (loader) loader.classList.add('d-none');
            }

            document.querySelectorAll('iframe.js-sp-iframe').forEach(function (frame) {
                frame.addEventListener('load', function () {
                    if (frame.getAttribute('src') === 'about:blank') return;
                    ocultarLoaderIframe(frame);
                });
                if (frame.getAttribute('src') !== 'about:blank') {
                    setTimeout(() => ocultarLoaderIframe(frame), 4500);
                }
            });

            document.querySelectorAll('#eventTab button[data-bs-toggle="tab"]').forEach(function (tabBtn) {
                tabBtn.addEventListener('shown.bs.tab', function () {
                    const targetSel = this.getAttribute('data-bs-target');
                    const pane  = targetSel ? document.querySelector(targetSel) : null;
                    const frame = pane?.querySelector('iframe.js-sp-iframe');

                    if (frame) {
                        const pendingUrl = frame.getAttribute('data-src');
                        if (pendingUrl && frame.getAttribute('src') === 'about:blank') {
                            try {
                                const parsed = new URL(pendingUrl);
                                if (parsed.protocol === 'https:' && parsed.hostname === 'fmru.playsports.plus') {
                                    frame.setAttribute('src', parsed.href);
                                    frame.removeAttribute('data-src');
                                    setTimeout(() => ocultarLoaderIframe(frame), 4500);
                                }
                            } catch (err) {}
                        }
                    }

                    const fullUrl  = this.getAttribute('data-full-url') || '';
                    const btnLabel = this.getAttribute('data-btn-label') || 'VER EN PANTALLA COMPLETA';

                    if (btnVerFull && lblVerFull) {
                        if (fullUrl !== '') {
                            try {
                                const parsed = new URL(fullUrl);
                                if (parsed.protocol === 'https:' && parsed.hostname === 'fmru.playsports.plus') {
                                    btnVerFull.href = parsed.href;
                                    lblVerFull.textContent = btnLabel;
                                    btnVerFull.classList.remove('d-none');
                                }
                            } catch (err) {}
                        } else {
                            btnVerFull.classList.add('d-none');
                        }
                    }
                });
            });

            if (btnToggleAlto && viewportsSp.length > 0) {
                btnToggleAlto.addEventListener('click', function () {
                    const expandido = !viewportsSp[0].classList.contains('is-expanded');
                    viewportsSp.forEach(vp => vp.classList.toggle('is-expanded', expandido));

                    const spanTxt = this.querySelector('span');
                    const iconEl  = this.querySelector('i');
                    if (spanTxt) {
                        spanTxt.textContent = expandido ? 'Reducir altura del visor' : 'Ampliar altura del visor';
                    }
                    if (iconEl) {
                        iconEl.className = expandido ? 'bi bi-arrows-angle-contract me-1' : 'bi bi-arrows-angle-expand me-1';
                    }
                });
            }

            // Mapa Nacional y Directorio de Clubes (Leaflet)
            const mapEl = document.getElementById('map');
            if (!mapEl || typeof L === 'undefined') return;

            const map = L.map('map').setView([23.6345, -102.5528], 5);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors'
            }).addTo(map);

            const markersLayer = new L.LayerGroup().addTo(map);
            const tableRows    = document.querySelectorAll('.club-row');

            const rugbyIcon = L.icon({
                iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
                shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                iconSize: [25, 41],
                iconAnchor: [12, 41],
                popupAnchor: [1, -34],
                shadowSize: [41, 41]
            });

            // Constructor OWASP DOM-Safe de la tarjeta informativa de cada Pin en el mapa
            function construirPopupMapaSeguro(row, lat, lng) {
                const d = row.dataset;
                const card = document.createElement('div');
                card.className = 'fmru-popup-card';

                const header = document.createElement('div');
                header.className = 'd-flex align-items-center gap-2 mb-2';

                const crearAvatarSiglas = () => {
                    const ph = document.createElement('div');
                    ph.className = 'club-logo-placeholder bg-white flex-shrink-0' + ((d.siglas || '').length > 2 ? ' is-siglas' : '');
                    ph.textContent = d.siglas || 'R';
                    return ph;
                };

                if (d.logo) {
                    const img = document.createElement('img');
                    img.src = d.logo;
                    img.alt = d.titulo || '';
                    img.className = 'club-logo-img flex-shrink-0';
                    img.addEventListener('error', () => img.replaceWith(crearAvatarSiglas()), { once: true });
                    header.appendChild(img);
                } else {
                    header.appendChild(crearAvatarSiglas());
                }

                const titleBox = document.createElement('div');
                titleBox.className = 'lh-sm';

                const titleEl = document.createElement('div');
                titleEl.className = 'fmru-popup-title';
                titleEl.textContent = d.titulo || '';

                const stateEl = document.createElement('div');
                stateEl.className = 'fmru-popup-state';
                stateEl.textContent = d.estadoLabel || '';

                titleBox.append(titleEl, stateEl);
                header.appendChild(titleBox);
                card.appendChild(header);

                if (d.categoria) {
                    const badgeCat = document.createElement('span');
                    badgeCat.className = 'badge rounded-pill fmru-popup-cat mb-2';
                    badgeCat.textContent = d.categoria;
                    card.appendChild(badgeCat);
                }

                const scheduleBox = document.createElement('div');
                scheduleBox.className = 'fmru-popup-schedule mb-2';

                const pinIcon = document.createElement('i');
                pinIcon.className = 'bi bi-geo-alt-fill text-danger me-1';
                pinIcon.setAttribute('aria-hidden', 'true');

                const scheduleText = document.createElement('span');
                scheduleText.textContent = d.entrena ? d.entrena : 'Sede y horarios por confirmar';

                scheduleBox.append(pinIcon, scheduleText);
                card.appendChild(scheduleBox);

                const nombreContacto = (d.contacto || '').trim();
                if (nombreContacto !== '') {
                    const contactBox = document.createElement('div');
                    contactBox.className = 'fmru-popup-contact mb-2 d-flex align-items-center gap-1';

                    const personIcon = document.createElement('i');
                    personIcon.className = 'bi bi-person-badge-fill text-success flex-shrink-0';
                    personIcon.setAttribute('aria-hidden', 'true');

                    const contactLabel = document.createElement('span');
                    contactLabel.className = 'text-muted';
                    contactLabel.textContent = 'Contacto:';

                    const contactName = document.createElement('span');
                    contactName.className = 'fw-bold text-dark text-break';
                    contactName.textContent = nombreContacto;

                    contactBox.append(personIcon, contactLabel, contactName);
                    card.appendChild(contactBox);
                }

                const footer = document.createElement('div');
                footer.className = 'd-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 border-top';

                const iconsGroup = document.createElement('div');
                iconsGroup.className = 'd-flex align-items-center gap-2';

                const addIconLink = (href, iconCls, colorCls, label, externo = false) => {
                    if (!href) return;
                    const a = document.createElement('a');
                    a.href = href;
                    a.className = `${colorCls} text-decoration-none fmru-popup-icon`;
                    a.title = label;
                    a.setAttribute('aria-label', label);
                    if (externo) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
                    const i = document.createElement('i');
                    i.className = `bi ${iconCls}`;
                    a.appendChild(i);
                    iconsGroup.appendChild(a);
                };

                if (d.email) addIconLink('mailto:' + d.email, 'bi-envelope-fill', 'text-secondary', d.email);
                if (d.telHref) addIconLink('tel:' + d.telHref, 'bi-telephone-fill', 'text-success', d.tel || 'Teléfono');
                if (esUrlSeguraCliente(d.fb)) addIconLink(d.fb, 'bi-facebook', 'text-primary', 'Facebook', true);
                if (esUrlSeguraCliente(d.ig)) addIconLink(d.ig, 'bi-instagram', 'text-danger', 'Instagram', true);
                if (esUrlSeguraCliente(d.web)) addIconLink(d.web, 'bi-globe2', 'text-dark', 'Sitio Web', true);

                const gmapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(lat + ',' + lng)}`;
                addIconLink(gmapsUrl, 'bi-sign-turn-right-fill', 'text-success', 'Cómo llegar en Google Maps', true);

                footer.appendChild(iconsGroup);

                const clubId = parseInt(d.clubId || '0', 10);
                if (clubId > 0) {
                    const linkEquipo = document.createElement('a');
                    linkEquipo.href = 'equipo.php?id=' + encodeURIComponent(String(clubId));
                    linkEquipo.className = 'btn btn-sm fmru-popup-btn rounded-pill px-2 py-1 fw-bold text-decoration-none';
                    const btnIcon = document.createElement('i');
                    btnIcon.className = 'bi bi-arrow-right-circle-fill me-1';
                    linkEquipo.append(btnIcon, document.createTextNode('Ver equipo'));
                    footer.appendChild(linkEquipo);
                }

                card.appendChild(footer);
                return card;
            }

            const searchInput       = document.getElementById('searchInput');
            const stateFilter       = document.getElementById('stateFilter');
            const noResultsMsg      = document.getElementById('noResultsMsg');
            const btnLoadMore       = document.getElementById('btnLoadMore');
            const btnResetFilters   = document.getElementById('btnResetFilters');
            const loadMoreContainer = document.getElementById('loadMoreContainer');

            const inicialLimit = 4;
            const increment    = 4;
            let visibleLimit   = inicialLimit;
            let isShowingAll   = false;

            function updateMapAndUI(matchCount, shouldRefitMap = true) {
                if (shouldRefitMap) {
                    markersLayer.clearLayers();
                    const bounds = [];

                    tableRows.forEach(row => {
                        if (row.classList.contains('match-filter')) {
                            const lat = parseFloat(row.getAttribute('data-lat'));
                            const lng = parseFloat(row.getAttribute('data-lng'));

                            if (!isNaN(lat) && !isNaN(lng)) {
                                const popupNode = construirPopupMapaSeguro(row, lat, lng);
                                const marker = L.marker([lat, lng], { icon: rugbyIcon }).bindPopup(popupNode, {
                                    className: 'fmru-map-popup',
                                    maxWidth: 300,
                                    minWidth: 255
                                });
                                markersLayer.addLayer(marker);
                                bounds.push([lat, lng]);
                            }
                        }
                    });

                    if (bounds.length > 0) {
                        map.fitBounds(bounds, { padding: [50, 50], maxZoom: 11 });
                    } else {
                        map.setView([23.6345, -102.5528], 5);
                    }
                }

                if (matchCount === 0) {
                    noResultsMsg.classList.remove('d-none');
                    loadMoreContainer.classList.add('d-none');
                } else {
                    noResultsMsg.classList.add('d-none');

                    if (searchInput.value.trim() !== '' || stateFilter.value !== 'all') {
                        loadMoreContainer.classList.add('d-none');
                    } else {
                        loadMoreContainer.classList.remove('d-none');

                        if (visibleLimit >= matchCount || isShowingAll) {
                            btnLoadMore.innerHTML = 'Mostrar menos <i class="bi bi-arrow-up-short" aria-hidden="true"></i>';
                            isShowingAll = true;
                        } else {
                            btnLoadMore.innerHTML = 'Cargar más equipos <i class="bi bi-arrow-down-short" aria-hidden="true"></i>';
                            isShowingAll = false;
                        }
                    }
                }
            }

            function filterTable(shouldRefitMap = true) {
                const searchTerm    = searchInput.value.toLowerCase().trim();
                const selectedState = stateFilter.value.toLowerCase();
                let matchCount   = 0;
                let visibleCount = 0;

                tableRows.forEach(row => {
                    const rowName  = row.getAttribute('data-nombre') || '';
                    const rowState = row.getAttribute('data-estado') || '';

                    const matchesSearch = searchTerm === '' || rowName.includes(searchTerm) || rowState.includes(searchTerm);
                    const matchesState  = selectedState === 'all' || rowState === selectedState;

                    if (matchesSearch && matchesState) {
                        matchCount++;
                        row.classList.add('match-filter');

                        if (searchTerm !== '' || selectedState !== 'all' || isShowingAll) {
                            row.classList.remove('d-none');
                        } else if (visibleCount < visibleLimit) {
                            row.classList.remove('d-none');
                            visibleCount++;
                        } else {
                            row.classList.add('d-none');
                        }
                    } else {
                        row.classList.remove('match-filter');
                        row.classList.add('d-none');
                    }
                });

                updateMapAndUI(matchCount, shouldRefitMap);
            }

            window.resetFilters = function () {
                searchInput.value = '';
                stateFilter.value = 'all';
                visibleLimit = inicialLimit;
                isShowingAll = false;
                filterTable(true);
            };

            if (btnResetFilters) {
                btnResetFilters.addEventListener('click', window.resetFilters);
            }

            filterTable(true);

            if (searchInput && stateFilter) {
                searchInput.addEventListener('input', () => filterTable(true));
                stateFilter.addEventListener('change', () => filterTable(true));
            }

            if (btnLoadMore) {
                btnLoadMore.addEventListener('click', function (e) {
                    e.preventDefault();

                    if (isShowingAll) {
                        visibleLimit = inicialLimit;
                        isShowingAll = false;
                        filterTable(false);

                        const tableHeaderOffset = document.getElementById('directorio-section').getBoundingClientRect().top + window.scrollY - 100;
                        window.scrollTo({ top: tableHeaderOffset, behavior: 'smooth' });
                    } else {
                        visibleLimit += increment;
                        filterTable(false);
                    }
                });
            }
        });
    </script>
    <!-- <script>
        document.addEventListener('DOMContentLoaded', function () {
            const currentYearEl = document.getElementById('currentYear');
            if (currentYearEl) {
                currentYearEl.textContent = new Date().getFullYear();
            }

            // Reemplazo limpio sin inline onerror para escudos de partidos (OWASP CSP Safe)
            document.querySelectorAll('img.equipo-escudo').forEach(function (img) {
                const reemplazarPorInicial = function () {
                    const badge = document.createElement('div');
                    badge.className = 'equipo-escudo-fallback';
                    badge.textContent = img.getAttribute('data-shield-initial') || 'R';
                    img.replaceWith(badge);
                };
                if (img.complete && img.naturalWidth === 0) reemplazarPorInicial();
                else img.addEventListener('error', reemplazarPorInicial, { once: true });
            });

            // Respaldo automático a siglas si un escudo del directorio no carga
            document.querySelectorAll('img.js-club-logo-fallback').forEach(function (img) {
                const usarSiglas = function () {
                    const siglas = img.getAttribute('data-siglas') || 'R';
                    const div = document.createElement('div');
                    div.className = 'club-logo-placeholder me-3 bg-white flex-shrink-0' + (siglas.length > 2 ? ' is-siglas' : '');
                    div.textContent = siglas;
                    img.replaceWith(div);
                };
                if (img.complete && img.naturalWidth === 0) usarSiglas();
                else img.addEventListener('error', usarSiglas, { once: true });
            });

            // Validador defensivo de URLs externas en cliente (Anti-XSS javascript:)
            function esUrlSeguraCliente(url) {
                if (!url) return false;
                try {
                    const parsed = new URL(url, window.location.origin);
                    return parsed.protocol === 'https:' || parsed.protocol === 'http:';
                } catch (err) {
                    return false;
                }
            }

            // Función centralizada para abrir el Modal de Ficha / Foto del Equipo (desde tabla o desde mapa)
            function abrirModalFichaDesdeFila(row) {
                if (!row) return;
                const d = row.dataset;
                const fotoWrap  = document.getElementById('fichaClubFotoWrap');
                const fotoImg   = document.getElementById('fichaClubFotoImg');
                const hdrSimple = document.getElementById('fichaClubHeaderSimple');

                if (d.foto) {
                    fotoImg.src = d.foto;
                    fotoImg.alt = d.titulo || 'Equipo';
                    fotoWrap.classList.remove('d-none');
                    hdrSimple.classList.add('d-none');
                } else {
                    fotoImg.src = '';
                    fotoWrap.classList.add('d-none');
                    hdrSimple.classList.remove('d-none');
                }

                const avatarWrap = document.getElementById('fichaClubAvatarWrap');
                avatarWrap.replaceChildren();
                if (d.logo) {
                    const logoEl = document.createElement('img');
                    logoEl.src = d.logo;
                    logoEl.alt = d.titulo || '';
                    logoEl.className = 'club-modal-logo shadow-sm';
                    logoEl.addEventListener('error', function () {
                        const fallback = document.createElement('div');
                        fallback.className = 'club-logo-placeholder bg-white shadow-sm' + ((d.siglas || '').length > 2 ? ' is-siglas' : '');
                        fallback.style.width = '68px';
                        fallback.style.height = '68px';
                        fallback.textContent = d.siglas || 'R';
                        logoEl.replaceWith(fallback);
                    }, { once: true });
                    avatarWrap.appendChild(logoEl);
                } else {
                    const ph = document.createElement('div');
                    ph.className = 'club-logo-placeholder bg-white shadow-sm' + ((d.siglas || '').length > 2 ? ' is-siglas' : '');
                    ph.style.width = '68px';
                    ph.style.height = '68px';
                    ph.textContent = d.siglas || 'R';
                    avatarWrap.appendChild(ph);
                }

                document.getElementById('fichaClubCat').textContent = d.categoria || '';
                document.getElementById('fichaClubTitulo').textContent = d.titulo || '';
                document.getElementById('fichaClubEstado').textContent = d.estadoLabel || '';
                document.getElementById('fichaClubEntrena').textContent = d.entrena || 'Horarios y sede por confirmar.';

                const cWrap = document.getElementById('fichaClubContactos');
                cWrap.replaceChildren();
                const addBtn = (href, cls, iconCls, texto, ext = false) => {
                    if (!href) return;
                    const a = document.createElement('a');
                    a.href = href;
                    a.className = `btn btn-sm ${cls} rounded-pill px-3 fw-semibold`;
                    if (ext) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
                    const i = document.createElement('i');
                    i.className = `bi ${iconCls} me-1`;
                    a.append(i, document.createTextNode(texto));
                    cWrap.appendChild(a);
                };

                if (d.email) addBtn('mailto:' + d.email, 'btn-outline-dark', 'bi-envelope-fill', d.email);
                if (d.telHref) addBtn('tel:' + d.telHref, 'btn-outline-success', 'bi-telephone-fill', d.tel || 'Llamar');
                if (esUrlSeguraCliente(d.fb)) addBtn(d.fb, 'btn-outline-primary', 'bi-facebook', 'Facebook', true);
                if (esUrlSeguraCliente(d.ig)) addBtn(d.ig, 'btn-outline-danger', 'bi-instagram', 'Instagram', true);
                if (esUrlSeguraCliente(d.web)) addBtn(d.web, 'btn-outline-secondary', 'bi-globe2', 'Sitio Web', true);

                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFichaClub')).show();
                }
            }

            const mapEl = document.getElementById('map');
            if (!mapEl || typeof L === 'undefined') return;

            const map = L.map('map').setView([23.6345, -102.5528], 5);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors'
            }).addTo(map);

            const markersLayer = new L.LayerGroup().addTo(map);
            const markersPorIndice = new Map();
            const tableRows = document.querySelectorAll('.club-row');

            const rugbyIcon = L.icon({
                iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
                shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                iconSize: [25, 41],
                iconAnchor: [12, 41],
                popupAnchor: [1, -34],
                shadowSize: [41, 41]
            });

            // Constructor OWASP DOM-Safe de la mini-tarjeta del Pin en Leaflet
            function construirPopupMapaSeguro(row, lat, lng) {
                const d = row.dataset;
                const card = document.createElement('div');
                card.className = 'fmru-popup-card';

                // 1. Cabecera: Escudo/Siglas + Nombre + Estado
                const header = document.createElement('div');
                header.className = 'd-flex align-items-center gap-2 mb-2';

                const crearAvatarSiglas = () => {
                    const ph = document.createElement('div');
                    ph.className = 'club-logo-placeholder bg-white flex-shrink-0' + ((d.siglas || '').length > 2 ? ' is-siglas' : '');
                    ph.textContent = d.siglas || 'R';
                    return ph;
                };

                if (d.logo) {
                    const img = document.createElement('img');
                    img.src = d.logo;
                    img.alt = d.titulo || '';
                    img.className = 'club-logo-img flex-shrink-0';
                    img.addEventListener('error', () => img.replaceWith(crearAvatarSiglas()), { once: true });
                    header.appendChild(img);
                } else {
                    header.appendChild(crearAvatarSiglas());
                }

                const titleBox = document.createElement('div');
                titleBox.className = 'lh-sm';

                const titleEl = document.createElement('div');
                titleEl.className = 'fmru-popup-title';
                titleEl.textContent = d.titulo || '';

                const stateEl = document.createElement('div');
                stateEl.className = 'fmru-popup-state';
                stateEl.textContent = d.estadoLabel || '';

                titleBox.append(titleEl, stateEl);
                header.appendChild(titleBox);
                card.appendChild(header);

                // 2. Categoría
                if (d.categoria) {
                    const badgeCat = document.createElement('span');
                    badgeCat.className = 'badge rounded-pill fmru-popup-cat mb-2';
                    badgeCat.textContent = d.categoria;
                    card.appendChild(badgeCat);
                }

                // 3. Sede y Horarios de Entrenamiento (dato movido desde la tabla)
                const scheduleBox = document.createElement('div');
                scheduleBox.className = 'fmru-popup-schedule mb-2';

                const pinIcon = document.createElement('i');
                pinIcon.className = 'bi bi-geo-alt-fill text-danger me-1';
                pinIcon.setAttribute('aria-hidden', 'true');

                const scheduleText = document.createElement('span');
                scheduleText.textContent = d.entrena ? d.entrena : 'Sede y horarios por confirmar';

                scheduleBox.append(pinIcon, scheduleText);
                card.appendChild(scheduleBox);

                // 3.5 Nombre de Contacto (solo se renderiza si tiene valor registrado)
                const nombreContacto = (d.contacto || '').trim();
                if (nombreContacto !== '') {
                    const contactBox = document.createElement('div');
                    contactBox.className = 'fmru-popup-contact mb-2 d-flex align-items-center gap-1';

                    const personIcon = document.createElement('i');
                    personIcon.className = 'bi bi-person-badge-fill text-success flex-shrink-0';
                    personIcon.setAttribute('aria-hidden', 'true');

                    const contactLabel = document.createElement('span');
                    contactLabel.className = 'text-muted';
                    contactLabel.textContent = 'Contacto:';

                    const contactName = document.createElement('span');
                    contactName.className = 'fw-bold text-dark text-break';
                    contactName.textContent = nombreContacto;

                    contactBox.append(personIcon, contactLabel, contactName);
                    card.appendChild(contactBox);
                }

                // 4. Barra inferior: Contactos rápidos + Cómo llegar + Ver ficha/foto
                const footer = document.createElement('div');
                footer.className = 'd-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 border-top';

                const iconsGroup = document.createElement('div');
                iconsGroup.className = 'd-flex align-items-center gap-2';

                const addIconLink = (href, iconCls, colorCls, label, externo = false) => {
                    if (!href) return;
                    const a = document.createElement('a');
                    a.href = href;
                    a.className = `${colorCls} text-decoration-none fmru-popup-icon`;
                    a.title = label;
                    a.setAttribute('aria-label', label);
                    if (externo) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
                    const i = document.createElement('i');
                    i.className = `bi ${iconCls}`;
                    a.appendChild(i);
                    iconsGroup.appendChild(a);
                };

                if (d.email) addIconLink('mailto:' + d.email, 'bi-envelope-fill', 'text-secondary', d.email);
                if (d.telHref) addIconLink('tel:' + d.telHref, 'bi-telephone-fill', 'text-success', d.tel || 'Teléfono');
                if (esUrlSeguraCliente(d.fb)) addIconLink(d.fb, 'bi-facebook', 'text-primary', 'Facebook', true);
                if (esUrlSeguraCliente(d.ig)) addIconLink(d.ig, 'bi-instagram', 'text-danger', 'Instagram', true);
                if (esUrlSeguraCliente(d.web)) addIconLink(d.web, 'bi-globe2', 'text-dark', 'Sitio Web', true);

                // Enlace directo a Google Maps ("Cómo llegar")
                const gmapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(lat + ',' + lng)}`;
                addIconLink(gmapsUrl, 'bi-sign-turn-right-fill', 'text-success', 'Cómo llegar en Google Maps', true);

                footer.appendChild(iconsGroup);

                const btnFicha = document.createElement('button');
                btnFicha.type = 'button';
                btnFicha.className = 'btn btn-sm fmru-popup-btn rounded-pill px-2 py-1 fw-bold';
                const btnIcon = document.createElement('i');
                btnIcon.className = d.foto ? 'bi bi-camera-fill me-1' : 'bi bi-info-circle me-1';
                btnFicha.append(btnIcon, document.createTextNode(d.foto ? 'Ver foto' : 'Ver ficha'));
                btnFicha.addEventListener('click', function () {
                    abrirModalFichaDesdeFila(row);
                });

                footer.appendChild(btnFicha);
                card.appendChild(footer);

                return card;
            }

            // Delegación de eventos en la tabla: abrir ficha o enfocar club en el mapa
            document.getElementById('clubsTableBody')?.addEventListener('click', function (e) {
                const btnFicha = e.target.closest('.js-ver-ficha-club');
                if (btnFicha) {
                    abrirModalFichaDesdeFila(btnFicha.closest('.club-row'));
                    return;
                }

                const btnMapa = e.target.closest('.js-enfocar-mapa');
                if (btnMapa) {
                    const row = btnMapa.closest('.club-row');
                    if (!row) return;
                    const idx = row.getAttribute('data-club-idx');
                    const marker = markersPorIndice.get(idx);
                    const lat = parseFloat(row.getAttribute('data-lat'));
                    const lng = parseFloat(row.getAttribute('data-lng'));

                    if (marker && !isNaN(lat) && !isNaN(lng)) {
                        const yMapa = mapEl.getBoundingClientRect().top + window.scrollY - 95;
                        window.scrollTo({ top: yMapa, behavior: 'smooth' });
                        map.flyTo([lat, lng], 14, { duration: 0.75 });
                        setTimeout(() => marker.openPopup(), 450);
                    }
                }
            });

            const searchInput = document.getElementById('searchInput');
            const stateFilter = document.getElementById('stateFilter');
            const noResultsMsg = document.getElementById('noResultsMsg');
            const btnLoadMore = document.getElementById('btnLoadMore');
            const btnResetFilters = document.getElementById('btnResetFilters');
            const loadMoreContainer = document.getElementById('loadMoreContainer');

            const inicialLimit = 4;
            const increment = 4;
            let visibleLimit = inicialLimit;
            let isShowingAll = false;

            function updateMapAndUI(matchCount, shouldRefitMap = true) {
                if (shouldRefitMap) {
                    markersLayer.clearLayers();
                    markersPorIndice.clear();
                    const bounds = [];

                    tableRows.forEach(row => {
                        if (row.classList.contains('match-filter')) {
                            const lat = parseFloat(row.getAttribute('data-lat'));
                            const lng = parseFloat(row.getAttribute('data-lng'));
                            const idx = row.getAttribute('data-club-idx');

                            if (!isNaN(lat) && !isNaN(lng)) {
                                const popupNode = construirPopupMapaSeguro(row, lat, lng);
                                const marker = L.marker([lat, lng], { icon: rugbyIcon }).bindPopup(popupNode, {
                                    className: 'fmru-map-popup',
                                    maxWidth: 300,
                                    minWidth: 255
                                });
                                markersLayer.addLayer(marker);
                                if (idx !== null) {
                                    markersPorIndice.set(idx, marker);
                                }
                                bounds.push([lat, lng]);
                            }
                        }
                    });

                    if (bounds.length > 0) {
                        map.fitBounds(bounds, { padding: [50, 50], maxZoom: 11 });
                    } else {
                        map.setView([23.6345, -102.5528], 5);
                    }
                }

                if (matchCount === 0) {
                    noResultsMsg.classList.remove('d-none');
                    loadMoreContainer.classList.add('d-none');
                } else {
                    noResultsMsg.classList.add('d-none');

                    if (searchInput.value.trim() !== '' || stateFilter.value !== 'all') {
                        loadMoreContainer.classList.add('d-none');
                    } else {
                        loadMoreContainer.classList.remove('d-none');

                        if (visibleLimit >= matchCount || isShowingAll) {
                            btnLoadMore.innerHTML = 'Mostrar menos <i class="bi bi-arrow-up-short" aria-hidden="true"></i>';
                            isShowingAll = true;
                        } else {
                            btnLoadMore.innerHTML = 'Cargar más equipos <i class="bi bi-arrow-down-short" aria-hidden="true"></i>';
                            isShowingAll = false;
                        }
                    }
                }
            }

            function filterTable(shouldRefitMap = true) {
                const searchTerm = searchInput.value.toLowerCase().trim();
                const selectedState = stateFilter.value.toLowerCase();
                let matchCount = 0;
                let visibleCount = 0;

                tableRows.forEach(row => {
                    const rowName = row.getAttribute('data-nombre') || '';
                    const rowState = row.getAttribute('data-estado') || '';

                    const matchesSearch = searchTerm === '' || rowName.includes(searchTerm) || rowState.includes(searchTerm);
                    const matchesState = selectedState === 'all' || rowState === selectedState;

                    if (matchesSearch && matchesState) {
                        matchCount++;
                        row.classList.add('match-filter');

                        if (searchTerm !== '' || selectedState !== 'all' || isShowingAll) {
                            row.classList.remove('d-none');
                        } else if (visibleCount < visibleLimit) {
                            row.classList.remove('d-none');
                            visibleCount++;
                        } else {
                            row.classList.add('d-none');
                        }
                    } else {
                        row.classList.remove('match-filter');
                        row.classList.add('d-none');
                    }
                });

                updateMapAndUI(matchCount, shouldRefitMap);
            }

            window.resetFilters = function () {
                searchInput.value = '';
                stateFilter.value = 'all';
                visibleLimit = inicialLimit;
                isShowingAll = false;
                filterTable(true);
            };

            if (btnResetFilters) {
                btnResetFilters.addEventListener('click', window.resetFilters);
            }

            filterTable(true);

            if (searchInput && stateFilter) {
                searchInput.addEventListener('input', () => filterTable(true));
                stateFilter.addEventListener('change', () => filterTable(true));
            }

            if (btnLoadMore) {
                btnLoadMore.addEventListener('click', function (e) {
                    e.preventDefault();

                    if (isShowingAll) {
                        visibleLimit = inicialLimit;
                        isShowingAll = false;
                        // Conserva el zoom/popup abierto en el mapa al paginar la tabla
                        filterTable(false);

                        const tableHeaderOffset = document.getElementById('directorio-section').getBoundingClientRect().top + window.scrollY - 100;
                        window.scrollTo({ top: tableHeaderOffset, behavior: 'smooth' });
                    } else {
                        visibleLimit += increment;
                        filterTable(false);
                    }
                });
            }

            // Prueba
           // Gestión segura de Iframes SportsPlus (Calendario y Standings) — CSP & OWASP Safe
            const viewportsSp   = document.querySelectorAll('.js-sp-viewport');
            const btnToggleAlto = document.getElementById('btnToggleAltoSp');
            const btnVerFull    = document.getElementById('btnVerCompletoSp');
            const lblVerFull    = document.getElementById('lblVerCompletoSp');

            function ocultarLoaderIframe(frame) {
                const loader = frame.closest('.js-sp-viewport')?.querySelector('.js-sp-loader');
                if (loader) loader.classList.add('d-none');
            }

            document.querySelectorAll('iframe.js-sp-iframe').forEach(function (frame) {
                frame.addEventListener('load', function () {
                    if (frame.getAttribute('src') === 'about:blank') return;
                    ocultarLoaderIframe(frame);
                });
                if (frame.getAttribute('src') !== 'about:blank') {
                    setTimeout(() => ocultarLoaderIframe(frame), 4500);
                }
            });

            // Sincronizar carga diferida de Standings y botón inferior al cambiar de pestaña
            document.querySelectorAll('#eventTab button[data-bs-toggle="tab"]').forEach(function (tabBtn) {
                tabBtn.addEventListener('shown.bs.tab', function () {
                    const targetSel = this.getAttribute('data-bs-target');
                    const pane  = targetSel ? document.querySelector(targetSel) : null;
                    const frame = pane?.querySelector('iframe.js-sp-iframe');

                    if (frame) {
                        const pendingUrl = frame.getAttribute('data-src');
                        if (pendingUrl && frame.getAttribute('src') === 'about:blank') {
                            try {
                                const parsed = new URL(pendingUrl);
                                if (parsed.protocol === 'https:' && parsed.hostname === 'fmru.playsports.plus') {
                                    frame.setAttribute('src', parsed.href);
                                    frame.removeAttribute('data-src');
                                    setTimeout(() => ocultarLoaderIframe(frame), 4500);
                                }
                            } catch (err) {}
                        }
                    }

                    const fullUrl  = this.getAttribute('data-full-url') || '';
                    const btnLabel = this.getAttribute('data-btn-label') || 'VER EN PANTALLA COMPLETA';

                    if (btnVerFull && lblVerFull) {
                        if (fullUrl !== '') {
                            try {
                                const parsed = new URL(fullUrl);
                                if (parsed.protocol === 'https:' && parsed.hostname === 'fmru.playsports.plus') {
                                    btnVerFull.href = parsed.href;
                                    lblVerFull.textContent = btnLabel;
                                    btnVerFull.classList.remove('d-none');
                                }
                            } catch (err) {}
                        } else {
                            btnVerFull.classList.add('d-none');
                        }
                    }
                });
            });

            // Alternar altura cómoda (820px <-> 1160px) si el calendario o standings es extenso
            if (btnToggleAlto && viewportsSp.length > 0) {
                btnToggleAlto.addEventListener('click', function () {
                    const expandido = !viewportsSp[0].classList.contains('is-expanded');
                    viewportsSp.forEach(vp => vp.classList.toggle('is-expanded', expandido));

                    const spanTxt = this.querySelector('span');
                    const iconEl  = this.querySelector('i');
                    if (spanTxt) {
                        spanTxt.textContent = expandido ? 'Reducir altura del visor' : 'Ampliar altura del visor';
                    }
                    if (iconEl) {
                        iconEl.className = expandido ? 'bi bi-arrows-angle-contract me-1' : 'bi bi-arrows-angle-expand me-1';
                    }
                });
            }
        });
    </script> -->

</body> 
</html>