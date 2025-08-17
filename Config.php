<?php
// BASE_URL dinámica (termina en /)
if (!defined('BASE_URL')) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    define('BASE_URL', "{$scheme}://{$host}{$base}/");
}

// Ruta física base
if (!defined('BASE_PATH')) {
    define('BASE_PATH', __DIR__ . "/../");
}
// URLs y paths de Assets
if (!defined('ASSETS_URL'))  define('ASSETS_URL', rtrim(BASE_URL, '/').'/Assets/');
if (!defined('BASE_PATH'))   define('BASE_PATH', dirname(__DIR__).DIRECTORY_SEPARATOR);
if (!defined('ASSETS_PATH')) define('ASSETS_PATH', BASE_PATH.'Assets'.DIRECTORY_SEPARATOR);
// Zona horaria
date_default_timezone_set('Europe/Madrid');

// DB (puedes sobreescribir con variables de entorno)
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('DB_PASSWORD') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'orion3d');
define('DB_CHARSET', 'utf8mb4');

// SMTP  ⚠️ NO subas contraseñas reales al repo
define('SMTP_HOST', getenv('SMTP_HOST') ?: 'smtp.gmail.com');
define('NOMBRE_REMITENTE', getenv('NOMBRE_REMITENTE') ?: 'Orion3D');
define('EMAIL_REMITENTE', getenv('EMAIL_REMITENTE') ?: 'no-reply@example.com');
define('WEB_EMPESA', getenv('WEB_EMPESA') ?: 'WebLupi.com');
define('EMAIL_EMPRESA', getenv('EMAIL_EMPRESA') ?: 'Soporte Orion3D');
define('PASSWORD_EMAIL', getenv('PASSWORD_EMAIL') ?: ''); // Usa App Password en .env

// IDs de cursos
define('CID_UNITY_3D',            1);
define('CID_UNITY_2D',            2);
define('CID_CSHARP',              3);
define('CID_WEB_HTMLCSS',         4);
define('CID_WEB_JS',              5);
define('CID_WEB_PHP',             6);
define('CID_BLENDER_MODELADO',    7);
define('CID_BLENDER_TEXTURIZADO', 8);
define('CID_BLENDER_ANIMACION',   9);
// Modo/entorno de la app
if (!defined('APP_ENV'))   define('APP_ENV', 'development');

// APP_DEBUG desde variable de entorno (si existe) o por defecto true en dev
if (!defined('APP_DEBUG')) {
    $envDebug = getenv('APP_DEBUG');
    define('APP_DEBUG', $envDebug !== false ? (bool)filter_var($envDebug, FILTER_VALIDATE_BOOLEAN) : true);
}
