<?php
// admin/config/seguridad.php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado');
}

// 1. Cabeceras HTTP de defensa OWASP (0 ms de costo en servidor)
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

// Constantes globales de protección multimedia (OWASP)
if (!defined('FMRU_MAX_IMG_MB')) {
    define('FMRU_MAX_IMG_MB', 2);
    define('FMRU_MAX_IMG_BYTES', FMRU_MAX_IMG_MB * 1024 * 1024); // 2,097,152 bytes exactos
    define('FMRU_MAX_IMG_PX', 4500); // Previene ataques Pixel Flood / Decompression Bomb
}

/**
 * Inicia la sesión con cookies endurecidas si aún no está activa.
 */
if (!function_exists('iniciar_sesion_segura')) {
    function iniciar_sesion_segura(): void {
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
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }
}

/**
 * Intercepta cuando un envío supera post_max_size de php.ini antes de que falle validar_csrf().
 */
if (!function_exists('verificar_desborde_post_servidor')) {
    function verificar_desborde_post_servidor(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > 0 && empty($_POST) && empty($_FILES)) {
            $msg = 'El peso de los archivos seleccionados supera la capacidad máxima permitida (' . FMRU_MAX_IMG_MB . ' MB por imagen). Elige archivos más ligeros.';
            $es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

            if ($es_ajax) {
                http_response_code(413);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'danger', 'ok' => false, 'message' => $msg]);
                exit;
            }

            $_SESSION['flash_mensaje'] = $msg;
            $_SESSION['flash_tipo'] = 'danger';

            $destino = basename($_SERVER['SCRIPT_NAME'] ?? 'inicio.php');
            $query_segura = [];
            if (isset($_GET['id']) && is_numeric($_GET['id'])) {
                $query_segura['id'] = (int)$_GET['id'];
            }
            if (isset($_GET['tab']) && preg_match('/^[a-zA-Z0-9_]+$/', (string)$_GET['tab'])) {
                $query_segura['tab'] = (string)$_GET['tab'];
            }
            $qs = !empty($query_segura) ? '?' . http_build_query($query_segura) : '';

            header('Location: ' . $destino . $qs);
            exit;
        }
    }
}

/**
 * Verifica autenticación, rol opcional y límites de carga POST.
 */
if (!function_exists('exigir_sesion_admin')) {
    function exigir_sesion_admin(?string $rol_requerido = null): void {
        iniciar_sesion_segura();
        $es_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
            if ($es_ajax) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'status'  => 'danger',
                    'message' => 'Tu sesión expiró. Inicia sesión en una nueva pestaña y vuelve a presionar Guardar.'
                ]);
                exit;
            }
            header('Location: index.php');
            exit;
        }

        if ($rol_requerido !== null && isset($_SESSION['admin_rol']) && $_SESSION['admin_rol'] !== $rol_requerido) {
            if ($es_ajax) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'status'  => 'danger',
                    'message' => 'No cuentas con permisos suficientes para esta sección.'
                ]);
                exit;
            }
            header('Location: inicio.php');
            exit;
        }

        verificar_desborde_post_servidor();
    }
}

/**
 * Helpers rápidos para protección anti-CSRF en formularios.
 */
if (!function_exists('csrf_campo')) {
    function csrf_campo(): string {
        iniciar_sesion_segura();
        $token = htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<input type="hidden" name="csrf_token" value="' . $token . '">';
    }
}

if (!function_exists('validar_csrf')) {
    function validar_csrf(): bool {
        iniciar_sesion_segura();
        $token_post = (string)($_POST['csrf_token'] ?? '');
        return $token_post !== '' && hash_equals($_SESSION['csrf_token'], $token_post);
    }
}

/**
 * Genera una leyenda preventiva estandarizada debajo de inputs de imagen (opcional en vistas PHP).
 */
