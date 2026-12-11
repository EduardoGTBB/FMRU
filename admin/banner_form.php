<?php
// admin/banner_form.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

/**
 * Valida el enlace opcional del banner bajo normas OWASP:
 * Permite URLs externas http/https o rutas relativas internas seguras (con o sin parámetros/anclas).
 */
if (!function_exists('validar_enlace_banner_opcional')) {
    function validar_enlace_banner_opcional(string $url_raw): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '' || $url === '#') {
            return '';
        }

        if (preg_match('/^www\.[a-z0-9\-]+\.[a-z]{2,}/i', $url) === 1) {
            $url = 'https://' . $url;
        }

        $url = str_replace(' ', '%20', $url);
        if (strlen($url) > 500) {
            throw new RuntimeException('El enlace del banner excede los 500 caracteres permitidos.');
        }

        $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));

        // Rutas internas del portal (ej. jornadas.php, evento.php?slug=torneo, index.php#directorio-section)
        if (
            $esquema === '' &&
            !str_starts_with($url, '//') &&
            !str_contains($url, '..') &&
            !str_contains($url, ':') &&
            !str_contains($url, '\\') &&
            preg_match('/^(?:[a-zA-Z0-9_\-\/\.\?=&]+)?(?:#[a-zA-Z0-9_\-]+)?$/', $url) === 1
        ) {
            return $url;
        }

        // URLs externas completas (http / https)
        return validar_url_externa_opcional($url, 'Banner');
    }
}

$id = isset($_GET['id']) ? max(0, (int)$_GET['id']) : 0;
$accion = $id ? 'Editar' : 'Agregar';
$custom_title = "$accion Banner";

$mensaje = '';
$tipo_mensaje = '';

$titulo = '';
$subtitulo = '';
$enlace = '';
$mostrar_boton = 0;
$boton_texto = 'Conoce más';
$activo = 1;
$imagen_url_actual = '';

