<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - HISTORIA Y PRESIDENCIA
 * Arquitectura Segura - OWASP Compliance & Bootstrap 5.3
 */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

require_once __DIR__ . '/admin/config/db.php';
global $db;

$settings = $db->getAllSettings();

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

$hitos = array_key_exists('hist_hitos', $settings)
    ? (json_decode($settings['hist_hitos'], true) ?: [])
    : $default_hitos;

$presidentes = array_key_exists('hist_presidentes', $settings)
    ? (json_decode($settings['hist_presidentes'], true) ?: [])
    : $default_presidentes;

$hero_candidata = $settings['hist_hero_img'] ?? 'assets/img/banner/03_historia_federacion.jpg';
$hero_img = (function_exists('es_ruta_imagen_local') && es_ruta_imagen_local($hero_candidata))
    ? $hero_candidata
    : 'assets/img/banner/03_historia_federacion.jpg';

$hero_badge  = trim((string)($settings['hist_hero_badge'] ?? 'Rugby'));
$hero_titulo = $settings['hist_hero_titulo'] ?? 'Nuestra Historia';
$hero_sub    = trim((string)($settings['hist_hero_sub'] ?? 'El legado del Rugby en México.'));

$intro_default = '<p>La Federación es la autoridad máxima del Rugby en la República Mexicana y está reconocida por la World Rugby (WR), la Confederación Deportiva Mexicana, A.C. (CODEME), y el Comité Olímpico Mexicano, A.C. (COM). Esta FMRU es un equipo de entusiastas voluntarios comprometidos en asegurar que nuestro deporte sea jugado por todos, a todos los niveles y por toda la República Mexicana.</p>';
$intro_raw = $settings['hist_intro'] ?? $intro_default;

$page_title = 'Nuestra Historia';

include __DIR__ . '/includes/head.php';
include __DIR__ . '/includes/navbar.php';
?>

    <!-- BANNER HERO DINÁMICO -->
    <header class="position-relative" style="background-color: var(--verde-oscuro); background-image: url('<?= e($hero_img) ?>'); background-size: cover; background-position: center; min-height: 60vh; display: flex; align-items: center;">
        <div class="position-absolute top-0 start-0 w-100 h-100" style="background: rgba(0,0,0,0.35);"></div>
        <div class="container position-relative z-2">
            <div class="row justify-content-center">
                <div class="col-lg-8 text-center">
                    <div class="glass-panel text-white shadow-lg">
                        <?php if ($hero_badge !== ''): ?>
                            <span class="badge bg-success mb-3 px-3 py-2 fw-bold text-uppercase" style="letter-spacing: 2px;">
                                <?= e($hero_badge) ?>
                            </span>
                        <?php endif; ?>
                        <h1 class="display-3 fw-bold text-uppercase mb-3 text-shadow"><?= e($hero_titulo) ?></h1>
                        <?php if ($hero_sub !== ''): ?>
                            <p class="lead mb-0 fw-semibold opacity-75"><?= e($hero_sub) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="container my-5">

        <!-- SECCIÓN: HISTORIA Y LÍNEA DEL TIEMPO -->
        <section class="mb-5 pb-4">
            <div class="row">
                <div class="col-lg-12">
                    <h2 class="page-title"><?= e($settings['hist_intro_titulo'] ?? 'Historia de la FMRU') ?></h2>
                    <div class="lead mb-5 text-muted" style="line-height: 1.8;">
                        <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($intro_raw) : $intro_raw ?>
                    </div>

                    <?php if (!empty($hitos)): ?>
                    <div class="timeline">
                        <?php foreach ($hitos as $hito): ?>
                        <div class="timeline-item">
                            <div class="timeline-content">
                                <h3 class="h4 fw-bold mb-2 d-flex flex-wrap align-items-baseline gap-2" style="color: var(--verde-principal);">
                                    <span><?= e($hito['ano'] ?? '') ?></span>
                                    <?php if (!empty($hito['titulo'])): ?>
                                        <span class="fs-5 text-dark">- <?= e($hito['titulo']) ?></span>
                                    <?php endif; ?>
                                </h3>
                                <p class="mb-0 text-muted"><?= e($hito['desc'] ?? '') ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- SECCIÓN: PRESIDENCIA -->
        <?php if (!empty($presidentes)): ?>
        <section class="mb-5 pt-4 border-top">
            <div class="row">
                <div class="col-12 text-center mb-5">
                    <h2 class="page-title mx-auto"><?= e($settings['hist_pres_titulo'] ?? 'Presidencia') ?></h2>
                    <?php $pres_sub = trim((string)($settings['hist_pres_sub'] ?? 'Es un honor para nosotros presentarles a los presidentes que han liderado el Rugby en México.')); ?>
                    <?php if ($pres_sub !== ''): ?>
                        <p class="text-muted mt-2"><?= e($pres_sub) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row g-4">
                <?php foreach ($presidentes as $presidente): ?>
                <div class="col-md-4 col-sm-6">
                    <div class="president-card">
                        <div class="president-year"><?= e($presidente['periodo'] ?? '') ?></div>
                        <h3 class="president-name"><?= e($presidente['nombre'] ?? '') ?></h3>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>