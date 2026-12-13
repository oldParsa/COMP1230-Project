<?php

$host = "localhost";
$database = "Your_Database_Name";
$user = "Your_Username";
$pass = "Your_Password";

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
