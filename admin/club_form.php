<?php
// admin/club_form.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

if (!function_exists('e')) {
    function e($string): string {
        return htmlspecialchars((string)$string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

$estados_mexico = [
    'Aguascalientes', 'Baja California', 'Baja California Sur', 'Campeche', 'Chiapas',
    'Chihuahua', 'Ciudad de México', 'Coahuila', 'Colima', 'Durango', 'Estado de México',
    'Guanajuato', 'Guerrero', 'Hidalgo', 'Jalisco', 'Michoacán', 'Morelos', 'Nayarit',
    'Nuevo León', 'Oaxaca', 'Puebla', 'Querétaro', 'Quintana Roo', 'San Luis Potosí',
    'Sinaloa', 'Sonora', 'Tabasco', 'Tamaulipas', 'Tlaxcala', 'Veracruz', 'Yucatán', 'Zacatecas'
];

$grupos_edad_catalogo = [
    'Mayor',
    'Universitario',
    'Juvenil',
    'Infantil',
    'Infantil / Juvenil',
    'Mayor / Juvenil',
    'Todas las Edades'
];

$ramas_catalogo = [
    'Varonil / Femenil',
    'Varonil',
    'Femenil',
    'Mixto'
];

$id = isset($_GET['id']) ? max(0, (int)$_GET['id']) : 0;
$accion = $id > 0 ? 'Editar' : 'Registrar';
$custom_title = "{$accion} Club / Equipo";

$datos = [
    'codigo_externo'  => '',
    'nombre'          => '',
    'nombre_corto'    => '',
    'logo_url'        => null,
    'foto_equipo_url' => null,
    'grupo_edad'      => 'Mayor',
    'rama'            => 'Varonil / Femenil',
    'categoria'       => 'Mayor Varonil / Femenil',
    'estado'          => 'Ciudad de México',
    'entrenamiento'   => '',
    'contacto_nombre' => '',
    'email'           => '',
    'telefono'        => '',
    'facebook'        => '',
    'instagram'       => '',
    'sitio_web'       => '',
    'lat'             => '19.4326000',
    'lng'             => '-99.1332000',
    'activo'          => 1
];

if ($id > 0) {
    $existente = $db->getClubById($id);
    if (!$existente) {
        header('Location: ver_clubes.php');
        exit;
    }
    $datos = array_merge($datos, $existente);
}

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    $codigo_ext_post = mb_substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', recibir_post('codigo_externo')) ?? '', 0, 30, 'UTF-8');
    $nombre_post     = mb_substr(recibir_post('nombre'), 0, 140, 'UTF-8');
    $corto_post      = mb_strtoupper(mb_substr(recibir_post('nombre_corto'), 0, 12, 'UTF-8'), 'UTF-8');
    $grupo_edad_post = in_array($_POST['grupo_edad'] ?? '', $grupos_edad_catalogo, true) ? (string)$_POST['grupo_edad'] : 'Mayor';
    $rama_post       = in_array($_POST['rama'] ?? '', $ramas_catalogo, true) ? (string)$_POST['rama'] : 'Varonil / Femenil';
    $categoria_post  = mb_substr(recibir_post('categoria'), 0, 120, 'UTF-8');
    $estado_post     = recibir_post('estado');
    $entrena_post    = mb_substr(recibir_post('entrenamiento'), 0, 255, 'UTF-8');

    $contacto_nom    = mb_substr(recibir_post('contacto_nombre'), 0, 120, 'UTF-8');
    $email_raw       = trim((string)($_POST['email'] ?? ''));
    $tel_post        = mb_substr(preg_replace('/[^0-9+\-\s()ext\.]/i', '', recibir_post('telefono')) ?? '', 0, 40, 'UTF-8');

    $fb_raw          = trim((string)($_POST['facebook'] ?? ''));
    $ig_raw          = trim((string)($_POST['instagram'] ?? ''));
    $web_raw         = trim((string)($_POST['sitio_web'] ?? ''));

    $lat_raw         = trim((string)($_POST['lat'] ?? ''));
    $lng_raw         = trim((string)($_POST['lng'] ?? ''));
    $activo_post     = (isset($_POST['activo']) && (string)$_POST['activo'] !== '0') ? 1 : 0;

    $quitar_logo     = isset($_POST['eliminar_logo_actual']) && $_POST['eliminar_logo_actual'] === '1';
    $quitar_foto     = isset($_POST['eliminar_foto_actual']) && $_POST['eliminar_foto_actual'] === '1';

    $logo_anterior   = (string)($datos['logo_url'] ?? '');
    $foto_anterior   = (string)($datos['foto_equipo_url'] ?? '');

    $logo_final      = $quitar_logo ? null : ($logo_anterior !== '' ? $logo_anterior : null);
    $foto_final      = $quitar_foto ? null : ($foto_anterior !== '' ? $foto_anterior : null);

    $nuevo_logo      = null;
    $nueva_foto      = null;

    try {
        if (!validar_csrf()) {
            throw new RuntimeException('Token de seguridad inválido. Recarga la página e intenta nuevamente.');
        }
        if ($nombre_post === '') {
            throw new RuntimeException('El nombre del Club o Equipo es obligatorio.');
        }
        if (!in_array($estado_post, $estados_mexico, true)) {
            throw new RuntimeException('Selecciona un Estado válido de la República Mexicana.');
        }

        if ($categoria_post === '') {
            $categoria_post = ($rama_post === 'Mixto') ? $grupo_edad_post : ($grupo_edad_post . ' ' . $rama_post);
        }

        $email_limpio = '';
        if ($email_raw !== '') {
            $validado = filter_var($email_raw, FILTER_VALIDATE_EMAIL);
            if ($validado === false) {
                throw new RuntimeException('El correo electrónico del club no tiene un formato válido.');
            }
            $email_limpio = mb_substr($validado, 0, 120, 'UTF-8');
        }

        $fb_limpio = ($fb_raw !== '' && $fb_raw !== '#') ? validar_url_externa_opcional($fb_raw, 'Facebook') : '';
        $ig_limpio = ($ig_raw !== '' && $ig_raw !== '#') ? validar_url_externa_opcional($ig_raw, 'Instagram') : '';

        // URL SportsPlus Opcional (acepta vacío, ID numérico ej. 94345 o https://fmru.playsports.plus/team/94345)
        $web_limpio = '';
        if ($web_raw !== '' && $web_raw !== '#') {
            $candidato_sp = preg_match('/^\d{3,10}$/', $web_raw) === 1
                ? 'https://fmru.playsports.plus/team/' . $web_raw
                : $web_raw;

            if (function_exists('validar_url_sportsplus_opcional')) {
                $web_limpio = validar_url_sportsplus_opcional($candidato_sp, 'URL Equipo SportsPlus');
            } else {
                $web_limpio = validar_url_externa_opcional($candidato_sp, 'URL Equipo SportsPlus');
            }
        }

        $lat_val = null;
        $lng_val = null;
        if ($lat_raw !== '' && $lng_raw !== '') {
            if (!is_numeric($lat_raw) || !is_numeric($lng_raw)) {
                throw new RuntimeException('Las coordenadas GPS (Latitud y Longitud) deben ser numéricas.');
            }
            $lat_num = (float)$lat_raw;
            $lng_num = (float)$lng_raw;
            if ($lat_num < -90 || $lat_num > 90 || $lng_num < -180 || $lng_num > 180) {
                throw new RuntimeException('Las coordenadas GPS están fuera de rango geográfico.');
            }
            $lat_val = number_format($lat_num, 7, '.', '');
            $lng_val = number_format($lng_num, 7, '.', '');
        }

        $nuevo_logo = procesar_imagen_segura('logo_file', 'assets/img/clubes', 'escudo', true);
        if ($nuevo_logo !== null) {
            $logo_final = $nuevo_logo;
        }

        $nueva_foto = procesar_imagen_segura('foto_equipo_file', 'assets/img/clubes', 'equipo', false);
        if ($nueva_foto !== null) {
            $foto_final = $nueva_foto;
        }

        $payload = [
            'codigo_externo'  => $codigo_ext_post !== '' ? $codigo_ext_post : null,
            'nombre'          => $nombre_post,
            'nombre_corto'    => $corto_post !== '' ? $corto_post : null,
            'logo_url'        => $logo_final,
            'foto_equipo_url' => $foto_final,
            'grupo_edad'      => $grupo_edad_post,
            'rama'            => $rama_post,
            'categoria'       => $categoria_post,
            'estado'          => $estado_post,
            'entrenamiento'   => $entrena_post,
            'contacto_nombre' => $contacto_nom,
            'email'           => $email_limpio,
            'telefono'        => $tel_post,
            'facebook'        => $fb_limpio,
            'instagram'       => $ig_limpio,
            'sitio_web'       => $web_limpio,
            'lat'             => $lat_val,
            'lng'             => $lng_val,
            'activo'          => $activo_post
        ];

        $db->beginTransaction();
        if ($id > 0) {
            $db->updateClub($id, $payload);
        } else {
            $db->insertClub($payload);
        }
        $db->commit();

        if ($logo_anterior !== '' && $logo_anterior !== (string)$logo_final) {
            eliminar_archivo_imagen_seguro($logo_anterior);
        }
        if ($foto_anterior !== '' && $foto_anterior !== (string)$foto_final) {
            eliminar_archivo_imagen_seguro($foto_anterior);
        }

        $msg_exito = $id > 0
            ? "Club «{$nombre_post}» actualizado correctamente."
            : "Club «{$nombre_post}» registrado exitosamente.";

        $_SESSION['flash_mensaje'] = $msg_exito;
        $_SESSION['flash_tipo']    = 'success';

        if ($es_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'       => true,
                'status'   => 'success',
                'message'  => $msg_exito,
                'redirect' => 'ver_clubes.php'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: ver_clubes.php');
        exit;

    } catch (RuntimeException $e) {
        $db->rollBack();
        if ($nuevo_logo !== null) eliminar_archivo_imagen_seguro($nuevo_logo);
        if ($nueva_foto !== null) eliminar_archivo_imagen_seguro($nueva_foto);
        $mensaje = $e->getMessage();
        $tipo_mensaje = 'danger';
    } catch (Throwable $e) {
        $db->rollBack();
        if ($nuevo_logo !== null) eliminar_archivo_imagen_seguro($nuevo_logo);
        if ($nueva_foto !== null) eliminar_archivo_imagen_seguro($nueva_foto);
        error_log('Error guardando club: ' . $e->getMessage());
        $mensaje = 'Error interno al guardar el club en la base de datos.';
        $tipo_mensaje = 'danger';
    }

    if ($es_ajax && $tipo_mensaje === 'danger') {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'status' => 'danger', 'message' => $mensaje], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $datos = array_merge($datos, [
        'codigo_externo'  => $codigo_ext_post,
        'nombre'          => $nombre_post,
        'nombre_corto'    => $corto_post,
        'grupo_edad'      => $grupo_edad_post,
        'rama'            => $rama_post,
        'categoria'       => $categoria_post,
        'estado'          => $estado_post,
        'entrenamiento'   => $entrena_post,
        'contacto_nombre' => $contacto_nom,
        'email'           => $email_raw,
        'telefono'        => $tel_post,
        'facebook'        => $fb_raw,
        'instagram'       => $ig_raw,
        'sitio_web'       => $web_raw,
        'lat'             => $lat_raw,
        'lng'             => $lng_raw,
        'activo'          => $activo_post
    ]);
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
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link href="css/admin.css" rel="stylesheet">
    <style>
        /* Estilos del Modal Masivo homologados con el Importador de Histórico */
        #modalMasivoClubes .modal-dialog {
            max-width: 580px;
        }
        .modal-excel-info-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 16px;
        }
        .modal-excel-cols {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.78rem;
            color: #d63384;
            line-height: 1.55;
            display: block;
            word-break: break-word;
        }
        .btn-masivo-fmru {
            background-color: #116436;
            border-color: #116436;
            color: #ffffff;
            font-weight: 700;
            transition: background-color 0.2s ease, transform 0.15s ease;
        }
        .btn-masivo-fmru:hover,
        .btn-masivo-fmru:focus {
            background-color: #004323;
            border-color: #004323;
            color: #ffffff;
        }
    </style>
</head>
<body class="admin-panel">

<div class="d-flex">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <div class="flex-grow-1">
        <?php include __DIR__ . '/partials/topbar.php'; ?>

        <div class="container-fluid p-4">
            <div class="mb-4">
                <a href="ver_clubes.php" class="btn btn-light border btn-sm shadow-sm">
                    <i class="bi bi-arrow-left"></i> Volver al listado de Clubes
                </a>
            </div>

            <?php if ($mensaje !== ''): ?>
                <div class="alert alert-<?= e($tipo_mensaje) ?> alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                    <div><?= e($mensaje) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endif; ?>

            <div class="row justify-content-center">
                <div class="col-xl-10">
                    <div class="form-card">

                        <!-- ENCABEZADO ESTILO HISTÓRICO: TÍTULO A LA IZQUIERDA + BOTÓN MASIVO A LA DERECHA -->
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 border-bottom pb-3 mb-4">
                            <h4 class="fw-bold text-dark mb-0 d-flex align-items-center">
                                <i class="bi <?= $id > 0 ? 'bi-pencil-square text-primary' : 'bi-shield-plus text-success' ?> me-2" aria-hidden="true"></i>
                                <span><?= $id > 0 ? 'Editar Registro de Club' : 'Nuevo Registro de Club' ?></span>
                            </h4>

                            <?php if ($id === 0): ?>
                            <button type="button"
                                    class="btn btn-sm btn-masivo-fmru px-3 py-2 rounded-2 shadow-sm d-inline-flex align-items-center"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalMasivoClubes">
                                <i class="bi bi-file-earmark-excel-fill me-2" aria-hidden="true"></i>Masivo
                            </button>
                            <?php endif; ?>
                        </div>

                        <!-- FORMULARIO MANUAL INDIVIDUAL -->
                        <form method="POST" action="" enctype="multipart/form-data">
                            <?= csrf_campo() ?>

                            <!-- 1. IDENTIFICACIÓN Y CLASIFICACIÓN -->
                            <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">
                                <i class="bi bi-shield-shaded text-success me-2"></i>1. Identificación del Club / Equipo
                            </h5>

                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold text-dark">Nombre del Club o Equipo <span class="text-danger">*</span></label>
                                    <input type="text" name="nombre" class="form-control fw-bold" maxlength="140" value="<?= e($datos['nombre']) ?>" placeholder="Ej. Black Thunder RC o Abejas Universidad de Guanajuato" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold text-dark">Siglas / Nombre Corto</label>
                                    <input type="text" name="nombre_corto" class="form-control text-uppercase fw-bold" maxlength="12" value="<?= e((string)$datos['nombre_corto']) ?>" placeholder="Ej. BTC / UNAM">
                                    <div class="form-text">Se muestra si aún no tiene escudo.</div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-dark">Grupo de Edad (Age Group)</label>
                                    <select name="grupo_edad" id="selGrupoEdad" class="form-select">
                                        <?php foreach ($grupos_edad_catalogo as $ge): ?>
                                            <option value="<?= e($ge) ?>" <?= ($datos['grupo_edad'] === $ge) ? 'selected' : '' ?>><?= e($ge) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-dark">División / Rama</label>
                                    <select name="rama" id="selRama" class="form-select">
                                        <?php foreach ($ramas_catalogo as $rm): ?>
                                            <option value="<?= e($rm) ?>" <?= ($datos['rama'] === $rm) ? 'selected' : '' ?>><?= e($rm) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-dark">Etiqueta Pública de Categoría <span class="text-danger">*</span></label>
                                    <input type="text" name="categoria" id="inpCategoriaPublica" class="form-control fw-semibold" maxlength="120" value="<?= e($datos['categoria']) ?>" required>
                                    <div class="form-text">Texto visible en la columna Categoría del Home.</div>
                                </div>
                            </div>

                            <!-- 2. IMÁGENES DEL EQUIPO (ESCUDO + FOTO GRUPAL) -->
                            <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">
                                <i class="bi bi-images text-danger me-2"></i>2. Imágenes del Equipo
                            </h5>

                            <div class="row g-4 mb-5">
                                <div class="col-md-6">
                                    <div class="bg-light p-3 rounded-3 border h-100 d-flex flex-column">
                                        <label class="form-label fw-bold text-dark mb-2">
                                            <i class="bi bi-patch-check-fill text-success me-1"></i>Escudo / Logo Oficial
                                        </label>
                                        <?php if (!empty($datos['logo_url'])): ?>
                                            <div class="text-center bg-white p-2 rounded border mb-2">
                                                <img src="../<?= e($datos['logo_url']) ?>" alt="Escudo actual" class="img-thumbnail border-0" style="max-height: 110px; object-fit: contain;">
                                            </div>
                                            <div class="form-check small mb-2">
                                                <input class="form-check-input" type="checkbox" name="eliminar_logo_actual" id="chkQuitarLogo" value="1">
                                                <label class="form-check-label text-danger fw-semibold" for="chkQuitarLogo">Eliminar escudo actual y mostrar siglas</label>
                                            </div>
                                        <?php endif; ?>
                                        <input type="file" name="logo_file" class="form-control form-control-sm mt-auto" accept="image/jpeg, image/png, image/webp, image/svg+xml">
                                        <?= texto_ayuda_imagen('400×400 px cuadrado/transparente', false, false, true) ?>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="bg-light p-3 rounded-3 border h-100 d-flex flex-column">
                                        <label class="form-label fw-bold text-dark mb-2">
                                            <i class="bi bi-camera-fill text-primary me-1"></i>Fotografía del Equipo / Plantel
                                        </label>
                                        <?php if (!empty($datos['foto_equipo_url'])): ?>
                                            <div class="text-center bg-white p-2 rounded border mb-2">
                                                <img src="../<?= e($datos['foto_equipo_url']) ?>" alt="Foto del equipo actual" class="img-thumbnail border-0" style="max-height: 110px; object-fit: cover;">
                                            </div>
                                            <div class="form-check small mb-2">
                                                <input class="form-check-input" type="checkbox" name="eliminar_foto_actual" id="chkQuitarFoto" value="1">
                                                <label class="form-check-label text-danger fw-semibold" for="chkQuitarFoto">Eliminar fotografía del equipo</label>
                                            </div>
                                        <?php endif; ?>
                                        <input type="file" name="foto_equipo_file" class="form-control form-control-sm mt-auto" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1200×800 px horizontal (ficha del club)', false, false, false) ?>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. CONTACTO + REDES + URL SPORTSPLUS OPCIONAL -->
                            <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">
                                <i class="bi bi-person-lines-fill text-primary me-2"></i>3. Responsable, Contacto y Perfil SportsPlus
                            </h5>

                            <div class="row g-3 mb-5">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-dark">Nombre de Contacto</label>
                                    <input type="text" name="contacto_nombre" class="form-control" maxlength="120" value="<?= e((string)$datos['contacto_nombre']) ?>" placeholder="Ej. Marcos Amadeo">
                                    <div class="form-text">Opcional: se muestra en la tarjeta del mapa.</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-dark">Correo Electrónico</label>
                                    <input type="email" name="email" class="form-control" maxlength="120" value="<?= e((string)$datos['email']) ?>" placeholder="contacto@clubrugby.mx">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-dark">Teléfono / WhatsApp</label>
                                    <input type="text" name="telefono" class="form-control" maxlength="40" value="<?= e((string)$datos['telefono']) ?>" placeholder="Ej. +52 55 1234 5678">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted"><i class="bi bi-facebook text-primary me-1"></i>Facebook (Opcional)</label>
                                    <input type="text" name="facebook" class="form-control form-control-sm js-ext-url" maxlength="500" value="<?= e((string)$datos['facebook']) ?>" placeholder="https://www.facebook.com/...">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted"><i class="bi bi-instagram text-danger me-1"></i>Instagram (Opcional)</label>
                                    <input type="text" name="instagram" class="form-control form-control-sm js-ext-url" maxlength="500" value="<?= e((string)$datos['instagram']) ?>" placeholder="https://www.instagram.com/...">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">
                                        <i class="bi bi-window-stack text-success me-1"></i>URL Equipo SportsPlus (Opcional)
                                    </label>
                                    <input type="text"
                                           name="sitio_web"
                                           id="inpSportsPlusEquipo"
                                           class="form-control form-control-sm"
                                           maxlength="500"
                                           value="<?= e((string)$datos['sitio_web']) ?>"
                                           placeholder="https://fmru.playsports.plus/team/94345">
                                    <div class="form-text">Enlace público del equipo en SportsPlus para su ficha individual.</div>
                                </div>
                            </div>

                            <!-- 4. SEDE, ESTADO Y MAPA GPS -->
                            <h5 class="fw-bold text-dark mb-3 border-bottom pb-2">
                                <i class="bi bi-geo-alt-fill text-danger me-2"></i>4. Ubicación, Sede y Entrenamientos
                            </h5>

                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-dark">Estado <span class="text-danger">*</span></label>
                                    <select name="estado" class="form-select fw-semibold" required>
                                        <?php foreach ($estados_mexico as $est): ?>
                                            <option value="<?= e($est) ?>" <?= ($datos['estado'] === $est) ? 'selected' : '' ?>><?= e($est) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label fw-bold text-dark">Campo / Sede y Horarios de Entrenamiento</label>
                                    <input type="text" name="entrenamiento" class="form-control" maxlength="255" value="<?= e((string)$datos['entrenamiento']) ?>" placeholder="Ej. Mar y Jue: 20:00 hrs. Deportivo Xochimilco">
                                </div>
                            </div>

                            <p class="text-muted small mb-2">Haz clic en cualquier punto del mapa (o arrastra el marcador) para fijar la ubicación exacta del club:</p>
                            <div id="mapaPickerClub" class="rounded-3 border shadow-sm mb-3" style="height: 280px; width: 100%;"></div>

                            <div class="row g-3 mb-4 align-items-end">
                                <div class="col-sm-4">
                                    <label class="form-label small fw-bold text-muted mb-1">Latitud GPS</label>
                                    <input type="text" name="lat" id="inpLatClub" class="form-control form-control-sm" value="<?= e((string)$datos['lat']) ?>" placeholder="19.4326000">
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label small fw-bold text-muted mb-1">Longitud GPS</label>
                                    <input type="text" name="lng" id="inpLngClub" class="form-control form-control-sm" value="<?= e((string)$datos['lng']) ?>" placeholder="-99.1332000">
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-check form-switch mb-1">
                                        <input class="form-check-input" type="checkbox" role="switch" name="activo" id="activoSwitchClub" value="1" <?= ((int)$datos['activo'] === 1) ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-bold text-dark" for="activoSwitchClub">Publicar</label>
                                    </div>
                                </div>
                            </div>

                            <div class="d-grid mt-4">
                                <button type="submit" class="btn btn-primary btn-lg shadow-sm" style="background-color: #116436; border-color: #116436;">
                                    <i class="bi bi-save me-2"></i> Guardar Club / Equipo
                                </button>
                            </div>
                        </form>

                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php if ($id === 0): ?>
<!-- MODAL BOOTSTRAP 5.3: IMPORTACIÓN MASIVA DE CLUBES (FUERA DEL FORMULARIO PRINCIPAL) -->
<div class="modal fade" id="modalMasivoClubes" tabindex="-1" aria-labelledby="modalMasivoClubesLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form id="formModalMasivoClubes" data-no-resilience="true" enctype="multipart/form-data">
                <?= csrf_campo() ?>

                <div class="modal-header border-0 pt-4 px-4 pb-2">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <h5 class="modal-title fw-bold text-dark d-flex align-items-center mb-0" id="modalMasivoClubesLabel">
                            <i class="bi bi-file-earmark-excel-fill me-2 fs-4" style="color: #116436;" aria-hidden="true"></i>
                            Importar Clubes (.xlsx / .csv)
                        </h5>
                        <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">
                            Sin Imágenes
                        </span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body px-4 py-3">
                    <div id="alertaModalMasivoClubes"></div>

                    <!-- Caja informativa con columnas, nota y botones de plantilla -->
                    <div class="modal-excel-info-box mb-3">
                        <div class="fw-bold text-dark small mb-2">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Columnas esperadas en la Hoja 1:
                        </div>

                        <span class="modal-excel-cols mb-2">
                            <strong>Nombre del Club*</strong> | Siglas | Grupo de Edad | División / Rama | Categoría Pública | <strong>Estado*</strong> | Sede y Horarios | Nombre Contacto | Correo Electrónico | Teléfono | Facebook | Instagram | <strong class="text-success">URL SportsPlus (Opcional)</strong> | Latitud | Longitud
                        </span>

                        <p class="text-muted small mb-2 lh-sm">
                            Solo <strong>Nombre del Club</strong> y <strong>Estado</strong> son obligatorios; la columna <strong>URL SportsPlus (Opcional)</strong> puede quedar vacía y las imágenes se cargan individualmente para evitar errores de rutas.
                        </p>

                        <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                            <a href="procesar_excel_clubes.php?plantilla=vacia&fmt=xlsx" class="btn btn-sm btn-outline-success bg-white fw-semibold">
                                <i class="bi bi-download me-1" aria-hidden="true"></i>Plantilla (.xlsx)
                            </a>
                            <a href="procesar_excel_clubes.php?plantilla=vacia&fmt=csv" class="btn btn-sm btn-outline-secondary bg-white fw-semibold">
                                <i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>CSV (.csv)
                            </a>
                            <a href="procesar_excel_clubes.php?plantilla=actuales&fmt=xlsx" class="btn btn-sm btn-outline-dark bg-white fw-semibold">
                                <i class="bi bi-table me-1" aria-hidden="true"></i>Exportar Actuales
                            </a>
                        </div>
                    </div>

                    <!-- Selección de archivo -->
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark mb-2" for="inpArchivoMasivoClubes">
                            Selecciona tu archivo (.xlsx o .csv)
                        </label>
                        <input type="file"
                               name="archivo_excel_clubes"
                               id="inpArchivoMasivoClubes"
                               class="form-control"
                               accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                               required>
                        <div class="form-text mt-1">Tamaño máximo permitido: 2 MB.</div>
                    </div>

                    <!-- Modo de carga con Radio Buttons estilo Histórico -->
                    <div class="mb-3">
                        <div class="fw-bold text-dark mb-2">Modo de carga</div>
                        <div class="form-check mb-2">
                            <input class="form-check-input"
                                   type="radio"
                                   name="modo_importacion"
                                   id="radModoActualizarClubes"
                                   value="actualizar_insertar"
                                   checked>
                            <label class="form-check-label small text-dark" for="radModoActualizarClubes">
                                <strong>Actualizar existentes y añadir nuevos</strong> conservando escudos y fotos
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input"
                                   type="radio"
                                   name="modo_importacion"
                                   id="radModoSoloNuevosClubes"
                                   value="solo_nuevos">
                            <label class="form-check-label small text-dark" for="radModoSoloNuevosClubes">
                                <strong>Añadir solo nuevos</strong> conservando sin cambios los clubes existentes
                            </label>
                        </div>
                    </div>

                    <!-- Interruptor de publicación inmediata -->
                    <div class="border rounded-3 p-2 px-3 bg-light">
                        <div class="form-check form-switch mb-0 d-flex align-items-center gap-2">
                            <input class="form-check-input mt-0"
                                   type="checkbox"
                                   role="switch"
                                   name="publicar_nuevos"
                                   id="switchPublicarMasivoClubes"
                                   value="1"
                                   checked
                                   style="width: 2.35em; height: 1.25em; cursor: pointer;">
                            <label class="form-check-label small fw-semibold text-dark" for="switchPublicarMasivoClubes" style="cursor: pointer;">
                                Publicar clubes nuevos inmediatamente en el portal público
                            </label>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 px-4 pb-4 pt-2">
                    <button type="button" class="btn btn-light border fw-semibold px-3" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" id="btnSubmitModalMasivoClubes" class="btn btn-masivo-fmru px-4">
                        <i class="bi bi-cloud-arrow-up-fill me-1" aria-hidden="true"></i> Procesar Excel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Autocompletar etiqueta pública de Categoría
    const selEdad = document.getElementById('selGrupoEdad');
    const selRama = document.getElementById('selRama');
    const inpCat  = document.getElementById('inpCategoriaPublica');

    function sugerirCategoria() {
        const g = selEdad.value;
        const r = selRama.value;
        inpCat.value = (r === 'Mixto' || g === 'Todas las Edades') ? g : `${g} ${r}`;
        inpCat.dispatchEvent(new Event('input', { bubbles: true }));
    }
    selEdad.addEventListener('change', sugerirCategoria);
    selRama.addEventListener('change', sugerirCategoria);

    // 2. Normalizar URLs de redes sociales y enlace SportsPlus
    document.querySelectorAll('.js-ext-url').forEach(inp => {
        inp.addEventListener('focusout', function () {
            const v = this.value.trim();
            if (/^www\.[a-z0-9\-]+\.[a-z]{2,}/i.test(v)) this.value = 'https://' + v;
        });
    });

    const inpSp = document.getElementById('inpSportsPlusEquipo');
    if (inpSp) {
        inpSp.addEventListener('focusout', function () {
            const v = this.value.trim();
            if (/^\d{3,10}$/.test(v)) {
                this.value = 'https://fmru.playsports.plus/team/' + v;
            } else if (/^fmru\.playsports\.plus(\/|$)/i.test(v)) {
                this.value = 'https://' + v;
            }
        });
    }

    // 3. Controlador OWASP DOM-Safe del Modal Masivo de Clubes
    const modalElMasivo = document.getElementById('modalMasivoClubes');
    const formMasivo    = document.getElementById('formModalMasivoClubes');
    const fileMasivo    = document.getElementById('inpArchivoMasivoClubes');
    const btnMasivo     = document.getElementById('btnSubmitModalMasivoClubes');
    const boxAlerta     = document.getElementById('alertaModalMasivoClubes');
    const MAX_EXCEL_BYTES = 2 * 1024 * 1024; // 2 MB exactos

    function pintarAlertaModal(tipo, texto) {
        if (!boxAlerta) return;
        boxAlerta.replaceChildren();
        const div = document.createElement('div');
        div.className = `alert alert-${tipo} small fw-semibold py-2 px-3 mb-3 d-flex align-items-center`;
        div.setAttribute('role', 'alert');

        const ic = document.createElement('i');
        ic.className = `bi ${tipo === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'} me-2 fs-6 flex-shrink-0`;
        ic.setAttribute('aria-hidden', 'true');

        const sp = document.createElement('span');
        sp.textContent = texto;

        div.append(ic, sp);
        boxAlerta.appendChild(div);
    }

    function validarArchivoExcelCliente(file) {
        if (!file) {
            return 'Selecciona primero un archivo Excel (.xlsx) o CSV (.csv).';
        }
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (!['xlsx', 'csv'].includes(ext)) {
            return `Formato no válido en «${file.name}». Usa únicamente archivos .xlsx o .csv.`;
        }
        if (file.size <= 0) {
            return `El archivo «${file.name}» está vacío.`;
        }
        if (file.size > MAX_EXCEL_BYTES) {
            const mb = (file.size / (1024 * 1024)).toFixed(2);
            return `El archivo «${file.name}» pesa ${mb} MB y supera el límite máximo permitido de 2.00 MB.`;
        }
        return '';
    }

    if (fileMasivo) {
        fileMasivo.addEventListener('change', function () {
            if (boxAlerta) boxAlerta.replaceChildren();
            if (!this.files || this.files.length === 0) return;

            const errorMsg = validarArchivoExcelCliente(this.files[0]);
            if (errorMsg !== '') {
                pintarAlertaModal('danger', errorMsg);
                this.value = '';
            }
        });
    }

    if (modalElMasivo && formMasivo) {
        modalElMasivo.addEventListener('hidden.bs.modal', function () {
            if (boxAlerta) boxAlerta.replaceChildren();
            if (fileMasivo) fileMasivo.value = '';
        });

        formMasivo.addEventListener('submit', async function (e) {
            e.preventDefault();

            const archivo = fileMasivo && fileMasivo.files ? fileMasivo.files[0] : null;
            const errorPrevio = validarArchivoExcelCliente(archivo);
            if (errorPrevio !== '') {
                pintarAlertaModal('danger', errorPrevio);
                return;
            }

            const htmlOriginal = btnMasivo.innerHTML;
            btnMasivo.disabled = true;
            btnMasivo.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Procesando...';

            try {
                const resp = await fetch('procesar_excel_clubes.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(formMasivo),
                    credentials: 'same-origin'
                });
                const data = await resp.json();

                if (!resp.ok || !data.ok) {
                    pintarAlertaModal('danger', data.message || 'No se pudo procesar el archivo Excel.');
                } else {
                    pintarAlertaModal('success', data.message);
                    setTimeout(() => { window.location.href = 'ver_clubes.php'; }, 950);
                }
            } catch (err) {
                pintarAlertaModal('danger', 'Error de red al subir el archivo Excel. Verifica tu conexión.');
            } finally {
                btnMasivo.disabled = false;
                btnMasivo.innerHTML = htmlOriginal;
            }
        });
    }

    // 4. Selector interactivo GPS con Leaflet
    if (typeof L === 'undefined') return;
    const latEl = document.getElementById('inpLatClub');
    const lngEl = document.getElementById('inpLngClub');
    const lat0  = parseFloat(latEl.value) || 19.4326;
    const lng0  = parseFloat(lngEl.value) || -99.1332;

    const map = L.map('mapaPickerClub').setView([lat0, lng0], <?= $id > 0 ? 12 : 5 ?>);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap'
    }).addTo(map);

    const marker = L.marker([lat0, lng0], { draggable: true }).addTo(map);

    function fijarCoords(ll) {
        latEl.value = ll.lat.toFixed(7);
        lngEl.value = ll.lng.toFixed(7);
        latEl.dispatchEvent(new Event('input', { bubbles: true }));
    }

    map.on('click', e => { marker.setLatLng(e.latlng); fijarCoords(e.latlng); });
    marker.on('dragend', () => fijarCoords(marker.getLatLng()));
});
</script>
</body>
</html>