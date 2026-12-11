<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - PERFIL INDIVIDUAL DE CLUB / EQUIPO
 * Arquitectura Segura - OWASP Compliance & Bootstrap 5.3
 */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

require_once __DIR__ . '/admin/config/db.php';
global $db;

if (!function_exists('e')) {
    function e($string): string {
        return htmlspecialchars((string)$string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

function es_url_externa_segura_equipo(?string $url): bool {
    $url = trim((string)$url);
    if ($url === '' || $url === '#') {
        return false;
    }
    $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return filter_var($url, FILTER_VALIDATE_URL) !== false && in_array($esquema, ['https', 'http'], true);
}

/**
 * Lista blanca estricta OWASP: autoriza únicamente rutas HTTPS de fmru.playsports.plus.
 */
function validar_url_sportsplus_equipo(?string $url_raw): string {
    $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim((string)$url_raw)) ?? '';
    if ($url === '') {
        return '';
    }
    if (preg_match('/^\d{3,10}$/', $url) === 1) {
        $url = 'https://fmru.playsports.plus/team/' . $url;
    } elseif (preg_match('/^fmru\.playsports\.plus(\/|$)/i', $url) === 1) {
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

    if (
        $esquema !== 'https' ||
        $host !== 'fmru.playsports.plus' ||
        filter_var($url, FILTER_VALIDATE_URL) === false ||
        str_contains($path, '..') ||
        preg_match('#^/[a-zA-Z0-9_\-\/\.]*$#', $path) !== 1 ||
        ($query !== '' && preg_match('/^[a-zA-Z0-9_\-&=%\.\+,:\/]+$/', $query) !== 1)
    ) {
        return '';
    }

    return $url;
}

// Validación estricta del parámetro ID (OWASP Anti-SQLi / Anti-IDOR)
$id_club = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$club = null;
$recorte_sp = 'crop-both';

if ($id_club > 0) {
    try {
        $candidato = method_exists($db, 'getClubPublicoById')
            ? $db->getClubPublicoById($id_club)
            : $db->getClubById($id_club);

        if ($candidato && (int)($candidato['activo'] ?? 0) === 1) {
            $club = $candidato;
        }

        $settings = $db->getAllSettings();
        $modos_validos = ['crop-both', 'crop-none', 'crop-nav'];
        $recorte_bd = (string)($settings['home_sp_recorte'] ?? 'crop-both');
        $recorte_sp = in_array($recorte_bd, $modos_validos, true) ? $recorte_bd : 'crop-both';
    } catch (Throwable $e) {
        error_log('Error cargando equipo.php: ' . $e->getMessage());
    }
}

if (!$club) {
    http_response_code(404);
    $page_title = 'Equipo no encontrado';
    include __DIR__ . '/includes/head.php';
    include __DIR__ . '/includes/navbar.php';
    ?>
    <main class="container my-5 py-5 text-center">
        <div class="col-lg-6 mx-auto bg-white p-5 rounded-4 shadow-sm border">
            <i class="bi bi-shield-exclamation display-2 text-secondary d-block mb-3" aria-hidden="true"></i>
            <h1 class="h3 fw-bold text-dark mb-2">Club o equipo no disponible</h1>
            <p class="text-muted mb-4">El perfil que buscas no existe o fue desactivado temporalmente del directorio oficial.</p>
            <a href="index.php#directorio-section" class="btn btn-rojo rounded-pill px-4 py-2 fw-bold">
                <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Volver al Directorio de Clubes
            </a>
        </div>
    </main>
    <?php
    include __DIR__ . '/includes/footer.php';
    echo '</body></html>';
    exit;
}

// Preparación segura de variables de vista
$nombre_club  = trim((string)$club['nombre']);
$siglas_raw   = trim((string)($club['nombre_corto'] ?? ''));
$texto_avatar = $siglas_raw !== ''
    ? mb_strtoupper(mb_substr($siglas_raw, 0, 4, 'UTF-8'), 'UTF-8')
    : mb_strtoupper(mb_substr($nombre_club, 0, 1, 'UTF-8'), 'UTF-8');

$logo_club     = trim((string)($club['logo_url'] ?? ''));
$foto_club     = trim((string)($club['foto_equipo_url'] ?? ''));
$categoria     = trim((string)($club['categoria'] ?? ''));
$grupo_edad    = trim((string)($club['grupo_edad'] ?? ''));
$rama          = trim((string)($club['rama'] ?? ''));
$estado_club   = trim((string)($club['estado'] ?? ''));
$entrenamiento = trim((string)($club['entrenamiento'] ?? ''));
$contacto_nom  = trim((string)($club['contacto_nombre'] ?? ''));

$email_club = filter_var((string)($club['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '';
$tel_club   = trim((string)($club['telefono'] ?? ''));
$tel_href   = preg_replace('/[^0-9+]/', '', $tel_club) ?? '';

$fb_url  = es_url_externa_segura_equipo($club['facebook'] ?? '') ? trim((string)$club['facebook']) : '';
$ig_url  = es_url_externa_segura_equipo($club['instagram'] ?? '') ? trim((string)$club['instagram']) : '';

// Distinguir si sitio_web contiene URL de SportsPlus (para Iframe) o un sitio externo común
$raw_sitio_web   = trim((string)($club['sitio_web'] ?? ''));
$url_sp_base     = validar_url_sportsplus_equipo($raw_sitio_web);
$url_web_externa = ($url_sp_base === '' && es_url_externa_segura_equipo($raw_sitio_web)) ? $raw_sitio_web : '';

// Si es ruta /team/{ID}, habilitar las 3 pestañas específicas del equipo con nombres diferenciados
$pestanas_sp = [];
if ($url_sp_base !== '') {
    if (preg_match('#^https://fmru\.playsports\.plus/team/(\d{1,10})(?:/.*)?$#i', $url_sp_base, $m_team)) {
        $sp_id = $m_team[1];
        $pestanas_sp = [
            [
                'id'     => 'sp-perfil',
                'titulo' => 'Perfil y Plantel',
                'icono'  => 'bi-people-fill',
                'url'    => "https://fmru.playsports.plus/team/{$sp_id}",
                'boton'  => 'VER PERFIL DEL EQUIPO EN PANTALLA COMPLETA'
            ],
            [
                'id'     => 'sp-agenda',
                'titulo' => 'Agenda del Equipo',
                'icono'  => 'bi-calendar2-week',
                'url'    => "https://fmru.playsports.plus/team/{$sp_id}/schedule-list",
                'boton'  => 'VER AGENDA DEL EQUIPO EN PANTALLA COMPLETA'
            ],
            [
                'id'     => 'sp-marcadores',
                'titulo' => 'Marcadores del Equipo',
                'icono'  => 'bi-clipboard-data',
                'url'    => "https://fmru.playsports.plus/team/{$sp_id}/results",
                'boton'  => 'VER MARCADORES DEL EQUIPO EN PANTALLA COMPLETA'
            ]
        ];
    } else {
        $pestanas_sp = [
            [
                'id'     => 'sp-perfil',
                'titulo' => 'Información Deportiva Oficial',
                'icono'  => 'bi-window-stack',
                'url'    => $url_sp_base,
                'boton'  => 'ABRIR INFORMACIÓN DEPORTIVA EN PANTALLA COMPLETA'
            ]
        ];
    }
}

$lat_num   = ($club['lat'] !== null && $club['lat'] !== '' && is_numeric($club['lat'])) ? (float)$club['lat'] : null;
$lng_num   = ($club['lng'] !== null && $club['lng'] !== '' && is_numeric($club['lng'])) ? (float)$club['lng'] : null;
$tiene_gps = ($lat_num !== null && $lng_num !== null);
$gmaps_url = $tiene_gps
    ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($lat_num . ',' . $lng_num)
    : '';

$page_title = $nombre_club;

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

    <!-- CABECERA INSTITUCIONAL DEL CLUB -->
    <section class="equipo-hero-header text-white py-4 py-lg-5">
        <div class="container">
            <div class="mb-3">
                <a href="index.php#directorio-section" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Directorio de Clubes
                </a>
            </div>

            <div class="d-flex flex-column flex-md-row align-items-center gap-4 text-center text-md-start">
                <div class="equipo-hero-logo-wrap flex-shrink-0 shadow">
                    <?php if ($logo_club !== ''): ?>
                        <img src="<?= e($logo_club) ?>"
                             alt="Escudo de <?= e($nombre_club) ?>"
                             class="equipo-hero-logo-img"
                             id="heroClubLogoImg"
                             data-siglas="<?= e($texto_avatar) ?>">
                    <?php else: ?>
                        <div class="equipo-hero-siglas"><?= e($texto_avatar) ?></div>
                    <?php endif; ?>
                </div>

                <div class="flex-grow-1">
                    <div class="d-flex flex-wrap justify-content-center justify-content-md-start align-items-center gap-2 mb-2">
                        <span class="badge rounded-pill px-3 py-1 fw-bold text-uppercase" style="background-color: var(--verde-claro); color: #0b2e19;">
                            <i class="bi bi-geo-alt-fill me-1" aria-hidden="true"></i><?= e($estado_club) ?>
                        </span>
                        <?php if ($siglas_raw !== ''): ?>
                            <span class="badge rounded-pill bg-dark bg-opacity-50 border border-light border-opacity-25 px-3 py-1 fw-bold">
                                <?= e($siglas_raw) ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($categoria !== ''): ?>
                            <span class="badge rounded-pill bg-white text-dark px-3 py-1 fw-bold">
                                <?= e($categoria) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <h1 class="display-5 fw-bold text-uppercase mb-1"><?= e($nombre_club) ?></h1>
                    <p class="mb-0 text-white-50 fw-semibold">
                        Club Afiliado a la Federación Mexicana de Rugby
                        <?php if ($grupo_edad !== '' && $rama !== ''): ?>
                            · <?= e($grupo_edad) ?> (<?= e($rama) ?>)
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- FICHA DE DATOS REGISTRADOS + FOTO DEL EQUIPO + MAPA GPS -->
    <main class="container my-5">
        <div class="row g-4 mb-5">
            <!-- Columna Izquierda: Datos Oficiales y Contacto -->
            <div class="<?= ($foto_club !== '' || $tiene_gps) ? 'col-lg-5' : 'col-lg-12' ?>">
                <div class="card border-0 shadow-sm rounded-4 h-100 equipo-info-card">
                    <div class="card-body p-4 d-flex flex-column">
                        <h2 class="h5 fw-bold text-uppercase mb-4 pb-2 border-bottom" style="color: var(--verde-principal);">
                            <i class="bi bi-shield-check me-2" aria-hidden="true"></i>Ficha Oficial del Club
                        </h2>

                        <div class="mb-3">
                            <div class="small text-uppercase fw-bold text-muted mb-1">Sede y Horarios de Entrenamiento</div>
                            <div class="p-3 bg-light rounded-3 border fw-semibold text-dark small">
                                <i class="bi bi-geo-alt-fill text-danger me-2" aria-hidden="true"></i>
                                <?= $entrenamiento !== '' ? e($entrenamiento) : 'Sede y horarios por confirmar con el club.' ?>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <div class="small text-muted fw-bold text-uppercase" style="font-size: 0.72rem;">Grupo de Edad</div>
                                    <div class="fw-bold text-dark"><?= e($grupo_edad !== '' ? $grupo_edad : 'General') ?></div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <div class="small text-muted fw-bold text-uppercase" style="font-size: 0.72rem;">División / Rama</div>
                                    <div class="fw-bold text-dark"><?= e($rama !== '' ? $rama : $categoria) ?></div>
                                </div>
                            </div>
                        </div>

                        <?php if ($contacto_nom !== ''): ?>
                            <div class="mb-3">
                                <div class="small text-uppercase fw-bold text-muted mb-1">Responsable / Contacto</div>
                                <div class="fw-bold text-dark">
                                    <i class="bi bi-person-badge-fill text-success me-2" aria-hidden="true"></i><?= e($contacto_nom) ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($email_club !== '' || $tel_href !== '' || $fb_url !== '' || $ig_url !== '' || $url_web_externa !== ''): ?>
                            <div class="mt-auto pt-3 border-top">
                                <div class="small text-uppercase fw-bold text-muted mb-2">Canales de Contacto</div>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if ($email_club !== ''): ?>
                                        <a href="mailto:<?= e($email_club) ?>" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold">
                                            <i class="bi bi-envelope-fill me-1" aria-hidden="true"></i><?= e($email_club) ?>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($tel_href !== ''): ?>
                                        <a href="tel:<?= e($tel_href) ?>" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold">
                                            <i class="bi bi-telephone-fill me-1" aria-hidden="true"></i><?= e($tel_club) ?>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($fb_url !== ''): ?>
                                        <a href="<?= e($fb_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                                            <i class="bi bi-facebook me-1" aria-hidden="true"></i>Facebook
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($ig_url !== ''): ?>
                                        <a href="<?= e($ig_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold">
                                            <i class="bi bi-instagram me-1" aria-hidden="true"></i>Instagram
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($url_web_externa !== ''): ?>
                                        <a href="<?= e($url_web_externa) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold">
                                            <i class="bi bi-globe2 me-1" aria-hidden="true"></i>Sitio Web
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Columna Derecha: Fotografía del Plantel y/o Mapa GPS -->
            <?php if ($foto_club !== '' || $tiene_gps): ?>
            <div class="col-lg-7">
                <div class="row g-4 h-100">
                    <?php if ($foto_club !== ''): ?>
                    <div class="col-12">
                        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                            <div class="position-relative equipo-foto-showcase bg-dark">
                                <img src="<?= e($foto_club) ?>"
                                     alt="Plantel de <?= e($nombre_club) ?>"
                                     class="w-100 h-100 object-fit-cover">
                                <button type="button"
                                        class="btn btn-sm btn-dark bg-opacity-75 position-absolute bottom-0 end-0 m-3 rounded-pill px-3 fw-semibold"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalFotoCompletaEquipo">
                                    <i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i>Ver foto completa
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($tiene_gps): ?>
                    <div class="col-12">
                        <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                            <div class="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span class="fw-bold text-dark small text-uppercase">
                                    <i class="bi bi-pin-map-fill text-danger me-2" aria-hidden="true"></i>Ubicación del Campo
                                </span>
                                <a href="<?= e($gmaps_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-bold">
                                    <i class="bi bi-sign-turn-right-fill me-1" aria-hidden="true"></i>Cómo llegar en Google Maps
                                </a>
                            </div>
                            <div id="equipoMiniMap"
                                 data-lat="<?= e((string)$lat_num) ?>"
                                 data-lng="<?= e((string)$lng_num) ?>"
                                 data-nombre="<?= e($nombre_club) ?>"
                                 style="height: <?= $foto_club !== '' ? '230px' : '340px' ?>; width: 100%;"></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- SECCIÓN IFRAME SPORTSPLUS DEL EQUIPO (SI TIENE URL VINCULADA) -->
        <?php if (!empty($pestanas_sp)): ?>
        <section class="mb-5" id="actividad-deportiva-equipo">
            <h2 class="section-title-main">Actividad Deportiva — <?= e($nombre_club) ?></h2>

            <div class="events-container">
                <ul class="nav nav-fill events-nav-tabs" id="equipoSpTab" role="tablist">
                    <?php foreach ($pestanas_sp as $idx => $tab): ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?= $idx === 0 ? 'active' : '' ?> w-100"
                                    id="<?= e($tab['id']) ?>-tab"
                                    data-bs-toggle="tab"
                                    data-bs-target="#<?= e($tab['id']) ?>"
                                    data-full-url="<?= e($tab['url']) ?>"
                                    data-btn-label="<?= e($tab['boton']) ?>"
                                    type="button"
                                    role="tab"
                                    aria-controls="<?= e($tab['id']) ?>"
                                    aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>">
                                <i class="bi <?= e($tab['icono']) ?> me-2" aria-hidden="true"></i><?= e($tab['titulo']) ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="tab-content" id="equipoSpTabContent">
                    <?php foreach ($pestanas_sp as $idx => $tab): ?>
                        <div class="tab-pane fade <?= $idx === 0 ? 'show active' : '' ?>"
                             id="<?= e($tab['id']) ?>"
                             role="tabpanel"
                             aria-labelledby="<?= e($tab['id']) ?>-tab">
                            <div class="sp-iframe-viewport <?= e($recorte_sp) ?> js-sp-viewport">
                                <div class="sp-iframe-loader js-sp-loader">
                                    <div class="spinner-border text-danger mb-2" role="status" aria-hidden="true"></div>
                                    <div class="small fw-bold text-secondary">Cargando <?= e(mb_strtolower($tab['titulo'], 'UTF-8')) ?>...</div>
                                </div>
                                <?php if ($idx === 0): ?>
                                    <iframe src="<?= e($tab['url']) ?>"
                                            title="<?= e($tab['titulo'] . ' — ' . $nombre_club) ?>"
                                            class="sp-iframe-element js-sp-iframe"
                                            sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox"
                                            referrerpolicy="strict-origin-when-cross-origin">
                                    </iframe>
                                <?php else: ?>
                                    <iframe data-src="<?= e($tab['url']) ?>"
                                            src="about:blank"
                                            title="<?= e($tab['titulo'] . ' — ' . $nombre_club) ?>"
                                            class="sp-iframe-element js-sp-iframe"
                                            sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox"
                                            referrerpolicy="strict-origin-when-cross-origin">
                                    </iframe>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="bg-dark px-3 py-2 border-top border-secondary d-flex justify-content-end">
                    <button type="button" id="btnToggleAltoEquipoSp" class="btn btn-sm btn-outline-light rounded-pill px-3 py-1 small">
                        <i class="bi bi-arrows-angle-expand me-1" aria-hidden="true"></i>
                        <span>Ampliar altura del visor</span>
                    </button>
                </div>

                <a href="<?= e($pestanas_sp[0]['url']) ?>"
                   id="btnVerCompletoEquipoSp"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn btn-view-all-events d-block py-3 w-100 text-decoration-none text-center">
                    <span id="lblVerCompletoEquipoSp"><?= e($pestanas_sp[0]['boton']) ?></span>
                    <i class="bi bi-box-arrow-up-right ms-2" aria-hidden="true"></i>
                </a>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <?php if ($foto_club !== ''): ?>
    <!-- MODAL PARA VER FOTOGRAFÍA COMPLETA DEL PLANTEL SIN RECORTE -->
    <div class="modal fade" id="modalFotoCompletaEquipo" tabindex="-1" aria-label="Fotografía del equipo <?= e($nombre_club) ?>" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content bg-dark border-0 rounded-4 overflow-hidden">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title text-white fw-bold"><?= e($nombre_club) ?></h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3 text-center">
                    <img src="<?= e($foto_club) ?>" alt="Plantel de <?= e($nombre_club) ?>" class="img-fluid rounded-3" style="max-height: 82vh;">
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/includes/footer.php'; ?>

    <?php if ($tiene_gps): ?>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const currentYearEl = document.getElementById('currentYear');
            if (currentYearEl) {
                currentYearEl.textContent = new Date().getFullYear();
            }

            // Respaldo CSP-Safe si el escudo del header falla al cargar
            const heroLogo = document.getElementById('heroClubLogoImg');
            if (heroLogo) {
                const usarSiglasHero = function () {
                    const div = document.createElement('div');
                    div.className = 'equipo-hero-siglas';
                    div.textContent = heroLogo.getAttribute('data-siglas') || 'R';
                    heroLogo.replaceWith(div);
                };
                if (heroLogo.complete && heroLogo.naturalWidth === 0) usarSiglasHero();
                else heroLogo.addEventListener('error', usarSiglasHero, { once: true });
            }

            // Inicializar minimapa GPS si el club cuenta con coordenadas
            const mapBox = document.getElementById('equipoMiniMap');
            if (mapBox && typeof L !== 'undefined') {
                const lat = parseFloat(mapBox.getAttribute('data-lat'));
                const lng = parseFloat(mapBox.getAttribute('data-lng'));
                const nom = mapBox.getAttribute('data-nombre') || '';

                if (!isNaN(lat) && !isNaN(lng)) {
                    const miniMap = L.map('equipoMiniMap').setView([lat, lng], 14);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        attribution: '© OpenStreetMap contributors'
                    }).addTo(miniMap);

                    const rugbyIcon = L.icon({
                        iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
                        shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                        iconSize: [25, 41],
                        iconAnchor: [12, 41],
                        popupAnchor: [1, -34],
                        shadowSize: [41, 41]
                    });

                    const strongNode = document.createElement('strong');
                    strongNode.textContent = nom;
                    L.marker([lat, lng], { icon: rugbyIcon }).addTo(miniMap).bindPopup(strongNode).openPopup();
                }
            }

            // Controlador seguro de pestañas e Iframes de SportsPlus
            const viewports   = document.querySelectorAll('.js-sp-viewport');
            const btnExpandir = document.getElementById('btnToggleAltoEquipoSp');
            const btnFull     = document.getElementById('btnVerCompletoEquipoSp');
            const lblFull     = document.getElementById('lblVerCompletoEquipoSp');

            function ocultarLoader(frame) {
                const loader = frame.closest('.js-sp-viewport')?.querySelector('.js-sp-loader');
                if (loader) loader.classList.add('d-none');
            }

            document.querySelectorAll('iframe.js-sp-iframe').forEach(function (frame) {
                frame.addEventListener('load', function () {
                    if (frame.getAttribute('src') === 'about:blank') return;
                    ocultarLoader(frame);
                });
                if (frame.getAttribute('src') !== 'about:blank') {
                    setTimeout(() => ocultarLoader(frame), 4500);
                }
            });

            document.querySelectorAll('#equipoSpTab button[data-bs-toggle="tab"]').forEach(function (tabBtn) {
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
                                    setTimeout(() => ocultarLoader(frame), 4500);
                                }
                            } catch (err) {}
                        }
                    }

                    const fullUrl  = this.getAttribute('data-full-url') || '';
                    const btnLabel = this.getAttribute('data-btn-label') || 'VER EN PANTALLA COMPLETA';
                    if (btnFull && lblFull && fullUrl !== '') {
                        try {
                            const parsed = new URL(fullUrl);
                            if (parsed.protocol === 'https:' && parsed.hostname === 'fmru.playsports.plus') {
                                btnFull.href = parsed.href;
                                lblFull.textContent = btnLabel;
                            }
                        } catch (err) {}
                    }
                });
            });

            if (btnExpandir && viewports.length > 0) {
                btnExpandir.addEventListener('click', function () {
                    const expandido = !viewports[0].classList.contains('is-expanded');
                    viewports.forEach(vp => vp.classList.toggle('is-expanded', expandido));

                    const spanTxt = this.querySelector('span');
                    const iconEl  = this.querySelector('i');
                    if (spanTxt) spanTxt.textContent = expandido ? 'Reducir altura del visor' : 'Ampliar altura del visor';
                    if (iconEl) iconEl.className = expandido ? 'bi bi-arrows-angle-contract me-1' : 'bi bi-arrows-angle-expand me-1';
                });
            }
        });
    </script>
</body>
</html>