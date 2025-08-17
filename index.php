<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Modo desarrollo (desactívalo en prod)
error_reporting(E_ALL);
ini_set('display_errors', '1');

// Autoload de Composer si existe
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// Core del proyecto
require_once __DIR__ . "/Config/Config.php";
require_once __DIR__ . "/System/Controller.php";
require_once __DIR__ . "/System/Conexion.php";
require_once __DIR__ . "/System/Mysql.php";
require_once __DIR__ . "/System/Middleware.php";
require_once __DIR__ . "/Helpers/Helpers.php";

// Autoload simple para Controllers/Models/Config/System
spl_autoload_register(function ($class) {
    $paths = ['Controllers', 'Models', 'Config', 'System'];
    foreach ($paths as $p) {
        $file = __DIR__ . "/{$p}/{$class}.php";
        if (is_file($file)) { require_once $file; return; }
    }
});

// URL limpia
$rawUrl = $_GET['url'] ?? '';
$path   = trim(filter_var($rawUrl, FILTER_SANITIZE_URL), '/');
// ¡No quites guiones salvo que lo necesites!
// $path = str_replace('-', '', $path);

$parts = ($path === '') ? [] : explode('/', $path);

// Resolver destino
$controllerName = !empty($parts[0]) ? ucfirst($parts[0]) : 'Home';
$methodName     = $parts[1] ?? 'index';
$args           = array_slice($parts, 2);

// ⚠️ Protecciones (login/CSRF) ahora que ya sabemos controlador+método
Middleware::guard($controllerName, $methodName);

// Resolver controlador
$controllerFile = __DIR__ . "/Controllers/{$controllerName}.php";
if (!is_file($controllerFile)) {
    http_response_code(404);
    exit("<h1>404</h1><p>Controlador '{$controllerName}' no encontrado.</p>");
}
require_once $controllerFile;

if (!class_exists($controllerName)) {
    http_response_code(500);
    exit("<h1>Error</h1><p>La clase '{$controllerName}' no está definida.</p>");
}

$controller = new $controllerName();

if (!method_exists($controller, $methodName)) {
    http_response_code(404);
    exit("<h1>404</h1><p>Método '{$methodName}' no encontrado en '{$controllerName}'.</p>");
}

$controller->$methodName(...$args);
