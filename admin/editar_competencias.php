<?php
// admin/editar_competencias.php
require_once __DIR__ . '/config/seguridad.php';
exigir_sesion_admin();
require_once __DIR__ . '/config/db.php';
global $db;

// Bandera central para mostrar u ocultar la columna MVP (cambiar a true en el futuro si se requiere)
$mostrar_columna_mvp = false;

// Respaldo defensivo si aún no se pega la función en seguridad.php
if (!function_exists('validar_url_externa_opcional')) {
    function validar_url_externa_opcional(string $url_raw, string $titulo_referencia = ''): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '') return '';
        if (preg_match('/^www\.[a-z0-9\-]+\.[a-z]{2,}/i', $url) === 1) $url = 'https://' . $url;
        $url = str_replace(' ', '%20', $url);
        $partes  = parse_url($url);
        $esquema = strtolower((string)($partes['scheme'] ?? ''));
        $host    = (string)($partes['host'] ?? '');
        if (strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false || !in_array($esquema, ['https', 'http'], true) || $host === '') {
            $ref = $titulo_referencia !== '' ? " en la tarjeta «{$titulo_referencia}»" : '';
            throw new RuntimeException("El enlace externo{$ref} no es válido. Debe iniciar con https:// o http://.");
        }
        return $url;
    }
}

/**
 * Procesa y sanitiza bajo normas OWASP el histórico de campeones de cualquier pestaña.
 */
function procesar_historico_competencia_post(string $prefijo): array {
    $h_temp = is_array($_POST["{$prefijo}_hist_temporada"] ?? null) ? $_POST["{$prefijo}_hist_temporada"] : [];
    $h_camp = is_array($_POST["{$prefijo}_hist_campeon"] ?? null) ? $_POST["{$prefijo}_hist_campeon"] : [];
    $h_sub  = is_array($_POST["{$prefijo}_hist_subcampeon"] ?? null) ? $_POST["{$prefijo}_hist_subcampeon"] : [];
    $h_mvp  = is_array($_POST["{$prefijo}_hist_mvp"] ?? null) ? $_POST["{$prefijo}_hist_mvp"] : [];

    $limpiar = static function ($val, int $max = 140): string {
        $txt = strip_tags(trim((string)$val));
        $txt = ltrim($txt, "=+@\t\r ");
        return mb_substr($txt, 0, $max, 'UTF-8');
    };

    $resultado = [];
    for ($i = 0, $total = count($h_temp); $i < $total; $i++) {
        $temp_limpio = $limpiar($h_temp[$i] ?? '', 60);
        if ($temp_limpio !== '') {
            $camp_limpio = $limpiar($h_camp[$i] ?? '', 140);
            $sub_limpio  = $limpiar($h_sub[$i] ?? '', 140);
            $mvp_limpio  = $limpiar($h_mvp[$i] ?? '', 140);

            $resultado[] = [
                'temporada'  => $temp_limpio,
                'campeon'    => $camp_limpio !== '' ? $camp_limpio : '-',
                'subcampeon' => $sub_limpio !== '' ? $sub_limpio : '-',
                'mvp'        => $mvp_limpio
            ];
        }
    }

    return $resultado;
}

/**
 * Valida enlaces de botones CTA bajo normas OWASP:
 * Permite URLs http/https externas, enlaces mailto: válidos y rutas internas relativas seguras (con o sin ancla #).
 */
function validar_enlace_cta_competencia(string $url_raw, string $referencia = ''): string {
    $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
    if ($url === '' || $url === '#') {
        return '';
    }

    if (preg_match('/^www\.[a-z0-9\-]+\.[a-z]{2,}/i', $url) === 1) {
        $url = 'https://' . $url;
    }

    $url = str_replace(' ', '%20', $url);
    if (strlen($url) > 500) {
        throw new RuntimeException("El enlace en «{$referencia}» excede los 500 caracteres permitidos.");
    }

    // Permitir enlaces de correo electrónico válidos (mailto:correo@dominio.com)
    if (stripos($url, 'mailto:') === 0) {
        $correo = substr($url, 7);
        if (filter_var($correo, FILTER_VALIDATE_EMAIL) !== false) {
            return 'mailto:' . $correo;
        }
        throw new RuntimeException("El correo indicado en «{$referencia}» no tiene un formato válido.");
    }

    // Permitir rutas internas del portal y anclas (ej. documentos.php, jornadas.php, index.php#directorio-section)
    $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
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

    // Si tiene protocolo, exigir http/https válido
    return validar_url_externa_opcional($url, $referencia);
}

/**
 * Empaqueta y sanitiza los textos, íconos y enlaces del bloque CTA inferior.
 */
function procesar_cta_competencia_post(string $prefijo, string $nombre_seccion): array {
    $limpiar_icono = static function (string $ico, string $fallback): string {
        $limpio = preg_replace('/[^a-zA-Z0-9\-]/', '', trim($ico)) ?? '';
        return $limpio !== '' ? $limpio : $fallback;
    };

    $titulo     = mb_substr(recibir_post("{$prefijo}_cta_titulo"), 0, 160, 'UTF-8');
    $texto      = mb_substr(recibir_post("{$prefijo}_cta_texto"), 0, 450, 'UTF-8');
    $btn1_texto = mb_substr(recibir_post("{$prefijo}_cta_btn1_texto"), 0, 50, 'UTF-8');
    $btn1_url   = validar_enlace_cta_competencia((string)($_POST["{$prefijo}_cta_btn1_url"] ?? ''), "{$nombre_seccion} (Botón 1)");
    $btn1_icono = $limpiar_icono((string)($_POST["{$prefijo}_cta_btn1_icono"] ?? 'none'), 'none');

    $btn2_texto = mb_substr(recibir_post("{$prefijo}_cta_btn2_texto"), 0, 50, 'UTF-8');
    $btn2_url   = validar_enlace_cta_competencia((string)($_POST["{$prefijo}_cta_btn2_url"] ?? ''), "{$nombre_seccion} (Botón 2)");
    $btn2_icono = $limpiar_icono((string)($_POST["{$prefijo}_cta_btn2_icono"] ?? 'none'), 'none');

    return [
        'titulo'     => $titulo,
        'texto'      => $texto,
        'btn1_texto' => $btn1_texto !== '' ? $btn1_texto : 'Ver más',
        'btn1_url'   => $btn1_url,
        'btn1_icono' => $btn1_icono,
        'btn2_texto' => $btn2_texto !== '' ? $btn2_texto : 'Buscar Club',
        'btn2_url'   => $btn2_url,
        'btn2_icono' => $btn2_icono
    ];
}

$custom_title = 'Gestión de Competencias';

$nombres_pestanas = [
    'xvs_varonil' => 'XVs Varonil',
    'xvs_femenil' => 'XVs Femenil',
    'escolares'   => 'Estudiantiles',
    'gameon'      => 'Game On',
    'rugby7s'     => 'Rugby 7s'
];
$pestanas_permitidas = array_keys($nombres_pestanas);
$tab_solicitada = $_POST['seccion_competencia'] ?? ($_GET['tab'] ?? $pestanas_permitidas[0]);
$tab_activa = in_array($tab_solicitada, $pestanas_permitidas, true) ? $tab_solicitada : $pestanas_permitidas[0];

