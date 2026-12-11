<?php

use App\ErrorHandler;

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

$script = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
if (basename($script) === 'public' && !str_starts_with($path . '/', $script . '/')) {
    $script = rtrim(dirname($script), '/');
}
define('BASE', $script);

$route = '/' . trim(substr($path, strlen(BASE)), '/');
$parts = $route === '/' ? [] : explode('/', trim($route, '/'));
$method = $_SERVER['REQUEST_METHOD'];
$isJson = ($parts[0] ?? '') === 'api';

require __DIR__ . '/src/ErrorHandler.php';
require __DIR__ . '/src/SetupError.php';
ErrorHandler::register($isJson);

spl_autoload_register(function (string $class) {

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/lib/functions.php';
require __DIR__ . '/lib/csrf.php';
require __DIR__ . '/lib/db.php';

session_start();

if ($method === 'POST') {
    requireCsrf();
}
