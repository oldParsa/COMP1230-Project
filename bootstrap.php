<?php

use App\ErrorHandler;

// 1. Turn off PHP's own error output.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// 2. Work out the route, and whether it is a JSON route (/api/...).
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

// 3. Load the handlers by name and register them (request id, output buffer, three handlers).
//    Until the settings are read, they use production mode.
require __DIR__ . '/src/ErrorHandler.php';
require __DIR__ . '/src/SetupError.php';
ErrorHandler::register($isJson);

// 4. The autoloader: App\Foo\Bar -> src/Foo/Bar.php
spl_autoload_register(function (string $class) {

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/lib/functions.php';
require __DIR__ . '/lib/csrf.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/output.php';
require __DIR__ . '/lib/security.php';

// 5. Read the settings, create the logger, and pass the mode and the logger to the handlers.
App\Config::load(__DIR__);
$errors = App\Config::get('errors');
$logger = new App\Logger(__DIR__ . '/logs/' . $errors['log_file'], $errors['log_level'], ErrorHandler::requestId());
App\Logger::setCurrent($logger);
ErrorHandler::configure($errors['mode'], $logger);

// 6. With https = true, send a plain-HTTP request to the same https:// address.
redirectToHttps();

// 7. Start the session (Secure + HttpOnly cookie) and check the csrf token of every POST.
startSession();

if ($method === 'POST') {
    requireCsrf();
}