if (!function_exists('texto_ayuda_imagen')) {
    function texto_ayuda_imagen(
        string $dimensiones = '1920×1080 px',
        bool $es_requerida = false,
        bool $es_multiple = false,
        bool $permite_svg = false
    ): string {
        $formatos = $permite_svg ? 'JPG, PNG, WEBP o SVG' : 'JPG, PNG o WEBP';
        $dim_limpia = htmlspecialchars($dimensiones, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $badge = $es_requerida
            ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle me-1">Requerida</span>'
            : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle me-1">Opcional</span>';

        $limite = $es_multiple
            ? 'Tamaño máximo: <strong class="text-dark">' . FMRU_MAX_IMG_MB . ' MB por imagen</strong> (máx. 7.5 MB en total).'
            : 'Tamaño máximo permitido: <strong class="text-dark">' . FMRU_MAX_IMG_MB . ' MB</strong>.';

        return '<div class="form-text small mt-2 lh-base fmru-size-hint" data-fmru-prev-hint="1">'
             . $badge . $limite . ' Formatos: <strong>' . $formatos . '</strong>. Sugerido: ' . $dim_limpia . '.'
             . '</div>';
    }
}

/**
 * Filtra HTML enriquecido (TinyMCE) eliminando vectores XSS (eventos on*, javascript:, iframes/scripts).
 */
if (!function_exists('limpiar_html_seguro')) {
    function limpiar_html_seguro(string $valor): string {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        $etiquetas_seguras = '<p><br><b><strong><i><em><u><s><ul><ol><li><a><h1><h2><h3><h4><h5><h6><blockquote><span><div><sub><sup>';
        $limpio = strip_tags($valor, $etiquetas_seguras);
        $limpio = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $limpio);
        $limpio = preg_replace('/\b(href|src)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data)\s*:[^"\'\s>]*/i', '$1=$2#', $limpio);
        $limpio = preg_replace('/style\s*=\s*(["\'])[^"\']*(?:expression\s*\(|javascript\s*:|behavior\s*:)[^"\']*\1/i', '', $limpio);
        return $limpio;
    }
}

/**
 * Sanitiza entradas POST preservando acentos y delegando HTML enriquecido a limpiar_html_seguro().
 */
if (!function_exists('recibir_post')) {
    function recibir_post(string $campo, bool $permitir_html = false): string {
        if (!isset($_POST[$campo])) {
            return '';
        }
        $valor = trim((string)$_POST[$campo]);
        if ($valor === '') {
            return '';
        }
        return $permitir_html ? limpiar_html_seguro($valor) : strip_tags($valor);
    }
}

/**
 * Detecta el tipo MIME real de un archivo sin depender exclusivamente de ext-fileinfo.
 */
if (!function_exists('detectar_mime_real_seguro')) {
    function detectar_mime_real_seguro(string $ruta_tmp, string $ext): string {
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string)$finfo->file($ruta_tmp);
            if ($mime !== '') {
                return $mime;
            }
        }

        if (function_exists('mime_content_type')) {
            $mime = (string)@mime_content_type($ruta_tmp);
            if ($mime !== '') {
                return $mime;
            }
        }

        if ($ext === 'svg') {
            $cabecera = (string)file_get_contents($ruta_tmp, false, null, 0, 512);
            return str_contains($cabecera, '<svg') ? 'image/svg+xml' : '';
        }

        $info = @getimagesize($ruta_tmp);
        return is_array($info) ? (string)($info['mime'] ?? '') : '';
    }
}

/**
 * Valida peso (<= 2MB), lectura de imagen, dimensiones máximas y mueve el archivo de forma segura (OWASP).
 */
