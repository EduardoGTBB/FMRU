<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - MESA DIRECTIVA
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

$mesa_directiva = array_key_exists('dir_integrantes', $settings)
    ? (json_decode($settings['dir_integrantes'], true) ?: [])
    : $default_directiva;

$asamblea_items = array_key_exists('dir_asamblea_items', $settings)
    ? (json_decode($settings['dir_asamblea_items'], true) ?: [])
    : $default_asamblea;

$hero_candidata = $settings['dir_hero_img'] ?? 'assets/img/banner/04_mesa_directiva.jpg';
$hero_img = (function_exists('es_ruta_imagen_local') && es_ruta_imagen_local($hero_candidata))
    ? $hero_candidata
    : 'assets/img/banner/04_mesa_directiva.jpg';

$hero_badge  = trim((string)($settings['dir_hero_badge'] ?? 'Organización'));
$hero_titulo = $settings['dir_hero_titulo'] ?? 'Mesa Directiva';
$hero_sub    = trim((string)($settings['dir_hero_sub'] ?? 'Dirigimos, planificamos y construimos nuestro deporte.'));

$proposito_default = '<p>Como Mesa Directiva nosotros, Dirigimos, Planificamos, Promovemos, Administramos, Gestionamos y construimos a nuestro deporte, desde lo más básico hasta las selecciones nacionales y por toda la República Mexicana.</p><p>La Mesa Directiva es la encargada del marco estratégico y de establecer el rumbo y políticas a seguir dentro del Rugby en México. Somos también, los responsables de las decisiones y acciones que se tomen por la dirección y equipo de apoyo de la Federación. Como Directivos, nuestra principal conducta y responsabilidad gira entorno al liderazgo y la meritocracia.</p>';

$constitucion_default = '<p>La Mesa Directiva está constituida por: Presidente, Vicepresidente Administrativo, Vicepresidente Deportivo, Secretario, Tesorero y Vocales.</p><p>Todos ellos voluntarios y electos a través de votación por los miembros que estén vigentes al momento. La Mesa Directiva se vota cada cuatro años y se puede reelegir solamente una sola vez, es decir, que el periodo máximo de cada presidente puede ser de ocho años.</p>';

$miembros_default = '<p>Se consideran Miembros a todos los Asociados de la Federación; a todos aquellos Clubes y Organismos afines que satisfagan los requisitos establecidos por los Estatutos para su afiliación.</p><p>La Federación considera como Clubes a las Asociaciones Civiles de las Entidades Federativas y considera como Organismo Afín a la Asociación Civil que realizan actividades cuyo fin no implique la competencia deportiva, pero que tenga por objeto realizar actividades vinculadas y en favor del Rugby. Las Asociaciones Estatales de Rugby pueden ser Asociados de la Federación, pero serán consideradas como Organismos Afines.</p>';

$proposito_raw    = $settings['dir_proposito_texto'] ?? $proposito_default;
$constitucion_raw = $settings['dir_constitucion_texto'] ?? $constitucion_default;
$miembros_raw     = $settings['dir_miembros_texto'] ?? $miembros_default;

$asamblea_titulo = trim((string)($settings['dir_asamblea_titulo'] ?? 'Asamblea de Clubes y Asociaciones'));
$asamblea_texto  = trim((string)($settings['dir_asamblea_texto'] ?? 'La asamblea de clubes está constituida por entidades deportivas a nivel nacional y la Federación reconoce diversas asociaciones estatales.'));

$page_title = 'Mesa Directiva';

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

        <!-- INTRODUCCIÓN / NUESTRO PROPÓSITO -->
        <section class="row mb-5">
            <div class="col-lg-12 text-center mb-2">
                <h2 class="page-title"><?= e($settings['dir_proposito_titulo'] ?? 'Nuestro Propósito') ?></h2>
                <div class="text-muted mx-auto fs-5" style="max-width: 900px; line-height: 1.8;">
                    <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($proposito_raw) : $proposito_raw ?>
                </div>
            </div>
        </section>

        <!-- MISIÓN Y VISIÓN DIRECTIVA -->
        <section class="row g-4 mb-5">
            <div class="col-md-6">
                <div class="info-card">
                    <h3 class="sub-title"><?= e($settings['dir_mision_titulo'] ?? 'Nuestra Misión') ?></h3>
                    <p class="mb-0 text-muted"><?= nl2br(e($settings['dir_mision_texto'] ?? 'Unir, Consolidar, Desarrollar y hacer Trascender al Rugby en la República Mexicana.')) ?></p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="info-card" style="border-top-color: var(--rojo-institucional);">
                    <h3 class="sub-title"><?= e($settings['dir_vision_titulo'] ?? 'Nuestra Visión') ?></h3>
                    <p class="mb-0 text-muted"><?= nl2br(e($settings['dir_vision_texto'] ?? 'Transformar el funcionamiento de nuestra organización a una estructura sólida de servicios que generará un constante crecimiento de asociados y aumentará el nivel de competencia.')) ?></p>
                </div>
            </div>
        </section>

        <!-- CONSTITUCIÓN E INTEGRANTES -->
        <section class="row g-4 mb-5">
            <div class="col-lg-5">
                <h2 class="page-title"><?= e($settings['dir_constitucion_titulo'] ?? 'Constitución') ?></h2>
                <div class="text-muted" style="line-height: 1.75;">
                    <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($constitucion_raw) : $constitucion_raw ?>
                </div>

                <h2 class="page-title mt-4"><?= e($settings['dir_miembros_titulo'] ?? 'Nuestros Miembros') ?></h2>
                <div class="text-muted" style="line-height: 1.75;">
                    <?= function_exists('formatear_texto_publico') ? formatear_texto_publico($miembros_raw) : $miembros_raw ?>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="bg-white p-3 p-md-4 rounded shadow-sm border">
                    <h3 class="sub-title mb-4 text-center text-dark"><?= e($settings['dir_periodo_titulo'] ?? 'Periodo 2025 - 2029') ?></h3>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 directiva-table">
                            <thead>
                                <tr>
                                    <th scope="col" style="border-top-left-radius: 6px;">Cargo</th>
                                    <th scope="col" style="border-top-right-radius: 6px;">Persona</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($mesa_directiva)): ?>
                                    <tr><td colspan="2" class="text-center text-muted py-4">Información en actualización.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($mesa_directiva as $miembro): ?>
                                    <tr>
                                        <td class="cargo-text"><?= e($miembro['cargo'] ?? '') ?></td>
                                        <td class="persona-text"><?= e($miembro['persona'] ?? '') ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- ASAMBLEA DE CLUBES Y ASOCIACIONES -->
        <?php if ($asamblea_titulo !== '' && !empty($asamblea_items)): ?>
        <section class="row mb-5 text-center">
            <div class="col-12">
                <h2 class="page-title"><?= e($asamblea_titulo) ?></h2>
                <?php if ($asamblea_texto !== ''): ?>
                    <p class="text-muted mb-4 mx-auto" style="max-width: 820px;"><?= e($asamblea_texto) ?></p>
                <?php endif; ?>
                <div class="d-flex justify-content-center flex-wrap gap-3 opacity-75">
                    <?php foreach ($asamblea_items as $entidad): ?>
                        <?php if (!empty($entidad['nombre'])): ?>
                            <span class="badge bg-light text-dark border p-3 fs-6"><?= e($entidad['nombre']) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>