if (!$id) {
    $maxOrden = $db->getMaxOrdenBanner();
    $orden = $maxOrden ? (int)$maxOrden + 1 : 1;
} else {
    $banner = $db->getBannerById($id);
    if ($banner) {
        $titulo            = (string)$banner['titulo'];
        $subtitulo         = (string)($banner['subtitulo'] ?? '');
        $enlace            = (string)($banner['enlace'] ?? '');
        $mostrar_boton     = (int)($banner['mostrar_boton'] ?? 0);
        $boton_texto       = trim((string)($banner['boton_texto'] ?? '')) !== '' ? (string)$banner['boton_texto'] : 'Conoce más';
        $orden             = (int)$banner['orden'];
        $activo            = (int)$banner['activo'];
        $imagen_url_actual = (string)$banner['imagen_url'];
    } else {
        header('Location: ver_banners.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo_post        = recibir_post('titulo');
    $subtitulo_post     = recibir_post('subtitulo');
    $enlace_raw         = trim((string)($_POST['enlace'] ?? ''));
    $mostrar_boton_post = (isset($_POST['mostrar_boton']) && (string)$_POST['mostrar_boton'] !== '0') ? 1 : 0;
    $boton_texto_post   = mb_substr(recibir_post('boton_texto'), 0, 60, 'UTF-8');
    $orden_post         = max(1, (int)($_POST['orden'] ?? 1));
    $activo_post        = (isset($_POST['activo']) && (string)$_POST['activo'] !== '0') ? 1 : 0;
    $imagen_final       = $imagen_url_actual;
    $nueva_img          = null;

    if (!validar_csrf()) {
        $mensaje = 'Token de seguridad inválido. Intenta guardar nuevamente.';
        $tipo_mensaje = 'danger';
    } elseif ($titulo_post === '') {
        $mensaje = 'El título principal es obligatorio.';
        $tipo_mensaje = 'danger';
    } else {
        try {
            $enlace_post = validar_enlace_banner_opcional($enlace_raw);

            if ($mostrar_boton_post === 1 && $enlace_post === '') {
                throw new RuntimeException('Para mostrar el botón en el banner debes indicar un Enlace de Destino.');
            }

            if ($mostrar_boton_post === 1 && $boton_texto_post === '') {
                $boton_texto_post = 'Conoce más';
            }

            // Si no hay enlace, asegurar que el botón quede desactivado
            if ($enlace_post === '') {
                $mostrar_boton_post = 0;
            }

            $nueva_img = procesar_imagen_segura('imagen', 'assets/img/banner', 'banner');
            if ($nueva_img !== null) {
                $imagen_final = $nueva_img;
            } elseif (!$id) {
                throw new RuntimeException('Debes seleccionar una imagen para el nuevo banner.');
            }

            $imagen_anterior = $imagen_url_actual;

            $db->beginTransaction();

            if ($id) {
                if ($orden !== $orden_post) {
                    $id_conflicto = $db->getBannerIdByOrden($orden_post, $id);
                    if ($id_conflicto) {
                        $db->updateBannerOrden($id_conflicto, $orden);
                    }
                }
                $db->updateBanner(
                    $id,
                    $titulo_post,
                    $subtitulo_post,
                    $imagen_final,
                    $orden_post,
                    $activo_post,
                    $enlace_post,
                    $mostrar_boton_post,
                    $boton_texto_post
                );
                $mensaje = 'Banner actualizado correctamente.';
                $imagen_url_actual = $imagen_final;
            } else {
                if ($db->getBannerIdByOrden($orden_post)) {
                    $db->shiftBannersOrden($orden_post);
                }
                $db->insertBanner(
                    $titulo_post,
                    $subtitulo_post,
                    $imagen_final,
                    $orden_post,
                    $activo_post,
                    $enlace_post,
                    $mostrar_boton_post,
                    $boton_texto_post
                );
                $mensaje = 'Banner creado exitosamente.';
                $titulo_post = '';
                $subtitulo_post = '';
                $enlace_post = '';
                $mostrar_boton_post = 0;
                $boton_texto_post = 'Conoce más';
                $activo_post = 1;
                $imagen_url_actual = '';

                $maxOrdenPost = $db->getMaxOrdenBanner();
                $orden_post = $maxOrdenPost ? (int)$maxOrdenPost + 1 : 1;
            }

            $db->commit();

            if ($id && $nueva_img !== null && $imagen_anterior !== '' && $imagen_anterior !== $imagen_final) {
                eliminar_archivo_imagen_seguro($imagen_anterior);
            }

            $tipo_mensaje  = 'success';
            $titulo        = $titulo_post;
            $subtitulo     = $subtitulo_post;
            $enlace        = $enlace_post;
            $mostrar_boton = $mostrar_boton_post;
            $boton_texto   = $boton_texto_post;
            $orden         = $orden_post;
            $activo        = $activo_post;

        } catch (RuntimeException $e) {
            $db->rollBack();
            if ($nueva_img !== null) {
                eliminar_archivo_imagen_seguro($nueva_img);
            }
            $mensaje = $e->getMessage();
            $tipo_mensaje = 'danger';
        } catch (Throwable $e) {
            $db->rollBack();
            if ($nueva_img !== null) {
                eliminar_archivo_imagen_seguro($nueva_img);
            }
            error_log('Error guardando banner: ' . $e->getMessage());
            $mensaje = 'Error en base de datos al guardar el banner. Verifica haber ejecutado la actualización SQL de fmru_banners.';
            $tipo_mensaje = 'danger';
        }
    }

    if ($tipo_mensaje === 'danger') {
        $titulo        = $titulo_post;
        $subtitulo     = $subtitulo_post;
        $enlace        = $enlace_raw;
        $mostrar_boton = $mostrar_boton_post;
        $boton_texto   = $boton_texto_post;
        $orden         = $orden_post;
        $activo        = $activo_post;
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
</head>
<body class="admin-panel">

<div class="d-flex">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <div class="flex-grow-1">
        <?php include __DIR__ . '/partials/topbar.php'; ?>

        <div class="container-fluid p-4">
            <div class="mb-4">
                <a href="ver_banners.php" class="btn btn-light border btn-sm shadow-sm">
                    <i class="bi bi-arrow-left"></i> Volver al listado
                </a>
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
                <div class="col-lg-8">
                    <div class="form-card">
                        <form method="POST" action="" enctype="multipart/form-data" id="bannerMainForm">
                            <?= csrf_campo() ?>

                            <div class="mb-3">
                                <label class="form-label fw-bold text-dark">Título Principal</label>
                                <input type="text" name="titulo" class="form-control" value="<?= e($titulo) ?>" required maxlength="150" placeholder="Ej. La Fuerza de las Serpientes">
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-bold text-dark">Subtítulo (Opcional)</label>
                                <input type="text" name="subtitulo" class="form-control" value="<?= e($subtitulo) ?>" maxlength="255" placeholder="Ej. Apoya a nuestras selecciones...">
                            </div>

                            <!-- BLOQUE INTERACTIVO: ENLACE EN IMAGEN Y BOTÓN OPCIONAL -->
                            <div class="bg-light p-3 p-md-4 rounded-3 border mb-4">
                                <h6 class="fw-bold text-dark mb-1">
                                    <i class="bi bi-cursor-fill text-danger me-1"></i>Enlace e Interacción del Banner (Opcional)
                                </h6>
                                <p class="text-muted small mb-3">
                                    Si colocas un enlace, <strong>toda la imagen del banner será clickeable</strong>. Adicionalmente puedes activar un botón visible con texto personalizado.
                                </p>

                                <div class="mb-3">
                                    <label class="form-label small fw-bold text-dark mb-1" for="enlaceBannerInput">
                                        Enlace de Destino (URL interna o externa)
                                    </label>
                                    <input type="text"
                                           name="enlace"
                                           id="enlaceBannerInput"
                                           class="form-control"
                                           maxlength="500"
                                           value="<?= e($enlace) ?>"
                                           placeholder="Ej. spt-varonil.php, evento.php?slug=cancun-7s-2026 o https://...">
                                    <div class="form-text">
                                        Acepta páginas del portal (<code>jornadas.php</code>, <code>index.php#directorio-section</code>) o enlaces externos (<code>https://...</code>). Déjalo vacío si no debe ser clickeable.
                                    </div>
                                </div>

                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input"
                                           type="checkbox"
                                           role="switch"
                                           name="mostrar_boton"
                                           id="mostrarBotonSwitch"
                                           value="1"
                                           <?= ((int)$mostrar_boton === 1) ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-bold text-dark" for="mostrarBotonSwitch">
                                        Incluir botón visible sobre el banner
                                    </label>
                                </div>

                                <div id="grupoTextoBotonBanner" class="mt-3 pt-3 border-top <?= ((int)$mostrar_boton === 1) ? '' : 'd-none' ?>">
                                    <label class="form-label small fw-bold text-dark mb-1" for="botonTextoInput">
                                        Texto del Botón
                                    </label>
                                    <input type="text"
                                           name="boton_texto"
                                           id="botonTextoInput"
                                           class="form-control fw-bold"
                                           style="max-width: 340px;"
                                           maxlength="60"
                                           value="<?= e($boton_texto) ?>"
                                           placeholder="Ej. Conoce más">
                                    <div class="form-text">Tanto el botón como toda la imagen dirigirán al enlace configurado arriba.</div>
                                </div>
                            </div>

                            <div class="row mb-4">
                                <div class="col-md-6 mb-3 mb-md-0">
                                    <label class="form-label fw-bold text-dark">Orden de Aparición</label>
                                    <input type="number" name="orden" class="form-control" value="<?= (int)$orden ?>" min="1" required>
                                    <div class="form-text">Si cambias el número, los demás se reordenarán.</div>
                                </div>
                                <div class="col-md-6 d-flex align-items-end">
                                    <div class="form-check form-switch mb-2">
                                        <input class="form-check-input" type="checkbox" role="switch" name="activo" id="activoSwitch" value="1" <?= ((int)$activo === 1) ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-bold text-dark" for="activoSwitch">Publicar</label>
                                    </div>
                                </div>
                            </div>

                            <hr class="text-muted">

                            <div class="mb-4">
                                <label class="form-label fw-bold text-dark">Imagen del Banner</label>

                                <?php if ($imagen_url_actual): ?>
                                    <div class="mb-3 text-center bg-light p-3 rounded border overflow-hidden">
                                        <p class="text-muted small mb-2 fw-bold text-uppercase">Imagen Actual</p>
                                        <img src="../<?= e($imagen_url_actual) ?>" alt="Banner Actual" class="current-image-banner img-fluid shadow-sm border">
                                    </div>
                                <?php endif; ?>

                                <input class="form-control" type="file" name="imagen" id="imagenFile" accept="image/jpeg, image/png, image/webp" <?= !$id ? 'required' : '' ?>>
                                <?= texto_ayuda_imagen('1920×1080 px', !$id) ?>
                            </div>

                            <div class="d-grid gap-2 mt-4">
                                <button type="submit" class="btn btn-primary btn-lg shadow-sm" style="background-color: #116436; border-color: #116436;">
                                    <i class="bi bi-save me-2"></i> Guardar Banner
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
document.addEventListener('DOMContentLoaded', function () {
    const switchBtn = document.getElementById('mostrarBotonSwitch');
    const grupoTexto = document.getElementById('grupoTextoBotonBanner');
    const inputEnlace = document.getElementById('enlaceBannerInput');
    const inputTexto = document.getElementById('botonTextoInput');
    const form = document.getElementById('bannerMainForm');

    function sincronizarEstadoBoton() {
        const activo = switchBtn.checked;
        grupoTexto.classList.toggle('d-none', !activo);
        inputEnlace.required = activo;
        if (activo && inputTexto.value.trim() === '') {
            inputTexto.value = 'Conoce más';
        }
    }

    switchBtn.addEventListener('change', sincronizarEstadoBoton);

    inputEnlace.addEventListener('focusout', function () {
        const val = this.value.trim();
        if (/^www\.[a-z0-9\-]+\.[a-z]{2,}/i.test(val)) {
            this.value = 'https://' + val;
        }
    });

    if (form) {
        form.addEventListener('reset', function () {
            setTimeout(sincronizarEstadoBoton, 20);
        });
    }

    sincronizarEstadoBoton();
});
</script>
</body>
</html>