$mensaje = $_SESSION['flash_mensaje'] ?? '';
$tipo_mensaje = $_SESSION['flash_tipo'] ?? '';
unset($_SESSION['flash_mensaje'], $_SESSION['flash_tipo']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validar_csrf()) {
        $_SESSION['flash_mensaje'] = 'Token de seguridad inválido. Intenta guardar nuevamente.';
        $_SESSION['flash_tipo'] = 'danger';
        header('Location: editar_competencias.php?tab=' . urlencode($tab_activa));
        exit;
    }

    try {
        $settings_previos  = $db->getAllSettings();
        $archivos_a_borrar = [];

        $db->beginTransaction();

        if ($tab_activa === 'xvs_varonil') {
            $db->updateSetting('xvsv_hero_badge', recibir_post('xvsv_hero_badge'));
            $db->updateSetting('xvsv_hero_titulo', recibir_post('xvsv_hero_titulo'));
            $db->updateSetting('xvsv_hero_sub', recibir_post('xvsv_hero_sub'));
            $db->updateSetting('xvsv_intro', recibir_post('xvsv_intro', true));

            $clubes_nuevos = [];
            $nombres_club = is_array($_POST['xvsv_club_nombre'] ?? null) ? $_POST['xvsv_club_nombre'] : [];
            $estados_club = is_array($_POST['xvsv_club_estado'] ?? null) ? $_POST['xvsv_club_estado'] : [];
            for ($i = 0, $total = count($nombres_club); $i < $total; $i++) {
                $nombre_limpio = strip_tags(trim((string)$nombres_club[$i]));
                $estado_limpio = strip_tags(trim((string)($estados_club[$i] ?? '')));
                if ($nombre_limpio !== '') {
                    $clubes_nuevos[] = [
                        'nombre' => $nombre_limpio,
                        'estado' => $estado_limpio,
                        'logo'   => mb_strtoupper(mb_substr($nombre_limpio, 0, 1, 'UTF-8'), 'UTF-8')
                    ];
                }
            }
            $db->updateSetting('xvsv_clubes', json_encode($clubes_nuevos, JSON_UNESCAPED_UNICODE));

            $historico_xvsv_nuevo = procesar_historico_competencia_post('xvsv');
            $db->updateSetting('xvsv_historico', json_encode($historico_xvsv_nuevo, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'xvsv_hero_img_file', 'xvsv_hero_img', 'assets/img/banner', 'xvsv');
        }

        elseif ($tab_activa === 'xvs_femenil') {
            $db->updateSetting('xvsf_hero_badge', recibir_post('xvsf_hero_badge'));
            $db->updateSetting('xvsf_hero_titulo', recibir_post('xvsf_hero_titulo'));
            $db->updateSetting('xvsf_hero_sub', recibir_post('xvsf_hero_sub'));
            $db->updateSetting('xvsf_intro', recibir_post('xvsf_intro', true));

            $clubes_nuevos = [];
            $nombres_club = is_array($_POST['xvsf_club_nombre'] ?? null) ? $_POST['xvsf_club_nombre'] : [];
            $estados_club = is_array($_POST['xvsf_club_estado'] ?? null) ? $_POST['xvsf_club_estado'] : [];
            for ($i = 0, $total = count($nombres_club); $i < $total; $i++) {
                $nombre_limpio = strip_tags(trim((string)$nombres_club[$i]));
                $estado_limpio = strip_tags(trim((string)($estados_club[$i] ?? '')));
                if ($nombre_limpio !== '') {
                    $clubes_nuevos[] = [
                        'nombre' => $nombre_limpio,
                        'estado' => $estado_limpio,
                        'logo'   => mb_strtoupper(mb_substr($nombre_limpio, 0, 1, 'UTF-8'), 'UTF-8')
                    ];
                }
            }
            $db->updateSetting('xvsf_clubes', json_encode($clubes_nuevos, JSON_UNESCAPED_UNICODE));

            $historico_xvsf_nuevo = procesar_historico_competencia_post('xvsf');
            $db->updateSetting('xvsf_historico', json_encode($historico_xvsf_nuevo, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'xvsf_hero_img_file', 'xvsf_hero_img', 'assets/img/banner', 'xvsf');
        }

        elseif ($tab_activa === 'escolares') {
            $db->updateSetting('esc_hero_badge', recibir_post('esc_hero_badge'));
            $db->updateSetting('esc_hero_titulo', recibir_post('esc_hero_titulo'));
            $db->updateSetting('esc_hero_sub', recibir_post('esc_hero_sub'));
            $db->updateSetting('esc_intro', recibir_post('esc_intro', true));

            $tarjetas_nuevas = [];
            $titulos_post = is_array($_POST['tarjeta_titulo'] ?? null) ? $_POST['tarjeta_titulo'] : [];
            $textos_post  = is_array($_POST['tarjeta_texto'] ?? null) ? $_POST['tarjeta_texto'] : [];
            $enlaces_post = is_array($_POST['tarjeta_enlace'] ?? null) ? $_POST['tarjeta_enlace'] : [];
            $botones_post = is_array($_POST['tarjeta_texto_enlace'] ?? null) ? $_POST['tarjeta_texto_enlace'] : [];

            for ($i = 0, $total = count($titulos_post); $i < $total; $i++) {
                $titulo_limpio = strip_tags(trim((string)$titulos_post[$i]));
                if ($titulo_limpio !== '') {
                    $enlace_limpio = validar_url_externa_opcional((string)($enlaces_post[$i] ?? ''), $titulo_limpio);
                    $boton_limpio  = mb_substr(strip_tags(trim((string)($botones_post[$i] ?? ''))), 0, 40, 'UTF-8');

                    $tarjetas_nuevas[] = [
                        'titulo'       => $titulo_limpio,
                        'texto'        => limpiar_html_seguro((string)($textos_post[$i] ?? '')),
                        'enlace'       => $enlace_limpio,
                        'texto_enlace' => $boton_limpio !== '' ? $boton_limpio : 'Ver más'
                    ];
                }
            }
            $db->updateSetting('esc_tarjetas', json_encode($tarjetas_nuevas, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'esc_hero_img_file', 'esc_hero_img', 'assets/img/banner', 'esc');
        }

        elseif ($tab_activa === 'gameon') {
            $db->updateSetting('go_hero_badge', recibir_post('go_hero_badge'));
            $db->updateSetting('go_hero_titulo', recibir_post('go_hero_titulo'));
            $db->updateSetting('go_hero_sub', recibir_post('go_hero_sub'));
            $db->updateSetting('go_intro_titulo', recibir_post('go_intro_titulo'));
            $db->updateSetting('go_intro', recibir_post('go_intro', true));

            $variantes_nuevas = [];
            $go_titulos = is_array($_POST['go_tarjeta_titulo'] ?? null) ? $_POST['go_tarjeta_titulo'] : [];
            $go_iconos  = is_array($_POST['go_tarjeta_icono'] ?? null) ? $_POST['go_tarjeta_icono'] : [];
            $go_textos  = is_array($_POST['go_tarjeta_texto'] ?? null) ? $_POST['go_tarjeta_texto'] : [];
            $go_enlaces = is_array($_POST['go_tarjeta_enlace'] ?? null) ? $_POST['go_tarjeta_enlace'] : [];
            $go_botones = is_array($_POST['go_tarjeta_texto_enlace'] ?? null) ? $_POST['go_tarjeta_texto_enlace'] : [];

            for ($i = 0, $total = count($go_titulos); $i < $total; $i++) {
                $titulo_limpio = strip_tags(trim((string)$go_titulos[$i]));
                $icono_limpio  = preg_replace('/[^a-zA-Z0-9\-]/', '', trim((string)($go_iconos[$i] ?? 'bi-trophy-fill')));
                if ($titulo_limpio !== '') {
                    $enlace_limpio = validar_url_externa_opcional((string)($go_enlaces[$i] ?? ''), $titulo_limpio);
                    $boton_limpio  = mb_substr(strip_tags(trim((string)($go_botones[$i] ?? ''))), 0, 40, 'UTF-8');

                    $variantes_nuevas[] = [
                        'titulo'       => $titulo_limpio,
                        'icono'        => $icono_limpio ?: 'bi-trophy-fill',
                        'texto'        => limpiar_html_seguro((string)($go_textos[$i] ?? '')),
                        'enlace'       => $enlace_limpio,
                        'texto_enlace' => $boton_limpio !== '' ? $boton_limpio : 'Ver más'
                    ];
                }
            }
            $db->updateSetting('go_tarjetas', json_encode($variantes_nuevas, JSON_UNESCAPED_UNICODE));

            /*$historico_go_nuevo = procesar_historico_competencia_post('go');
            $db->updateSetting('go_historico', json_encode($historico_go_nuevo, JSON_UNESCAPED_UNICODE));*/

            $cta_go_nuevo = procesar_cta_competencia_post('go', 'Game On');
            $db->updateSetting('go_cta', json_encode($cta_go_nuevo, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'go_hero_img_file', 'go_hero_img', 'assets/img/banner', 'gameon');
        }

        elseif ($tab_activa === 'rugby7s') {
            $db->updateSetting('r7s_hero_badge', recibir_post('r7s_hero_badge'));
            $db->updateSetting('r7s_hero_titulo', recibir_post('r7s_hero_titulo'));
            $db->updateSetting('r7s_hero_sub', recibir_post('r7s_hero_sub'));
            $db->updateSetting('r7s_intro_titulo', recibir_post('r7s_intro_titulo'));
            $db->updateSetting('r7s_intro', recibir_post('r7s_intro', true));

            $tarjetas_r7s_nuevas = [];
            $r7s_titulos = is_array($_POST['r7s_tarjeta_titulo'] ?? null) ? $_POST['r7s_tarjeta_titulo'] : [];
            $r7s_iconos  = is_array($_POST['r7s_tarjeta_icono'] ?? null) ? $_POST['r7s_tarjeta_icono'] : [];
            $r7s_textos  = is_array($_POST['r7s_tarjeta_texto'] ?? null) ? $_POST['r7s_tarjeta_texto'] : [];
            $r7s_enlaces = is_array($_POST['r7s_tarjeta_enlace'] ?? null) ? $_POST['r7s_tarjeta_enlace'] : [];
            $r7s_botones = is_array($_POST['r7s_tarjeta_texto_enlace'] ?? null) ? $_POST['r7s_tarjeta_texto_enlace'] : [];

            for ($i = 0, $total = count($r7s_titulos); $i < $total; $i++) {
                $titulo_limpio = strip_tags(trim((string)$r7s_titulos[$i]));
                $icono_limpio  = preg_replace('/[^a-zA-Z0-9\-]/', '', trim((string)($r7s_iconos[$i] ?? 'bi-trophy-fill')));
                if ($titulo_limpio !== '') {
                    $enlace_limpio = validar_url_externa_opcional((string)($r7s_enlaces[$i] ?? ''), $titulo_limpio);
                    $boton_limpio  = mb_substr(strip_tags(trim((string)($r7s_botones[$i] ?? ''))), 0, 40, 'UTF-8');

                    $tarjetas_r7s_nuevas[] = [
                        'titulo'       => $titulo_limpio,
                        'icono'        => $icono_limpio ?: 'bi-trophy-fill',
                        'texto'        => limpiar_html_seguro((string)($r7s_textos[$i] ?? '')),
                        'enlace'       => $enlace_limpio,
                        'texto_enlace' => $boton_limpio !== '' ? $boton_limpio : 'Ver más'
                    ];
                }
            }
            $db->updateSetting('r7s_tarjetas', json_encode($tarjetas_r7s_nuevas, JSON_UNESCAPED_UNICODE));

            /*$historico_r7s_nuevo = procesar_historico_competencia_post('r7s');
            $db->updateSetting('r7s_historico', json_encode($historico_r7s_nuevo, JSON_UNESCAPED_UNICODE));*/

            $cta_r7s_nuevo = procesar_cta_competencia_post('r7s', 'Rugby 7s');
            $db->updateSetting('r7s_cta', json_encode($cta_r7s_nuevo, JSON_UNESCAPED_UNICODE));

            $archivos_a_borrar[] = reemplazar_imagen_setting($db, $settings_previos, 'r7s_hero_img_file', 'r7s_hero_img', 'assets/img/banner', 'r7s');
        }

        $db->commit();

        foreach (array_filter($archivos_a_borrar) as $ruta_antigua) {
            eliminar_archivo_imagen_seguro($ruta_antigua);
        }

        $nombre_seccion = $nombres_pestanas[$tab_activa] ?? 'Competencias';
        $_SESSION['flash_mensaje'] = "Sección «{$nombre_seccion}» actualizada correctamente.";
        $_SESSION['flash_tipo'] = 'success';
    } catch (RuntimeException $e) {
        $db->rollBack();
        $_SESSION['flash_mensaje'] = $e->getMessage();
        $_SESSION['flash_tipo'] = 'danger';
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['flash_mensaje'] = 'Error al actualizar la configuración.';
        $_SESSION['flash_tipo'] = 'danger';
    }

    header('Location: editar_competencias.php?tab=' . urlencode($tab_activa));
    exit;
}

try {
    $settings          = $db->getAllSettings();
    $tarjetas_actuales = json_decode($settings['esc_tarjetas'] ?? '[]', true) ?: [];
    $clubes_xvsf       = json_decode($settings['xvsf_clubes'] ?? '[]', true) ?: [];
    $clubes_xvsv       = json_decode($settings['xvsv_clubes'] ?? '[]', true) ?: [];
    $historico_xvsf    = json_decode($settings['xvsf_historico'] ?? ($settings['sptf_historico'] ?? '[]'), true) ?: [];
    $historico_xvsv    = json_decode($settings['xvsv_historico'] ?? '[]', true) ?: [];
    $historico_go      = json_decode($settings['go_historico'] ?? '[]', true) ?: [];
    $historico_r7s     = json_decode($settings['r7s_historico'] ?? '[]', true) ?: [];
    $tarjetas_gameon   = json_decode($settings['go_tarjetas'] ?? '[]', true) ?: [];
    $tarjetas_r7s      = json_decode($settings['r7s_tarjetas'] ?? '[]', true) ?: [];

    $default_cta_go = [
        'titulo'     => '¡No dejes que el juego se detenga!',
        'texto'      => 'Descarga el manual completo de adaptaciones de Game On o busca un club cerca de ti para empezar a jugar hoy mismo.',
        'btn1_texto' => 'Descargar Manual',
        'btn1_url'   => 'documentos.php',
        'btn1_icono' => 'bi-download',
        'btn2_texto' => 'Buscar Club',
        'btn2_url'   => 'index.php#directorio-section',
        'btn2_icono' => 'none'
    ];

    $default_cta_r7s = [
        'titulo'     => '¿Listo para competir en el circuito de 7s?',
        'texto'      => 'Consulta el calendario de torneos oficiales o encuentra un club afiliado cerca de ti para sumarte a la acción.',
        'btn1_texto' => 'Ver Jornadas',
        'btn1_url'   => 'jornadas.php',
        'btn1_icono' => 'bi-calendar-event',
        'btn2_texto' => 'Buscar Club',
        'btn2_url'   => 'index.php#directorio-section',
        'btn2_icono' => 'none'
    ];

    $cta_gameon = array_merge($default_cta_go, json_decode($settings['go_cta'] ?? '', true) ?: []);
    $cta_r7s    = array_merge($default_cta_r7s, json_decode($settings['r7s_cta'] ?? '', true) ?: []);

} catch (Throwable $e) {
    die('Error al cargar datos.');
}

$iconos_competencias = [
    'bi-trophy-fill'           => 'Trofeo / Torneo',
    'bi-lightning-charge-fill' => 'Rayo / Velocidad',
    'bi-flag-fill'             => 'Bandera / Selección',
    'bi-hand-index-thumb'      => 'Mano (Touch)',
    'bi-tags-fill'             => 'Cintas / Tags',
    'bi-diagram-3-fill'        => 'Esquema / Reglas',
    'bi-people-fill'           => 'Equipo / Mixto',
    'bi-shield-check'          => 'Seguridad',
    'bi-stopwatch-fill'        => 'Tiempo Flexible',
    'bi-globe-americas'        => 'Internacional'
];

$iconos_cta = [
    'none'                  => 'Sin ícono',
    'bi-download'           => 'Descarga (Manual / Archivo)',
    'bi-calendar-event'     => 'Calendario (Jornadas / Fechas)',
    'bi-file-earmark-pdf'   => 'Documento PDF',
    'bi-box-arrow-up-right' => 'Enlace Externo',
    'bi-search'             => 'Buscar / Directorio',
    'bi-envelope-fill'      => 'Correo Electrónico',
    'bi-whatsapp'           => 'WhatsApp',
    'bi-arrow-right-circle' => 'Flecha Derecha'
];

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

            <div id="alertaExcelContainer">
                <?php if ($mensaje !== ''): ?>
                    <?php $clase_alerta = in_array($tipo_mensaje, ['success', 'danger', 'warning', 'info'], true) ? $tipo_mensaje : 'info'; ?>
                    <div class="alert alert-<?= $clase_alerta ?> alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                        <i class="bi <?= $clase_alerta === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2 fs-5"></i>
                        <div><?= e($mensaje) ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                    </div>
                <?php endif; ?>
            </div>

            <h3 class="fw-bold mb-4" style="color: #bf2333;">Gestor Central de Competencias</h3>

            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4">
                    <ul class="nav nav-tabs nav-tabs-custom flex-nowrap overflow-x-auto overflow-y-hidden" role="tablist">
                        <li class="nav-item" role="presentation"><button type="button" class="nav-link <?= $tab_activa === 'xvs_varonil' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#xvs_v" role="tab">XVs Varonil</button></li>
                        <li class="nav-item" role="presentation"><button type="button" class="nav-link <?= $tab_activa === 'xvs_femenil' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#xvs_f" role="tab">XVs Femenil</button></li>
                        <li class="nav-item" role="presentation"><button type="button" class="nav-link <?= $tab_activa === 'escolares' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#escolares" role="tab">Estudiantiles</button></li>
                        <li class="nav-item" role="presentation"><button type="button" class="nav-link <?= $tab_activa === 'gameon' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#gameon" role="tab">Game On</button></li>
                        <li class="nav-item" role="presentation"><button type="button" class="nav-link <?= $tab_activa === 'rugby7s' ? 'active' : '' ?> text-nowrap" data-bs-toggle="tab" data-bs-target="#rugby7s" role="tab">Rugby 7s</button></li>
                    </ul>
                </div>

                <div class="card-body p-4 p-md-5 bg-light">
                    <div class="tab-content">

                        <!-- =========================================================
                             PESTAÑA 1: XVs VARONIL
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'xvs_varonil' ? 'show active' : '' ?>" id="xvs_v" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="seccion_competencia" value="xvs_varonil">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="xvsv_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['xvsv_hero_badge'] ?? 'Competencias') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="xvsv_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['xvsv_hero_titulo'] ?? 'Liga XVs Varonil') ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="xvsv_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['xvsv_hero_sub'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php if (!empty($settings['xvsv_hero_img'])): ?>
                                            <div class="mb-2"><img src="../<?= e($settings['xvsv_hero_img']) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner XVs Varonil"></div>
                                        <?php endif; ?>
                                        <input type="file" name="xvsv_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción</h5>
                                <div class="mb-5">
                                    <label class="form-label fw-bold">Texto Principal</label>
                                    <textarea name="xvsv_intro" class="form-control editor-texto" rows="4"><?= e($settings['xvsv_intro'] ?? '') ?></textarea>
                                </div>

                                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">3. Clubes Participantes</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarClubXvsV()"><i class="bi bi-plus-lg me-1"></i> Añadir Club</button>
                                </div>

                                <div class="row g-3 mb-5" id="clubes-xvsv-container">
                                    <?php foreach ($clubes_xvsv as $club): ?>
                                    <div class="col-xl-3 col-lg-4 col-md-6 club-xvsv-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-success">
                                            <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.club-xvsv-item').remove()" title="Eliminar club">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <div class="mb-2 pe-4">
                                                <label class="form-label small fw-bold text-muted mb-1">Nombre del Club</label>
                                                <input type="text" name="xvsv_club_nombre[]" class="form-control form-control-sm fw-bold" value="<?= e($club['nombre']) ?>" required>
                                            </div>
                                            <div>
                                                <label class="form-label small fw-bold text-muted mb-1">Estado / Ciudad</label>
                                                <input type="text" name="xvsv_club_estado[]" class="form-control form-control-sm" value="<?= e($club['estado']) ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-trophy-fill text-warning me-2"></i>4. Histórico de Campeones</h5>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaExcel('varonil')" title="Descargar formato ejemplo para Excel">
                                            <i class="bi bi-download me-1"></i> Plantilla Excel
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcel('xvs_varonil', 'XVs Varonil')">
                                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarHistoricoXvsV()">
                                            <i class="bi bi-plus-lg me-1"></i> Añadir Registro
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive bg-white rounded border shadow-sm mb-5">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light small text-uppercase">
                                            <tr>
                                                <th style="min-width: 150px;">Temporada</th>
                                                <th style="min-width: 220px;">Campeón (1er Lugar)</th>
                                                <th style="min-width: 220px;">Subcampeón (2do Lugar)</th>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <th style="min-width: 200px;">Jugador Destacado (MVP)</th>
                                                <?php endif; ?>
                                                <th class="text-center" style="width: 60px;">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="historico-xvsv-container">
                                            <?php foreach ($historico_xvsv as $hist): ?>
                                            <tr class="historico-xvsv-row">
                                                <td><input type="text" name="xvsv_hist_temporada[]" class="form-control form-control-sm fw-bold" value="<?= e($hist['temporada'] ?? '') ?>" required></td>
                                                <td><input type="text" name="xvsv_hist_campeon[]" class="form-control form-control-sm" value="<?= e($hist['campeon'] ?? '') ?>" required></td>
                                                <td>
                                                    <input type="text" name="xvsv_hist_subcampeon[]" class="form-control form-control-sm" value="<?= e($hist['subcampeon'] ?? '') ?>" required>
                                                    <?php if (!$mostrar_columna_mvp): ?>
                                                        <input type="hidden" name="xvsv_hist_mvp[]" value="<?= e($hist['mvp'] ?? '') ?>">
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <td><input type="text" name="xvsv_hist_mvp[]" class="form-control form-control-sm" value="<?= e($hist['mvp'] ?? '') ?>"></td>
                                                <?php endif; ?>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="text-center mt-5 mb-3">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar XVs Varonil
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- =========================================================
                             PESTAÑA 2: XVs FEMENIL
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'xvs_femenil' ? 'show active' : '' ?>" id="xvs_f" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="seccion_competencia" value="xvs_femenil">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="xvsf_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['xvsf_hero_badge'] ?? 'Primera Fuerza') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="xvsf_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['xvsf_hero_titulo'] ?? 'Liga XVs Femenil') ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="xvsf_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['xvsf_hero_sub'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php if (!empty($settings['xvsf_hero_img'])): ?>
                                            <div class="mb-2"><img src="../<?= e($settings['xvsf_hero_img']) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner XVs Femenil"></div>
                                        <?php endif; ?>
                                        <input type="file" name="xvsf_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción</h5>
                                <div class="mb-5">
                                    <label class="form-label fw-bold">Texto Principal</label>
                                    <textarea name="xvsf_intro" class="form-control editor-texto" rows="4"><?= e($settings['xvsf_intro'] ?? '') ?></textarea>
                                </div>

                                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">3. Clubes Participantes</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarClubXvsF()"><i class="bi bi-plus-lg me-1"></i> Añadir Club</button>
                                </div>

                                <div class="row g-3 mb-5" id="clubes-xvsf-container">
                                    <?php foreach ($clubes_xvsf as $club): ?>
                                    <div class="col-xl-3 col-lg-4 col-md-6 club-xvsf-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-success">
                                            <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.club-xvsf-item').remove()" title="Eliminar club">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <div class="mb-2 pe-4">
                                                <label class="form-label small fw-bold text-muted mb-1">Nombre del Club</label>
                                                <input type="text" name="xvsf_club_nombre[]" class="form-control form-control-sm fw-bold" value="<?= e($club['nombre']) ?>" required>
                                            </div>
                                            <div>
                                                <label class="form-label small fw-bold text-muted mb-1">Estado / Ciudad</label>
                                                <input type="text" name="xvsf_club_estado[]" class="form-control form-control-sm" value="<?= e($club['estado']) ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-trophy-fill text-warning me-2"></i>4. Histórico de Campeonas</h5>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaExcel('femenil')" title="Descargar formato ejemplo para Excel">
                                            <i class="bi bi-download me-1"></i> Plantilla Excel
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcel('xvs_femenil', 'XVs Femenil')">
                                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarHistoricoXvsF()">
                                            <i class="bi bi-plus-lg me-1"></i> Añadir Registro
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive bg-white rounded border shadow-sm mb-5">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light small text-uppercase">
                                            <tr>
                                                <th style="min-width: 150px;">Temporada</th>
                                                <th style="min-width: 220px;">Campeón (1er Lugar)</th>
                                                <th style="min-width: 220px;">Subcampeón (2do Lugar)</th>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <th style="min-width: 200px;">Jugadora Destacada (MVP)</th>
                                                <?php endif; ?>
                                                <th class="text-center" style="width: 60px;">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="historico-xvsf-container">
                                            <?php foreach ($historico_xvsf as $hist): ?>
                                            <tr class="historico-xvsf-row">
                                                <td><input type="text" name="xvsf_hist_temporada[]" class="form-control form-control-sm fw-bold" value="<?= e($hist['temporada'] ?? '') ?>" required></td>
                                                <td><input type="text" name="xvsf_hist_campeon[]" class="form-control form-control-sm" value="<?= e($hist['campeon'] ?? '') ?>" required></td>
                                                <td>
                                                    <input type="text" name="xvsf_hist_subcampeon[]" class="form-control form-control-sm" value="<?= e($hist['subcampeon'] ?? '') ?>" required>
                                                    <?php if (!$mostrar_columna_mvp): ?>
                                                        <input type="hidden" name="xvsf_hist_mvp[]" value="<?= e($hist['mvp'] ?? '') ?>">
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <td><input type="text" name="xvsf_hist_mvp[]" class="form-control form-control-sm" value="<?= e($hist['mvp'] ?? '') ?>"></td>
                                                <?php endif; ?>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="text-center mt-5 mb-3">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar XVs Femenil
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- =========================================================
                             PESTAÑA 3: ESTUDIANTILES
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'escolares' ? 'show active' : '' ?>" id="escolares" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="seccion_competencia" value="escolares">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="esc_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['esc_hero_badge'] ?? 'Competencias') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="esc_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['esc_hero_titulo'] ?? '') ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="esc_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['esc_hero_sub'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php if (!empty($settings['esc_hero_img'])): ?>
                                            <div class="mb-2"><img src="../<?= e($settings['esc_hero_img']) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner Estudiantiles"></div>
                                        <?php endif; ?>
                                        <input type="file" name="esc_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción</h5>
                                <div class="mb-5">
                                    <label class="form-label fw-bold">Texto Principal</label>
                                    <textarea name="esc_intro" class="form-control editor-texto" rows="4"><?= e($settings['esc_intro'] ?? '') ?></textarea>
                                </div>

                                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">3. Tarjetas Informativas Dinámicas</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarTarjeta()"><i class="bi bi-plus-lg me-1"></i> Añadir Tarjeta</button>
                                </div>

                                <div class="row g-4 mb-5" id="tarjetas-container">
                                    <?php
                                    $colores = ['primary', 'danger', 'dark', 'success', 'warning'];
                                    foreach ($tarjetas_actuales as $index => $t):
                                        $color = $colores[$index % count($colores)];
                                        $uniqueId = 'editor_tarjeta_' . $index;
                                        $enlace_actual = $t['enlace'] ?? '';
                                        $texto_btn_actual = $enlace_actual !== '' ? ($t['texto_enlace'] ?? 'Ver más') : ($t['texto_enlace'] ?? '');
                                    ?>
                                    <div class="col-lg-4 col-md-6 tarjeta-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 d-flex flex-column position-relative border-top border-4 border-<?= $color ?>">
                                            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 shadow-sm" onclick="this.closest('.tarjeta-item').remove()" title="Eliminar tarjeta">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <label class="form-label fw-bold text-<?= $color ?> small text-uppercase">Tarjeta <?= $index + 1 ?></label>
                                            <input type="text" name="tarjeta_titulo[]" class="form-control fw-bold mb-2 text-center" value="<?= e($t['titulo']) ?>" placeholder="Título" required>
                                            <textarea name="tarjeta_texto[]" id="<?= $uniqueId ?>" class="form-control editor-dinamico" rows="6"><?= e($t['texto']) ?></textarea>

                                            <div class="mt-3 pt-2 border-top">
                                                <label class="form-label small fw-bold text-muted mb-1">
                                                    <i class="bi bi-box-arrow-up-right me-1"></i>Enlace Externo (Opcional)
                                                </label>
                                                <input type="url" name="tarjeta_enlace[]" class="form-control form-control-sm mb-2" value="<?= e($enlace_actual) ?>" maxlength="500" placeholder="https://ejemplo.com (Vacío = sin link)">
                                                <input type="text" name="tarjeta_texto_enlace[]" class="form-control form-control-sm" value="<?= e($texto_btn_actual) ?>" maxlength="40" placeholder="Texto inferior (Por defecto: Ver más)">
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="text-center mt-5 mb-3">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Estudiantiles
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- =========================================================
                             PESTAÑA 4: GAME ON
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'gameon' ? 'show active' : '' ?>" id="gameon" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="seccion_competencia" value="gameon">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="go_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['go_hero_badge'] ?? 'COMPETENCIAS') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="go_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['go_hero_titulo'] ?? 'Game On México') ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="go_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['go_hero_sub'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php if (!empty($settings['go_hero_img'])): ?>
                                            <div class="mb-2"><img src="../<?= e($settings['go_hero_img']) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner Game On"></div>
                                        <?php endif; ?>
                                        <input type="file" name="go_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción</h5>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Título de la Sección</label>
                                    <input type="text" name="go_intro_titulo" class="form-control fw-bold" value="<?= e($settings['go_intro_titulo'] ?? '¿Qué es Game On?') ?>">
                                </div>
                                <div class="mb-5">
                                    <label class="form-label fw-bold">Texto Principal</label>
                                    <textarea name="go_intro" class="form-control editor-texto" rows="4"><?= e($settings['go_intro'] ?? '') ?></textarea>
                                </div>

                                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">3. Variantes de Juego (Tarjetas Dinámicas)</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarTarjetaGameOn()"><i class="bi bi-plus-lg me-1"></i> Añadir Variante</button>
                                </div>

                                <div class="row g-4 mb-5" id="tarjetas-gameon-container">
                                    <?php
                                    $colores_go = ['success', 'danger', 'dark', 'primary', 'warning'];
                                    foreach ($tarjetas_gameon as $index => $t):
                                        $color = $colores_go[$index % count($colores_go)];
                                        $uniqueId = 'editor_go_' . $index;
                                        $enlace_actual = $t['enlace'] ?? '';
                                        $texto_btn_actual = $enlace_actual !== '' ? ($t['texto_enlace'] ?? 'Ver más') : ($t['texto_enlace'] ?? '');
                                    ?>
                                    <div class="col-lg-4 col-md-6 tarjeta-go-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 d-flex flex-column position-relative border-top border-4 border-<?= $color ?>">
                                            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 shadow-sm" onclick="this.closest('.tarjeta-go-item').remove()" title="Eliminar variante">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <label class="form-label fw-bold text-<?= $color ?> small text-uppercase">Variante <?= $index + 1 ?></label>
                                            <input type="text" name="go_tarjeta_titulo[]" class="form-control fw-bold mb-2 text-center" value="<?= e($t['titulo']) ?>" placeholder="Título" required>
                                            <select name="go_tarjeta_icono[]" class="form-select form-select-sm mb-2">
                                                <?php foreach ($iconos_competencias as $clase => $etiqueta): ?>
                                                    <option value="<?= e($clase) ?>" <?= ($t['icono'] ?? '') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <textarea name="go_tarjeta_texto[]" id="<?= $uniqueId ?>" class="form-control editor-dinamico" rows="6"><?= e($t['texto']) ?></textarea>

                                            <div class="mt-3 pt-2 border-top">
                                                <label class="form-label small fw-bold text-muted mb-1">
                                                    <i class="bi bi-box-arrow-up-right me-1"></i>Enlace Externo (Opcional)
                                                </label>
                                                <input type="url" name="go_tarjeta_enlace[]" class="form-control form-control-sm mb-2" value="<?= e($enlace_actual) ?>" maxlength="500" placeholder="https://ejemplo.com (Vacío = sin link)">
                                                <input type="text" name="go_tarjeta_texto_enlace[]" class="form-control form-control-sm" value="<?= e($texto_btn_actual) ?>" maxlength="40" placeholder="Texto inferior (Por defecto: Ver más)">
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- 4. HISTÓRICO DE CAMPEONES (GAME ON) -->
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-trophy-fill text-warning me-2"></i>4. Histórico de Campeones</h5>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaExcel('gameon')" title="Descargar formato ejemplo para Excel">
                                            <i class="bi bi-download me-1"></i> Plantilla Excel
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcel('gameon', 'Game On')">
                                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarHistoricoGameOn()">
                                            <i class="bi bi-plus-lg me-1"></i> Añadir Registro
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive bg-white rounded border shadow-sm mb-5">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light small text-uppercase">
                                            <tr>
                                                <th style="min-width: 150px;">Temporada</th>
                                                <th style="min-width: 220px;">Campeón (1er Lugar)</th>
                                                <th style="min-width: 220px;">Subcampeón (2do Lugar)</th>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <th style="min-width: 200px;">Jugador Destacado (MVP)</th>
                                                <?php endif; ?>
                                                <th class="text-center" style="width: 60px;">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="historico-go-container">
                                            <?php foreach ($historico_go as $hist): ?>
                                            <tr class="historico-go-row">
                                                <td><input type="text" name="go_hist_temporada[]" class="form-control form-control-sm fw-bold" value="<?= e($hist['temporada'] ?? '') ?>" required></td>
                                                <td><input type="text" name="go_hist_campeon[]" class="form-control form-control-sm" value="<?= e($hist['campeon'] ?? '') ?>" required></td>
                                                <td>
                                                    <input type="text" name="go_hist_subcampeon[]" class="form-control form-control-sm" value="<?= e($hist['subcampeon'] ?? '') ?>" required>
                                                    <?php if (!$mostrar_columna_mvp): ?>
                                                        <input type="hidden" name="go_hist_mvp[]" value="<?= e($hist['mvp'] ?? '') ?>">
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <td><input type="text" name="go_hist_mvp[]" class="form-control form-control-sm" value="<?= e($hist['mvp'] ?? '') ?>"></td>
                                                <?php endif; ?>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>


                                <!-- 5. LLAMADA A LA ACCIÓN INFERIOR (GAME ON) -->
                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">
                                    <i class="bi bi-megaphone-fill text-danger me-2"></i>5. Bloque Inferior y Botones de Acción
                                </h5>
                                <div class="bg-white p-4 rounded-3 border shadow-sm mb-5">
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-5">
                                            <label class="form-label fw-bold">Título del Recuadro</label>
                                            <input type="text" name="go_cta_titulo" class="form-control fw-bold" maxlength="160" value="<?= e($cta_gameon['titulo']) ?>" placeholder="Ej. ¡No dejes que el juego se detenga!">
                                        </div>
                                        <div class="col-md-7">
                                            <label class="form-label fw-bold">Texto Descriptivo</label>
                                            <textarea name="go_cta_texto" class="form-control" rows="2" maxlength="450" placeholder="Descripción debajo del título..."><?= e($cta_gameon['texto']) ?></textarea>
                                        </div>
                                    </div>

                                    <div class="row g-4">
                                        <!-- Botón 1 (Rojo Principal) -->
                                        <div class="col-lg-6">
                                            <div class="p-3 bg-light rounded border border-top border-4 border-danger h-100">
                                                <div class="fw-bold text-danger small text-uppercase mb-3">
                                                    <i class="bi bi-1-circle-fill me-1"></i>Botón Principal (Rojo)
                                                </div>
                                                <div class="row g-2 mb-2">
                                                    <div class="col-sm-7">
                                                        <label class="form-label small fw-bold text-muted mb-1">Texto del Botón</label>
                                                        <input type="text" name="go_cta_btn1_texto" class="form-control form-control-sm fw-bold" maxlength="50" value="<?= e($cta_gameon['btn1_texto']) ?>" placeholder="Ej. Descargar Manual">
                                                    </div>
                                                    <div class="col-sm-5">
                                                        <label class="form-label small fw-bold text-muted mb-1">Ícono</label>
                                                        <select name="go_cta_btn1_icono" class="form-select form-select-sm">
                                                            <?php foreach ($iconos_cta as $clase => $etiqueta): ?>
                                                                <option value="<?= e($clase) ?>" <?= ($cta_gameon['btn1_icono'] ?? '') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-bold text-muted mb-1">Enlace / Link (Vacío = ocultar botón)</label>
                                                    <input type="text" name="go_cta_btn1_url" class="form-control form-control-sm js-cta-url" maxlength="500" value="<?= e($cta_gameon['btn1_url']) ?>" placeholder="Ej. documentos.php o https://...">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Botón 2 (Contorno Oscuro) -->
                                        <div class="col-lg-6">
                                            <div class="p-3 bg-light rounded border border-top border-4 border-dark h-100">
                                                <div class="fw-bold text-dark small text-uppercase mb-3">
                                                    <i class="bi bi-2-circle-fill me-1"></i>Botón Secundario (Borde Oscuro)
                                                </div>
                                                <div class="row g-2 mb-2">
                                                    <div class="col-sm-7">
                                                        <label class="form-label small fw-bold text-muted mb-1">Texto del Botón</label>
                                                        <input type="text" name="go_cta_btn2_texto" class="form-control form-control-sm fw-bold" maxlength="50" value="<?= e($cta_gameon['btn2_texto']) ?>" placeholder="Ej. Buscar Club">
                                                    </div>
                                                    <div class="col-sm-5">
                                                        <label class="form-label small fw-bold text-muted mb-1">Ícono</label>
                                                        <select name="go_cta_btn2_icono" class="form-select form-select-sm">
                                                            <?php foreach ($iconos_cta as $clase => $etiqueta): ?>
                                                                <option value="<?= e($clase) ?>" <?= ($cta_gameon['btn2_icono'] ?? 'none') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-bold text-muted mb-1">Enlace / Link (Vacío = ocultar botón)</label>
                                                    <input type="text" name="go_cta_btn2_url" class="form-control form-control-sm js-cta-url" maxlength="500" value="<?= e($cta_gameon['btn2_url']) ?>" placeholder="Ej. index.php#directorio-section o https://...">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-text mt-3">
                                        Acepta enlaces externos (<code>https://...</code>) o páginas internas del sitio (<code>documentos.php</code>, <code>jornadas.php</code>, <code>index.php#directorio-section</code>).
                                    </div>
                                </div>


                                <div class="text-center mt-5 mb-3">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Game On
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- =========================================================
                             PESTAÑA 5: RUGBY 7S
                             ========================================================= -->
                        <div class="tab-pane fade <?= $tab_activa === 'rugby7s' ? 'show active' : '' ?>" id="rugby7s" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="seccion_competencia" value="rugby7s">

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">1. Banner Superior (Hero)</h5>
                                <div class="row mb-5">
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label fw-bold">Etiqueta (Badge)</label>
                                                <input type="text" name="r7s_hero_badge" class="form-control" maxlength="50" value="<?= e($settings['r7s_hero_badge'] ?? 'COMPETENCIAS') ?>">
                                            </div>
                                            <div class="col-md-8 mb-3">
                                                <label class="form-label fw-bold">Título del Banner</label>
                                                <input type="text" name="r7s_hero_titulo" class="form-control fw-bold" maxlength="150" value="<?= e($settings['r7s_hero_titulo'] ?? 'Rugby 7s México') ?>">
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Subtítulo</label>
                                            <input type="text" name="r7s_hero_sub" class="form-control" maxlength="255" value="<?= e($settings['r7s_hero_sub'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-center bg-white p-3 border rounded shadow-sm">
                                        <label class="form-label fw-bold text-muted small">Imagen de Fondo</label>
                                        <?php if (!empty($settings['r7s_hero_img'])): ?>
                                            <div class="mb-2"><img src="../<?= e($settings['r7s_hero_img']) ?>" class="img-thumbnail" style="max-height: 100px;" alt="Banner Rugby 7s"></div>
                                        <?php endif; ?>
                                        <input type="file" name="r7s_hero_img_file" class="form-control form-control-sm" accept="image/jpeg, image/png, image/webp">
                                        <?= texto_ayuda_imagen('1920×1080 px') ?>
                                    </div>
                                </div>

                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">2. Introducción</h5>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Título de la Sección</label>
                                    <input type="text" name="r7s_intro_titulo" class="form-control fw-bold" value="<?= e($settings['r7s_intro_titulo'] ?? '¿Qué es el Rugby 7s?') ?>">
                                </div>
                                <div class="mb-5">
                                    <label class="form-label fw-bold">Texto Principal</label>
                                    <textarea name="r7s_intro" class="form-control editor-texto" rows="4"><?= e($settings['r7s_intro'] ?? '') ?></textarea>
                                </div>

                                <div class="d-flex justify-content-between align-items-end mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0">3. Bloques Destacados (Tarjetas Dinámicas)</h5>
                                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarTarjetaR7s()"><i class="bi bi-plus-lg me-1"></i> Añadir Tarjeta</button>
                                </div>

                                <div class="row g-4 mb-5" id="tarjetas-r7s-container">
                                    <?php
                                    $colores_r7s = ['success', 'danger', 'dark', 'primary', 'warning'];
                                    foreach ($tarjetas_r7s as $index => $t):
                                        $color = $colores_r7s[$index % count($colores_r7s)];
                                        $uniqueId = 'editor_r7s_' . $index;
                                        $enlace_actual = $t['enlace'] ?? '';
                                        $texto_btn_actual = $enlace_actual !== '' ? ($t['texto_enlace'] ?? 'Ver más') : ($t['texto_enlace'] ?? '');
                                    ?>
                                    <div class="col-lg-4 col-md-6 tarjeta-r7s-item">
                                        <div class="bg-white p-3 border rounded shadow-sm h-100 d-flex flex-column position-relative border-top border-4 border-<?= $color ?>">
                                            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 shadow-sm" onclick="this.closest('.tarjeta-r7s-item').remove()" title="Eliminar tarjeta">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <label class="form-label fw-bold text-<?= $color ?> small text-uppercase">Tarjeta <?= $index + 1 ?></label>
                                            <input type="text" name="r7s_tarjeta_titulo[]" class="form-control fw-bold mb-2 text-center" value="<?= e($t['titulo']) ?>" placeholder="Título" required>
                                            <select name="r7s_tarjeta_icono[]" class="form-select form-select-sm mb-2">
                                                <?php foreach ($iconos_competencias as $clase => $etiqueta): ?>
                                                    <option value="<?= e($clase) ?>" <?= ($t['icono'] ?? '') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <textarea name="r7s_tarjeta_texto[]" id="<?= $uniqueId ?>" class="form-control editor-dinamico" rows="6"><?= e($t['texto']) ?></textarea>

                                            <div class="mt-3 pt-2 border-top">
                                                <label class="form-label small fw-bold text-muted mb-1">
                                                    <i class="bi bi-box-arrow-up-right me-1"></i>Enlace Externo (Opcional)
                                                </label>
                                                <input type="url" name="r7s_tarjeta_enlace[]" class="form-control form-control-sm mb-2" value="<?= e($enlace_actual) ?>" maxlength="500" placeholder="https://ejemplo.com (Vacío = sin link)">
                                                <input type="text" name="r7s_tarjeta_texto_enlace[]" class="form-control form-control-sm" value="<?= e($texto_btn_actual) ?>" maxlength="40" placeholder="Texto inferior (Por defecto: Ver más)">
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- 4. HISTÓRICO DE CAMPEONES (RUGBY 7S) -->
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 border-bottom pb-2">
                                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-trophy-fill text-warning me-2"></i>4. Histórico de Campeones</h5>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="descargarPlantillaExcel('rugby7s')" title="Descargar formato ejemplo para Excel">
                                            <i class="bi bi-download me-1"></i> Plantilla Excel
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success fw-bold" style="background-color: #116436; border-color: #116436;" onclick="abrirModalExcel('rugby7s', 'Rugby 7s')">
                                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Subir Excel (.xlsx / .csv)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="agregarHistoricoR7s()">
                                            <i class="bi bi-plus-lg me-1"></i> Añadir Registro
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive bg-white rounded border shadow-sm mb-5">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light small text-uppercase">
                                            <tr>
                                                <th style="min-width: 150px;">Temporada</th>
                                                <th style="min-width: 220px;">Campeón (1er Lugar)</th>
                                                <th style="min-width: 220px;">Subcampeón (2do Lugar)</th>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <th style="min-width: 200px;">Jugador Destacado (MVP)</th>
                                                <?php endif; ?>
                                                <th class="text-center" style="width: 60px;">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="historico-r7s-container">
                                            <?php foreach ($historico_r7s as $hist): ?>
                                            <tr class="historico-r7s-row">
                                                <td><input type="text" name="r7s_hist_temporada[]" class="form-control form-control-sm fw-bold" value="<?= e($hist['temporada'] ?? '') ?>" required></td>
                                                <td><input type="text" name="r7s_hist_campeon[]" class="form-control form-control-sm" value="<?= e($hist['campeon'] ?? '') ?>" required></td>
                                                <td>
                                                    <input type="text" name="r7s_hist_subcampeon[]" class="form-control form-control-sm" value="<?= e($hist['subcampeon'] ?? '') ?>" required>
                                                    <?php if (!$mostrar_columna_mvp): ?>
                                                        <input type="hidden" name="r7s_hist_mvp[]" value="<?= e($hist['mvp'] ?? '') ?>">
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($mostrar_columna_mvp): ?>
                                                    <td><input type="text" name="r7s_hist_mvp[]" class="form-control form-control-sm" value="<?= e($hist['mvp'] ?? '') ?>"></td>
                                                <?php endif; ?>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- 5. LLAMADA A LA ACCIÓN INFERIOR (RUGBY 7S) -->
                                <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">
                                    <i class="bi bi-megaphone-fill text-danger me-2"></i>5. Bloque Inferior y Botones de Acción
                                </h5>
                                <div class="bg-white p-4 rounded-3 border shadow-sm mb-5">
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-5">
                                            <label class="form-label fw-bold">Título del Recuadro</label>
                                            <input type="text" name="r7s_cta_titulo" class="form-control fw-bold" maxlength="160" value="<?= e($cta_r7s['titulo']) ?>" placeholder="Ej. ¿Listo para competir en el circuito de 7s?">
                                        </div>
                                        <div class="col-md-7">
                                            <label class="form-label fw-bold">Texto Descriptivo</label>
                                            <textarea name="r7s_cta_texto" class="form-control" rows="2" maxlength="450" placeholder="Descripción debajo del título..."><?= e($cta_r7s['texto']) ?></textarea>
                                        </div>
                                    </div>

                                    <div class="row g-4">
                                        <!-- Botón 1 (Rojo Principal) -->
                                        <div class="col-lg-6">
                                            <div class="p-3 bg-light rounded border border-top border-4 border-danger h-100">
                                                <div class="fw-bold text-danger small text-uppercase mb-3">
                                                    <i class="bi bi-1-circle-fill me-1"></i>Botón Principal (Rojo)
                                                </div>
                                                <div class="row g-2 mb-2">
                                                    <div class="col-sm-7">
                                                        <label class="form-label small fw-bold text-muted mb-1">Texto del Botón</label>
                                                        <input type="text" name="r7s_cta_btn1_texto" class="form-control form-control-sm fw-bold" maxlength="50" value="<?= e($cta_r7s['btn1_texto']) ?>" placeholder="Ej. Ver Jornadas">
                                                    </div>
                                                    <div class="col-sm-5">
                                                        <label class="form-label small fw-bold text-muted mb-1">Ícono</label>
                                                        <select name="r7s_cta_btn1_icono" class="form-select form-select-sm">
                                                            <?php foreach ($iconos_cta as $clase => $etiqueta): ?>
                                                                <option value="<?= e($clase) ?>" <?= ($cta_r7s['btn1_icono'] ?? '') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-bold text-muted mb-1">Enlace / Link (Vacío = ocultar botón)</label>
                                                    <input type="text" name="r7s_cta_btn1_url" class="form-control form-control-sm js-cta-url" maxlength="500" value="<?= e($cta_r7s['btn1_url']) ?>" placeholder="Ej. jornadas.php o https://...">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Botón 2 (Contorno Oscuro) -->
                                        <div class="col-lg-6">
                                            <div class="p-3 bg-light rounded border border-top border-4 border-dark h-100">
                                                <div class="fw-bold text-dark small text-uppercase mb-3">
                                                    <i class="bi bi-2-circle-fill me-1"></i>Botón Secundario (Borde Oscuro)
                                                </div>
                                                <div class="row g-2 mb-2">
                                                    <div class="col-sm-7">
                                                        <label class="form-label small fw-bold text-muted mb-1">Texto del Botón</label>
                                                        <input type="text" name="r7s_cta_btn2_texto" class="form-control form-control-sm fw-bold" maxlength="50" value="<?= e($cta_r7s['btn2_texto']) ?>" placeholder="Ej. Buscar Club">
                                                    </div>
                                                    <div class="col-sm-5">
                                                        <label class="form-label small fw-bold text-muted mb-1">Ícono</label>
                                                        <select name="r7s_cta_btn2_icono" class="form-select form-select-sm">
                                                            <?php foreach ($iconos_cta as $clase => $etiqueta): ?>
                                                                <option value="<?= e($clase) ?>" <?= ($cta_r7s['btn2_icono'] ?? 'none') === $clase ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-bold text-muted mb-1">Enlace / Link (Vacío = ocultar botón)</label>
                                                    <input type="text" name="r7s_cta_btn2_url" class="form-control form-control-sm js-cta-url" maxlength="500" value="<?= e($cta_r7s['btn2_url']) ?>" placeholder="Ej. index.php#directorio-section o https://...">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-text mt-3">
                                        Acepta enlaces externos (<code>https://...</code>) o páginas internas del sitio (<code>jornadas.php</code>, <code>documentos.php</code>, <code>index.php#directorio-section</code>).
                                    </div>
                                </div>

                                <div class="text-center mt-5 mb-3">
                                    <button type="submit" class="btn btn-primary px-5 py-3 shadow-lg fs-5" style="background-color: #116436; border-color: #116436; border-radius: 50px;">
                                        <i class="bi bi-save me-2"></i> Guardar Rugby 7s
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

<!-- MODAL BOOTSTRAP 5.3 PARA SUBIR EXCEL (.XLSX / .CSV) -->
<div class="modal fade" id="modalImportarExcel" tabindex="-1" aria-labelledby="modalExcelLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-dark" id="modalExcelLabel">
                    <i class="bi bi-file-earmark-excel-fill text-success me-2"></i>Importar Histórico (<span id="lblSeccionExcel">XVs</span>)
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formImportarExcel" data-no-resilience="true">
                <?= csrf_campo() ?>
                <input type="hidden" name="seccion_destino" id="inputSeccionExcel" value="xvs_varonil">

                <div class="modal-body">
                    <div class="alert alert-light border small text-muted mb-3">
                        <strong class="text-dark d-block mb-1"><i class="bi bi-info-circle me-1"></i>Columnas esperadas en la Hoja 1:</strong>
                        <code>Temporada</code> | <code>Campeón (1er Lugar)</code> | <code>Subcampeón (2do Lugar)</code>
                        <?php if ($mostrar_columna_mvp): ?>
                            | <code>MVP</code>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark" for="archivoExcelInput">Selecciona tu archivo (.xlsx o .csv)</label>
                        <input type="file" class="form-control" name="archivo_excel" id="archivoExcelInput" accept=".xlsx,.csv" required>
                        <div class="form-text">Tamaño máximo permitido: 2 MB.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark d-block">Modo de carga</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="modo_importacion" id="modoReemplazar" value="reemplazar" checked>
                            <label class="form-check-label small" for="modoReemplazar">
                                <strong>Reemplazar tabla actual</strong> con los datos del Excel
                            </label>
                        </div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="radio" name="modo_importacion" id="modoAgregar" value="agregar">
                            <label class="form-check-label small" for="modoAgregar">
                                <strong>Añadir al final</strong> conservando los registros existentes
                            </label>
                        </div>
                    </div>

                    <div class="form-check form-switch bg-light p-2 ps-5 rounded border">
                        <input class="form-check-input" type="checkbox" name="guardar_directo" id="switchGuardarDirecto" value="1" checked>
                        <label class="form-check-label small fw-semibold text-dark" for="switchGuardarDirecto">
                            Guardar cambios inmediatamente en el portal público
                        </label>
                    </div>

                    <div id="errorModalExcel" class="alert alert-danger small py-2 mt-3 mb-0 d-none"></div>
                </div>

                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success fw-bold" id="btnProcesarExcel" style="background-color: #116436; border-color: #116436;">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i> Procesar Excel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const MOSTRAR_COLUMNA_MVP = <?= $mostrar_columna_mvp ? 'true' : 'false' ?>;

    const opcionesIconosHtml = `
        <option value="bi-trophy-fill">Trofeo / Torneo</option>
        <option value="bi-lightning-charge-fill">Rayo / Velocidad</option>
        <option value="bi-flag-fill">Bandera / Selección</option>
        <option value="bi-hand-index-thumb">Mano (Touch)</option>
        <option value="bi-tags-fill">Cintas / Tags</option>
        <option value="bi-diagram-3-fill">Esquema / Reglas</option>
        <option value="bi-people-fill">Equipo / Mixto</option>
        <option value="bi-shield-check">Seguridad</option>
        <option value="bi-stopwatch-fill">Tiempo Flexible</option>
        <option value="bi-globe-americas">Internacional</option>
    `;

    function iniciarEditor(selector) {
        if (typeof tinymce === 'undefined') return;
        tinymce.init({
            selector: selector,
            height: 220,
            menubar: false,
            entity_encoding: 'raw',
            plugins: 'lists link',
            toolbar: 'bold italic | alignleft aligncenter alignright | bullist numlist | removeformat',
            branding: false,
            promotion: false,
            language: 'es',
            language_url: 'https://cdn.jsdelivr.net/npm/tinymce-i18n@23.10.9/langs6/es.min.js'
        });
    }

    document.addEventListener("DOMContentLoaded", function() {
        iniciarEditor('.editor-dinamico');
    });

    // OWASP DOM-Safe: crea filas asignando propiedades .value sin inyectar HTML crudo
    function crearFilaHistoricoDOM(prefijo, datos = {}) {
        const tr = document.createElement('tr');
        tr.className = `historico-${prefijo}-row`;

        const celdaSub = MOSTRAR_COLUMNA_MVP
            ? `<td><input type="text" name="${prefijo}_hist_subcampeon[]" class="form-control form-control-sm inp-sub" placeholder="Subcampeón" required></td>
               <td><input type="text" name="${prefijo}_hist_mvp[]" class="form-control form-control-sm inp-mvp" placeholder="Nombre MVP (opcional)"></td>`
            : `<td>
                   <input type="text" name="${prefijo}_hist_subcampeon[]" class="form-control form-control-sm inp-sub" placeholder="Subcampeón" required>
                   <input type="hidden" name="${prefijo}_hist_mvp[]" class="inp-mvp">
               </td>`;

        tr.innerHTML = `
            <td><input type="text" name="${prefijo}_hist_temporada[]" class="form-control form-control-sm fw-bold inp-temp" placeholder="Ej. 2025 - 2026" required></td>
            <td><input type="text" name="${prefijo}_hist_campeon[]" class="form-control form-control-sm inp-camp" placeholder="Equipo Campeón" required></td>
            ${celdaSub}
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()" title="Eliminar fila"><i class="bi bi-trash"></i></button>
            </td>
        `;
        tr.querySelector('.inp-temp').value = datos.temporada || '';
        tr.querySelector('.inp-camp').value = datos.campeon || '';
        tr.querySelector('.inp-sub').value  = datos.subcampeon || '';
        tr.querySelector('.inp-mvp').value  = datos.mvp || '';
        return tr;
    }

    function agregarHistoricoXvsV(datos = {}) {
        document.getElementById('historico-xvsv-container').appendChild(crearFilaHistoricoDOM('xvsv', datos));
    }

    function agregarHistoricoXvsF(datos = {}) {
        document.getElementById('historico-xvsf-container').appendChild(crearFilaHistoricoDOM('xvsf', datos));
    }

    function agregarHistoricoGameOn(datos = {}) {
        document.getElementById('historico-go-container').appendChild(crearFilaHistoricoDOM('go', datos));
    }

    function agregarHistoricoR7s(datos = {}) {
        document.getElementById('historico-r7s-container').appendChild(crearFilaHistoricoDOM('r7s', datos));
    }

    function descargarPlantillaExcel(tipo) {
        const ejemplos = {
            femenil: { camp: 'Pumas UNAM',        sub: 'Black Thunder RC', mvp: 'Isabela González', archivo: 'plantilla_historico_xvs_femenil.csv', colMvp: 'Jugadora Destacada (MVP)' },
            varonil: { camp: 'Black Thunder RC',  sub: 'Wallabies RC',     mvp: 'Mauricio Ríos',    archivo: 'plantilla_historico_xvs_varonil.csv', colMvp: 'Jugador Destacado (MVP)' },
            gameon:  { camp: 'Coyotes Coyoacán',  sub: 'Quetzales RC',     mvp: '',                 archivo: 'plantilla_historico_game_on.csv',     colMvp: 'Jugador Destacado (MVP)' },
            rugby7s: { camp: 'Black Thunder RC',  sub: 'Lobos Occidente',  mvp: '',                 archivo: 'plantilla_historico_rugby_7s.csv',    colMvp: 'Jugador Destacado (MVP)' }
        };
        const cfg = ejemplos[tipo] || ejemplos.varonil;

        const contenidoCsv = MOSTRAR_COLUMNA_MVP
            ? `\uFEFFTemporada,Campeón (1er Lugar),Subcampeón (2do Lugar),${cfg.colMvp}\r\n2024 - 2025,${cfg.camp},${cfg.sub},${cfg.mvp}\r\n`
            : `\uFEFFTemporada,Campeón (1er Lugar),Subcampeón (2do Lugar)\r\n2024 - 2025,${cfg.camp},${cfg.sub}\r\n`;

        const blob = new Blob([contenidoCsv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = cfg.archivo;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    }

    function abrirModalExcel(seccion, etiqueta) {
        document.getElementById('inputSeccionExcel').value = seccion;
        document.getElementById('lblSeccionExcel').textContent = etiqueta;
        document.getElementById('archivoExcelInput').value = '';
        const errBox = document.getElementById('errorModalExcel');
        errBox.classList.add('d-none');
        errBox.textContent = '';

        const modalEl = document.getElementById('modalImportarExcel');
        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }

    document.getElementById('formImportarExcel').addEventListener('submit', async function (e) {
        e.preventDefault();
        const fileInput = document.getElementById('archivoExcelInput');
        const errBox = document.getElementById('errorModalExcel');
        const btnSubmit = document.getElementById('btnProcesarExcel');
        errBox.classList.add('d-none');

        if (!fileInput.files || fileInput.files.length === 0) return;
        if (fileInput.files[0].size > 2 * 1024 * 1024) {
            errBox.textContent = 'El archivo supera los 2 MB permitidos.';
            errBox.classList.remove('d-none');
            return;
        }

        const textoOriginal = btnSubmit.innerHTML;
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Procesando...';

        try {
            const formData = new FormData(this);
            if (!document.getElementById('switchGuardarDirecto').checked) {
                formData.set('guardar_directo', '0');
            }

            const resp = await fetch('procesar_excel_historico.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData,
                credentials: 'same-origin'
            });

            if (resp.status === 404) {
                errBox.textContent = 'No se encontró admin/procesar_excel_historico.php en el servidor (Error 404).';
                errBox.classList.remove('d-none');
                return;
            }

            const rawText = await resp.text();
            let data = null;
            try {
                data = JSON.parse(rawText);
            } catch (parseErr) {
                errBox.textContent = 'El servidor devolvió una respuesta inesperada al leer el archivo.';
                errBox.classList.remove('d-none');
                return;
            }

            if (!resp.ok || !data.ok) {
                errBox.textContent = data.message || 'No se pudo procesar el archivo Excel.';
                errBox.classList.remove('d-none');
                return;
            }

            const mapaPrefijos = {
                xvs_varonil: 'xvsv',
                xvs_femenil: 'xvsf',
                gameon:      'go',
                rugby7s:     'r7s'
            };
            const seccion = document.getElementById('inputSeccionExcel').value;
            const prefijo = mapaPrefijos[seccion] || 'xvsv';
            const tbody = document.getElementById(`historico-${prefijo}-container`);

            if (tbody) {
                tbody.replaceChildren();
                data.registros.forEach(reg => {
                    tbody.appendChild(crearFilaHistoricoDOM(prefijo, reg));
                });
            }

            const modalEl = document.getElementById('modalImportarExcel');
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getInstance(modalEl)?.hide();
            }

            const alertaWrap = document.getElementById('alertaExcelContainer');
            alertaWrap.innerHTML = `
                <div class="alert alert-success alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                    <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                    <div class="msg-excel-ok"></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            `;
            alertaWrap.querySelector('.msg-excel-ok').textContent = data.message;

        } catch (err) {
            errBox.textContent = 'No fue posible conectar con el servidor.';
            errBox.classList.remove('d-none');
        } finally {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = textoOriginal;
        }
    });

    function agregarTarjeta() {
        const container = document.getElementById('tarjetas-container');
        const uniqueId = 'editor_nuevo_' + Date.now();
        const num = container.querySelectorAll('.tarjeta-item').length + 1;
        const cardHtml = `
            <div class="col-lg-4 col-md-6 tarjeta-item">
                <div class="bg-white p-3 border rounded shadow-sm h-100 d-flex flex-column position-relative border-top border-4 border-info">
                    <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 shadow-sm" onclick="this.closest('.tarjeta-item').remove()" title="Eliminar tarjeta">
                        <i class="bi bi-trash"></i>
                    </button>
                    <label class="form-label fw-bold text-info small text-uppercase">Nueva Tarjeta ${num}</label>
                    <input type="text" name="tarjeta_titulo[]" class="form-control fw-bold mb-2 text-center" placeholder="Título de la tarjeta" required>
                    <textarea name="tarjeta_texto[]" id="${uniqueId}" class="form-control" rows="6"></textarea>
                    <div class="mt-3 pt-2 border-top">
                        <label class="form-label small fw-bold text-info mb-1">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Enlace Externo (Opcional)
                        </label>
                        <input type="url" name="tarjeta_enlace[]" class="form-control form-control-sm mb-2" maxlength="500" placeholder="https://ejemplo.com (Vacío = sin link)">
                        <input type="text" name="tarjeta_texto_enlace[]" class="form-control form-control-sm" maxlength="40" placeholder="Texto inferior (Por defecto: Ver más)">
                    </div>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', cardHtml);
        iniciarEditor('#' + uniqueId);
    }

    function agregarTarjetaGameOn() {
        const container = document.getElementById('tarjetas-gameon-container');
        const uniqueId = 'editor_go_nuevo_' + Date.now();
        const num = container.querySelectorAll('.tarjeta-go-item').length + 1;
        const cardHtml = `
            <div class="col-lg-4 col-md-6 tarjeta-go-item">
                <div class="bg-white p-3 border rounded shadow-sm h-100 d-flex flex-column position-relative border-top border-4 border-info">
                    <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 shadow-sm" onclick="this.closest('.tarjeta-go-item').remove()" title="Eliminar variante">
                        <i class="bi bi-trash"></i>
                    </button>
                    <label class="form-label fw-bold text-info small text-uppercase">Nueva Variante ${num}</label>
                    <input type="text" name="go_tarjeta_titulo[]" class="form-control fw-bold mb-2 text-center" placeholder="Título de la variante" required>
                    <select name="go_tarjeta_icono[]" class="form-select form-select-sm mb-2">${opcionesIconosHtml}</select>
                    <textarea name="go_tarjeta_texto[]" id="${uniqueId}" class="form-control" rows="6"></textarea>
                    <div class="mt-3 pt-2 border-top">
                        <label class="form-label small fw-bold text-info mb-1">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Enlace Externo (Opcional)
                        </label>
                        <input type="url" name="go_tarjeta_enlace[]" class="form-control form-control-sm mb-2" maxlength="500" placeholder="https://ejemplo.com (Vacío = sin link)">
                        <input type="text" name="go_tarjeta_texto_enlace[]" class="form-control form-control-sm" maxlength="40" placeholder="Texto inferior (Por defecto: Ver más)">
                    </div>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', cardHtml);
        iniciarEditor('#' + uniqueId);
    }

    function agregarTarjetaR7s() {
        const container = document.getElementById('tarjetas-r7s-container');
        const uniqueId = 'editor_r7s_nuevo_' + Date.now();
        const num = container.querySelectorAll('.tarjeta-r7s-item').length + 1;
        const cardHtml = `
            <div class="col-lg-4 col-md-6 tarjeta-r7s-item">
                <div class="bg-white p-3 border rounded shadow-sm h-100 d-flex flex-column position-relative border-top border-4 border-info">
                    <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-2 shadow-sm" onclick="this.closest('.tarjeta-r7s-item').remove()" title="Eliminar tarjeta">
                        <i class="bi bi-trash"></i>
                    </button>
                    <label class="form-label fw-bold text-info small text-uppercase">Nueva Tarjeta ${num}</label>
                    <input type="text" name="r7s_tarjeta_titulo[]" class="form-control fw-bold mb-2 text-center" placeholder="Título de la tarjeta" required>
                    <select name="r7s_tarjeta_icono[]" class="form-select form-select-sm mb-2">${opcionesIconosHtml}</select>
                    <textarea name="r7s_tarjeta_texto[]" id="${uniqueId}" class="form-control" rows="6"></textarea>
                    <div class="mt-3 pt-2 border-top">
                        <label class="form-label small fw-bold text-info mb-1">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Enlace Externo (Opcional)
                        </label>
                        <input type="url" name="r7s_tarjeta_enlace[]" class="form-control form-control-sm mb-2" maxlength="500" placeholder="https://ejemplo.com (Vacío = sin link)">
                        <input type="text" name="r7s_tarjeta_texto_enlace[]" class="form-control form-control-sm" maxlength="40" placeholder="Texto inferior (Por defecto: Ver más)">
                    </div>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', cardHtml);
        iniciarEditor('#' + uniqueId);
    }

    function agregarClubXvsV() {
        const container = document.getElementById('clubes-xvsv-container');
        const clubHtml = `
            <div class="col-xl-3 col-lg-4 col-md-6 club-xvsv-item">
                <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-info">
                    <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.club-xvsv-item').remove()" title="Eliminar club">
                        <i class="bi bi-trash"></i>
                    </button>
                    <div class="mb-2 pe-4">
                        <label class="form-label small fw-bold text-info mb-1">Nombre del Club</label>
                        <input type="text" name="xvsv_club_nombre[]" class="form-control form-control-sm fw-bold" placeholder="Ej. Black Thunder RC" required>
                    </div>
                    <div>
                        <label class="form-label small fw-bold text-info mb-1">Estado / Ciudad</label>
                        <input type="text" name="xvsv_club_estado[]" class="form-control form-control-sm" placeholder="Ej. Ciudad de México" required>
                    </div>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', clubHtml);
    }

    function agregarClubXvsF() {
        const container = document.getElementById('clubes-xvsf-container');
        const clubHtml = `
            <div class="col-xl-3 col-lg-4 col-md-6 club-xvsf-item">
                <div class="bg-white p-3 border rounded shadow-sm h-100 position-relative border-top border-4 border-info">
                    <button type="button" class="btn btn-sm btn-outline-danger position-absolute top-0 end-0 m-2" onclick="this.closest('.club-xvsf-item').remove()" title="Eliminar club">
                        <i class="bi bi-trash"></i>
                    </button>
                    <div class="mb-2 pe-4">
                        <label class="form-label small fw-bold text-info mb-1">Nombre del Club</label>
                        <input type="text" name="xvsf_club_nombre[]" class="form-control form-control-sm fw-bold" placeholder="Ej. Pumas UNAM" required>
                    </div>
                    <div>
                        <label class="form-label small fw-bold text-info mb-1">Estado / Ciudad</label>
                        <input type="text" name="xvsf_club_estado[]" class="form-control form-control-sm" placeholder="Ej. Ciudad de México" required>
                    </div>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', clubHtml);
    }

    document.addEventListener('focusout', function (e) {
        const inp = e.target;
        if (inp && inp.tagName === 'INPUT' && inp.type === 'url') {
            const val = inp.value.trim();
            if (/^www\.[a-z0-9\-]+\.[a-z]{2,}/i.test(val)) {
                inp.value = 'https://' + val;
            }
        }
    });

    document.addEventListener('focusout', function (e) {
        const inp = e.target;
        if (inp && inp.tagName === 'INPUT' && (inp.type === 'url' || inp.classList.contains('js-cta-url'))) {
            const val = inp.value.trim();
            if (/^www\.[a-z0-9\-]+\.[a-z]{2,}/i.test(val)) {
                inp.value = 'https://' + val;
            }
        }
    });
</script>
</body>
</html>