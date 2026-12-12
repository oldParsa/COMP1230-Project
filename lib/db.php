<?php

use App\Config;
use App\DatabaseUnavailable;

function db(): PDO {

    static $pdo = null;

    if ($pdo === null) {
        $database = Config::get('database');

        try {
            $pdo = new PDO(
                'mysql:host=' . $database['host'] . ';dbname=' . $database['name'] . ';charset=utf8mb4',
                $database['user'],
                $database['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $exception) {
            // Only a failed connection becomes DatabaseUnavailable (503).
            throw new DatabaseUnavailable('The database connection failed.', 0, $exception);
        }
    }

    return $pdo;
}
