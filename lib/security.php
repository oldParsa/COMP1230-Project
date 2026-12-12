<?php
use App\Config;

function redirectToHttps(): void
{
    $app = Config::get('app');
    if ($app['https'] !== true) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    if ($isHttps) {
        return;
    }

    $status = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) ? 301 : 308;
    header('Location: https://' . $app['host'] . ($_SERVER['REQUEST_URI'] ?? '/'), true, $status);
    exit;
}

function startSession(): void
{
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => Config::get('app')['https'] === true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}