if (!function_exists('procesar_imagen_segura')) {
    function procesar_imagen_segura(string $input_name, string $carpeta_relativa, string $sufijo_hash = '', bool $permitir_svg = false): ?string {
        if (!isset($_FILES[$input_name]) || $_FILES[$input_name]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $err  = $_FILES[$input_name]['error'];
        $name = basename((string)($_FILES[$input_name]['name'] ?? 'imagen'));

        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException("La imagen «{$name}» supera el límite máximo permitido de " . FMRU_MAX_IMG_MB . " MB.");
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new RuntimeException("No se pudo leer o transferir el archivo «{$name}». Intenta de nuevo.");
        }

        $tmp  = $_FILES[$input_name]['tmp_name'];
        $size = (int)$_FILES[$input_name]['size'];
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($size <= 0) {
            throw new RuntimeException("No se pudo leer el archivo «{$name}» (está vacío o dañado).");
        }
        if ($size > FMRU_MAX_IMG_BYTES) {
            $peso_mb = number_format($size / (1024 * 1024), 2);
            throw new RuntimeException("La imagen «{$name}» pesa {$peso_mb} MB y supera el máximo permitido de " . FMRU_MAX_IMG_MB . ".00 MB.");
        }

        $ext_permitidas  = ['jpg', 'jpeg', 'png', 'webp'];
        $mime_permitidos = ['image/jpeg', 'image/png', 'image/webp'];

        if ($permitir_svg) {
            $ext_permitidas[]  = 'svg';
            $mime_permitidos[] = 'image/svg+xml';
        }

        $mime_real = detectar_mime_real_seguro($tmp, $ext);

        if (!in_array($ext, $ext_permitidas, true) || !in_array($mime_real, $mime_permitidos, true)) {
            $lista_fmt = $permitir_svg ? 'JPG, PNG, WEBP o SVG' : 'JPG, PNG o WEBP';
            throw new RuntimeException("Formato no válido en «{$name}». Usa únicamente {$lista_fmt}.");
        }

        if ($ext === 'svg') {
            $contenido_svg = (string)file_get_contents($tmp);
            if ($contenido_svg === '' || !str_contains($contenido_svg, '<svg')) {
                throw new RuntimeException("No se pudo leer el archivo SVG «{$name}» o su estructura es inválida.");
            }
            if (preg_match('/<script\b|on[a-z]+\s*=|javascript\s*:|<foreignObject\b/i', $contenido_svg)) {
                throw new RuntimeException('El archivo SVG contiene elementos activos no permitidos por seguridad.');
            }
        } else {
            $dim = @getimagesize($tmp);
            if ($dim === false) {
                throw new RuntimeException("No se pudo leer la imagen «{$name}» (el archivo está dañado o es ilegible).");
            }
            if ($dim[0] > FMRU_MAX_IMG_PX || $dim[1] > FMRU_MAX_IMG_PX) {
                throw new RuntimeException("Las dimensiones de «{$name}» ({$dim[0]}×{$dim[1]} px) exceden el límite seguro de " . FMRU_MAX_IMG_PX . "×" . FMRU_MAX_IMG_PX . " px.");
            }
        }

        $sufijo_limpio    = $sufijo_hash !== '' ? '_' . preg_replace('/[^a-z0-9]/i', '', $sufijo_hash) : '';
        $nuevo_nombre     = bin2hex(random_bytes(16)) . $sufijo_limpio . '.' . $ext;
        $carpeta_limpia   = trim($carpeta_relativa, '/');
        $directorio_final = dirname(__DIR__, 2) . '/' . $carpeta_limpia . '/';

        if (!is_dir($directorio_final) && !mkdir($directorio_final, 0755, true) && !is_dir($directorio_final)) {
            throw new RuntimeException('No se pudo preparar el directorio de imágenes.');
        }

        if (!move_uploaded_file($tmp, $directorio_final . $nuevo_nombre)) {
            throw new RuntimeException('No fue posible guardar la imagen en el servidor.');
        }

        return $carpeta_limpia . '/' . $nuevo_nombre;
    }
}

/**
 * Procesa de forma segura múltiples imágenes con reversión automática de archivos si falla el lote (OWASP).
 */
