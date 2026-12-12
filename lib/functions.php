<?php

use App\View;

function e($value): string {

    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function url(string $path): string {

    return BASE . $path;
}

function redirect(string $path): void {

    header('Location: ' . url($path), true, 303);
    exit;
}

function notFound(): void {

    http_response_code(404);
    View::render('not-found', ['title' => 'Not found']);
    exit;
}

function forbidden(string $message = 'You can only change your own study groups.'): void {

    http_response_code(403);
    View::render('forbidden', ['title' => 'Forbidden', 'message' => $message]);
    exit;
}
