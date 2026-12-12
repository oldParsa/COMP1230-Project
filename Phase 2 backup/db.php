<?php

$host = "localhost";
$database = "f6561837_project";
$user = "f6561837_Parsa";
$pass = "sqlpassword";

return new PDO(
    "mysql:host=$host;dbname=$database;charset=utf8mb4",
    $user,
    $pass,
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]
);