if (!function_exists('procesar_galeria_segura')) {
    function procesar_galeria_segura(string $input_name, string $carpeta_relativa): array {
        if (!isset($_FILES[$input_name]) || !is_array($_FILES[$input_name]['name'])) {
            return [];
        }
        if (($_FILES[$input_name]['error'][0] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE && count($_FILES[$input_name]['name']) === 1) {
            return [];
        }

        $rutas_guardadas  = [];
        $total            = count($_FILES[$input_name]['name']);
        $carpeta_limpia   = trim($carpeta_relativa, '/');
        $directorio_final = dirname(__DIR__, 2) . '/' . $carpeta_limpia . '/';

        if (!is_dir($directorio_final) && !mkdir($directorio_final, 0755, true) && !is_dir($directorio_final)) {
            throw new RuntimeException('No se pudo preparar el directorio para la galería.');
        }

        try {
            for ($i = 0; $i < $total; $i++) {
                $err  = $_FILES[$input_name]['error'][$i];
                $name = basename((string)($_FILES[$input_name]['name'][$i] ?? "imagen_{$i}"));

                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                    throw new RuntimeException("La imagen «{$name}» supera el límite permitido de " . FMRU_MAX_IMG_MB . " MB.");
                }
                if ($err !== UPLOAD_ERR_OK) {
                    throw new RuntimeException("Error al leer o transferir la imagen «{$name}».");
                }

                $tmp  = $_FILES[$input_name]['tmp_name'][$i];
                $size = (int)$_FILES[$input_name]['size'][$i];
                $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $mime = detectar_mime_real_seguro($tmp, $ext);

                if ($size <= 0) {
                    throw new RuntimeException("No se pudo leer la imagen «{$name}» (archivo vacío).");
                }
                if ($size > FMRU_MAX_IMG_BYTES) {
                    $peso_mb = number_format($size / (1024 * 1024), 2);
                    throw new RuntimeException("La imagen «{$name}» pesa {$peso_mb} MB y supera los " . FMRU_MAX_IMG_MB . ".00 MB permitidos.");
                }

                $dim = @getimagesize($tmp);
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $dim === false) {
                    throw new RuntimeException("No se pudo leer «{$name}» o no es una imagen JPG, PNG o WEBP válida.");
                }
                if ($dim[0] > FMRU_MAX_IMG_PX || $dim[1] > FMRU_MAX_IMG_PX) {
                    throw new RuntimeException("Las dimensiones de «{$name}» ({$dim[0]}×{$dim[1]} px) superan el límite seguro de " . FMRU_MAX_IMG_PX . "×" . FMRU_MAX_IMG_PX . " px.");
                }

                $nuevo_nombre = bin2hex(random_bytes(16)) . '_' . $i . '.' . $ext;
                if (!move_uploaded_file($tmp, $directorio_final . $nuevo_nombre)) {
                    throw new RuntimeException('Error al guardar una imagen de la galería en el servidor.');
                }
                $rutas_guardadas[] = $carpeta_limpia . '/' . $nuevo_nombre;
            }
        } catch (Throwable $e) {
            foreach ($rutas_guardadas as $ruta_parcial) {
                $archivo = dirname(__DIR__, 2) . '/' . $ruta_parcial;
                if (is_file($archivo)) {
                    unlink($archivo);
                }
            }
            throw $e;
        }

        return $rutas_guardadas;
    }
}


