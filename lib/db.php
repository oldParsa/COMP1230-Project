<?php

use App\DatabaseUnavailable;

function db(): PDO {

    static $pdo = null;

    if ($pdo === null) {
        $host = "localhost";
        $database = "Your_Database_Name";
        $username = "Your_Username";
        $password = "Your_Password";

        try {
            $pdo = new PDO(
                "mysql:host=$host;dbname=$database;charset=utf8mb4",
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $exception) {
            throw new DatabaseUnavailable('The database connection failed.', 0, $exception);
        }
    }

    return $pdo;
}
