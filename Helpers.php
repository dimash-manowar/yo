<?php
// URL base del proyecto
function base_url(): string
{
    return BASE_URL;
}

// URL base de assets
function media(): string
{
    return BASE_URL . 'Assets/';
}

/**
 * Requiere rol (usa $_SESSION['user']['rol'])
 */
function requireRole(array $roles = []): void
{
    if (empty($_SESSION['user'])) {
        header('Location: ' . BASE_URL . 'Auth');
        exit;
    }
    $usuario = $_SESSION['user'];
    if (!in_array($usuario['rol'] ?? 'usuario', $roles, true)) {
        $_SESSION['alert'] = [
            'icon'  => 'error',
            'title' => 'Acceso denegado',
            'text'  => 'No tienes permiso para acceder a esta sección.'
        ];
        header('Location: ' . BASE_URL . 'Home');
        exit;
    }
}

/* ----------------------------
 *  CSRF helpers (UNIFICADOS)
 *  Usan SIEMPRE $_SESSION['csrf']
 * ---------------------------- */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' .
        htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_verify(?string $t): bool
{
    return isset($_SESSION['csrf']) && is_string($t) && hash_equals($_SESSION['csrf'], (string)$t);
}

/* ----------------------------
 *  Email (PHPMailer)
 * ---------------------------- */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function send_mail(string $toEmail, string $toName, string $subject, string $html): bool
{
    // Composer autoload
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST; // Config.php
        $mail->SMTPAuth   = true;
        $mail->Username   = EMAIL_REMITENTE;
        $mail->Password   = PASSWORD_EMAIL;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom(EMAIL_REMITENTE, NOMBRE_REMITENTE ?? 'Orion3D');
        $mail->addAddress($toEmail, $toName ?: $toEmail);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('send_mail error: '.$mail->ErrorInfo);
        return false;
    }

}


// URL helper: Assets/*
function asset(string $path): string {
    // Usa BASE_URL si existe
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = rtrim(str_replace('\\','/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $base   = defined('BASE_URL') ? rtrim(BASE_URL, '/').'/' : ($scheme.'://'.$host.($dir && $dir !== '/' ? $dir : '').'/');
    return $base.'Assets/'.ltrim($path, '/');
}

// Imprime un <script> solo una vez (dedupe por ruta)
function script_once(string $path, ?int $ver = null, array $attrs = []): void {
    static $printed = [];
    $src = preg_match('~^https?://~i',$path) ? $path : asset($path);
    $key = strtolower(parse_url($src, PHP_URL_PATH) ?? $src);
    if (isset($printed[$key])) return;

    if ($ver !== null) $src .= (str_contains($src,'?')?'&':'?').'v='.$ver;
    $attrs['src'] = $src;

    // marca de origen útil para depurar duplicados
    $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
    $attrs['data-origin'] = (isset($trace[0]['file'],$trace[0]['line'])) ? (basename($trace[0]['file']).':'.$trace[0]['line']) : 'unknown';

    $html = '<script';
    foreach ($attrs as $k=>$v) {
        if ($v === true) $html .= ' '.htmlspecialchars($k,ENT_QUOTES);
        elseif ($v !== false && $v !== null) $html .= ' '.htmlspecialchars($k,ENT_QUOTES).'="'.htmlspecialchars((string)$v,ENT_QUOTES).'"';
    }
    $html .= '></script>' . PHP_EOL;
    echo $html;

    $printed[$key] = true;
}

// Sanitiza contenido HTML (para no romper el grid)
function qna_sanitize(string $html): string {
    $html = preg_replace('~</?(script|style|iframe|object|embed|form|input|button|select|textarea|video|audio|canvas|svg|table|thead|tbody|tr|td|th|section|article|header|footer|nav|aside|main|figure|div|h[1-6]|hr)[^>]*>~i', '', $html);
    $allowed = '<b><strong><i><em><u><s><a><p><br><ul><ol><li><code><pre><blockquote><span>';
    $html = strip_tags($html, $allowed);
    $html = preg_replace('/\son\w+\s*=\s*("|\').*?\1/iu', '', $html);
    $html = preg_replace('/\sstyle\s*=\s*("|\').*?\1/iu', '', $html);
    $html = preg_replace('/\shref\s*=\s*("|\')\s*javascript:[^"\']*\1/iu', ' href="#"', $html);
    return $html;
}
function youtube_embed_url(?string $url): ?string {
    if (!$url) return null;
    $id = null;
    $url = trim($url);

    // youtu.be/VIDEOID
    if (preg_match('~youtu\.be/([\w\-]{11})~i', $url, $m)) {
        $id = $m[1];
    }
    // youtube.com/watch?v=VIDEOID
    if (!$id && preg_match('~youtube\.com/watch\?[^#]*v=([\w\-]{11})~i', $url, $m)) {
        $id = $m[1];
    }
    // youtube.com/embed/VIDEOID
    if (!$id && preg_match('~youtube\.com/embed/([\w\-]{11})~i', $url, $m)) {
        $id = $m[1];
    }

    if (!$id || !preg_match('~^[\w\-]{11}$~', $id)) return null;

    // Opciones recomendadas
    $qs = http_build_query([
        'rel'             => 0,
        'modestbranding'  => 1,
        'playsinline'     => 1,
        // 'enablejsapi'   => 1, // si vas a usar la API JS
    ]);

    return "https://www.youtube-nocookie.com/embed/{$id}?{$qs}";
}