/**
 * Valida peso (<= 2MB), lectura de imagen, dimensiones máximas y mueve el archivo de forma segura (OWASP).

if (!function_exists('procesar_imagen_segura')) {
    function procesar_imagen_segura(string $input_name, string $carpeta_relativa, string $sufijo_hash = '', bool $permitir_svg = false): ?string {
        if (!isset($_FILES[$input_name]) || $_FILES[$input_name]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $err  = $_FILES[$input_name]['error'];
        $name = basename((string)($_FILES[$input_name]['name'] ?? 'imagen'));

        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException("La imagen «{$name}» supera el límite máximo permitido de " . FMRU_MAX_IMG_MB . " MB.");
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new RuntimeException("No se pudo leer o transferir el archivo «{$name}». Intenta de nuevo.");
        }

        $tmp  = $_FILES[$input_name]['tmp_name'];
        $size = (int)$_FILES[$input_name]['size'];
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($size <= 0) {
            throw new RuntimeException("No se pudo leer el archivo «{$name}» (está vacío o dañado).");
        }
        if ($size > FMRU_MAX_IMG_BYTES) {
            $peso_mb = number_format($size / (1024 * 1024), 2);
            throw new RuntimeException("La imagen «{$name}» pesa {$peso_mb} MB y supera el máximo permitido de " . FMRU_MAX_IMG_MB . ".00 MB.");
        }

        $ext_permitidas  = ['jpg', 'jpeg', 'png', 'webp'];
        $mime_permitidos = ['image/jpeg', 'image/png', 'image/webp'];

        if ($permitir_svg) {
            $ext_permitidas[]  = 'svg';
            $mime_permitidos[] = 'image/svg+xml';
        }

        $finfo     = new finfo(FILEINFO_MIME_TYPE);
        $mime_real = (string)$finfo->file($tmp);

        if (!in_array($ext, $ext_permitidas, true) || !in_array($mime_real, $mime_permitidos, true)) {
            $lista_fmt = $permitir_svg ? 'JPG, PNG, WEBP o SVG' : 'JPG, PNG o WEBP';
            throw new RuntimeException("Formato no válido en «{$name}». Usa únicamente {$lista_fmt}.");
        }

        if ($ext === 'svg') {
            $contenido_svg = (string)file_get_contents($tmp);
            if ($contenido_svg === '' || !str_contains($contenido_svg, '<svg')) {
                throw new RuntimeException("No se pudo leer el archivo SVG «{$name}» o su estructura es inválida.");
            }
            if (preg_match('/<script\b|on[a-z]+\s*=|javascript\s*:|<foreignObject\b/i', $contenido_svg)) {
                throw new RuntimeException('El archivo SVG contiene elementos activos no permitidos por seguridad.');
            }
        } else {
            $dim = @getimagesize($tmp);
            if ($dim === false) {
                throw new RuntimeException("No se pudo leer la imagen «{$name}» (el archivo está dañado o es ilegible).");
            }
            if ($dim[0] > FMRU_MAX_IMG_PX || $dim[1] > FMRU_MAX_IMG_PX) {
                throw new RuntimeException("Las dimensiones de «{$name}» ({$dim[0]}×{$dim[1]} px) exceden el límite seguro de " . FMRU_MAX_IMG_PX . "×" . FMRU_MAX_IMG_PX . " px.");
            }
        }

        $sufijo_limpio    = $sufijo_hash !== '' ? '_' . preg_replace('/[^a-z0-9]/i', '', $sufijo_hash) : '';
        $nuevo_nombre     = bin2hex(random_bytes(16)) . $sufijo_limpio . '.' . $ext;
        $carpeta_limpia   = trim($carpeta_relativa, '/');
        $directorio_final = dirname(__DIR__, 2) . '/' . $carpeta_limpia . '/';

        if (!is_dir($directorio_final) && !mkdir($directorio_final, 0755, true) && !is_dir($directorio_final)) {
            throw new RuntimeException('No se pudo preparar el directorio de imágenes.');
        }

        if (!move_uploaded_file($tmp, $directorio_final . $nuevo_nombre)) {
            throw new RuntimeException('No fue posible guardar la imagen en el servidor.');
        }

        return $carpeta_limpia . '/' . $nuevo_nombre;
    }
} */

