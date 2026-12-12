<?php

function currentUserId(): ?int
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    return (int) $_SESSION['user_id'];
}

function requireLogin(): int
{
    $id = currentUserId();
    if ($id === null) {
        redirect('/login');
    }
    return $id;
}

function takeError(): string
{
    $message = $_SESSION['error'] ?? '';
    unset($_SESSION['error']);
    return is_string($message) ? $message : '';
}
