<?php
// admin/ver_clubes.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

if (!function_exists('e')) {
    function e($string): string {
        return htmlspecialchars((string)$string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

$custom_title = 'Gestión de Clubes y Equipos';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_id'])) {
    if (!validar_csrf()) {
        $_SESSION['flash_mensaje'] = 'Token de seguridad inválido.';
        $_SESSION['flash_tipo'] = 'danger';
    } else {
        $id_borrar = max(0, (int)$_POST['eliminar_id']);
        if ($id_borrar > 0) {
            try {
                $club_previo = $db->getClubById($id_borrar);
                if ($club_previo) {
                    $db->beginTransaction();
                    $db->eliminarClub($id_borrar);
                    $db->commit();

                    if (!empty($club_previo['logo_url'])) {
                        eliminar_archivo_imagen_seguro($club_previo['logo_url']);
                    }
                    if (!empty($club_previo['foto_equipo_url'])) {
                        eliminar_archivo_imagen_seguro($club_previo['foto_equipo_url']);
                    }
                    $_SESSION['flash_mensaje'] = 'Club/Equipo eliminado correctamente.';
                    $_SESSION['flash_tipo'] = 'success';
                }
            } catch (Throwable $e) {
                $db->rollBack();
                error_log('Error eliminando club: ' . $e->getMessage());
                $_SESSION['flash_mensaje'] = 'No fue posible eliminar el registro.';
                $_SESSION['flash_tipo'] = 'danger';
            }
        }
    }
    header('Location: ver_clubes.php');
    exit;
}

$mensaje = $_SESSION['flash_mensaje'] ?? '';
$tipo_mensaje = $_SESSION['flash_tipo'] ?? '';
unset($_SESSION['flash_mensaje'], $_SESSION['flash_tipo']);

$clubes = $db->getClubesAdmin();

$grupos_edad = array_values(array_unique(array_filter(array_column($clubes, 'grupo_edad'))));
sort($grupos_edad);

$ramas = array_values(array_unique(array_filter(array_column($clubes, 'rama'))));
sort($ramas);

$estados = array_values(array_unique(array_filter(array_column($clubes, 'estado'))));
sort($estados);

function formatearFechaCortaAdmin(?string $fecha): string {
    $ts = strtotime((string)$fecha);
    if (!$ts) return '-';
    $meses = ['01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'];
    return ($meses[date('m', $ts)] ?? '') . ' ' . date('d, Y', $ts);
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
        .clubs-filter-bar {
            background: #ffffff;
            border-radius: 12px;
            padding: 16px 20px;
            box-shadow: 0 3px 14px rgba(0, 0, 0, 0.04);
            border: 1px solid #e9ecef;
        }
        .fmru-clubs-card {
            border-radius: 12px;
            border: 1px solid #e5e9ec;
            border-top: 4px solid #116436;
            background: #ffffff;
        }
        .fmru-clubs-table thead th {
            background-color: #f4f8f5;
            color: #004323;
            font-size: 0.76rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 14px 12px;
            border-bottom: 2px solid #d5e6da;
            white-space: nowrap;
        }
        .fmru-clubs-table tbody td {
            padding: 14px 12px;
            border-bottom: 1px solid #f1f3f5;
            vertical-align: middle;
        }
        .fmru-clubs-table tbody tr:hover {
            background-color: #f9fcfa;
        }

        /* Celda vertical: Imagen/Escudo arriba + Nombre del equipo abajo */
        .club-vertical-cell {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            min-width: 145px;
            max-width: 195px;
            margin: 0 auto;
        }
        .club-avatar-frame {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background-color: #ffffff;
            border: 2px solid #7fb069;
            box-shadow: 0 3px 10px rgba(17, 100, 54, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin-bottom: 8px;
            transition: transform 0.2s ease, border-color 0.2s ease;
            flex-shrink: 0;
        }
        .club-vertical-cell:hover .club-avatar-frame {
            transform: translateY(-2px);
            border-color: #116436;
        }
        .club-avatar-img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 4px;
        }
        .club-avatar-img.is-team-photo {
            object-fit: cover;
            padding: 0;
        }
        .club-avatar-siglas {
            color: #116436;
            font-weight: 800;
            font-size: 0.85rem;
            letter-spacing: -0.3px;
        }
        .club-vertical-name {
            font-weight: 800;
            font-size: 0.9rem;
            color: #111111;
            line-height: 1.25;
            text-decoration: none;
            word-break: break-word;
        }
        .club-vertical-name:hover {
            color: #116436;
        }

        .club-grid-card {
            border: 1px solid #e9ecef;
            border-top: 4px solid #7fb069;
            border-radius: 12px;
            background: #ffffff;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            height: 100%;
        }
        .club-grid-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 22px rgba(0, 0, 0, 0.07);
            border-top-color: #116436;
        }
        .clubs-footer-bar {
            background-color: #1b241e;
            color: #ffffff;
            padding: 12px 20px;
            border-radius: 0 0 11px 11px;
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
                <?php $clase_alerta = in_array($tipo_mensaje, ['success', 'danger', 'warning', 'info'], true) ? $tipo_mensaje : 'info'; ?>
                <div class="alert alert-<?= $clase_alerta ?> alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                    <i class="bi <?= $clase_alerta === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2 fs-5"></i>
                    <div><?= e($mensaje) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endif; ?>

            <!-- CABECERA LIMPIA -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h3 class="fw-bold mb-1" style="color: #bf2333;">Directorio de Clubes</h3>
                    <p class="text-muted small mb-0">Gestiona los datos, escudos, fotografías y ubicación GPS de los equipos afiliados.</p>
                </div>
                <a href="club_form.php" class="btn btn-success fw-bold px-4 shadow-sm" style="background-color: #116436; border-color: #116436;">
                    <i class="bi bi-plus-lg me-1"></i> Registrar Club / Equipo
                </a>
            </div>

            <!-- BARRA DE FILTROS + CONMUTADOR DE VISTA (TABLA / TARJETAS) -->
            <div class="clubs-filter-bar mb-3">
                <div class="row g-2 align-items-center">
                    <div class="col-xl-2 col-md-4 col-sm-6">
                        <select id="fltEdad" class="form-select form-select-sm" aria-label="Filtrar por Grupo de Edad">
                            <option value="">Grupo de Edad (Todos)</option>
                            <?php foreach ($grupos_edad as $ge): ?>
                                <option value="<?= e(mb_strtolower($ge, 'UTF-8')) ?>"><?= e($ge) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-xl-2 col-md-4 col-sm-6">
                        <select id="fltRama" class="form-select form-select-sm" aria-label="Filtrar por División o Rama">
                            <option value="">División / Rama (Todas)</option>
                            <?php foreach ($ramas as $rm): ?>
                                <option value="<?= e(mb_strtolower($rm, 'UTF-8')) ?>"><?= e($rm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-xl-2 col-md-4 col-sm-6">
                        <select id="fltEstado" class="form-select form-select-sm" aria-label="Filtrar por Estado">
                            <option value="">Estado (Todos)</option>
                            <?php foreach ($estados as $est): ?>
                                <option value="<?= e(mb_strtolower($est, 'UTF-8')) ?>"><?= e($est) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-xl-2 col-md-4 col-sm-6">
                        <select id="fltVisibilidad" class="form-select form-select-sm" aria-label="Filtrar por Visibilidad">
                            <option value="">Visibilidad (Todos)</option>
                            <option value="1">Publicados en Web</option>
                            <option value="0">Ocultos</option>
                        </select>
                    </div>
                    <div class="col-xl-4 col-md-8">
                        <div class="d-flex gap-2">
                            <div class="input-group input-group-sm flex-grow-1">
                                <input type="search" id="fltBusqueda" class="form-control" placeholder="Buscar equipo, siglas, contacto...">
                                <button class="btn btn-primary fw-semibold" type="button" id="btnLimpiarFiltros" style="background-color: #116436; border-color: #116436;">
                                    Reset
                                </button>
                            </div>
                            <div class="btn-group btn-group-sm flex-shrink-0" role="group" aria-label="Cambiar vista">
                                <button type="button" class="btn btn-outline-dark active" id="btnVistaTabla" title="Vista de Tabla">
                                    <i class="bi bi-table"></i>
                                </button>
                                <button type="button" class="btn btn-outline-dark" id="btnVistaTarjetas" title="Vista de Tarjetas">
                                    <i class="bi bi-grid-3x3-gap-fill"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CONTENEDOR PRINCIPAL -->
            <div class="fmru-clubs-card shadow-sm overflow-hidden">

                <!-- 1. VISTA DE TABLA (SIN COLUMNA ESTATUS + IMAGEN ARRIBA Y NOMBRE ABAJO) -->
                <div id="contenedorVistaTabla" class="table-responsive">
                    <table class="table align-middle mb-0 fmru-clubs-table">
                        <thead>
                            <tr>
                                <th class="ps-3 text-center" style="width: 65px;">ID</th>
                                <th class="text-center" style="width: 195px;">Equipo</th>
                                <th class="text-center">Siglas</th>
                                <th>Categoría / División</th>
                                <th>Estado y Sede</th>
                                <th>Contacto</th>
                                <th>Actualizado</th>
                                <th class="text-end pe-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyClubes">
                            <?php foreach ($clubes as $idx => $club): ?>
                                <?php
                                $id_int     = (int)$club['id'];
                                $siglas     = trim((string)($club['nombre_corto'] ?? ''));
                                $badge_txt  = $siglas !== '' ? mb_strtoupper(mb_substr($siglas, 0, 5, 'UTF-8'), 'UTF-8') : mb_strtoupper(mb_substr(trim($club['nombre']), 0, 1, 'UTF-8'), 'UTF-8');
                                $activo_int = (int)$club['activo'];
                                $tiene_sp   = !empty($club['sitio_web']);

                                $img_arriba = '';
                                $es_foto_grupal = false;
                                if (!empty($club['logo_url'])) {
                                    $img_arriba = (string)$club['logo_url'];
                                } elseif (!empty($club['foto_equipo_url'])) {
                                    $img_arriba = (string)$club['foto_equipo_url'];
                                    $es_foto_grupal = true;
                                }

                                $busqueda_plana = mb_strtolower(implode(' ', [
                                    $id_int, $club['codigo_externo'] ?? '', $club['nombre'], $siglas,
                                    $club['categoria'], $club['grupo_edad'], $club['rama'], $club['estado'],
                                    $club['entrenamiento'] ?? '', $club['contacto_nombre'] ?? '',
                                    $club['email'] ?? '', $club['telefono'] ?? ''
                                ]), 'UTF-8');
                                ?>
                                <tr class="js-club-item"
                                    data-item-idx="<?= (int)$idx ?>"
                                    data-edad="<?= e(mb_strtolower((string)$club['grupo_edad'], 'UTF-8')) ?>"
                                    data-rama="<?= e(mb_strtolower((string)$club['rama'], 'UTF-8')) ?>"
                                    data-estado="<?= e(mb_strtolower((string)$club['estado'], 'UTF-8')) ?>"
                                    data-activo="<?= $activo_int ?>"
                                    data-search="<?= e($busqueda_plana) ?>">

                                    <td class="ps-3 text-center text-nowrap">
                                        <a href="club_form.php?id=<?= $id_int ?>" class="fw-bold text-decoration-none text-secondary small">#<?= $id_int ?></a>
                                    </td>

                                    <td>
                                        <div class="club-vertical-cell">
                                            <a href="club_form.php?id=<?= $id_int ?>" class="club-avatar-frame text-decoration-none" title="Editar <?= e($club['nombre']) ?>">
                                                <?php if ($img_arriba !== ''): ?>
                                                    <img src="../<?= e($img_arriba) ?>"
                                                         alt="<?= e($club['nombre']) ?>"
                                                         class="club-avatar-img <?= $es_foto_grupal ? 'is-team-photo' : '' ?> js-admin-club-img"
                                                         data-siglas="<?= e($badge_txt) ?>">
                                                <?php else: ?>
                                                    <span class="club-avatar-siglas"><?= e($badge_txt) ?></span>
                                                <?php endif; ?>
                                            </a>
                                            <a href="club_form.php?id=<?= $id_int ?>" class="club-vertical-name">
                                                <?= e($club['nombre']) ?>
                                            </a>
                                            <?php if ($activo_int === 0): ?>
                                                <span class="badge bg-secondary-subtle text-secondary border mt-1" style="font-size: 0.68rem;">Oculto</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border fw-bold px-2 py-1"><?= e($siglas !== '' ? $siglas : '-') ?></span>
                                    </td>

                                    <td>
                                        <div class="fw-bold text-dark small mb-1"><?= e($club['grupo_edad']) ?></div>
                                        <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle text-uppercase" style="font-size: 0.7rem;">
                                            <?= e($club['rama']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="fw-bold text-dark small"><?= e($club['estado']) ?></div>
                                        <?php if (!empty($club['entrenamiento'])): ?>
                                            <div class="text-muted small text-truncate" style="max-width: 210px;" title="<?= e($club['entrenamiento']) ?>">
                                                <i class="bi bi-geo-alt-fill text-danger me-1"></i><?= e($club['entrenamiento']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td class="small">
                                        <?php if (!empty($club['contacto_nombre'])): ?>
                                            <div class="fw-bold text-dark"><i class="bi bi-person-badge me-1 text-success"></i><?= e($club['contacto_nombre']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($club['email'])): ?>
                                            <div class="text-muted text-truncate" style="max-width: 210px;" title="<?= e($club['email']) ?>">
                                                <i class="bi bi-envelope me-1"></i><?= e($club['email']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($club['telefono'])): ?>
                                            <div class="text-muted"><i class="bi bi-telephone me-1"></i><?= e($club['telefono']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($tiene_sp): ?>
                                            <div class="mt-1">
                                                <span class="badge bg-light text-success border" style="font-size: 0.68rem;" title="<?= e($club['sitio_web']) ?>">
                                                    <i class="bi bi-window-stack me-1"></i>SportsPlus vinculado
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (empty($club['contacto_nombre']) && empty($club['email']) && empty($club['telefono']) && !$tiene_sp): ?>
                                            <span class="text-muted fst-italic">Sin datos</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="small text-muted text-nowrap">
                                        <?= e(formatearFechaCortaAdmin($club['fecha_actualizacion'] ?? $club['fecha_creacion'])) ?>
                                    </td>

                                    <td class="text-end pe-3 text-nowrap">
                                        <a href="club_form.php?id=<?= $id_int ?>" class="btn btn-sm btn-outline-primary me-1" title="Editar Club / Imágenes">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <form method="POST" action="" class="d-inline" onsubmit="return confirm('¿Eliminar definitivamente este club y sus imágenes asociadas?');">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="eliminar_id" value="<?= $id_int ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 2. VISTA ALTERNATIVA EN TARJETAS -->
                <div id="contenedorVistaTarjetas" class="p-4 bg-light bg-opacity-50 d-none">
                    <div class="row g-3" id="gridTarjetasClubes">
                        <?php foreach ($clubes as $idx => $club): ?>
                            <?php
                            $id_int     = (int)$club['id'];
                            $siglas     = trim((string)($club['nombre_corto'] ?? ''));
                            $badge_txt  = $siglas !== '' ? mb_strtoupper(mb_substr($siglas, 0, 5, 'UTF-8'), 'UTF-8') : mb_strtoupper(mb_substr(trim($club['nombre']), 0, 1, 'UTF-8'), 'UTF-8');
                            $activo_int = (int)$club['activo'];

                            $img_arriba = '';
                            $es_foto_grupal = false;
                            if (!empty($club['logo_url'])) {
                                $img_arriba = (string)$club['logo_url'];
                            } elseif (!empty($club['foto_equipo_url'])) {
                                $img_arriba = (string)$club['foto_equipo_url'];
                                $es_foto_grupal = true;
                            }
                            ?>
                            <div class="col-12 col-sm-6 col-lg-4 col-xl-3 js-club-card" data-card-idx="<?= (int)$idx ?>">
                                <div class="club-grid-card p-3 d-flex flex-column text-center">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="small fw-bold text-muted">#<?= $id_int ?></span>
                                        <span class="badge bg-light text-dark border"><?= e($siglas !== '' ? $siglas : '-') ?></span>
                                    </div>

                                    <a href="club_form.php?id=<?= $id_int ?>" class="club-avatar-frame mx-auto mb-2 text-decoration-none" style="width: 70px; height: 70px;">
                                        <?php if ($img_arriba !== ''): ?>
                                            <img src="../<?= e($img_arriba) ?>"
                                                 alt="<?= e($club['nombre']) ?>"
                                                 class="club-avatar-img <?= $es_foto_grupal ? 'is-team-photo' : '' ?> js-admin-club-img"
                                                 data-siglas="<?= e($badge_txt) ?>">
                                        <?php else: ?>
                                            <span class="club-avatar-siglas"><?= e($badge_txt) ?></span>
                                        <?php endif; ?>
                                    </a>

                                    <a href="club_form.php?id=<?= $id_int ?>" class="club-vertical-name fs-6 mb-1">
                                        <?= e($club['nombre']) ?>
                                    </a>

                                    <div class="mb-2">
                                        <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle" style="font-size: 0.72rem;">
                                            <?= e($club['categoria']) ?>
                                        </span>
                                        <?php if ($activo_int === 0): ?>
                                            <span class="badge bg-secondary-subtle text-secondary border ms-1" style="font-size: 0.68rem;">Oculto</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="small fw-semibold text-dark mb-1">
                                        <i class="bi bi-geo-alt-fill text-danger me-1"></i><?= e($club['estado']) ?>
                                    </div>

                                    <div class="small text-muted mb-3 text-truncate">
                                        <?= e($club['contacto_nombre'] ?: ($club['email'] ?: ($club['telefono'] ?: 'Sin contacto'))) ?>
                                    </div>

                                    <div class="mt-auto pt-2 border-top d-flex justify-content-center gap-2">
                                        <a href="club_form.php?id=<?= $id_int ?>" class="btn btn-sm btn-outline-primary flex-grow-1 fw-semibold">
                                            <i class="bi bi-pencil-square me-1"></i> Editar
                                        </a>
                                        <form method="POST" action="" class="d-inline" onsubmit="return confirm('¿Eliminar definitivamente este club y sus imágenes asociadas?');">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="eliminar_id" value="<?= $id_int ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="sinResultadosClubes" class="text-center py-5 d-none bg-white">
                    <i class="bi bi-search display-5 text-muted"></i>
                    <p class="fw-bold text-muted mt-2 mb-0">No se encontraron clubes con los filtros seleccionados.</p>
                </div>

                <!-- BARRA DE PAGINACIÓN INFERIOR -->
                <div class="clubs-footer-bar d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                    <div class="d-flex align-items-center gap-2">
                        <span>Ver</span>
                        <select id="porPaginaSelect" class="form-select form-select-sm d-inline-block w-auto py-0">
                            <option value="10">10</option>
                            <option value="20" selected>20</option>
                            <option value="50">50</option>
                            <option value="9999">Todos</option>
                        </select>
                        <span>por página</span>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <span id="lblConteoPaginacion" class="fw-bold">0 - 0 de 0</span>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-light fw-bold" id="btnPagPrev">« Ant.</button>
                            <button type="button" class="btn btn-light fw-bold" id="btnPagNext">Sig. »</button>
                        </div>
                    </div>
                </div>

            </div>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('img.js-admin-club-img').forEach(function (img) {
        const usarSiglas = function () {
            const span = document.createElement('span');
            span.className = 'club-avatar-siglas';
            span.textContent = img.getAttribute('data-siglas') || 'R';
            img.replaceWith(span);
        };
        if (img.complete && img.naturalWidth === 0) usarSiglas();
        else img.addEventListener('error', usarSiglas, { once: true });
    });

    const fltEdad       = document.getElementById('fltEdad');
    const fltRama       = document.getElementById('fltRama');
    const fltEstado     = document.getElementById('fltEstado');
    const fltVisib      = document.getElementById('fltVisibilidad');
    const fltBusqueda   = document.getElementById('fltBusqueda');
    const btnReset      = document.getElementById('btnLimpiarFiltros');
    const selPorPag     = document.getElementById('porPaginaSelect');
    const lblConteo     = document.getElementById('lblConteoPaginacion');
    const btnPrev       = document.getElementById('btnPagPrev');
    const btnNext       = document.getElementById('btnPagNext');
    const emptyBox      = document.getElementById('sinResultadosClubes');

    const btnVistaTabla    = document.getElementById('btnVistaTabla');
    const btnVistaTarjetas = document.getElementById('btnVistaTarjetas');
    const boxTabla         = document.getElementById('contenedorVistaTabla');
    const boxTarjetas      = document.getElementById('contenedorVistaTarjetas');

    const filas = Array.from(document.querySelectorAll('.js-club-item'));
    const mapaTarjetas = new Map();
    document.querySelectorAll('.js-club-card').forEach(card => {
        mapaTarjetas.set(card.getAttribute('data-card-idx'), card);
    });

    let paginaActual = 1;

    function aplicarFiltrosYPaginacion() {
        const vEdad = fltEdad.value;
        const vRama = fltRama.value;
        const vEst  = fltEstado.value;
        const vAct  = fltVisib.value;
        const vBusq = fltBusqueda.value.toLowerCase().trim();
        const porPagina = parseInt(selPorPag.value, 10) || 20;

        const filtradas = filas.filter(tr => {
            if (vEdad !== '' && tr.dataset.edad !== vEdad) return false;
            if (vRama !== '' && tr.dataset.rama !== vRama) return false;
            if (vEst  !== '' && tr.dataset.estado !== vEst) return false;
            if (vAct  !== '' && tr.dataset.activo !== vAct) return false;
            if (vBusq !== '' && !(tr.dataset.search || '').includes(vBusq)) return false;
            return true;
        });

        const total = filtradas.length;
        const totalPaginas = Math.max(1, Math.ceil(total / porPagina));
        if (paginaActual > totalPaginas) paginaActual = totalPaginas;

        const inicio = (paginaActual - 1) * porPagina;
        const fin    = Math.min(inicio + porPagina, total);
        const visiblesSet = new Set(filtradas.slice(inicio, fin).map(tr => tr.getAttribute('data-item-idx')));

        filas.forEach(tr => {
            const idx = tr.getAttribute('data-item-idx');
            const mostrar = visiblesSet.has(idx);
            tr.classList.toggle('d-none', !mostrar);
            const card = mapaTarjetas.get(idx);
            if (card) card.classList.toggle('d-none', !mostrar);
        });

        emptyBox.classList.toggle('d-none', total > 0);
        lblConteo.textContent = total === 0 ? '0 de 0' : `${inicio + 1} - ${fin} de ${total}`;
        btnPrev.disabled = (paginaActual <= 1);
        btnNext.disabled = (paginaActual >= totalPaginas);
    }

    [fltEdad, fltRama, fltEstado, fltVisib, selPorPag].forEach(el => {
        el.addEventListener('change', () => { paginaActual = 1; aplicarFiltrosYPaginacion(); });
    });
    fltBusqueda.addEventListener('input', () => { paginaActual = 1; aplicarFiltrosYPaginacion(); });

    btnReset.addEventListener('click', () => {
        fltEdad.value = '';
        fltRama.value = '';
        fltEstado.value = '';
        fltVisib.value = '';
        fltBusqueda.value = '';
        paginaActual = 1;
        aplicarFiltrosYPaginacion();
    });

    btnPrev.addEventListener('click', () => { if (paginaActual > 1) { paginaActual--; aplicarFiltrosYPaginacion(); } });
    btnNext.addEventListener('click', () => { paginaActual++; aplicarFiltrosYPaginacion(); });

    btnVistaTabla.addEventListener('click', () => {
        btnVistaTabla.classList.add('active');
        btnVistaTarjetas.classList.remove('active');
        boxTabla.classList.remove('d-none');
        boxTarjetas.classList.add('d-none');
    });

    btnVistaTarjetas.addEventListener('click', () => {
        btnVistaTarjetas.classList.add('active');
        btnVistaTabla.classList.remove('active');
        boxTarjetas.classList.remove('d-none');
        boxTabla.classList.add('d-none');
    });

    aplicarFiltrosYPaginacion();
});
</script>
</body>
</html>