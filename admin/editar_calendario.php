<?php
// admin/editar_calendario.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

if (!function_exists('e')) {
    function e($string): string {
        return htmlspecialchars((string)$string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('validar_url_sportsplus_opcional')) {
    function validar_url_sportsplus_opcional(string $url_raw, string $nombre_campo = 'SportsPlus'): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '') return '';
        if (preg_match('/^fmru\.playsports\.plus(\/|$)/i', $url) === 1) $url = 'https://' . $url;
        $partes = parse_url($url);
        $esquema = strtolower((string)($partes['scheme'] ?? ''));
        $host = strtolower((string)($partes['host'] ?? ''));
        if ($esquema !== 'https' || $host !== 'fmru.playsports.plus' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException("El campo «{$nombre_campo}» solo acepta enlaces de https://fmru.playsports.plus.");
        }
        return $url;
    }
}

$modos_recorte_permitidos = ['crop-both', 'crop-none', 'crop-nav'];

$custom_title = 'Calendario y Resultados (Inicio)';
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    $tab_cal_post = mb_substr(recibir_post('home_sp_tab_calendario'), 0, 45, 'UTF-8') ?: 'Calendario de Torneos';
    $tab_res_post = mb_substr(recibir_post('home_sp_tab_resultados'), 0, 45, 'UTF-8') ?: 'Resultados por Temporada';
    $url_cal_raw  = trim((string)($_POST['home_sp_calendario_url'] ?? ''));
    $url_res_raw  = trim((string)($_POST['home_sp_resultados_url'] ?? ''));
    $recorte_raw  = (string)($_POST['home_sp_recorte'] ?? 'crop-both');
    $recorte_post = in_array($recorte_raw, $modos_recorte_permitidos, true) ? $recorte_raw : 'crop-both';

    try {
        if (!validar_csrf()) {
            throw new RuntimeException('Token de seguridad inválido. Recarga la página e intenta nuevamente.');
        }

        $url_cal_limpia = validar_url_sportsplus_opcional($url_cal_raw, 'URL de Calendario');
        $url_res_limpia = validar_url_sportsplus_opcional($url_res_raw, 'URL de Resultados / Standings');

        $db->beginTransaction();
        $db->updateSetting('home_sp_tab_calendario', $tab_cal_post);
        $db->updateSetting('home_sp_calendario_url', $url_cal_limpia);
        $db->updateSetting('home_sp_tab_resultados', $tab_res_post);
        $db->updateSetting('home_sp_resultados_url', $url_res_limpia);
        $db->updateSetting('home_sp_recorte', $recorte_post);
        $db->commit();

        $mensaje = 'Configuración del Calendario y Resultados actualizada correctamente.';
        $tipo_mensaje = 'success';

        if ($es_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'      => true,
                'status'  => 'success',
                'message' => $mensaje
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    } catch (RuntimeException $e) {
        $db->rollBack();
        $mensaje = $e->getMessage();
        $tipo_mensaje = 'danger';
    } catch (Throwable $e) {
        $db->rollBack();
        error_log('Error guardando configuración de calendario Home: ' . $e->getMessage());
        $mensaje = 'Error interno al guardar la configuración en base de datos.';
        $tipo_mensaje = 'danger';
    }

    if ($es_ajax && $tipo_mensaje === 'danger') {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'      => false,
            'status'  => 'danger',
            'message' => $mensaje
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$settings = $db->getAllSettings();

$tab_calendario = trim((string)($settings['home_sp_tab_calendario'] ?? '')) ?: 'Calendario de Torneos';
$tab_resultados = trim((string)($settings['home_sp_tab_resultados'] ?? '')) ?: 'Resultados por Temporada';

$url_calendario = array_key_exists('home_sp_calendario_url', $settings)
    ? (string)$settings['home_sp_calendario_url']
    : 'https://fmru.playsports.plus/calendar';

$url_resultados = array_key_exists('home_sp_resultados_url', $settings)
    ? (string)$settings['home_sp_resultados_url']
    : 'https://fmru.playsports.plus/standings';

$recorte_guardado = (string)($settings['home_sp_recorte'] ?? 'crop-both');
$modo_recorte     = in_array($recorte_guardado, $modos_recorte_permitidos, true) ? $recorte_guardado : 'crop-both';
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
        .sp-admin-preview-wrap {
            --sp-crop-top: 0px;
            --sp-crop-bottom: 0px;
            position: relative;
            width: 100%;
            height: 600px;
            overflow: hidden;
            background-color: #ffffff;
            border-radius: 0 0 10px 10px;
        }
        .sp-admin-preview-iframe {
            width: 100%;
            margin-top: calc(var(--sp-crop-top) * -1);
            height: calc(100% + var(--sp-crop-top) + var(--sp-crop-bottom));
            border: 0;
            display: block;
            transition: margin-top 0.25s ease, height 0.25s ease;
        }
        .sp-admin-preview-wrap.crop-both {
            --sp-crop-top: 114px;
            --sp-crop-bottom: 335px;
        }
        .sp-admin-preview-wrap.crop-nav {
            --sp-crop-top: 114px;
            --sp-crop-bottom: 0px;
        }
        .sp-admin-preview-wrap.crop-none {
            --sp-crop-top: 0px;
            --sp-crop-bottom: 0px;
        }
    </style>
</head>
<body class="admin-panel">

<div class="d-flex">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <div class="flex-grow-1">
        <?php include __DIR__ . '/partials/topbar.php'; ?>

        <div class="container-fluid p-4">

            <?php if ($mensaje !== ''): ?>
                <div class="alert alert-<?= e($tipo_mensaje) ?> alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                    <i class="bi <?= $tipo_mensaje === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2 fs-5"></i>
                    <div><?= e($mensaje) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h3 class="fw-bold mb-1" style="color: #bf2333;">Calendario y Resultados en Inicio</h3>
                    <p class="text-muted small mb-0">Configura las vistas públicas de SportsPlus que se incrustan en el bloque principal de la portada.</p>
                </div>
                <a href="../index.php#calendario-section" target="_blank" rel="noopener noreferrer" class="btn btn-outline-dark btn-sm fw-bold shadow-sm">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Ver sección en el Home
                </a>
            </div>

            <div class="alert alert-light border shadow-sm small mb-4 d-flex align-items-start gap-2">
                <i class="bi bi-info-circle-fill text-success fs-5 flex-shrink-0 mt-1" aria-hidden="true"></i>
                <div>
                    <strong>¿Cómo mostrar una temporada o torneo específico en Resultados?</strong><br>
                    Ingresa a <a href="https://fmru.playsports.plus/standings" target="_blank" rel="noopener noreferrer" class="fw-bold text-success">fmru.playsports.plus/standings</a>, elige el torneo o temporada en su selector, copia la dirección completa de la barra del navegador y pégala en la <strong>Pestaña 2</strong>. Si dejas alguna URL vacía fuera de temporada, el portal mostrará un aviso institucional limpio.
                </div>
            </div>

            <div class="form-card mb-4">
                <form method="POST" action="" id="formCalendarioHome">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="tab_origen" value="calendario_home_sp">

                    <div class="row g-4 mb-4">
                        <!-- PESTAÑA 1: CALENDARIO DE TORNEOS -->
                        <div class="col-lg-6">
                            <div class="p-3 rounded-3 border bg-light h-100 border-top border-4 border-success">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="badge bg-success"><i class="bi bi-calendar-event me-1"></i>Pestaña 1 (Izquierda)</span>
                                    <button type="button"
                                            class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-success js-usar-default"
                                            data-target="inpUrlCalendario"
                                            data-default="https://fmru.playsports.plus/calendar">
                                        Usar ruta base /calendar
                                    </button>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-bold text-dark small text-uppercase" for="inpTabCalendario">Título de la Pestaña 1</label>
                                    <input type="text"
                                           name="home_sp_tab_calendario"
                                           id="inpTabCalendario"
                                           class="form-control fw-bold"
                                           maxlength="45"
                                           value="<?= e($tab_calendario) ?>"
                                           required>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label fw-bold text-dark small text-uppercase" for="inpUrlCalendario">URL de SportsPlus (Calendario)</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white"><i class="bi bi-link-45deg"></i></span>
                                        <input type="url"
                                               name="home_sp_calendario_url"
                                               id="inpUrlCalendario"
                                               class="form-control"
                                               maxlength="500"
                                               value="<?= e($url_calendario) ?>"
                                               placeholder="https://fmru.playsports.plus/calendar">
                                    </div>
                                    <div class="form-text">Solo admite rutas bajo <code>https://fmru.playsports.plus</code>.</div>
                                </div>

                                <div class="d-flex gap-2 mt-3">
                                    <button type="button" class="btn btn-sm btn-outline-success fw-semibold js-probar-visor" data-input="inpUrlCalendario" data-label="Pestaña 1: Calendario">
                                        <i class="bi bi-eye me-1"></i> Previsualizar aquí abajo
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-abrir-externo" data-input="inpUrlCalendario" title="Abrir en pestaña nueva">
                                        <i class="bi bi-box-arrow-up-right"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- PESTAÑA 2: RESULTADOS / STANDINGS POR TEMPORADA -->
                        <div class="col-lg-6">
                            <div class="p-3 rounded-3 border bg-light h-100 border-top border-4 border-danger">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="badge bg-danger"><i class="bi bi-trophy me-1"></i>Pestaña 2 (Derecha)</span>
                                    <button type="button"
                                            class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-danger js-usar-default"
                                            data-target="inpUrlResultados"
                                            data-default="https://fmru.playsports.plus/standings">
                                        Usar ruta base /standings
                                    </button>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-bold text-dark small text-uppercase" for="inpTabResultados">Título de la Pestaña 2</label>
                                    <input type="text"
                                           name="home_sp_tab_resultados"
                                           id="inpTabResultados"
                                           class="form-control fw-bold"
                                           maxlength="45"
                                           value="<?= e($tab_resultados) ?>"
                                           required>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label fw-bold text-dark small text-uppercase" for="inpUrlResultados">URL de SportsPlus (Standings / Temporada)</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white"><i class="bi bi-link-45deg"></i></span>
                                        <input type="url"
                                               name="home_sp_resultados_url"
                                               id="inpUrlResultados"
                                               class="form-control"
                                               maxlength="500"
                                               value="<?= e($url_resultados) ?>"
                                               placeholder="https://fmru.playsports.plus/standings">
                                    </div>
                                    <div class="form-text">Pega la URL general de Standings o la URL filtrada de una temporada activa.</div>
                                </div>

                                <div class="d-flex gap-2 mt-3">
                                    <button type="button" class="btn btn-sm btn-outline-danger fw-semibold js-probar-visor" data-input="inpUrlResultados" data-label="Pestaña 2: Resultados / Standings">
                                        <i class="bi bi-eye me-1"></i> Previsualizar aquí abajo
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-abrir-externo" data-input="inpUrlResultados" title="Abrir en pestaña nueva">
                                        <i class="bi bi-box-arrow-up-right"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- MODO DE VISUALIZACIÓN (CABECERA Y FOOTER) -->
                    <div class="row g-3 align-items-center bg-white border rounded-3 p-3 mb-4 mx-0">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark mb-1" for="selModoRecorte">
                                <i class="bi bi-aspect-ratio text-success me-1"></i>Visualización del Marco Embebido
                            </label>
                            <div class="small text-muted">Elige si deseas limpiar tanto la cabecera naranja como el pie de página verde de SportsPlus, o mostrar la página completa.</div>
                        </div>
                        <div class="col-md-6">
                            <select name="home_sp_recorte" id="selModoRecorte" class="form-select fw-semibold">
                                <option value="crop-both" <?= $modo_recorte === 'crop-both' ? 'selected' : '' ?>>Eliminar cabecera y footer (Recomendado — Solo contenido)</option>
                                <option value="crop-none" <?= $modo_recorte === 'crop-none' ? 'selected' : '' ?>>Mostrar toda la página completa (Con cabecera y footer)</option>
                                <option value="crop-nav" <?= $modo_recorte === 'crop-nav' ? 'selected' : '' ?>>Eliminar solo cabecera superior (Conservar footer)</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary btn-lg fw-bold shadow-sm" style="background-color: #116436; border-color: #116436;">
                            <i class="bi bi-save me-2"></i> Guardar Configuración del Calendario
                        </button>
                    </div>
                </form>
            </div>

            <!-- PREVISUALIZADOR EN VIVO SEGURO (OWASP SANDBOX) -->
            <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
                <div class="card-header bg-dark text-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small fw-bold">
                        <i class="bi bi-window-desktop text-warning me-2"></i>Vista Previa en Vivo:
                        <span id="lblVistaActivaAdmin" class="text-warning">Pestaña 1: Calendario</span>
                    </div>
                    <span id="lblUrlActivaAdmin" class="badge bg-secondary fw-normal text-truncate" style="max-width: 420px;">
                        <?= e($url_calendario !== '' ? $url_calendario : 'Sin URL configurada') ?>
                    </span>
                </div>
                <div id="wrapPreviewAdmin" class="sp-admin-preview-wrap <?= e($modo_recorte) ?>">
                    <iframe id="iframePreviewAdmin"
                            src="<?= e($url_calendario !== '' ? $url_calendario : 'about:blank') ?>"
                            title="Vista previa SportsPlus en Panel Admin"
                            class="sp-admin-preview-iframe"
                            sandbox="allow-scripts allow-same-origin allow-forms allow-popups">
                    </iframe>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const wrapPreview  = document.getElementById('wrapPreviewAdmin');
    const framePreview = document.getElementById('iframePreviewAdmin');
    const lblVista     = document.getElementById('lblVistaActivaAdmin');
    const lblUrl       = document.getElementById('lblUrlActivaAdmin');
    const selRecorte   = document.getElementById('selModoRecorte');
    const modosValidos = ['crop-both', 'crop-none', 'crop-nav'];

    function obtenerUrlSportsPlusSegura(valorCrudo) {
        let limpio = (valorCrudo || '').trim();
        if (limpio === '') return '';
        if (/^fmru\.playsports\.plus(\/|$)/i.test(limpio)) {
            limpio = 'https://' + limpio;
        }
        try {
            const parsed = new URL(limpio);
            if (parsed.protocol === 'https:' && parsed.hostname === 'fmru.playsports.plus') {
                return parsed.href;
            }
        } catch (err) {}
        return null;
    }

    document.querySelectorAll('.js-usar-default').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const inp = document.getElementById(this.getAttribute('data-target'));
            if (!inp) return;
            inp.value = this.getAttribute('data-default') || '';
            inp.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    document.querySelectorAll('.js-probar-visor').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const inp = document.getElementById(this.getAttribute('data-input'));
            if (!inp) return;

            const urlSegura = obtenerUrlSportsPlusSegura(inp.value);
            if (urlSegura === null) {
                alert('Por seguridad, ingresa únicamente una URL válida de https://fmru.playsports.plus');
                inp.focus();
                return;
            }

            inp.value = urlSegura;
            lblVista.textContent = this.getAttribute('data-label') || '';
            lblUrl.textContent = urlSegura !== '' ? urlSegura : 'Vacío (mostrará mensaje de respaldo)';
            framePreview.src = urlSegura !== '' ? urlSegura : 'about:blank';
        });
    });

    document.querySelectorAll('.js-abrir-externo').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const inp = document.getElementById(this.getAttribute('data-input'));
            const urlSegura = obtenerUrlSportsPlusSegura(inp ? inp.value : '');
            if (!urlSegura) {
                alert('Ingresa primero una URL válida de https://fmru.playsports.plus');
                return;
            }
            window.open(urlSegura, '_blank', 'noopener,noreferrer');
        });
    });

    // Actualizar recorte de cabecera + footer en vivo en la vista previa
    if (selRecorte && wrapPreview) {
        selRecorte.addEventListener('change', function () {
            wrapPreview.classList.remove('crop-both', 'crop-none', 'crop-nav');
            const modo = modosValidos.includes(this.value) ? this.value : 'crop-both';
            wrapPreview.classList.add(modo);
        });
    }
});
</script>
</body>
</html>