/**
 * Procesa de forma segura múltiples imágenes con reversión automática de archivos si falla el lote (OWASP).

if (!function_exists('procesar_galeria_segura')) {
    function procesar_galeria_segura(string $input_name, string $carpeta_relativa): array {
        if (!isset($_FILES[$input_name]) || !is_array($_FILES[$input_name]['name'])) {
            return [];
        }
        if (($_FILES[$input_name]['error'][0] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE && count($_FILES[$input_name]['name']) === 1) {
            return [];
        }

        $rutas_guardadas  = [];
        $total            = count($_FILES[$input_name]['name']);
        $finfo            = new finfo(FILEINFO_MIME_TYPE);
        $carpeta_limpia   = trim($carpeta_relativa, '/');
        $directorio_final = dirname(__DIR__, 2) . '/' . $carpeta_limpia . '/';

        if (!is_dir($directorio_final) && !mkdir($directorio_final, 0755, true) && !is_dir($directorio_final)) {
            throw new RuntimeException('No se pudo preparar el directorio para la galería.');
        }

        try {
            for ($i = 0; $i < $total; $i++) {
                $err  = $_FILES[$input_name]['error'][$i];
                $name = basename((string)($_FILES[$input_name]['name'][$i] ?? "imagen_{$i}"));

                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                    throw new RuntimeException("La imagen «{$name}» supera el límite permitido de " . FMRU_MAX_IMG_MB . " MB.");
                }
                if ($err !== UPLOAD_ERR_OK) {
                    throw new RuntimeException("Error al leer o transferir la imagen «{$name}».");
                }

                $tmp  = $_FILES[$input_name]['tmp_name'][$i];
                $size = (int)$_FILES[$input_name]['size'][$i];
                $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $mime = (string)$finfo->file($tmp);

                if ($size <= 0) {
                    throw new RuntimeException("No se pudo leer la imagen «{$name}» (archivo vacío).");
                }
                if ($size > FMRU_MAX_IMG_BYTES) {
                    $peso_mb = number_format($size / (1024 * 1024), 2);
                    throw new RuntimeException("La imagen «{$name}» pesa {$peso_mb} MB y supera los " . FMRU_MAX_IMG_MB . ".00 MB permitidos.");
                }

                $dim = @getimagesize($tmp);
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $dim === false) {
                    throw new RuntimeException("No se pudo leer «{$name}» o no es una imagen JPG, PNG o WEBP válida.");
                }
                if ($dim[0] > FMRU_MAX_IMG_PX || $dim[1] > FMRU_MAX_IMG_PX) {
                    throw new RuntimeException("Las dimensiones de «{$name}» ({$dim[0]}×{$dim[1]} px) superan el límite seguro de " . FMRU_MAX_IMG_PX . "×" . FMRU_MAX_IMG_PX . " px.");
                }

                $nuevo_nombre = bin2hex(random_bytes(16)) . '_' . $i . '.' . $ext;
                if (!move_uploaded_file($tmp, $directorio_final . $nuevo_nombre)) {
                    throw new RuntimeException('Error al guardar una imagen de la galería en el servidor.');
                }
                $rutas_guardadas[] = $carpeta_limpia . '/' . $nuevo_nombre;
            }
        } catch (Throwable $e) {
            foreach ($rutas_guardadas as $ruta_parcial) {
                $archivo = dirname(__DIR__, 2) . '/' . $ruta_parcial;
                if (is_file($archivo)) {
                    unlink($archivo);
                }
            }
            throw $e;
        }

        return $rutas_guardadas;
    }
} */
/**
 * Valida una URL externa opcional bajo normas OWASP (solo permite esquemas http/https).
 */
if (!function_exists('validar_url_externa_opcional')) {
    function validar_url_externa_opcional(string $url_raw, string $titulo_referencia = ''): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '') {
            return '';
        }

        // Si el administrador escribe "www.dominio.com", anteponer https:// automáticamente
        if (preg_match('/^www\.[a-z0-9\-]+\.[a-z]{2,}/i', $url) === 1) {
            $url = 'https://' . $url;
        }

        // Codificar espacios sueltos frecuentes en enlaces compartidos de OneDrive/SharePoint
        $url = str_replace(' ', '%20', $url);

        $partes  = parse_url($url);
        $esquema = strtolower((string)($partes['scheme'] ?? ''));
        $host    = (string)($partes['host'] ?? '');

        if (
            strlen($url) > 500 ||
            filter_var($url, FILTER_VALIDATE_URL) === false ||
            !in_array($esquema, ['https', 'http'], true) ||
            $host === ''
        ) {
            $ref = $titulo_referencia !== '' ? " en la tarjeta «{$titulo_referencia}»" : '';
            throw new RuntimeException("El enlace externo{$ref} no es válido. Debe iniciar con https:// o http://.");
        }

        return $url;
    }
}

/**
 * Elimina físicamente una imagen reemplazada validando ruta real bajo normas OWASP (Anti-Path Traversal).
 */
