<?php

namespace App\Models;

class UserModel {

    public function findByUsername(string $username): array|false {

        $statement = db()->prepare('SELECT id, username, display_name, password_hash FROM users WHERE username = :username LIMIT 1');
        $statement->execute(['username' => $username]);
        return $statement->fetch();
    }

    public function create(string $username, string $displayName, string $passwordHash): int {

        $statement = db()->prepare('INSERT INTO users (username, display_name, password_hash) VALUES (:username, :display_name, :password_hash)');
        $statement->execute([
            'username' => $username,
            'display_name' => $displayName,
            'password_hash' => $passwordHash
        ]);
        return (int) db()->lastInsertId();
    }
}
