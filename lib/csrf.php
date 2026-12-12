<?php

function csrfToken(): string {

    if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfField(): string {

    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrfToken()) . '">';
}

function requireCsrf(): void {

    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals(csrfToken(), $csrf)) {
        $logger = \App\Logger::current();
        if ($logger !== null) {
            $logger->warning('form token refused');
        }
        forbidden('This form was not received from this website. Please try again later.');
    }
}