if (!function_exists('eliminar_archivo_imagen_seguro')) {
    function eliminar_archivo_imagen_seguro(?string $ruta_relativa): bool {
        $ruta = trim(str_replace('\\', '/', (string)$ruta_relativa));
        if ($ruta === '' || str_contains($ruta, '..') || str_contains($ruta, "\0")) {
            return false;
        }

        // OWASP: Permitir únicamente subdirectorios multimedia y extensiones de imagen válidas
        if (preg_match('#^assets/img/(banner|noticias|sponsors|clubes)/[a-zA-Z0-9_\-\.]+\.(jpg|jpeg|png|webp|svg)$#i', $ruta) !== 1) {
            return false;
        }

        $archivos_protegidos = [
            'Mesa-de-trabajo-25.png',
            'Emblema_verde.png'
        ];
        if (in_array(basename($ruta), $archivos_protegidos, true)) {
            return false;
        }

        $base_dir = realpath(dirname(__DIR__, 2) . '/assets/img');
        $objetivo = realpath(dirname(__DIR__, 2) . '/' . ltrim($ruta, '/'));

        if ($base_dir === false || $objetivo === false || !is_file($objetivo)) {
            return false;
        }

        if (!str_starts_with($objetivo, $base_dir . DIRECTORY_SEPARATOR)) {
            return false;
        }

        return @unlink($objetivo);
    }
}

/**
 * Sube una nueva imagen para un setting, actualiza la BD y devuelve la ruta anterior para borrarla tras commit().
 */
if (!function_exists('reemplazar_imagen_setting')) {
    function reemplazar_imagen_setting(
        GestorConsultas $db,
        array $settings_actuales,
        string $input_name,
        string $setting_key,
        string $carpeta_relativa,
        string $sufijo_hash = ''
    ): ?string {
        $nueva_ruta = procesar_imagen_segura($input_name, $carpeta_relativa, $sufijo_hash);
        if ($nueva_ruta === null) {
            return null;
        }

        $ruta_anterior = (string)($settings_actuales[$setting_key] ?? '');
        $db->updateSetting($setting_key, $nueva_ruta);

        return ($ruta_anterior !== '' && $ruta_anterior !== $nueva_ruta) ? $ruta_anterior : null;
    }
}

//prueba

/**
 * Lista blanca estricta OWASP para URLs de iframes de SportsPlus (exclusivo https://fmru.playsports.plus).
 */
if (!function_exists('validar_url_sportsplus_opcional')) {
    function validar_url_sportsplus_opcional(string $url_raw, string $nombre_campo = 'SportsPlus'): string {
        $url = preg_replace('/[\x00-\x1F\x7F]+/', '', trim($url_raw)) ?? '';
        if ($url === '') {
            return '';
        }

        // Si pegan "fmru.playsports.plus/standings", anteponer https:// automáticamente
        if (preg_match('/^fmru\.playsports\.plus(\/|$)/i', $url) === 1) {
            $url = 'https://' . $url;
        }

        $url = str_replace(' ', '%20', $url);
        if (strlen($url) > 500) {
            throw new RuntimeException("La URL de {$nombre_campo} excede la longitud máxima permitida (500 caracteres).");
        }

        $partes = parse_url($url);
        if (!is_array($partes) || isset($partes['user']) || isset($partes['pass'])) {
            throw new RuntimeException("La URL de {$nombre_campo} no tiene un formato válido.");
        }

        $esquema = strtolower((string)($partes['scheme'] ?? ''));
        $host    = strtolower((string)($partes['host'] ?? ''));
        $path    = (string)($partes['path'] ?? '/');
        $query   = (string)($partes['query'] ?? '');
        $frag    = (string)($partes['fragment'] ?? '');

        if ($esquema !== 'https' || $host !== 'fmru.playsports.plus' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException("Por seguridad, el campo «{$nombre_campo}» solo acepta enlaces oficiales de https://fmru.playsports.plus.");
        }

        if (
            str_contains($path, '..') ||
            preg_match('#^/[a-zA-Z0-9_\-\/\.]*$#', $path) !== 1 ||
            ($query !== '' && preg_match('/^[a-zA-Z0-9_\-&=%\.\+,:\/]+$/', $query) !== 1) ||
            ($frag !== '' && preg_match('/^[a-zA-Z0-9_\-\/=%\.]+$/', $frag) !== 1)
        ) {
            throw new RuntimeException("La ruta ingresada en «{$nombre_campo}» contiene caracteres no permitidos.");
        }

        return $url;
    }
}