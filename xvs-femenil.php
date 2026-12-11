<?php
/**
 * FEDERACIÓN MEXICANA DE RUGBY - LIGA XVS FEMENIL
 * Diseño Moderno - OWASP Compliance
 */
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 1); 
ini_set('session.use_only_cookies', 1);
session_start();

require_once __DIR__ . '/admin/config/db.php';
require_once __DIR__ . '/includes/seccion_historico_campeones.php';
global $db;

$settings = $db->getAllSettings();

// 1. Equipos Participantes (Dinámicos desde BD)
$equipos_xvs = json_decode($settings['xvsf_clubes'] ?? '[]', true) ?: [];

// 2. Histórico de Campeonatos (Salón de la Fama - En código por el momento)
$historico_campeonas = json_decode($settings['xvsf_historico'] ?? ($settings['sptf_historico'] ?? '[]'), true) ?: [];

$page_title = "Liga XVs Femenil"; 
include 'includes/head.php';
include 'includes/navbar.php'; 
?>

    <!-- HERO EFECTO CRISTAL DINÁMICO -->
    <header class="position-relative" style="background-color: var(--verde-oscuro); background-image: url('<?= e($settings['xvsf_hero_img'] ?? 'assets/img/banner/BloodFest26-1589.jpg') ?>'); background-size: cover; background-position: center; min-height: 60vh; display: flex; align-items: center;">
        <div class="position-absolute top-0 start-0 w-100 h-100" style="background: rgba(0,0,0,0.3);"></div>
        <div class="container position-relative z-2">
            <div class="row justify-content-center">
                <div class="col-lg-8 text-center">
                    <div class="glass-panel text-white shadow-lg">
                        <span class="badge bg-success mb-3 px-3 py-2 fw-bold text-uppercase" style="letter-spacing: 2px;">
                            <?= e($settings['xvsf_hero_badge'] ?? 'Primera Fuerza') ?>
                        </span>
                        <h1 class="display-3 fw-bold text-uppercase mb-3 text-shadow">
                            <?= e($settings['xvsf_hero_titulo'] ?? 'Liga XVs Femenil') ?>
                        </h1>
                        <p class="lead mb-0 fw-semibold opacity-75">
                            <?= e($settings['xvsf_hero_sub'] ?? 'La élite del rugby union femenino en México.') ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="container my-5 pb-5">
        
        <!-- INTRODUCCIÓN -->
        <section class="row mb-5 justify-content-center text-center">
            <div class="col-lg-8">
                <div class="fs-5 text-muted" style="line-height: 1.8;">
                    <?= $settings['xvsf_intro'] ?? '<p>Reuniendo a los clubes más fuertes del país en un formato de alta exigencia física y táctica.</p>' ?>
                </div>
            </div>
        </section>

        <!-- SECCIONES CLUBES-->
        <section class="mb-5 pb-5 border-bottom border-secondary border-opacity-25">
            <h3 class="fw-bold text-uppercase mb-5 text-center" style="color: var(--verde-principal); letter-spacing: 1px;">Clubes Participantes</h3>
            
            <div class="row g-4 justify-content-center">
                <?php foreach($equipos_xvs as $equipo): ?>
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <div class="club-card-modern p-4 text-center h-100">
                        <div class="rounded-circle bg-light d-flex align-items-center justify-content-center mx-auto mb-3 border" style="width: 80px; height: 80px; font-size: 2rem; color: var(--verde-principal); font-weight: 900;">
                            <?= e($equipo['logo'] ?? mb_strtoupper(mb_substr($equipo['nombre'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                        </div>
                        <h5 class="fw-bold text-dark mb-1"><?= e($equipo['nombre']) ?></h5>
                        <span class="badge bg-light text-secondary border px-3 py-1"><i class="bi bi-geo-alt-fill text-danger me-1"></i> <?= e($equipo['estado']) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- SECCIÓN HISTÓRICO DE CAMPEONES -->
        <?php
        renderizarHistoricoCampeones(
            $historico_campeonas,
            'Histórico de Campeonas',
            'Registro de los clubes que han conquistado el título nacional a lo largo de los años.',
            'Jugadora Destacada (MVP)'
        );
        ?>

    </main>

    <?php include 'includes/footer.php'; ?>
</body>
</html>