<?php

namespace App\Controllers;

use App\Models\UserModel;
use App\View;

class UserController {

    public function registerForm(): void {

        if (isset($_SESSION['user_id'])) {redirect('/');}
        View::render('register', ['title' => 'Register', 'errors' => [], 'username' => '', 'displayName' => '']);
    }

    public function register(): void {

        $username = $_POST['username'] ?? '';
        $displayName = trim($_POST['display_name'] ?? '');
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';
        $errors = [];

        if (preg_match('/\A[a-z0-9_]{3,20}\z/', $username) !== 1) {
            $errors[] = 'Username must be 3–20 characters and contain only lowercase letters, numbers, or underscores.';
        }
        if ($displayName === '') {
            $errors[] = 'Display name is required.';
        } elseif (mb_strlen($displayName) > 50) {
            $errors[] = 'Display name must be 50 characters or fewer.';
        }
        if (mb_strlen($password) < 8) {$errors[] = 'Password must be at least 8 characters.';}
        if ($password !== $passwordConfirm) {$errors[] = 'Passwords do not match.';}

        $users = new UserModel();
        if ($errors === [] && $users->findByUsername($username) !== false) {
            $errors[] = 'That username is already taken.';
        }

        if ($errors !== []) {
            View::render('register', ['title' => 'Register', 'errors' => $errors, 'username' => $username, 'displayName' => $displayName]);
            return;
        }

        $id = $users->create($username, $displayName, password_hash($password, PASSWORD_DEFAULT));

        session_regenerate_id(true);
        $_SESSION['user_id'] = $id;
        $_SESSION['display_name'] = $displayName;
        redirect('/');
    }

    public function loginForm(): void {

        if (isset($_SESSION['user_id'])) {redirect('/');}
        View::render('login', ['title' => 'Log in', 'error' => '', 'username' => '']);
    }

    public function login(): void {

        $username = trim($_POST['username'] ?? '');
        $loginPassword = $_POST['password'] ?? '';

        $user = (new UserModel())->findByUsername($username);

        if ($user !== false && password_verify($loginPassword, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['display_name'] = $user['display_name'];
            redirect('/');
        }

        View::render('login', ['title' => 'Log in', 'error' => 'Username or password is incorrect.', 'username' => $username]);
    }

    public function logout(): void {

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'], 'domain' => $params['domain'], 'secure' => $params['secure'], 'httponly' => $params['httponly'], 'samesite' => $params['samesite']]);
        }
        session_destroy();
        redirect('/');
    }
}
